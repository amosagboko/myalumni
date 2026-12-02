<?php

namespace Tests\Feature\Alumni;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\AlumniYear;
use App\Models\AnnualDueWaiver;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AlumniDuesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClearFullTimeAnnualDueTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('alumni');
    }

    public function test_force_removes_every_pending_shared_2026_due_and_keeps_paid_and_later_years(): void
    {
        AlumniYear::query()->update(['is_active' => false]);
        $paymentYear = AlumniYear::query()->firstOrCreate(
            ['year' => 2026],
            [
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_active' => false,
            ]
        );
        $paymentYear->update(['is_active' => true]);
        $laterYear = AlumniYear::query()->firstOrCreate(
            ['year' => 2037],
            [
                'start_date' => '2037-01-01',
                'end_date' => '2037-12-31',
                'is_active' => false,
            ]
        );

        $fullTime = AlumniCategory::firstOrCreate(
            ['slug' => AlumniDuesService::FULL_TIME_CATEGORY_SLUG],
            ['name' => 'Undergraduate (Full-time)', 'description' => 'Full-time', 'is_active' => true]
        );
        $postgraduate = AlumniCategory::firstOrCreate(
            ['slug' => 'postgraduate'],
            ['name' => 'Postgraduate', 'description' => 'Postgraduate', 'is_active' => true]
        );

        $fullTimeAlumni = $this->alumni($fullTime, 2036);
        $laterFullTimeAlumni = $this->alumni($fullTime, 2036);
        $postgraduateAlumni = $this->alumni($postgraduate, 2036);

        $dueFee = $this->annualDue($paymentYear->year, AlumniDuesService::ANNUAL_DUE_2026_DESCRIPTION);
        $laterFee = $this->annualDue($laterYear->year, 'Annual alumni due for 2027');

        $pending = $this->pendingDue($fullTimeAlumni, $dueFee, 'DUE-2026-FT-');
        $attempt = PaymentAttempt::create([
            'transaction_id' => $pending->id,
            'payment_reference' => $pending->payment_reference,
            'payment_link' => 'https://pay.example/full-time-due',
            'status' => 'pending',
            'amount' => 2000,
        ]);
        $child = Transaction::create([
            'alumni_id' => $fullTimeAlumni->id,
            'obligation_id' => $pending->id,
            'fee_template_id' => $dueFee->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'DUE-2026-FT-CHILD-'.uniqid(),
            'payment_provider' => 'credocentral',
        ]);
        $paid = Transaction::create([
            'alumni_id' => $fullTimeAlumni->id,
            'fee_template_id' => $dueFee->id,
            'amount' => 2000,
            'status' => 'paid',
            'paid_at' => now()->subDay(),
            'payment_reference' => 'DUE-2026-FT-PAID-'.uniqid(),
            'payment_provider' => 'credocentral',
        ]);
        $postgraduateDue = $this->pendingDue($postgraduateAlumni, $dueFee, 'DUE-2026-PG-');
        $laterDue = $this->pendingDue($fullTimeAlumni, $laterFee, 'DUE-2027-FT-');

        $this->artisan('payments:clear-full-time-annual-due')
            ->expectsOutputToContain('Pending annual dues for 2026:')
            ->expectsOutputToContain('Nothing was deleted')
            ->assertSuccessful();

        $this->assertDatabaseHas('transactions', ['id' => $pending->id, 'status' => 'pending']);

        $this->artisan('payments:clear-full-time-annual-due', ['--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('transactions', ['id' => $pending->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $child->id]);
        $this->assertDatabaseMissing('payment_attempts', ['id' => $attempt->id]);
        $this->assertDatabaseHas('transactions', ['id' => $paid->id, 'status' => 'paid']);
        $this->assertDatabaseMissing('transactions', ['id' => $postgraduateDue->id]);
        $this->assertDatabaseHas('transactions', ['id' => $laterDue->id, 'status' => 'pending']);
        $this->assertDatabaseHas('annual_due_waivers', [
            'alumni_id' => $fullTimeAlumni->id,
            'fee_template_id' => $dueFee->id,
        ]);
        $this->assertDatabaseHas('annual_due_waivers', [
            'alumni_id' => $postgraduateAlumni->id,
            'fee_template_id' => $dueFee->id,
        ]);

        $dues = app(AlumniDuesService::class);
        $this->assertNull($dues->ensureAnnualDueAssigned($fullTimeAlumni->fresh(), $paymentYear));
        $this->assertNull($dues->ensureAnnualDueAssigned($laterFullTimeAlumni->fresh(), $paymentYear));
        $this->assertNull($dues->ensureAnnualDueAssigned($postgraduateAlumni->fresh(), $paymentYear));
        $dues->assignAnnualDuesForPaymentYear($paymentYear);
        $this->assertSame(0, Transaction::query()
            ->where('alumni_id', $fullTimeAlumni->id)
            ->where('fee_template_id', $dueFee->id)
            ->where('status', 'pending')
            ->count());
        $this->assertSame(0, Transaction::query()
            ->where('alumni_id', $laterFullTimeAlumni->id)
            ->where('fee_template_id', $dueFee->id)
            ->where('status', 'pending')
            ->count());
        $this->assertTrue(AnnualDueWaiver::query()
            ->where('alumni_id', $fullTimeAlumni->id)
            ->where('fee_template_id', $dueFee->id)
            ->exists());

        $assignedLater = $dues->ensureAnnualDueAssigned($laterFullTimeAlumni->fresh(), $laterYear);
        $this->assertNotNull($assignedLater);
        $this->assertSame($laterFee->id, $assignedLater->fee_template_id);
        $this->assertSame('pending', $assignedLater->status);
    }

    private function alumni(AlumniCategory $category, int $graduationYear): Alumni
    {
        $user = User::factory()->create();
        $user->assignRole('alumni');

        $alumni = Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => 'FT'.substr(uniqid(), -10),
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
        FeeTemplate::firstOrCreate(
            [
                'fee_type_id' => $registration->id,
                'category_id' => $category->id,
                'graduation_year' => $graduationYear,
                'valid_from' => '2036-01-02 00:00:00',
            ],
            [
                'fee_purpose' => FeeTemplate::PURPOSE_ONBOARDING,
                'amount' => 5000,
                'description' => 'Inactive registration '.$category->slug.' '.$graduationYear,
                'is_active' => false,
                'valid_until' => null,
            ]
        );

        return $alumni;
    }

    private function annualDue(int $paymentYear, string $description): FeeTemplate
    {
        $annualType = FeeType::firstOrCreate(
            ['code' => FeeType::ANNUAL_DUE_CODE],
            ['name' => 'Annual Due', 'description' => 'Annual due', 'is_active' => true, 'is_system' => true]
        );
        $annualType->update(['is_active' => true]);

        return FeeTemplate::create([
            'fee_type_id' => $annualType->id,
            'category_id' => null,
            'fee_purpose' => FeeTemplate::PURPOSE_ANNUAL_RENEWAL,
            'graduation_year' => $paymentYear,
            'amount' => 2000,
            'description' => $description,
            'is_active' => true,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addYear(),
        ]);
    }

    private function pendingDue(Alumni $alumni, FeeTemplate $fee, string $prefix): Transaction
    {
        return Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $fee->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => $prefix.strtoupper(uniqid()),
            'payment_provider' => 'credocentral',
        ]);
    }
}
