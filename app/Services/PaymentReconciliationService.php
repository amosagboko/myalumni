<?php

namespace App\Services;

use App\Models\PaymentAttempt;
use App\Models\PaymentReconciliationLog;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentReconciliationService
{
    public function __construct(
        protected CredoCentralService $credo,
        protected PaymentCompletionService $paymentCompletion,
    ) {
    }

    public function canAlumniVerify(Transaction $transaction): bool
    {
        if (! in_array($transaction->status, ['pending', 'failed'], true)) {
            return false;
        }

        if ($transaction->payment_provider !== 'credocentral') {
            return false;
        }

        return $this->checkoutWasStarted($transaction);
    }

    /**
     * Credo transRef values stored for this obligation. Portal ALUMNI- and DUE- references are excluded.
     *
     * @return array<int, string>
     */
    public function alumniCredoReferences(Transaction $transaction): array
    {
        $obligation = $transaction->canonicalObligation();
        $references = [];
        $this->pushCredoReference($references, $obligation->payment_provider_reference);

        $stored = $obligation->relationLoaded('paymentAttempts')
            ? $obligation->paymentAttempts->sortByDesc('id')->pluck('payment_provider_reference')
            : PaymentAttempt::query()
                ->where('transaction_id', $obligation->id)
                ->orderByDesc('id')
                ->pluck('payment_provider_reference');

        foreach ($stored as $reference) {
            $this->pushCredoReference($references, $reference);
        }

        return array_values(array_unique($references));
    }

    /**
     * @return array{outcome: string, flash: string, message: string}
     */
    public function reconcileAdmin(Transaction $transaction, User $actor, ?string $manualReference = null): array
    {
        $manualReference = trim((string) $manualReference);

        if ($transaction->isPaid()) {
            return $this->result('already_paid', 'info', 'This transaction is already marked as paid.');
        }

        if ($transaction->payment_provider !== 'credocentral') {
            return $this->result('unavailable', 'error', 'Reconciliation is only available for Credo Central payments.');
        }

        $credoReference = $manualReference !== '' ? $manualReference : (string) $transaction->payment_provider_reference;

        if ($credoReference === '') {
            return $this->result(
                'missing_reference',
                'error',
                'Credo reference is required. Enter the transRef from the Credo dashboard (e.g. vs_xxxxxxxxxxxx).'
            );
        }

        return $this->apply(function (Transaction $locked) use ($manualReference, $credoReference) {
            if ($manualReference !== '') {
                $locked->update(['payment_provider_reference' => $credoReference]);
                $locked->refresh();
            }

            return [
                $this->credo->verifyPaymentForAdminReconciliation($locked, $credoReference),
                $credoReference,
            ];
        }, $transaction, $actor, 'admin');
    }

    /**
     * @return array{outcome: string, flash: string, message: string}
     */
    public function reconcileAlumni(Transaction $transaction, User $actor): array
    {
        if ($transaction->isPaid()) {
            $this->writeLog($transaction, $actor, $transaction->status, 'paid', null, ['message' => 'already_paid']);

            return $this->result('already_paid', 'info', 'This payment is already marked as paid.');
        }

        if (! $this->canAlumniVerify($transaction)) {
            return $this->result('unavailable', 'error', 'This payment cannot be verified.');
        }

        $references = $this->alumniCredoReferences($transaction);

        if ($references === []) {
            $this->writeLog($transaction, $actor, $transaction->status, $transaction->status, null, [
                'message' => 'missing_credo_reference',
            ]);

            return $this->result(
                'missing_reference',
                'info',
                'This payment cannot be verified automatically because Credo did not return a reference. The alumni office can still reconcile it.'
            );
        }

        return $this->apply(function (Transaction $locked) use ($references) {
            $last = null;
            $used = $references[0];
            $failed = null;
            $error = null;

            foreach ($references as $reference) {
                try {
                    $verification = $this->credo->verifyPayment($locked, $reference, true);
                    $last = $verification;
                    $used = $reference;

                    if (! empty($verification['paid'])) {
                        return [$verification, $reference];
                    }

                    if ($this->credoReportsFailed($verification) && $failed === null) {
                        $failed = [$verification, $reference];
                    }
                } catch (\Throwable $exception) {
                    $error = $exception;
                }
            }

            if ($failed !== null) {
                return $failed;
            }

            if ($last === null) {
                throw $error ?? new \RuntimeException('Unable to verify payment with Credo Central.');
            }

            return [$last, $used];
        }, $transaction, $actor, 'alumni');
    }

    /**
     * @param  callable(Transaction): array{0: array, 1: string}  $verify
     * @return array{outcome: string, flash: string, message: string}
     */
    private function apply(callable $verify, Transaction $transaction, User $actor, string $audience): array
    {
        $previous = $transaction->status;

        try {
            return DB::transaction(function () use ($verify, $transaction, $actor, $audience, $previous) {
                $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

                if ($locked->isPaid()) {
                    $this->writeLog($locked, $actor, $previous, 'paid', null, ['message' => 'already_paid']);

                    return $this->result(
                        'already_paid',
                        'info',
                        $audience === 'admin'
                            ? 'This transaction is already marked as paid.'
                            : 'This payment is already marked as paid.'
                    );
                }

                [$verification, $credoReference] = $verify($locked);
                $locked->refresh();

                if (! empty($verification['paid'])) {
                    $this->paymentCompletion->complete(
                        $locked,
                        $verification['paid_at'] ?? null,
                        $this->detailExtras($audience, $actor, $verification)
                    );
                    $this->writeLog($locked, $actor, $previous, 'paid', $credoReference, $verification);

                    return $this->result(
                        'paid',
                        'success',
                        $audience === 'admin'
                            ? 'Payment reconciled successfully with Credo Central.'
                            : 'Payment confirmed. Your receipt is ready.'
                    );
                }

                if ($this->credoReportsFailed($verification)) {
                    $locked->update([
                        'status' => 'failed',
                        'payment_details' => $this->mergedDetails($locked, $audience, $verification, 'failed'),
                    ]);
                    $this->writeLog($locked, $actor, $previous, 'failed', $credoReference, $verification);

                    return $this->result('failed', 'error', 'Credo reports this payment as failed.');
                }

                $locked->update([
                    'payment_details' => $this->mergedDetails($locked, $audience, $verification, 'unconfirmed'),
                ]);
                $this->writeLog($locked, $actor, $previous, $locked->status, $credoReference, $verification);

                return $this->result(
                    'unconfirmed',
                    $audience === 'admin' ? 'error' : 'info',
                    $audience === 'admin'
                        ? $this->reconciliationFeedbackMessage($verification)
                        : 'Credo has not confirmed this payment yet. The status is unchanged.'
                );
            });
        } catch (\Throwable $exception) {
            $this->writeLog($transaction, $actor, $previous, $previous, null, [
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function checkoutWasStarted(Transaction $transaction): bool
    {
        $obligation = $transaction->canonicalObligation();

        if ($obligation->payment_link || $this->isCredoReference($obligation->payment_provider_reference)) {
            return true;
        }

        $attempts = $obligation->relationLoaded('paymentAttempts')
            ? $obligation->paymentAttempts
            : $obligation->paymentAttempts()->get();

        return $attempts->contains(function (PaymentAttempt $attempt) {
            return $attempt->payment_link || $this->isCredoReference($attempt->payment_provider_reference);
        });
    }

    /**
     * @param  array<int, string>  $references
     */
    private function pushCredoReference(array &$references, mixed $reference): void
    {
        $reference = trim((string) $reference);

        if ($reference === '' || ! $this->isCredoReference($reference)) {
            return;
        }

        $references[] = $reference;
    }

    private function isCredoReference(?string $reference): bool
    {
        $reference = trim((string) $reference);

        if ($reference === '') {
            return false;
        }

        return ! str_starts_with($reference, 'ALUMNI-') && ! str_starts_with($reference, 'DUE-');
    }

    /**
     * @param  array<string, mixed>  $verification
     */
    private function credoReportsFailed(array $verification): bool
    {
        return ! empty($verification['is_failed_status']) || strtolower((string) ($verification['status'] ?? '')) === 'failed';
    }

    /**
     * @param  array<string, mixed>  $verification
     * @return array<string, mixed>
     */
    private function detailExtras(string $audience, User $actor, array $verification): array
    {
        $stamp = now()->toIso8601String();

        if ($audience === 'admin') {
            return [
                'admin_reconciled_at' => $stamp,
                'admin_reconciled_by' => $actor->id,
                'verification_data' => $this->storableVerification($verification),
            ];
        }

        return [
            'alumni_reconciled_at' => $stamp,
            'alumni_reconciled_by' => $actor->id,
            'verification_data' => $this->storableVerification($verification),
        ];
    }

    /**
     * @param  array<string, mixed>  $verification
     * @return array<string, mixed>
     */
    private function mergedDetails(Transaction $transaction, string $audience, array $verification, string $result): array
    {
        $existing = is_array($transaction->payment_details) ? $transaction->payment_details : [];
        $stamp = now()->toIso8601String();
        $verification = $this->storableVerification($verification);

        if ($result === 'failed') {
            $key = $audience === 'admin' ? 'admin_reconciliation_failed_at' : 'alumni_reconciliation_failed_at';

            return array_merge($existing, [
                $key => $stamp,
                'verification_data' => $verification,
            ]);
        }

        $key = $audience === 'admin' ? 'last_admin_reconciliation_at' : 'last_alumni_reconciliation_at';

        return array_merge($existing, [
            $key => $stamp,
            'verification_data' => $verification,
        ]);
    }

    /**
     * @param  array<string, mixed>  $verification
     * @return array<string, mixed>
     */
    private function storableVerification(array $verification): array
    {
        unset($verification['raw_data']);

        return $verification;
    }

    /**
     * @param  array<string, mixed>|null  $response
     */
    private function writeLog(
        Transaction $transaction,
        User $actor,
        string $previous,
        string $resulting,
        ?string $credoReference,
        ?array $response
    ): void {
        PaymentReconciliationLog::query()->create([
            'alumni_id' => $transaction->alumni_id,
            'transaction_id' => $transaction->id,
            'actor_user_id' => $actor->id,
            'previous_status' => $previous,
            'resulting_status' => $resulting,
            'credo_reference' => $credoReference,
            'provider_response' => $response ? $this->storableVerification($response) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $verification
     */
    private function reconciliationFeedbackMessage(array $verification): string
    {
        if (! empty($verification['is_success_status']) && empty($verification['paid'])) {
            $issues = [];

            if (empty($verification['amount_matches'])) {
                $issues[] = sprintf(
                    'amount mismatch (expected ₦%s, Credo returned ₦%s)',
                    number_format((float) ($verification['expected_amount'] ?? 0), 2),
                    isset($verification['returned_amount'])
                        ? number_format((float) $verification['returned_amount'], 2)
                        : 'unknown'
                );
            }

            if (empty($verification['reference_matches'])) {
                $issues[] = sprintf(
                    'reference mismatch (expected %s, Credo returned %s)',
                    $verification['expected_reference'] ?? 'unknown',
                    $verification['business_ref'] ?? 'unknown'
                );
            }

            if ($issues !== []) {
                return 'Credo reports this payment as successful, but local validation failed: '
                    .implode('; ', $issues)
                    .'. Confirm you used the Credo transRef (vs_...), not the DUE-/ALUMNI- reference.';
            }
        }

        return sprintf(
            'Credo still shows this payment as pending or unconfirmed (status: %s, verified with: %s). Confirm the Credo reference matches the successful payment in the Credo dashboard, then try again. Check server logs for the full Credo response.',
            $verification['status'] ?? 'unknown',
            $verification['verified_with_reference'] ?? 'unknown'
        );
    }

    /**
     * @return array{outcome: string, flash: string, message: string}
     */
    private function result(string $outcome, string $flash, string $message): array
    {
        return [
            'outcome' => $outcome,
            'flash' => $flash,
            'message' => $message,
        ];
    }
}
