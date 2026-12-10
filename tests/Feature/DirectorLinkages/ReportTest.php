<?php

namespace Tests\Feature\DirectorLinkages;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\ClearanceLog;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\PaymentStructure;
use App\Models\PaymentStructureItem;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Services\Alumni\DirectorLinkagesReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('director-linkages');
        Role::findOrCreate('administrator');
        Role::findOrCreate('accountant-linkages');
        Role::findOrCreate('alumni');
        Role::findOrCreate('student-affairs');
    }

    public function test_only_director_linkages_and_administrators_can_open_reports(): void
    {
        $alumni = User::factory()->create();
        $alumni->assignRole('alumni');
        $accountant = User::factory()->create();
        $accountant->assignRole('accountant-linkages');

        $this->actingAs($alumni)->get(route('director-linkages.reports'))->assertForbidden();
        $this->actingAs($alumni)->get(route('director-linkages.reports.export.excel'))->assertForbidden();
        $this->actingAs($accountant)->get(route('director-linkages.reports.export.pdf'))->assertForbidden();

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Report')
            ->assertSee('Export to PDF')
            ->assertSee('Export to Excel');

        $this->actingAs($this->director())
            ->get(route('dashboard'))
            ->assertRedirect(route('director-linkages.reports'));

        $administrator = User::factory()->create();
        $administrator->assignRole('administrator');
        $this->actingAs($administrator)->get(route('director-linkages.reports'))->assertOk();
    }

    public function test_director_report_lists_nysc_status_and_exports_the_full_list(): void
    {
        $alumni = User::factory()->create();
        $alumni->assignRole('alumni');
        $this->actingAs($alumni)->get(route('director-linkages.report'))->assertForbidden();
        $this->actingAs($alumni)->get(route('director-linkages.report.export.excel'))->assertForbidden();
        $this->actingAs($alumni)->get(route('director-linkages.report.export.pdf'))->assertForbidden();

        [$flagged] = $this->portalAlumni('DL-ROSTER-FLAG', 2037);
        $flagged->update([
            'student_affairs_cleared' => true,
            'phone_number' => '08030001111',
        ]);

        [$onboarded] = $this->portalAlumni('DL-ROSTER-DONE', 2037);
        $onboarded->update(['phone_number' => '08030002222']);
        $officer = User::factory()->create();
        $officer->assignRole('student-affairs');
        ClearanceLog::recordStudentAffairs($onboarded, $officer, true, 'NYSC onboarding');

        $this->actingAs($this->director())
            ->get(route('director-linkages.report', ['search' => 'DL-ROSTER']))
            ->assertOk()
            ->assertSee('Matric')
            ->assertSee('GSM')
            ->assertSee('Export to PDF')
            ->assertSee('Export to Excel')
            ->assertSee('DL-ROSTER-DONE')
            ->assertSee('DL-ROSTER-FLAG')
            ->assertSee('08030002222')
            ->assertSee('Completed')
            ->assertSee('Pending');

        $this->actingAs($this->director())
            ->get(route('director-linkages.report', [
                'status' => 'completed',
                'search' => 'DL-ROSTER',
            ]))
            ->assertOk()
            ->assertSee('DL-ROSTER-DONE')
            ->assertDontSee('DL-ROSTER-FLAG');

        $response = $this->actingAs($this->director())
            ->get(route('director-linkages.report.export.excel', [
                'search' => 'DL-ROSTER',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $body = collect($sheet->toArray(null, true, true, true))->skip(6);
        $this->assertTrue($body->contains(fn ($row) => ($row['A'] ?? null) === 'DL-ROSTER-DONE' && ($row['E'] ?? null) === 'Completed'));
        $this->assertTrue($body->contains(fn ($row) => ($row['A'] ?? null) === 'DL-ROSTER-FLAG' && ($row['E'] ?? null) === 'Pending'));

        $pdf = $this->actingAs($this->director())
            ->get(route('director-linkages.report.export.pdf', [
                'search' => 'DL-ROSTER-DONE',
                'page' => 2,
            ]));

        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_reports_stay_within_2026_even_when_the_url_asks_for_an_earlier_year(): void
    {
        [$current] = $this->portalAlumni('DL-YEAR-CURRENT', 2037);
        [$earlier] = $this->portalAlumni('DL-YEAR-EARLIER', 2025);

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', [
                'year' => 2025,
                'search' => 'DL-YEAR',
            ]))
            ->assertOk()
            ->assertSee($current->matric_number)
            ->assertDontSee($earlier->matric_number);

        $sheet = $this->sheet([
            'year' => 2025,
            'search' => 'DL-YEAR',
            'page' => 2,
        ]);
        $body = $this->body($sheet);

        $this->assertTrue($body->contains(fn ($row) => ($row['B'] ?? null) === $current->matric_number));
        $this->assertFalse($body->contains(fn ($row) => ($row['B'] ?? null) === $earlier->matric_number));
        $this->assertStringContainsString('Federal University of Lafia', (string) $sheet->getCell('A1')->getValue());
    }

    public function test_completed_payments_require_all_four_mandatory_fees_without_duplicates_or_other_fees(): void
    {
        [$complete, $fees] = $this->portalAlumni('DL-PAID-ALL', 2037, 'DL Faculty Paid');
        foreach ($fees as $fee) {
            $this->pay($complete, $fee);
        }
        $this->pay($complete, $fees['registration']);
        $this->payAnnualDue($complete, $fees['registration']->category_id, 2037);

        [$partial, $partialFees] = $this->portalAlumni('DL-PAID-PART', 2037, 'DL Faculty Paid');
        $this->pay($partial, $partialFees['registration']);

        [$missingType, $threeFees] = $this->portalAlumni('DL-PAID-THREE', 2037, 'DL Faculty Paid', except: ['tech_support']);
        foreach ($threeFees as $fee) {
            $this->pay($missingType, $fee);
        }

        $director = $this->director();

        $this->actingAs($director)
            ->get(route('director-linkages.reports', [
                'report' => 'completed_payments',
                'search' => 'DL-PAID',
            ]))
            ->assertOk()
            ->assertSee($complete->matric_number)
            ->assertSee('17,200.00')
            ->assertDontSee('22,200.00')
            ->assertDontSee($partial->matric_number)
            ->assertDontSee('DL-PAID-THREE');

        $this->actingAs($director)
            ->get(route('director-linkages.reports', [
                'report' => 'pending_payments',
                'search' => 'DL-PAID-PART',
            ]))
            ->assertOk()
            ->assertSee($partial->matric_number)
            ->assertSee('5,000.00')
            ->assertSee('Pending');

        $this->assertSame(1, $this->cards('DL Faculty Paid')['completed_payments']);
        $this->assertSame(2, $this->cards('DL Faculty Paid')['pending_payments']);
    }

    public function test_a_combined_payment_item_counts_once_toward_the_mandatory_amount(): void
    {
        [$alumni, $fees] = $this->portalAlumni('DL-ITEM', 2037);
        $registration = $fees['registration'];
        $transaction = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => null,
            'amount' => $registration->amount,
            'status' => 'paid',
            'payment_reference' => 'ALUMNI-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => now(),
        ]);
        TransactionItem::create([
            'transaction_id' => $transaction->id,
            'fee_template_id' => $registration->id,
            'fee_type_id' => $registration->fee_type_id,
            'amount' => $registration->amount,
            'description' => $registration->description,
        ]);

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', ['search' => 'DL-ITEM']))
            ->assertOk()
            ->assertSee('5,000.00')
            ->assertDontSee('10,000.00');
    }

    public function test_combined_structure_uses_alumni_association_registration_instead_of_the_old_registration_fee(): void
    {
        [$complete, $fees] = $this->portalAlumni('DL-STRUCT', 2037, 'DL Faculty Structure');
        $association = FeeType::firstOrCreate(
            ['code' => 'alumni-association-registration'],
            ['name' => 'Alumni Association Registration', 'description' => 'Registration', 'is_active' => true, 'is_system' => true]
        );
        $associationFee = FeeTemplate::create([
            'fee_type_id' => $association->id,
            'category_id' => $complete->category_id,
            'graduation_year' => 2037,
            'amount' => 6000,
            'description' => 'Alumni association registration DL-STRUCT',
            'is_active' => true,
            'valid_from' => now()->subDay(),
        ]);
        $structure = PaymentStructure::create([
            'name' => 'DL Structure',
            'payment_mode' => PaymentStructure::MODE_COMBINED,
            'graduation_year' => 2037,
            'category_id' => $complete->category_id,
            'is_active' => true,
        ]);
        foreach (['development_levy', 'data_processing', 'tech_support'] as $code) {
            PaymentStructureItem::create([
                'payment_structure_id' => $structure->id,
                'fee_template_id' => $fees[$code]->id,
            ]);
            $this->pay($complete, $fees[$code]);
        }
        PaymentStructureItem::create([
            'payment_structure_id' => $structure->id,
            'fee_template_id' => $associationFee->id,
        ]);
        $this->pay($complete, $associationFee);
        $this->pay($complete, $fees['registration']);

        [$oldRegistration, $oldFees] = $this->portalAlumni('DL-OLD-REG', 2037, 'DL Faculty Structure');
        $oldStructure = PaymentStructure::create([
            'name' => 'DL Structure Old',
            'payment_mode' => PaymentStructure::MODE_COMBINED,
            'graduation_year' => 2037,
            'category_id' => $oldRegistration->category_id,
            'is_active' => true,
        ]);
        $oldAssociation = FeeTemplate::create([
            'fee_type_id' => $association->id,
            'category_id' => $oldRegistration->category_id,
            'graduation_year' => 2037,
            'amount' => 6000,
            'description' => 'Alumni association registration DL-OLD-REG',
            'is_active' => true,
            'valid_from' => now()->subDay(),
        ]);
        foreach (['development_levy', 'data_processing', 'tech_support'] as $code) {
            PaymentStructureItem::create([
                'payment_structure_id' => $oldStructure->id,
                'fee_template_id' => $oldFees[$code]->id,
            ]);
            $this->pay($oldRegistration, $oldFees[$code]);
        }
        PaymentStructureItem::create([
            'payment_structure_id' => $oldStructure->id,
            'fee_template_id' => $oldAssociation->id,
        ]);
        $this->pay($oldRegistration, $oldFees['registration']);

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', [
                'report' => 'completed_payments',
                'faculty' => 'DL Faculty Structure',
            ]))
            ->assertOk()
            ->assertSee('DL-STRUCT')
            ->assertSee('18,200.00')
            ->assertDontSee('23,200.00')
            ->assertDontSee('DL-OLD-REG');

        $cards = $this->cards('DL Faculty Structure');
        $this->assertSame(1, $cards['completed_payments']);
        $this->assertSame(1, $cards['pending_payments']);
    }

    public function test_nysc_completion_requires_a_student_affairs_log(): void
    {
        [$flagged] = $this->portalAlumni('DL-NYSC-FLAG', 2037, 'DL Faculty Nysc');
        $flagged->update(['student_affairs_cleared' => true]);

        [$onboarded] = $this->portalAlumni('DL-NYSC-DONE', 2037, 'DL Faculty Nysc');
        $officer = User::factory()->create();
        $officer->assignRole('student-affairs');
        ClearanceLog::recordStudentAffairs($onboarded, $officer, true, 'NYSC onboarding');

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', [
                'report' => 'completed_nysc',
                'faculty' => 'DL Faculty Nysc',
            ]))
            ->assertOk()
            ->assertSee('DL-NYSC-DONE')
            ->assertDontSee('DL-NYSC-FLAG');

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', ['search' => 'DL-NYSC-FLAG']))
            ->assertOk()
            ->assertSee('Pending');

        $this->assertSame(1, $this->cards('DL Faculty Nysc')['completed_nysc']);
    }

    public function test_faculty_filter_changes_the_summary_cards_and_department_options(): void
    {
        [$alpha] = $this->portalAlumni('DL-FAC-A', 2037, 'DL Faculty Alpha', 'DL Dept Alpha');
        $alpha->update(['phone_number' => '08011112222']);
        $alpha->user->update(['email' => 'alpha-director@example.com']);
        $this->portalAlumni('DL-FAC-B', 2037, 'DL Faculty Beta', 'DL Dept Beta');

        $this->actingAs($this->director())
            ->get(route('director-linkages.reports', ['faculty' => 'DL Faculty Alpha']))
            ->assertOk()
            ->assertSee('DL-FAC-A')
            ->assertSee('Email')
            ->assertSee('Phone Number')
            ->assertSee('alpha-director@example.com')
            ->assertSee('08011112222')
            ->assertSee('DL Dept Alpha')
            ->assertDontSee('DL-FAC-B')
            ->assertDontSee('DL Dept Beta');

        $this->assertSame(1, $this->cards('DL Faculty Alpha')['pending_payments']);
        $this->assertSame(0, $this->cards('DL Faculty Alpha')['completed_payments']);
        $this->assertSame(1, $this->cards('DL Faculty Beta')['pending_payments']);
    }

    public function test_pdf_export_is_a_landscape_document_for_the_filtered_rows(): void
    {
        [$alumni] = $this->portalAlumni('DL-PDF', 2037);

        $response = $this->actingAs($this->director())
            ->get(route('director-linkages.reports.export.pdf', [
                'search' => 'DL-PDF',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $rows = app(DirectorLinkagesReportService::class)->tableQuery(
            app(DirectorLinkagesReportService::class)->filters(Request::create('/director-linkages/reports', 'GET', [
                'search' => 'DL-PDF',
                'page' => 2,
            ]))
        )->get();

        $this->assertTrue($rows->contains(fn ($row) => $row->matric_number === $alumni->matric_number));
    }

    private function director(): User
    {
        $user = User::factory()->create();
        $user->assignRole('director-linkages');

        return $user;
    }

    /**
     * @param  list<string>  $except
     * @return array{0: Alumni, 1: array<string, FeeTemplate>}
     */
    private function portalAlumni(
        string $matric,
        int $year,
        string $faculty = 'DL Faculty',
        string $department = 'DL Department',
        array $except = [],
    ): array {
        $category = AlumniCategory::create([
            'slug' => 'dl-'.uniqid(),
            'name' => 'Director Category',
            'description' => 'Director linkages test',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['name' => 'Graduate '.$matric]);
        $user->assignRole('alumni');
        $alumni = Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => $matric,
            'programme' => 'B.Sc Director Test',
            'department' => $department,
            'faculty' => $faculty,
            'year_of_graduation' => $year,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'female',
        ]);

        $amounts = [
            'registration' => 5000,
            'development_levy' => 7700,
            'data_processing' => 3000,
            'tech_support' => 1500,
        ];
        $fees = [];
        foreach ($amounts as $code => $amount) {
            if (in_array($code, $except, true)) {
                continue;
            }
            $type = FeeType::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'description' => $code, 'is_active' => true, 'is_system' => true]
            );
            $fees[$code] = FeeTemplate::create([
                'fee_type_id' => $type->id,
                'category_id' => $category->id,
                'fee_purpose' => FeeTemplate::PURPOSE_ONBOARDING,
                'graduation_year' => $year,
                'amount' => $amount,
                'description' => $code.' '.$matric,
                'is_active' => true,
                'valid_from' => now()->subDay(),
                'valid_until' => null,
            ]);
        }

        return [$alumni, $fees];
    }

    private function pay(Alumni $alumni, FeeTemplate $fee): void
    {
        Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $fee->id,
            'amount' => $fee->amount,
            'status' => 'paid',
            'payment_reference' => 'ALUMNI-'.uniqid(),
            'payment_provider' => 'credocentral',
            'paid_at' => now(),
        ]);
    }

    private function payAnnualDue(Alumni $alumni, int $categoryId, int $year): void
    {
        $type = FeeType::firstOrCreate(
            ['code' => FeeType::ANNUAL_DUE_CODE],
            ['name' => 'Annual due', 'description' => 'Annual due', 'is_active' => true, 'is_system' => true]
        );
        $fee = FeeTemplate::create([
            'fee_type_id' => $type->id,
            'category_id' => $categoryId,
            'fee_purpose' => FeeTemplate::PURPOSE_ANNUAL_RENEWAL,
            'graduation_year' => $year,
            'amount' => 2000,
            'description' => 'Annual due '.$alumni->matric_number,
            'is_active' => true,
            'valid_from' => now()->subDay(),
            'valid_until' => null,
        ]);
        $this->pay($alumni, $fee);
    }

    /**
     * @return array{completed_payments: int, pending_payments: int, completed_nysc: int}
     */
    private function cards(string $faculty): array
    {
        return app(DirectorLinkagesReportService::class)->cards([
            'year' => null,
            'faculty' => $faculty,
            'department' => '',
            'programme' => '',
            'category' => '',
        ]);
    }

    private function sheet(array $query): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $response = $this->actingAs($this->director())
            ->get(route('director-linkages.reports.export.excel', $query));

        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    private function body(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        return collect($sheet->toArray(null, true, true, true))
            ->reject(fn ($row, $index) => (int) $index < 8);
    }
}
