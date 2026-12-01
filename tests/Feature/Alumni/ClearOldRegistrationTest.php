<?php

namespace Tests\Feature\Alumni;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClearOldRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('alumni');
    }

    public function test_force_removes_a_pending_registration_checkout_and_keeps_paid_and_annual_due(): void
    {
        [$alumni, $registration] = $this->registrationFee();

        $pending = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $registration->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'ALUMNI-OLD-REG-'.uniqid(),
            'payment_provider' => 'credocentral',
            'payment_link' => 'https://pay.example/old-registration',
        ]);
        $attempt = PaymentAttempt::create([
            'transaction_id' => $pending->id,
            'payment_reference' => $pending->payment_reference,
            'payment_link' => $pending->payment_link,
            'status' => 'pending',
            'amount' => 2000,
        ]);
        $child = Transaction::create([
            'alumni_id' => $alumni->id,
            'obligation_id' => $pending->id,
            'fee_template_id' => $registration->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'ALUMNI-OLD-REG-CHILD-'.uniqid(),
            'payment_provider' => 'credocentral',
            'payment_link' => 'https://pay.example/old-registration-child',
        ]);
        $paid = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $registration->id,
            'amount' => 2000,
            'status' => 'paid',
            'paid_at' => now()->subMonth(),
            'payment_reference' => 'ALUMNI-OLD-REG-PAID-'.uniqid(),
            'payment_provider' => 'credocentral',
        ]);

        $annualType = FeeType::firstOrCreate(
            ['code' => FeeType::ANNUAL_DUE_CODE],
            ['name' => 'Annual Due', 'description' => 'Annual due', 'is_active' => true, 'is_system' => true]
        );
        $annualFee = FeeTemplate::create([
            'fee_type_id' => $annualType->id,
            'category_id' => $alumni->category_id,
            'fee_purpose' => FeeTemplate::PURPOSE_ANNUAL_RENEWAL,
            'graduation_year' => $alumni->year_of_graduation,
            'amount' => 2000,
            'description' => 'Annual alumni due for '.$alumni->year_of_graduation,
            'is_active' => true,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addYear(),
        ]);
        $annualDue = Transaction::create([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $annualFee->id,
            'amount' => 2000,
            'status' => 'pending',
            'payment_reference' => 'ALUMNI-ANNUAL-DUE-'.uniqid(),
            'payment_provider' => 'credocentral',
            'payment_link' => 'https://pay.example/annual-due',
        ]);

        $this->artisan('payments:clear-old-registration')
            ->expectsOutputToContain($pending->payment_reference)
            ->expectsOutputToContain('Nothing was deleted')
            ->assertSuccessful();

        $this->assertDatabaseHas('transactions', ['id' => $pending->id, 'status' => 'pending']);

        $this->artisan('payments:clear-old-registration', ['--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('transactions', ['id' => $pending->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $child->id]);
        $this->assertDatabaseMissing('payment_attempts', ['id' => $attempt->id]);
        $this->assertDatabaseHas('transactions', ['id' => $paid->id, 'status' => 'paid']);
        $this->assertDatabaseHas('transactions', ['id' => $annualDue->id, 'status' => 'pending']);
    }

    /**
     * @return array{0: Alumni, 1: FeeTemplate}
     */
    private function registrationFee(): array
    {
        $category = AlumniCategory::create([
            'slug' => 'old-registration-'.uniqid(),
            'name' => 'Old Registration Test',
            'description' => 'Old registration test category',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->assignRole('alumni');
        $alumni = Alumni::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'matric_number' => 'MAT'.uniqid(),
            'programme' => 'B.Sc Computer Science',
            'department' => 'Computer Science',
            'faculty' => 'Science',
            'year_of_graduation' => 2038,
            'date_of_birth' => '2000-01-01',
            'state' => 'Nasarawa',
            'lga' => 'Lafia',
            'year_of_entry' => 2021,
            'gender' => 'female',
            'contact_address' => '12 Alumni Street, Lafia',
            'phone_number' => '08012345678',
            'qualification_type' => 'B.Sc',
        ]);
        $type = FeeType::firstOrCreate(
            ['code' => 'subscription'],
            ['name' => 'Subscription', 'description' => 'Subscription', 'is_active' => true, 'is_system' => true]
        );
        $fee = FeeTemplate::create([
            'fee_type_id' => $type->id,
            'category_id' => $category->id,
            'fee_purpose' => FeeTemplate::PURPOSE_ANNUAL_RENEWAL,
            'graduation_year' => 2038,
            'amount' => 2000,
            'description' => 'Annual subscription fee for alumni registration in 2025',
            'is_active' => true,
            'valid_from' => now()->subYear(),
            'valid_until' => now()->subDay(),
        ]);

        return [$alumni, $fee];
    }
}
