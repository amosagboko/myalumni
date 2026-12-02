<?php

namespace App\Console\Commands;

use App\Models\AnnualDueWaiver;
use App\Models\FeeType;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use App\Services\AlumniDuesService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClearFullTimeAnnualDue extends Command
{
    protected $signature = 'payments:clear-full-time-annual-due {--force : Remove the pending full-time dues}';

    protected $description = 'Remove pending Annual alumni due for 2026 charges from undergraduate full-time alumni';

    public function handle(): int
    {
        $rows = $this->pendingFullTimeDues();

        if ($rows->isEmpty()) {
            $this->info('No pending full-time annual dues for 2026.');

            return self::SUCCESS;
        }

        $this->info('Pending full-time annual dues for 2026: '.$rows->count().'.');

        if (! $this->option('force')) {
            $this->comment('Nothing was deleted. Re-run with --force to remove these dues.');

            return self::SUCCESS;
        }

        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->values();
        $childIds = Transaction::query()
            ->whereIn('obligation_id', $ids)
            ->where('status', '!=', 'paid')
            ->pluck('id')
            ->map(fn ($id) => (int) $id);
        $all = $ids->merge($childIds)->unique()->values();

        try {
            $deleted = DB::transaction(function () use ($rows, $all) {
                $blocked = DB::table('office_contest_applications')
                    ->whereIn('transaction_id', $all)
                    ->lockForUpdate()
                    ->exists();

                if ($blocked) {
                    return false;
                }

                $now = now();
                $waivers = $rows
                    ->unique(fn (Transaction $row) => $row->alumni_id.'-'.$row->fee_template_id)
                    ->map(fn (Transaction $row) => [
                        'alumni_id' => $row->alumni_id,
                        'fee_template_id' => $row->fee_template_id,
                        'waived_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->values();

                foreach ($waivers->chunk(500) as $chunk) {
                    AnnualDueWaiver::query()->upsert(
                        $chunk->all(),
                        ['alumni_id', 'fee_template_id'],
                        ['updated_at']
                    );
                }

                PaymentAttempt::query()->whereIn('transaction_id', $all)->delete();
                $this->deleteLeaves($all);

                return true;
            });
        } catch (\Throwable $e) {
            $this->error('The pending full-time dues were not deleted: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($deleted === false) {
            $this->error('Nothing was deleted. A selected due is used by an office contest application.');

            return self::FAILURE;
        }

        $this->info('Removed '.$ids->count().' pending full-time annual due(s). Paid receipts were not changed.');

        return self::SUCCESS;
    }

    /**
     * Pending generated charges for the 2026 annual due on undergraduate full-time alumni.
     *
     * @return Collection<int, Transaction>
     */
    private function pendingFullTimeDues(): Collection
    {
        return Transaction::query()
            ->where('status', 'pending')
            ->where('amount', 2000)
            ->whereHas('feeTemplate', function ($fee) {
                $fee->where('description', AlumniDuesService::ANNUAL_DUE_2026_DESCRIPTION)
                    ->where('amount', 2000)
                    ->whereHas('feeType', fn ($type) => $type->where('code', FeeType::ANNUAL_DUE_CODE));
            })
            ->whereHas('alumni.category', function ($category) {
                $category->where('slug', AlumniDuesService::FULL_TIME_CATEGORY_SLUG);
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
                throw new \RuntimeException('The selected dues reference each other and were not deleted.');
            }

            Transaction::query()->whereIn('id', $leaves)->delete();
            $remaining = $remaining->diff($leaves)->values();
        }
    }
}
