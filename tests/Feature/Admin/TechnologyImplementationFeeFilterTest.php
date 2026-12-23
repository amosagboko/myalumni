<?php

namespace Tests\Feature\Admin;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class TechnologyImplementationFeeFilterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('administrator');
        Role::findOrCreate('alumni');
    }

    public function test_technology_filters_follow_the_alumni_category_and_the_fee_line_amount(): void
    {
        [$fullTime] = $this->paidTechnology('TECH-FT', 'undergraduate-full-time', 'Full-time', '2026-10-27 11:12:57');
        $this->paidTechnology('TECH-PT', 'undergraduate-part-time', 'Part-time', '2026-11-02 09:15:00');
        $this->paidTechnology('TECH-PENDING', 'undergraduate-full-time', 'Full-time', null, 'pending');
        $this->paidOtherFee('TECH-OTHER');
        $this->paidTechnology('TECH-PG', 'postgraduate', 'Postgraduate', '2026-11-03 10:00:00', 'paid', 'Technology Implementation fee for Postgraduate (2026)');

        $admin = $this->administrator();

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => 'tech_full_time',
                'search' => 'TECH-',
            ]))
            ->assertOk()
            ->assertSee('TECH-FT')
            ->assertSee('Full-time')
            ->assertSee('1,500.00')
            ->assertSee('Oct 27, 2026 11:12:57')
            ->assertDontSee('TECH-PT')
            ->assertDontSee('TECH-PENDING')
            ->assertDontSee('TECH-OTHER')
            ->assertDontSee('TECH-PG')
            ->assertDontSee('17,700.00');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => 'tech_part_time',
                'search' => 'TECH-',
            ]))
            ->assertOk()
            ->assertSee('TECH-PT')
            ->assertSee('Part-time')
            ->assertDontSee('TECH-FT');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => 'tech_combined',
                'search' => 'TECH-',
            ]))
            ->assertOk()
            ->assertSee('TECH-FT')
            ->assertSee('TECH-PT')
            ->assertSee('₦3,000.00');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => '5000',
                'search' => $fullTime->payment_reference,
            ]))
            ->assertOk()
            ->assertSee('No Alumni Association Registration payments found')
            ->assertDontSee('Graduate TECH-FT');
    }

    public function test_unclassified_payments_stay_out_of_the_category_totals_and_excel_includes_every_match(): void
    {
        [$first] = $this->paidTechnology('TECH-RETRY', 'undergraduate-full-time', 'Full-time', '2026-10-27 11:12:57');
        $this->paidTechnology('TECH-RETRY', 'undergraduate-full-time', 'Full-time', '2026-10-28 08:00:00', 'paid', 'Technology Implementation fee for Undergraduate (Full-time) (2026)', $first->alumni_id);
        $this->paidTechnology('TECH-UNKNOWN', 'tech-unclassified-diploma', 'Diploma', '2026-10-29 12:00:00');

        $admin = $this->administrator();

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => 'tech_combined',
                'search' => 'TECH-',
            ]))
            ->assertOk()
            ->assertSee($first->payment_reference)
            ->assertSee('Unclassified payments')
            ->assertSee('TECH-UNKNOWN')
            ->assertSee('Diploma');

        $response = $this->actingAs($admin)
            ->get(route('admin.transactions.association-registration.export', [
                'association_registration' => 'tech_combined',
                'search' => 'TECH-RETRY',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertStringContainsString(
            'technology-implementation-fee-combined-'.now()->format('Y-m-d').'.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Technology Implementation fee for Undergraduate', $sheet->getCell('A2')->getValue());
        $this->assertSame(1, (int) $sheet->getCell('B5')->getValue());
        $this->assertSame(1, (int) $sheet->getCell('B7')->getValue());
        $this->assertSame(1500.0, (float) $sheet->getCell('B10')->getValue());
        $this->assertSame('TECH-RETRY', $sheet->getCell('B13')->getValue());
        $this->assertSame('Full-time', $sheet->getCell('G13')->getValue());
        $this->assertSame('2026-10-27 11:12:57', $sheet->getCell('L13')->getValue());
        $this->assertNull($sheet->getCell('B14')->getValue());
    }

    private function administrator(): User
    {
        $user = User::factory()->create();
        $user->assignRole('administrator');

        return $user;
    }

    /**
     * @return array{0: Transaction}
     */
    private function paidTechnology(
        string $matric,
        string $slug,
        string $categoryName,
        ?string $paidAt,
        string $status = 'paid',
        string $title = 'Technology Implementation fee for Undergraduate (Full-time) (2026)',
        ?int $alumniId = null,
    ): array {
        $alumni = $alumniId
            ? Alumni::query()->findOrFail($alumniId)
            : $this->alumni($matric, $slug, $categoryName);

        $type = FeeType::firstOrCreate(
            ['code' => 'tech_support'],
            ['name' => 'Tech Support Fee', 'description' => 'Technology support', 'is_active' => true, 'is_system' => true]
        );
        $template = FeeTemplate::query()->firstOrCreate(
            [
                'fee_type_id' => $type->id,
                'category_id' => $alumni->category_id,
                'graduation_year' => 2038,
                'description' => $title,
            ],
            [
                'amount' => 1500,
                'is_active' => true,
                'valid_from' => now()->subDay(),
            ]
        );

        $transaction = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => null,
            'amount' => 17700,
            'status' => $status,
            'payment_reference' => 'ALUMNI-'.$matric.'-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => $status === 'paid' ? $paidAt : null,
        ]);

        TransactionItem::create([
            'transaction_id' => $transaction->id,
            'fee_template_id' => $template->id,
            'fee_type_id' => $type->id,
            'amount' => 1500,
            'description' => $title,
        ]);

        return [$transaction];
    }

    private function paidOtherFee(string $matric): void
    {
        $alumni = $this->alumni($matric, 'undergraduate-full-time', 'Full-time');
        $type = FeeType::firstOrCreate(
            ['code' => 'data_processing'],
            ['name' => 'Data Processing', 'description' => 'Data processing', 'is_active' => true, 'is_system' => true]
        );
        $template = FeeTemplate::create([
            'fee_type_id' => $type->id,
            'category_id' => $alumni->category_id,
            'graduation_year' => 2038,
            'amount' => 1500,
            'description' => 'Personnel Data Processing fee for Undergraduate (Full-time) (2026)',
            'is_active' => true,
            'valid_from' => now()->subDay(),
        ]);

        Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $template->id,
            'amount' => 1500,
            'status' => 'paid',
            'payment_reference' => 'ALUMNI-'.$matric.'-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => now(),
        ]);
    }

    private function alumni(string $matric, string $slug, string $name): Alumni
    {
        $category = AlumniCategory::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'description' => $name, 'is_active' => true]
        );
        $user = User::factory()->create(['name' => 'Graduate '.$matric]);
        $user->assignRole('alumni');

        return Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => $matric,
            'programme' => 'B.Sc Technology',
            'department' => 'Technology Department',
            'faculty' => 'Technology Faculty',
            'year_of_graduation' => 2038,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'female',
        ]);
    }
}
