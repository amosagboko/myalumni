<?php

namespace App\Services\Alumni;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TechnologyImplementationFeeReport
{
    public const TITLE = 'Technology Implementation fee for Undergraduate';

    public const FILTER_PART_TIME = 'tech_part_time';

    public const FILTER_FULL_TIME = 'tech_full_time';

    public const FILTER_COMBINED = 'tech_combined';

    public const PART_TIME_SLUG = 'undergraduate-part-time';

    public const FULL_TIME_SLUG = 'undergraduate-full-time';

    public function selected(Request $request): ?string
    {
        $value = (string) $request->input('association_registration', '');

        return in_array($value, [self::FILTER_PART_TIME, self::FILTER_FULL_TIME, self::FILTER_COMBINED], true)
            ? $value
            : null;
    }

    public function label(?string $filter): string
    {
        return match ($filter) {
            self::FILTER_PART_TIME => 'Technology Implementation Fee – Part-time',
            self::FILTER_FULL_TIME => 'Technology Implementation Fee – Full-time',
            self::FILTER_COMBINED => 'Technology Implementation Fee – Combined',
            default => 'All payments',
        };
    }

    public function filename(?string $filter): string
    {
        $category = match ($filter) {
            self::FILTER_PART_TIME => 'part-time',
            self::FILTER_FULL_TIME => 'full-time',
            default => 'combined',
        };

        return 'technology-implementation-fee-'.$category.'-'.now()->format('Y-m-d').'.xlsx';
    }

    public function query(Request $request): Builder
    {
        $query = DB::query()
            ->fromSub($this->successfulPayments(), 'payments')
            ->whereIn('payments.category_slug', [self::PART_TIME_SLUG, self::FULL_TIME_SLUG]);

        $filter = $this->selected($request);
        if ($filter === self::FILTER_PART_TIME) {
            $query->where('payments.category_slug', self::PART_TIME_SLUG);
        } elseif ($filter === self::FILTER_FULL_TIME) {
            $query->where('payments.category_slug', self::FULL_TIME_SLUG);
        }

        $this->applySharedFilters($query, $request);

        return $query
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.transaction_id');
    }

    public function exceptions(Request $request): Collection
    {
        $query = DB::query()
            ->fromSub($this->successfulPayments(), 'payments')
            ->where(function (Builder $inner) {
                $inner->whereNull('payments.category_slug')
                    ->orWhereNotIn('payments.category_slug', [self::PART_TIME_SLUG, self::FULL_TIME_SLUG]);
            });

        $this->applySharedFilters($query, $request);

        return $query
            ->orderBy('payments.matric_number')
            ->get();
    }

    /**
     * @return array{total: int, count_part_time: int, count_full_time: int, amount_part_time: float, amount_full_time: float, grand_total: float}
     */
    public function summary(Builder $query): array
    {
        $row = DB::query()
            ->fromSub((clone $query)->reorder(), 'filtered')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN category_slug = ? THEN 1 ELSE 0 END) as count_part_time', [self::PART_TIME_SLUG])
            ->selectRaw('SUM(CASE WHEN category_slug = ? THEN 1 ELSE 0 END) as count_full_time', [self::FULL_TIME_SLUG])
            ->selectRaw('SUM(CASE WHEN category_slug = ? THEN amount ELSE 0 END) as amount_part_time', [self::PART_TIME_SLUG])
            ->selectRaw('SUM(CASE WHEN category_slug = ? THEN amount ELSE 0 END) as amount_full_time', [self::FULL_TIME_SLUG])
            ->selectRaw('SUM(amount) as grand_total')
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'count_part_time' => (int) ($row->count_part_time ?? 0),
            'count_full_time' => (int) ($row->count_full_time ?? 0),
            'amount_part_time' => (float) ($row->amount_part_time ?? 0),
            'amount_full_time' => (float) ($row->amount_full_time ?? 0),
            'grand_total' => (float) ($row->grand_total ?? 0),
        ];
    }

    public function categoryLabel(?string $slug): string
    {
        return match ($slug) {
            self::PART_TIME_SLUG => 'Part-time',
            self::FULL_TIME_SLUG => 'Full-time',
            default => 'Unclassified',
        };
    }

    private function applySharedFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status') && $request->input('status') !== 'paid') {
            $query->whereRaw('1 = 0');
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function (Builder $inner) use ($search) {
                $inner->where('payments.matric_number', 'like', '%'.$search.'%')
                    ->orWhere('payments.full_name', 'like', '%'.$search.'%')
                    ->orWhere('payments.email', 'like', '%'.$search.'%')
                    ->orWhere('payments.payment_reference', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('payments.paid_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('graduation_year')) {
            $query->where('payments.year_of_graduation', (int) $request->input('graduation_year'));
        }
    }

    private function successfulPayments(): Builder
    {
        $ranked = DB::query()
            ->fromSub($this->paidLines(), 'lines')
            ->select('lines.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY alumni_id ORDER BY paid_at ASC, transaction_id ASC) as payment_rank');

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('payment_rank', 1)
            ->select([
                'transaction_id',
                'alumni_id',
                'matric_number',
                'full_name',
                'email',
                'faculty',
                'department',
                'programme',
                'year_of_graduation',
                'category_slug',
                'category_name',
                'payment_title',
                'amount',
                'payment_reference',
                'status',
                'paid_at',
            ]);
    }

    private function paidLines(): Builder
    {
        $title = self::TITLE.'%';

        $items = DB::table('transaction_items as ti')
            ->join('transactions as t', 't.id', '=', 'ti.transaction_id')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('alumni_categories as c', 'c.id', '=', 'a.category_id')
            ->join('fee_templates as ft', 'ft.id', '=', 'ti.fee_template_id')
            ->where('t.status', 'paid')
            ->where(function (Builder $match) use ($title) {
                $match->where('ti.description', 'like', $title)
                    ->orWhere('ft.description', 'like', $title);
            })
            ->selectRaw($this->lineSelect('ti.amount', 'COALESCE(ti.description, ft.description)'));

        $direct = DB::table('transactions as t')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('alumni_categories as c', 'c.id', '=', 'a.category_id')
            ->join('fee_templates as ft', 'ft.id', '=', 't.fee_template_id')
            ->where('t.status', 'paid')
            ->where('ft.description', 'like', $title)
            ->whereNotExists(function (Builder $exists) use ($title) {
                $exists->selectRaw('1')
                    ->from('transaction_items as existing')
                    ->join('fee_templates as existing_ft', 'existing_ft.id', '=', 'existing.fee_template_id')
                    ->whereColumn('existing.transaction_id', 't.id')
                    ->where(function (Builder $match) use ($title) {
                        $match->where('existing.description', 'like', $title)
                            ->orWhere('existing_ft.description', 'like', $title);
                    });
            })
            ->selectRaw($this->lineSelect('t.amount', 'ft.description'));

        return $items->unionAll($direct);
    }

    private function lineSelect(string $amountColumn, string $titleColumn): string
    {
        return 't.id as transaction_id, a.id as alumni_id, a.matric_number, u.name as full_name, u.email as email, a.faculty, a.department, a.programme, a.year_of_graduation, c.slug as category_slug, c.name as category_name, '.$titleColumn.' as payment_title, '.$amountColumn.' as amount, t.payment_reference, t.status, COALESCE(t.paid_at, t.created_at) as paid_at';
    }
}
