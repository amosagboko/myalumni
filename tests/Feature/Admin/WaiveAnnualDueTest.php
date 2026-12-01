<?php

namespace Tests\Feature\Admin;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\AlumniYear;
use App\Models\AnnualDueWaiver;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\PaymentAttempt;
use App\Models\PaymentStructure;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Alumni\ClearancePaymentInspectionService;
use App\Services\AlumniDuesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WaiveAnnualDueTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('administrator');
        Role::findOrCreate('student-affairs');
        Role::findOrCreate('alumni');
        FeeType::where('code', 'subscription')->update(['is_active' => false]);
    }

    public function test_administrator_can_remove_a_pending_annual_due_without_touching_the_paid_cohort_payment(): void
    {
        [$alumni, $dueFee, $due, $child, $attempt, $paid] = $this->paidCohortWithPendingDue();
        $combined = Transaction::create([
            'alumni_id' => $alumni->id,
            'payment_structure_id' => PaymentStructure::create([
                'name' => 'Cohort '.uniqid(),
                'display_title' => 'Combined payment',
                'payment_mode' => PaymentStructure::MODE_COMBINED,
                'graduation_year' => 2095,
                'category_id' => $alumni->category_id,
                'is_active' => true,
            ])->id,
            'amount' => 17700,
            'status' => 'pending',
            'payment_reference' => 'ALUMNI-COMBINED-'.uniqid(),
            'payment_provider' => 'credocentral',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('administrator');
        $staff = User::factory()->create();
        $staff->assignRole('student-affairs');

        $this->actingAs($staff)
            ->post(route('admin.transactions.waive-annual-due', $due))
            ->assertForbidden();
        $this->assertDatabaseHas('transactions', ['id' => $due->id]);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['search' => $alumni->matric_number]))
            ->assertOk()
            ->assertSee(route('admin.transactions.waive-annual-due', $due), false)
            ->assertSee('Remove ₦2,000', false)
            ->assertSee('graduation_year=2026', false)
            ->assertSee('Pending ₦2,000 dues', false)
            ->assertDontSee(route('admin.transactions.waive-annual-due', $combined), false);

        $this->actingAs($admin)
            ->from(route('admin.transactions.index'))
            ->post(route('admin.transactions.waive-annual-due', $combined))
            ->assertRedirect(route('admin.transactions.index'));
        $this->assertDatabaseHas('transactions', ['id' => $combined->id, 'status' => 'pending']);
        $this->assertDatabaseMissing('annual_due_waivers', ['alumni_id' => $alumni->id]);

        $this->actingAs($admin)
            ->from(route('admin.transactions.index'))
            ->post(route('admin.transactions.waive-annual-due', $due))
            ->assertRedirect(route('admin.transactions.index'));

        $this->assertDatabaseMissing('transactions', ['id' => $due->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $child->id]);
        $this->assertDatabaseMissing('payment_attempts', ['id' => $attempt->id]);
        $this->assertDatabaseHas('transactions', ['id' => $paid->id, 'status' => 'paid']);
        $this->assertDatabaseHas('annual_due_waivers', [
            'alumni_id' => $alumni->id,
            'fee_template_id' => $dueFee->id,
            'waived_by' => $admin->id,
        ]);

        $alumni = $alumni->fresh();
        $this->assertFalse($alumni->getActiveFees()->contains('id', $dueFee->id));
        $this->assertTrue($alumni->hasCompletedRequiredPayments());
        $this->assertTrue(app(ClearancePaymentInspectionService::class)->paymentsComplete($alumni));
        $dues = app(AlumniDuesService::class);
        $this->assertNull($dues->ensureAnnualDueAssigned($alumni));
        $dues->assignAnnualDuesForPaymentYear(AlumniYear::where('year', 2095)->first());
        $this->assertSame(0, Transaction::query()->where('alumni_id', $alumni->id)->where('fee_template_id', $dueFee->id)->where('status', 'pending')->count());
        $this->assertTrue(AnnualDueWaiver::query()->where('alumni_id', $alumni->id)->where('fee_template_id', $dueFee->id)->exists());
    }

    public function test_a_pending_annual_due_for_another_graduation_year_cannot_be_removed(): void
    {
        [$alumni, , $due] = $this->paidCohortWithPendingDue(2025);
        $admin = User::factory()->create();
        $admin->assignRole('administrator');

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', ['search' => $alumni->matric_number]))
            ->assertOk()
            ->assertDontSee(route('admin.transactions.waive-annual-due', $due), false)
            ->assertDontSee('Remove ₦2,000', false);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index', [
                'status' => 'pending',
                'graduation_year' => 2026,
                'search' => $alumni->matric_number,
            ]))
            ->assertOk()
            ->assertDontSee($due->payment_reference, false);

        $this->actingAs($admin)
            ->from(route('admin.transactions.index'))
            ->post(route('admin.transactions.waive-annual-due', $due))
            ->assertRedirect(route('admin.transactions.index'));

        $this->assertDatabaseHas('transactions', ['id' => $due->id, 'status' => 'pending']);
        $this->assertDatabaseMissing('annual_due_waivers', ['alumni_id' => $alumni->id]);
    }

    /**
     * @return array{0: Alumni, 1: FeeTemplate, 2: Transaction, 3: Transaction, 4: PaymentAttempt, 5: Transaction}
     */
    private function paidCohortWithPendingDue(int $graduationYear = 2026): array
    {
        AlumniYear::query()->update(['is_active' => false]);
        AlumniYear::create([
            'year' => 2095,
            'start_date' => '2095-01-01',
            'end_date' => '2095-12-31',
            'is_active' => true,
        ]);

        $category = AlumniCategory::create([
            'slug' => 'waive-due-'.uniqid(),
            'name' => 'Waive Due Test',
            'description' => 'Waive due test category',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->assignRole('alumni');
        $alumni = Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => '2019/SS/ECN/'.substr(uniqid(), -4),
            'programme' => 'B.Sc Economics',
            'department' => 'Economics',
            'faculty' => 'Social Sciences',
            'year_of_graduation' => $graduationYear,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2019,
            'gender' => 'female',
            'contact_address' => '12 Alumni Street, Lafia',
            'phone_number' => '08012345678',
            'qualification_type' => 'B.Sc',
        ]);

        $registration = FeeType::firstOrCreate(
            ['code' => 'registration'],
            ['name' => 'Registration', 'description' => 'Registration', 'is_active' => true, 'is_system' => true]
        );
        FeeTemplate::create([
            'fee_type_id' => $registration->id,
            'category_id' => $category->id,
            'fee_purpose' => FeeTemplate::PURPOSE_ONBOARDING,
            'graduation_year' => $graduationYear,
            'amount' => 5000,
            'description' => 'Inactive registration '.uniqid(),
            'is_active' => false,
            'valid_from' => now()->subDays(3),
            'valid_until' => null,
        ]);

        $annualType = FeeType::firstOrCreate(
            ['code' => FeeType::ANNUAL_DUE_CODE],
            ['name' => 'Annual Due', 'description' => 'Annual due', 'is_active' => true, 'is_system' => true]
        );
        $annualType->update(['is_active' => true]);
        $dueFee = FeeTemplate::create([
            'fee_type_id' => $annualType->id,
            'category_id' => null,
            'fee_purpose' => FeeTemplate::PURPOSE_ANNUAL_RENEWAL,
            'graduation_year' => 2095,
            'amount' => 2000,
            'description' => 'Annual alumni due for 2095',
            'is_active' => true,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addYear(),
        ]);

        $due = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $dueFee->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'DUE-2095-'.strtoupper(uniqid()),
            'payment_provider' => 'credocentral',
        ]);
        $attempt = PaymentAttempt::create([
            'transaction_id' => $due->id,
            'payment_reference' => $due->payment_reference,
            'status' => 'pending',
            'amount' => 2000,
        ]);
        $child = Transaction::create([
            'alumni_id' => $alumni->id,
            'obligation_id' => $due->id,
            'fee_template_id' => $dueFee->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'DUE-2095-CHILD-'.strtoupper(uniqid()),
            'payment_provider' => 'credocentral',
        ]);
        $paid = Transaction::create([
            'alumni_id' => $alumni->id,
            'amount' => 17700,
            'status' => 'paid',
            'paid_at' => now()->subDay(),
            'payment_reference' => 'ALUMNI-PAID-'.strtoupper(uniqid()),
            'payment_provider' => 'credocentral',
        ]);

        return [$alumni, $dueFee, $due, $child, $attempt, $paid];
    }
}
