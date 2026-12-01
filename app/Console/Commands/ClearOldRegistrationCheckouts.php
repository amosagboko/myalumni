<?php

namespace App\Console\Commands;

use App\Models\PaymentAttempt;
use App\Models\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClearOldRegistrationCheckouts extends Command
{
    protected $signature = 'payments:clear-old-registration {--force : Delete the pending checkouts}';

    protected $description = 'Delete pending ₦2,000 alumni-registration checkouts that were already generated';

    public function handle(): int
    {
        $rows = $this->pendingCheckouts();

        if ($rows->isEmpty()) {
            $this->info('No pending ₦2,000 alumni registration checkouts.');

            return self::SUCCESS;
        }

        $this->table(
            ['Matric', 'Reference', 'Amount'],
            $rows->map(fn (Transaction $row) => [
                $row->alumni->matric_number ?? '',
                $row->payment_reference,
                number_format((float) $row->amount, 2),
            ])->all()
        );

        if (! $this->option('force')) {
            $this->comment('Nothing was deleted. Re-run with --force to remove these checkouts.');

            return self::SUCCESS;
        }

        $ids = $rows->pluck('id');

        try {
            $deleted = DB::transaction(function () use ($ids) {
                $blocked = DB::table('office_contest_applications')
                    ->whereIn('transaction_id', $ids)
                    ->lockForUpdate()
                    ->exists();

                if ($blocked) {
                    return false;
                }

                PaymentAttempt::query()->whereIn('transaction_id', $ids)->delete();
                $this->deleteLeaves($ids);

                return true;
            });
        } catch (\Throwable $e) {
            $this->error('The pending checkouts were not deleted: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($deleted === false) {
            $this->error('Nothing was deleted. A selected checkout is used by an office contest application.');

            return self::FAILURE;
        }

        $this->info('Deleted '.$ids->count().' pending checkout(s). Paid receipts were not changed.');

        return self::SUCCESS;
    }

    /**
     * Pending generated checkouts for the expired ₦2,000 alumni-registration subscription.
     *
     * @return Collection<int, Transaction>
     */
    private function pendingCheckouts(): Collection
    {
        return Transaction::query()
            ->with('alumni:id,matric_number')
            ->where('status', 'pending')
            ->where('amount', 2000)
            ->whereHas('feeTemplate', function ($fee) {
                $fee->where('description', 'like', '%alumni registration%')
                    ->whereHas('feeType', fn ($type) => $type->where('code', 'subscription'));
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Delete selected rows from the child attempt up to the open checkout.
     *
     * @param  Collection<int, int>  $ids
     */
    private function deleteLeaves(Collection $ids): void
    {
        $remaining = $ids->map(fn ($id) => (int) $id)->values();

        while ($remaining->isNotEmpty()) {
            $referenced = Transaction::query()
                ->whereIn('obligation_id', $remaining)
                ->pluck('obligation_id')
                ->map(fn ($id) => (int) $id);

            $leaves = $remaining->diff($referenced)->values();
            if ($leaves->isEmpty()) {
                throw new \RuntimeException('The selected checkouts reference each other and were not deleted.');
            }

            Transaction::query()->whereIn('id', $leaves)->delete();
            $remaining = $remaining->diff($leaves)->values();
        }
    }
}
