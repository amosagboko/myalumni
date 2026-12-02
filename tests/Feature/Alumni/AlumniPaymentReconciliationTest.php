<?php

namespace Tests\Feature\Alumni;

use App\Models\Alumni;
use App\Models\AlumniCategory;
use App\Models\FeeTemplate;
use App\Models\FeeType;
use App\Models\PaymentAttempt;
use App\Models\PaymentReconciliationLog;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CredoCentralService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AlumniPaymentReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('alumni');
        FeeType::where('code', 'subscription')->update(['is_active' => false]);
    }

    public function test_credo_confirmation_marks_the_payment_paid(): void
    {
        [$alumni, , $transaction] = $this->startedPayment();
        $this->mockCredo($this->verification(true));

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('Payment confirmed. Your receipt is ready.');

        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertDatabaseHas('payment_reconciliation_logs', [
            'transaction_id' => $transaction->id,
            'alumni_id' => $alumni->id,
            'actor_user_id' => $alumni->user_id,
            'previous_status' => 'pending',
            'resulting_status' => 'paid',
            'credo_reference' => $transaction->payment_provider_reference,
        ]);

        $this->actingAs($alumni->user)
            ->get(route('alumni.payments.history'))
            ->assertOk()
            ->assertSee('Receipt')
            ->assertDontSee('Verify payment');
    }

    public function test_credo_failure_marks_the_payment_failed(): void
    {
        [$alumni, , $transaction] = $this->startedPayment();
        $this->mockCredo($this->verification(false, 'failed'));

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('Credo reports this payment as failed.');

        $this->assertSame('failed', $transaction->fresh()->status);
        $this->assertSame('failed', PaymentReconciliationLog::query()->where('transaction_id', $transaction->id)->value('resulting_status'));
    }

    public function test_an_unconfirmed_response_leaves_the_status_unchanged(): void
    {
        [$alumni, , $transaction] = $this->startedPayment();
        $this->mockCredo($this->verification(false, 'pending'));

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('Credo has not confirmed this payment yet. The status is unchanged.');

        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertSame(1, PaymentReconciliationLog::query()->where('transaction_id', $transaction->id)->count());
    }

    public function test_an_already_paid_row_stays_unchanged(): void
    {
        [$alumni, , $transaction] = $this->startedPayment([
            'status' => 'paid',
            'paid_at' => now()->subDay(),
        ]);
        $paidAt = $transaction->paid_at->toDateTimeString();
        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldNotReceive('verifyPayment');
        $this->app->instance(CredoCentralService::class, $credo);

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('This payment is already marked as paid.');

        $fresh = $transaction->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame($paidAt, $fresh->paid_at->toDateTimeString());
        $this->assertSame(1, Transaction::query()->where('alumni_id', $alumni->id)->count());
    }

    public function test_another_alumnus_cannot_verify_the_payment(): void
    {
        [, , $transaction] = $this->startedPayment();
        [$other] = $this->payableFee();
        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldNotReceive('verifyPayment');
        $this->app->instance(CredoCentralService::class, $credo);

        $this->actingAs($other->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertForbidden();

        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertSame(0, PaymentReconciliationLog::query()->where('transaction_id', $transaction->id)->count());
    }

    public function test_a_fee_with_no_checkout_shows_no_verify_button(): void
    {
        [$alumni, , $transaction] = $this->startedPayment([
            'payment_provider_reference' => null,
            'payment_link' => null,
        ]);

        $this->actingAs($alumni->user)
            ->get(route('alumni.payments.history'))
            ->assertOk()
            ->assertSee('Pay Now')
            ->assertDontSee('Verify payment');

        $this->assertSame(0, PaymentAttempt::query()->where('transaction_id', $transaction->id)->count());
    }

    public function test_a_historical_attempt_reference_is_sent_to_credo(): void
    {
        [$alumni, , $transaction] = $this->startedPayment([
            'payment_provider_reference' => null,
            'payment_link' => null,
            'payment_reference' => 'ALUMNI-ROTATED-'.uniqid(),
        ]);

        PaymentAttempt::create([
            'transaction_id' => $transaction->id,
            'payment_reference' => 'ALUMNI-FIRST-'.uniqid(),
            'payment_provider_reference' => 'vs_historical_ref',
            'payment_link' => 'https://credo.test/historical',
            'status' => 'pending',
            'amount' => $transaction->amount,
        ]);

        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldReceive('verifyPayment')
            ->once()
            ->withArgs(function ($checked, $reference, $adminReconciliation) use ($transaction) {
                return $checked->id === $transaction->id
                    && $reference === 'vs_historical_ref'
                    && $adminReconciliation === true;
            })
            ->andReturn($this->verification(true));
        $this->app->instance(CredoCentralService::class, $credo);

        $this->actingAs($alumni->user)
            ->get(route('alumni.payments.history'))
            ->assertOk()
            ->assertSee('Verify payment');

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('Payment confirmed. Your receipt is ready.');

        $fresh = $transaction->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame($transaction->payment_reference, $fresh->payment_reference);
        $this->assertStringStartsWith('ALUMNI-', $fresh->payment_reference);
        $this->assertDatabaseHas('payment_reconciliation_logs', [
            'transaction_id' => $transaction->id,
            'credo_reference' => 'vs_historical_ref',
            'resulting_status' => 'paid',
        ]);
    }

    public function test_a_checkout_without_a_credo_reference_is_not_sent_to_credo(): void
    {
        [$alumni, , $transaction] = $this->startedPayment([
            'payment_provider_reference' => null,
        ]);
        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldNotReceive('verifyPayment');
        $this->app->instance(CredoCentralService::class, $credo);

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('This payment cannot be verified automatically because Credo did not return a reference. The alumni office can still reconcile it.');

        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertSame(1, PaymentReconciliationLog::query()->where('transaction_id', $transaction->id)->count());
    }

    public function test_the_same_payment_can_only_be_verified_five_times_an_hour(): void
    {
        [$alumni, , $transaction] = $this->startedPayment();
        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldReceive('verifyPayment')->times(5)->andReturn($this->verification(false, 'pending'));
        $this->app->instance(CredoCentralService::class, $credo);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($alumni->user)
                ->post(route('alumni.payments.reconcile', $transaction))
                ->assertRedirect(route('alumni.payments.history'));
        }

        $this->actingAs($alumni->user)
            ->post(route('alumni.payments.reconcile', $transaction))
            ->assertRedirect(route('alumni.payments.history'));

        $this->assertFlashed('Please wait before verifying this payment again.');
        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertSame(5, PaymentReconciliationLog::query()->where('transaction_id', $transaction->id)->count());
    }

    private function assertFlashed(string $needle): void
    {
        $messages = collect(session('flasher::envelopes', []))
            ->map(function ($envelope) {
                return method_exists($envelope, 'getMessage') ? $envelope->getMessage() : '';
            })
            ->implode(' ');

        $this->assertStringContainsString($needle, $messages);
    }

    /**
     * @param  array<string, mixed>  $verification
     */
    private function mockCredo(array $verification): void
    {
        $credo = \Mockery::mock(CredoCentralService::class);
        $credo->shouldReceive('verifyPayment')
            ->once()
            ->withArgs(function ($transaction, $reference, $adminReconciliation) {
                return is_string($reference)
                    && $reference !== ''
                    && ! str_starts_with($reference, 'ALUMNI-')
                    && ! str_starts_with($reference, 'DUE-')
                    && $adminReconciliation === true;
            })
            ->andReturn($verification);
        $this->app->instance(CredoCentralService::class, $credo);
    }

    /**
     * @return array<string, mixed>
     */
    private function verification(bool $paid, string $status = 'successful'): array
    {
        return [
            'paid' => $paid,
            'status' => $status,
            'is_failed_status' => $status === 'failed',
            'is_success_status' => $status === 'successful',
            'amount_matches' => true,
            'reference_matches' => true,
            'paid_at' => now()->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Alumni, 1: FeeTemplate, 2: Transaction}
     */
    private function startedPayment(array $overrides = []): array
    {
        [$alumni, $fee] = $this->payableFee();

        $transaction = Transaction::create(array_merge([
            'alumni_id' => $alumni->id,
            'fee_template_id' => $fee->id,
            'amount' => $fee->amount,
            'status' => 'pending',
            'payment_reference' => 'ALUMNI-'.strtoupper(uniqid()),
            'payment_provider' => 'credocentral',
            'payment_provider_reference' => 'vs_'.uniqid(),
            'payment_link' => 'https://credo.test/pay/'.uniqid(),
        ], $overrides));

        return [$alumni, $fee, $transaction];
    }

    /**
     * @return array{0: Alumni, 1: FeeTemplate}
     */
    private function payableFee(): array
    {
        $category = AlumniCategory::create([
            'slug' => 'reconcile-'.uniqid(),
            'name' => 'Reconcile Test',
            'description' => 'Reconcile test category',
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
            ['code' => 'registration'],
            ['name' => 'Registration', 'description' => 'Registration', 'is_active' => true, 'is_system' => true]
        );
        $fee = FeeTemplate::create([
            'fee_type_id' => $type->id,
            'category_id' => $category->id,
            'fee_purpose' => FeeTemplate::PURPOSE_ONBOARDING,
            'graduation_year' => 2038,
            'amount' => 25000,
            'description' => 'Registration reconcile '.uniqid(),
            'is_active' => true,
            'valid_from' => now()->subDay(),
            'valid_until' => null,
        ]);

        return [$alumni, $fee];
    }
}
