<?php

namespace App\Services\Alumni;

use App\Models\FeeType;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlumniAssociationRegistrationReport
{
    public const TITLE = 'Alumni Association Registration';

    public const FILTER_5000 = '5000';

    public const FILTER_6000 = '6000';

    public const FILTER_COMBINED = 'combined';

    public function selected(Request $request): ?string
    {
        $value = (string) $request->input('association_registration', '');

        return in_array($value, [self::FILTER_5000, self::FILTER_6000, self::FILTER_COMBINED], true)
            ? $value
            : null;
    }

    public function label(?string $filter): string
    {
        return match ($filter) {
            self::FILTER_5000 => '₦5,000 Payments',
            self::FILTER_6000 => '₦6,000 Payments',
            self::FILTER_COMBINED => 'Combined Payments (₦5,000 & ₦6,000)',
            default => 'All payments',
        };
    }

    public function filename(?string $filter): string
    {
        $category = match ($filter) {
            self::FILTER_5000 => '5000',
            self::FILTER_6000 => '6000',
            default => '5000-and-6000',
        };

        return 'alumni-association-registration-'.$category.'-'.now()->format('Y-m-d').'.xlsx';
    }

    public function query(Request $request): Builder
    {
        $query = DB::query()->fromSub($this->successfulPayments(), 'payments');
        $filter = $this->selected($request);

        if ($filter === self::FILTER_5000) {
            $query->where('payments.amount', 5000);
        } elseif ($filter === self::FILTER_6000) {
            $query->where('payments.amount', 6000);
        }

        if ($request->filled('status') && $request->input('status') !== 'paid') {
            $query->whereRaw('1 = 0');
        }

        $typeId = $this->feeTypeId();
        if ($request->filled('fee_type') && (int) $request->input('fee_type') !== (int) $typeId) {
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

        return $query
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.transaction_id');
    }

    /**
     * @return array{total: int, count_5000: int, count_6000: int, amount_5000: float, amount_6000: float, grand_total: float}
     */
    public function summary(Builder $query): array
    {
        $row = DB::query()
            ->fromSub((clone $query)->reorder(), 'filtered')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN amount = 5000 THEN 1 ELSE 0 END) as count_5000')
            ->selectRaw('SUM(CASE WHEN amount = 6000 THEN 1 ELSE 0 END) as count_6000')
            ->selectRaw('SUM(CASE WHEN amount = 5000 THEN amount ELSE 0 END) as amount_5000')
            ->selectRaw('SUM(CASE WHEN amount = 6000 THEN amount ELSE 0 END) as amount_6000')
            ->selectRaw('SUM(amount) as grand_total')
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'count_5000' => (int) ($row->count_5000 ?? 0),
            'count_6000' => (int) ($row->count_6000 ?? 0),
            'amount_5000' => (float) ($row->amount_5000 ?? 0),
            'amount_6000' => (float) ($row->amount_6000 ?? 0),
            'grand_total' => (float) ($row->grand_total ?? 0),
        ];
    }

    private function successfulPayments(): Builder
    {
        $ranked = DB::query()
            ->fromSub($this->paidLines(), 'lines')
            ->select('lines.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY alumni_id, amount ORDER BY paid_at ASC, transaction_id ASC) as payment_rank');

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
                'amount',
                'payment_reference',
                'status',
                'paid_at',
            ]);
    }

    private function paidLines(): Builder
    {
        $typeId = $this->feeTypeId();

        $items = DB::table('transaction_items as ti')
            ->join('transactions as t', 't.id', '=', 'ti.transaction_id')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->join('fee_templates as ft', 'ft.id', '=', 'ti.fee_template_id')
            ->where('t.status', 'paid')
            ->where('ft.fee_type_id', $typeId)
            ->whereIn('ti.amount', [5000, 6000])
            ->selectRaw($this->lineSelect('ti.amount'));

        $direct = DB::table('transactions as t')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->join('fee_templates as ft', 'ft.id', '=', 't.fee_template_id')
            ->where('t.status', 'paid')
            ->where('ft.fee_type_id', $typeId)
            ->whereIn('t.amount', [5000, 6000])
            ->whereNotExists(function (Builder $exists) use ($typeId) {
                $exists->selectRaw('1')
                    ->from('transaction_items as existing')
                    ->join('fee_templates as existing_ft', 'existing_ft.id', '=', 'existing.fee_template_id')
                    ->whereColumn('existing.transaction_id', 't.id')
                    ->where('existing_ft.fee_type_id', $typeId);
            })
            ->selectRaw($this->lineSelect('t.amount'));

        return $items->unionAll($direct);
    }

    private function lineSelect(string $amountColumn): string
    {
        return 't.id as transaction_id, a.id as alumni_id, a.matric_number, u.name as full_name, u.email as email, a.faculty, a.department, a.programme, a.year_of_graduation, '.$amountColumn.' as amount, t.payment_reference, t.status, COALESCE(t.paid_at, t.created_at) as paid_at';
    }

    private function feeTypeId(): int
    {
        return (int) FeeType::query()
            ->where('code', 'alumni-association-registration')
            ->value('id');
    }
}
