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

class AlumniAssociationRegistrationFilterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('administrator');
        Role::findOrCreate('alumni');
    }

    public function test_association_filters_use_the_registration_line_amount_and_exclude_other_payments(): void
    {
        $paidAt = '2026-10-27 11:12:57';
        [$fiveThousand] = $this->paidAssociation('ASSOC-5000', 5000, 17700, $paidAt);
        [$sixThousand] = $this->paidAssociation('ASSOC-6000', 6000, 17700, '2026-11-02 09:15:00');
        $this->paidAssociation('ASSOC-PENDING', 5000, 17700, null, 'pending');
        $this->paidOtherFee('ASSOC-OTHER', 5000);

        $admin = $this->administrator();

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => '5000',
                'search' => 'ASSOC-',
            ]))
            ->assertOk()
            ->assertSee('ASSOC-5000')
            ->assertSee('5,000.00')
            ->assertSee('Oct 27, 2026 11:12:57')
            ->assertSee('Alumni Association Registration')
            ->assertDontSee('ASSOC-6000')
            ->assertDontSee('ASSOC-PENDING')
            ->assertDontSee('ASSOC-OTHER')
            ->assertDontSee('17,700.00')
            ->assertSee('Successful payments')
            ->assertSee('₦5,000.00');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => '6000',
                'search' => 'ASSOC-',
            ]))
            ->assertOk()
            ->assertSee('ASSOC-6000')
            ->assertSee('6,000.00')
            ->assertDontSee('ASSOC-5000');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => 'combined',
                'search' => 'ASSOC-',
            ]))
            ->assertOk()
            ->assertSee('ASSOC-5000')
            ->assertSee('ASSOC-6000')
            ->assertSee('₦11,000.00');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['search' => $fiveThousand->payment_reference]))
            ->assertOk()
            ->assertSee('Reference')
            ->assertDontSee('Successful payments');

        $this->assertNotNull($sixThousand);
    }

    public function test_a_retried_paid_registration_is_counted_once_and_excel_exports_every_match(): void
    {
        [$first] = $this->paidAssociation('ASSOC-RETRY', 5000, 17700, '2026-10-27 11:12:57');
        $this->paidAssociation('ASSOC-RETRY', 5000, 17700, '2026-10-28 08:00:00', 'paid', $first->alumni_id);

        $admin = $this->administrator();

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'association_registration' => '5000',
                'search' => 'ASSOC-RETRY',
            ]))
            ->assertOk()
            ->assertSee($first->payment_reference)
            ->assertSee('Successful payments');

        $response = $this->actingAs($admin)
            ->get(route('admin.transactions.association-registration.export', [
                'association_registration' => 'combined',
                'search' => 'ASSOC-RETRY',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertStringContainsString(
            'alumni-association-registration-5000-and-6000-'.now()->format('Y-m-d').'.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Alumni Association Registration', $sheet->getCell('A2')->getValue());
        $this->assertSame(1, (int) $sheet->getCell('B5')->getValue());
        $this->assertSame(5000.0, (float) $sheet->getCell('B10')->getValue());
        $this->assertSame('ASSOC-RETRY', $sheet->getCell('B13')->getValue());
        $this->assertSame('2026-10-27 11:12:57', $sheet->getCell('K13')->getValue());
        $this->assertNull($sheet->getCell('B14')->getValue());
    }

    public function test_alumni_cannot_open_the_association_export(): void
    {
        $user = User::factory()->create();
        $user->assignRole('alumni');

        $this->actingAs($user)
            ->get(route('admin.transactions.association-registration.export', [
                'association_registration' => 'combined',
            ]))
            ->assertForbidden();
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
    private function paidAssociation(
        string $matric,
        float $lineAmount,
        float $parentAmount,
        ?string $paidAt,
        string $status = 'paid',
        ?int $alumniId = null,
    ): array {
        $alumni = $alumniId
            ? Alumni::query()->findOrFail($alumniId)
            : $this->alumni($matric);

        $type = FeeType::firstOrCreate(
            ['code' => 'alumni-association-registration'],
            ['name' => 'Alumni Association Registration', 'description' => 'Alumni Association Registration', 'is_active' => true, 'is_system' => true]
        );
        $template = FeeTemplate::query()
            ->where('fee_type_id', $type->id)
            ->where('category_id', $alumni->category_id)
            ->first()
            ?? FeeTemplate::create([
                'fee_type_id' => $type->id,
                'category_id' => $alumni->category_id,
                'graduation_year' => 2038,
                'amount' => 6000,
                'description' => 'Alumni Association Registration',
                'is_active' => true,
                'valid_from' => now()->subDay(),
            ]);

        $transaction = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => null,
            'amount' => $parentAmount,
            'status' => $status,
            'payment_reference' => 'ALUMNI-'.$matric.'-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => $status === 'paid' ? $paidAt : null,
        ]);

        TransactionItem::create([
            'transaction_id' => $transaction->id,
            'fee_template_id' => $template->id,
            'fee_type_id' => $type->id,
            'amount' => $lineAmount,
            'description' => 'Alumni Association Registration',
        ]);

        return [$transaction];
    }

    private function paidOtherFee(string $matric, float $amount): void
    {
        $alumni = $this->alumni($matric);
        $type = FeeType::firstOrCreate(
            ['code' => 'registration'],
            ['name' => 'Registration Fee', 'description' => 'Registration', 'is_active' => true, 'is_system' => true]
        );
        $template = FeeTemplate::create([
            'fee_type_id' => $type->id,
            'category_id' => $alumni->category_id,
            'graduation_year' => 2038,
            'amount' => $amount,
            'description' => 'Registration Fee',
            'is_active' => true,
            'valid_from' => now()->subDay(),
        ]);

        Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $template->id,
            'amount' => $amount,
            'status' => 'paid',
            'payment_reference' => 'ALUMNI-'.$matric.'-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => now(),
        ]);
    }

    private function alumni(string $matric): Alumni
    {
        $category = AlumniCategory::create([
            'slug' => 'assoc-'.uniqid(),
            'name' => 'Association Category',
            'description' => 'Association filter test',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['name' => 'Graduate '.$matric]);
        $user->assignRole('alumni');

        return Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => $matric,
            'programme' => 'B.Sc Association',
            'department' => 'Association Department',
            'faculty' => 'Association Faculty',
            'year_of_graduation' => 2038,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'female',
        ]);
    }
}
