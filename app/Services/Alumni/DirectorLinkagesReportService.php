<?php

namespace App\Services\Alumni;

use App\Models\Alumni;
use App\Models\FeeType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DirectorLinkagesReportService
{
    public const MIN_YEAR = 2026;

    public const PER_PAGE = 25;

    public const REPORT_ALL = 'all';

    public const REPORT_COMPLETED_PAYMENTS = 'completed_payments';

    public const REPORT_PENDING_PAYMENTS = 'pending_payments';

    public const REPORT_COMPLETED_NYSC = 'completed_nysc';

    /**
     * @return array{
     *     report: string,
     *     year: int|null,
     *     faculty: string,
     *     department: string,
     *     programme: string,
     *     category: string,
     *     payment_status: string,
     *     nysc_status: string,
     *     search: string,
     *     sort: string,
     *     direction: string
     * }
     */
    public function filters(Request $request): array
    {
        $year = (int) $request->input('year');
        $report = (string) $request->input('report', self::REPORT_ALL);
        $category = (string) $request->input('category', '');
        $paymentStatus = (string) $request->input('payment_status', '');
        $nyscStatus = (string) $request->input('nysc_status', '');
        $sort = (string) $request->input('sort', 'matric_number');
        $direction = strtolower((string) $request->input('direction', 'asc'));

        return [
            'report' => in_array($report, [
                self::REPORT_ALL,
                self::REPORT_COMPLETED_PAYMENTS,
                self::REPORT_PENDING_PAYMENTS,
                self::REPORT_COMPLETED_NYSC,
            ], true) ? $report : self::REPORT_ALL,
            'year' => $year >= self::MIN_YEAR ? $year : null,
            'faculty' => $this->limitedText($request->input('faculty')),
            'department' => $this->limitedText($request->input('department')),
            'programme' => $this->limitedText($request->input('programme')),
            'category' => in_array($category, ['full-time', 'part-time'], true) ? $category : '',
            'payment_status' => in_array($paymentStatus, ['completed', 'pending'], true) ? $paymentStatus : '',
            'nysc_status' => in_array($nyscStatus, ['completed', 'pending'], true) ? $nyscStatus : '',
            'search' => $this->limitedText($request->input('search')),
            'sort' => in_array($sort, [
                'matric_number',
                'name',
                'faculty',
                'department',
                'programme',
                'category',
                'amount_paid',
                'nysc_status',
            ], true) ? $sort : 'matric_number',
            'direction' => $direction === 'desc' ? 'desc' : 'asc',
        ];
    }

    public function tableQuery(array $filters): Builder
    {
        $query = $this->enrichedQuery();
        $this->applyInstitutional($query, $filters);
        $this->applyReportFilters($query, $filters);
        $this->applySearch($query, $filters);
        $this->applySort($query, $filters);

        return $query;
    }

    /**
     * Counts follow the year and institutional filters only.
     *
     * @return array{completed_payments: int, pending_payments: int, completed_nysc: int}
     */
    public function cards(array $filters): array
    {
        $query = $this->enrichedQuery();
        $this->applyInstitutional($query, $filters);

        return [
            'completed_payments' => (clone $query)->where('mandatory_payments.paid_type_count', '=', $this->requiredTypeCount())->count(),
            'pending_payments' => (clone $query)->where(function (Builder $pending) {
                $pending->whereNull('mandatory_payments.paid_type_count')
                    ->orWhere('mandatory_payments.paid_type_count', '<', $this->requiredTypeCount());
            })->count(),
            'completed_nysc' => (clone $query)->whereNotNull('nysc_onboarded.nysc_alumni_id')->count(),
        ];
    }

    /**
     * @return array{faculties: \Illuminate\Support\Collection, departments: \Illuminate\Support\Collection, programmes: \Illuminate\Support\Collection, years: \Illuminate\Support\Collection}
     */
    public function options(array $filters): array
    {
        $scoped = $this->eligibleQuery();
        $this->applyYear($scoped, $filters);
        $this->applyCategory($scoped, $filters);

        $faculties = (clone $scoped)
            ->select('alumni.faculty')
            ->where('alumni.faculty', '!=', '')
            ->distinct()
            ->orderBy('alumni.faculty')
            ->pluck('faculty');

        $departments = (clone $scoped)
            ->select('alumni.department')
            ->when($filters['faculty'] !== '', fn (Builder $query) => $query->where('alumni.faculty', $filters['faculty']))
            ->where('alumni.department', '!=', '')
            ->distinct()
            ->orderBy('alumni.department')
            ->pluck('department');

        $programmes = (clone $scoped)
            ->select('alumni.programme')
            ->when($filters['faculty'] !== '', fn (Builder $query) => $query->where('alumni.faculty', $filters['faculty']))
            ->when($filters['department'] !== '', fn (Builder $query) => $query->where('alumni.department', $filters['department']))
            ->where('alumni.programme', '!=', '')
            ->distinct()
            ->orderBy('alumni.programme')
            ->pluck('programme');

        $years = Alumni::query()
            ->whereNotNull('user_id')
            ->where('year_of_graduation', '>=', self::MIN_YEAR)
            ->select('year_of_graduation')
            ->distinct()
            ->orderByDesc('year_of_graduation')
            ->pluck('year_of_graduation');

        return compact('faculties', 'departments', 'programmes', 'years');
    }

    /**
     * @return array<string, string>
     */
    public function criteriaLabels(array $filters): array
    {
        return [
            'Report type' => $this->reportLabel($filters['report']),
            'Year' => $filters['year'] ? (string) $filters['year'] : '2026 onwards',
            'Faculty' => $filters['faculty'] !== '' ? $filters['faculty'] : 'All faculties',
            'Department' => $filters['department'] !== '' ? $filters['department'] : 'All departments',
            'Programme' => $filters['programme'] !== '' ? $filters['programme'] : 'All programmes',
            'Category' => match ($filters['category']) {
                'full-time' => 'Full-time',
                'part-time' => 'Part-time',
                default => 'All categories',
            },
            'Payment status' => match ($filters['payment_status']) {
                'completed' => 'Completed',
                'pending' => 'Pending',
                default => 'All',
            },
            'NYSC onboarding status' => match ($filters['nysc_status']) {
                'completed' => 'Completed',
                'pending' => 'Pending',
                default => 'All',
            },
            'Search' => $filters['search'] !== '' ? $filters['search'] : 'None',
        ];
    }

    public function reportLabel(string $report): string
    {
        return match ($report) {
            self::REPORT_COMPLETED_PAYMENTS => 'Completed Mandatory Payments',
            self::REPORT_PENDING_PAYMENTS => 'Pending Payments',
            self::REPORT_COMPLETED_NYSC => 'Completed NYSC Onboarding',
            default => 'All Eligible Alumni',
        };
    }

    public function categoryLabel(?string $slug, ?string $name): string
    {
        return match ($slug) {
            'undergraduate-full-time' => 'Full-time',
            'undergraduate-part-time' => 'Part-time',
            default => $name !== null && $name !== '' ? $name : '—',
        };
    }

    public function totalAmount(Builder $query): float
    {
        return (float) (clone $query)
            ->reorder()
            ->sum(DB::raw('COALESCE(mandatory_payments.amount_paid, 0)'));
    }

    private function enrichedQuery(): Builder
    {
        return $this->eligibleQuery()
            ->leftJoinSub($this->paymentSummary(), 'mandatory_payments', 'mandatory_payments.alumni_id', '=', 'alumni.id')
            ->leftJoinSub($this->nyscIds(), 'nysc_onboarded', 'nysc_onboarded.nysc_alumni_id', '=', 'alumni.id')
            ->select('alumni.*')
            ->addSelect([
                'users.name as report_name',
                'alumni_categories.slug as report_category_slug',
                'alumni_categories.name as report_category_name',
            ])
            ->selectRaw('COALESCE(mandatory_payments.amount_paid, 0) as amount_paid')
            ->selectRaw('CASE WHEN nysc_onboarded.nysc_alumni_id IS NULL THEN 0 ELSE 1 END as nysc_completed');
    }

    private function eligibleQuery(): Builder
    {
        return Alumni::query()
            ->leftJoin('users', 'users.id', '=', 'alumni.user_id')
            ->leftJoin('alumni_categories', 'alumni_categories.id', '=', 'alumni.category_id')
            ->whereNotNull('alumni.user_id')
            ->where('alumni.year_of_graduation', '>=', self::MIN_YEAR);
    }

    private function applyInstitutional(Builder $query, array $filters): void
    {
        $this->applyYear($query, $filters);
        $this->applyCategory($query, $filters);

        if ($filters['faculty'] !== '') {
            $query->where('alumni.faculty', $filters['faculty']);
        }

        if ($filters['department'] !== '') {
            $query->where('alumni.department', $filters['department']);
        }

        if ($filters['programme'] !== '') {
            $query->where('alumni.programme', $filters['programme']);
        }
    }

    private function applyYear(Builder $query, array $filters): void
    {
        if ($filters['year']) {
            $query->where('alumni.year_of_graduation', $filters['year']);
        }
    }

    private function applyCategory(Builder $query, array $filters): void
    {
        $slug = match ($filters['category']) {
            'full-time' => 'undergraduate-full-time',
            'part-time' => 'undergraduate-part-time',
            default => null,
        };

        if ($slug) {
            $query->where('alumni_categories.slug', $slug);
        }
    }

    private function applyReportFilters(Builder $query, array $filters): void
    {
        if ($filters['report'] === self::REPORT_COMPLETED_PAYMENTS || $filters['payment_status'] === 'completed') {
            $query->where('mandatory_payments.paid_type_count', '=', $this->requiredTypeCount());
        }

        if ($filters['report'] === self::REPORT_PENDING_PAYMENTS || $filters['payment_status'] === 'pending') {
            $query->where(function (Builder $pending) {
                $pending->whereNull('mandatory_payments.paid_type_count')
                    ->orWhere('mandatory_payments.paid_type_count', '<', $this->requiredTypeCount());
            });
        }

        if ($filters['report'] === self::REPORT_COMPLETED_NYSC || $filters['nysc_status'] === 'completed') {
            $query->whereNotNull('nysc_onboarded.nysc_alumni_id');
        }

        if ($filters['nysc_status'] === 'pending') {
            $query->whereNull('nysc_onboarded.nysc_alumni_id');
        }
    }

    private function applySearch(Builder $query, array $filters): void
    {
        $search = $filters['search'];

        if ($search === '') {
            return;
        }

        $query->where(function (Builder $inner) use ($search) {
            $inner->where('alumni.matric_number', 'like', '%'.$search.'%')
                ->orWhere('users.name', 'like', '%'.$search.'%');
        });
    }

    private function applySort(Builder $query, array $filters): void
    {
        $column = match ($filters['sort']) {
            'name' => 'users.name',
            'faculty' => 'alumni.faculty',
            'department' => 'alumni.department',
            'programme' => 'alumni.programme',
            'category' => 'alumni_categories.name',
            'amount_paid' => 'amount_paid',
            'nysc_status' => 'nysc_completed',
            default => 'alumni.matric_number',
        };

        $query->orderBy($column, $filters['direction'])->orderBy('alumni.id');
    }

    private function paymentSummary(): QueryBuilder
    {
        $codes = FeeType::ONBOARDING_FEE_CODES;

        $direct = DB::table('transactions as t')
            ->join('fee_templates as ft', 'ft.id', '=', 't.fee_template_id')
            ->join('fee_types as fty', 'fty.id', '=', 'ft.fee_type_id')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->where('t.status', 'paid')
            ->whereIn('fty.code', $codes)
            ->whereColumn('ft.category_id', 'a.category_id')
            ->whereColumn('ft.graduation_year', 'a.year_of_graduation')
            ->where('a.year_of_graduation', '>=', self::MIN_YEAR)
            ->whereNotNull('a.user_id')
            ->selectRaw('t.alumni_id as alumni_id, fty.id as fee_type_id, t.amount as amount');

        $items = DB::table('transaction_items as ti')
            ->join('transactions as t', 't.id', '=', 'ti.transaction_id')
            ->join('fee_templates as ft', 'ft.id', '=', 'ti.fee_template_id')
            ->join('fee_types as fty', 'fty.id', '=', 'ft.fee_type_id')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->where('t.status', 'paid')
            ->whereIn('fty.code', $codes)
            ->whereColumn('ft.category_id', 'a.category_id')
            ->whereColumn('ft.graduation_year', 'a.year_of_graduation')
            ->where('a.year_of_graduation', '>=', self::MIN_YEAR)
            ->whereNotNull('a.user_id')
            ->selectRaw('t.alumni_id as alumni_id, fty.id as fee_type_id, ti.amount as amount');

        $perType = DB::query()
            ->fromSub($direct->unionAll($items), 'paid_lines')
            ->groupBy('alumni_id', 'fee_type_id')
            ->selectRaw('alumni_id, fee_type_id, MIN(amount) as amount');

        return DB::query()
            ->fromSub($perType, 'per_type')
            ->groupBy('alumni_id')
            ->selectRaw('alumni_id, COUNT(*) as paid_type_count, SUM(amount) as amount_paid');
    }

    private function nyscIds(): Builder
    {
        return Alumni::query()
            ->nyscOnboarded()
            ->select('alumni.id as nysc_alumni_id');
    }

    private function requiredTypeCount(): int
    {
        return count(FeeType::ONBOARDING_FEE_CODES);
    }

    private function limitedText(mixed $value): string
    {
        return mb_substr(trim((string) $value), 0, 120);
    }
}
