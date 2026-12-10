<?php

namespace App\Services\Alumni;

use App\Models\Alumni;
use App\Models\FeeType;
use App\Models\PaymentStructure;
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
                'email',
                'phone',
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

        $completed = clone $query;
        $pending = clone $query;
        $nysc = clone $query;
        $this->wherePaymentsComplete($completed);
        $this->wherePaymentsPending($pending);

        return [
            'completed_payments' => $completed->count(),
            'pending_payments' => $pending->count(),
            'completed_nysc' => $nysc->whereNotNull('nysc_onboarded.nysc_alumni_id')->count(),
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

    /**
     * Admin roster of 2026 portal alumni and whether NYSC onboarding is complete.
     *
     * @return array{search: string, status: string}
     */
    public function nyscRosterFilters(Request $request): array
    {
        $status = (string) $request->input('status', '');

        return [
            'search' => $this->limitedText($request->input('search')),
            'status' => in_array($status, ['completed', 'pending'], true) ? $status : '',
        ];
    }

    public function nyscRosterQuery(array $filters): Builder
    {
        $completedIds = Alumni::query()->nyscOnboarded()->select('alumni.id');

        $query = $this->eligibleQuery()
            ->select([
                'alumni.id',
                'alumni.matric_number',
                'alumni.phone_number',
                'users.name as report_name',
                'users.email as report_email',
            ])
            ->selectRaw(
                'exists (select 1 from ('.$completedIds->toSql().') as nysc_ids where nysc_ids.id = alumni.id) as nysc_completed',
                $completedIds->getBindings()
            );

        if ($filters['status'] === 'completed') {
            $query->whereIn('alumni.id', Alumni::query()->nyscOnboarded()->select('alumni.id'));
        }

        if ($filters['status'] === 'pending') {
            $query->whereNotIn('alumni.id', Alumni::query()->nyscOnboarded()->select('alumni.id'));
        }

        $search = $filters['search'];
        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search) {
                $inner->where('alumni.matric_number', 'like', '%'.$search.'%')
                    ->orWhere('users.name', 'like', '%'.$search.'%')
                    ->orWhere('users.email', 'like', '%'.$search.'%');
            });
        }

        return $query->orderBy('alumni.matric_number')->orderBy('alumni.id');
    }

    /**
     * @param  array{search: string, status: string}  $filters
     * @return array<string, string>
     */
    public function nyscRosterCriteria(array $filters): array
    {
        return [
            'Graduation years' => '2026 onwards',
            'NYSC status' => match ($filters['status']) {
                'completed' => 'Completed',
                'pending' => 'Pending',
                default => 'All',
            },
            'Search' => $filters['search'] !== '' ? $filters['search'] : 'None',
        ];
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
                'users.email as report_email',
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
            $this->wherePaymentsComplete($query);
        }

        if ($filters['report'] === self::REPORT_PENDING_PAYMENTS || $filters['payment_status'] === 'pending') {
            $this->wherePaymentsPending($query);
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
            'email' => 'users.email',
            'phone' => 'alumni.phone_number',
            'programme' => 'alumni.programme',
            'category' => 'alumni_categories.name',
            'amount_paid' => 'amount_paid',
            'nysc_status' => 'nysc_completed',
            default => 'alumni.matric_number',
        };

        $query->orderBy($column, $filters['direction'])->orderBy('alumni.id');
    }

    private function wherePaymentsComplete(Builder $query): void
    {
        $query->whereColumn('mandatory_payments.paid_type_count', 'mandatory_payments.required_count')
            ->where('mandatory_payments.required_count', '>', 0);
    }

    private function wherePaymentsPending(Builder $query): void
    {
        $query->where(function (Builder $pending) {
            $pending->whereNull('mandatory_payments.paid_type_count')
                ->orWhereColumn('mandatory_payments.paid_type_count', '<', 'mandatory_payments.required_count');
        });
    }

    /**
     * Paid mandatory fees, one row per alumnus.
     *
     * A category that has an active combined payment structure is complete when
     * every active fee on that structure is paid. Alumni Association Registration
     * is that registration fee for the 2026 full-time and part-time structures.
     * Categories without a structure still need all four onboarding fee codes,
     * and a missing template cannot be counted as paid.
     */
    private function paymentSummary(): QueryBuilder
    {
        $direct = $this->paidMandatoryLines(amountColumn: 't.amount');
        $items = $this->paidMandatoryLines(amountColumn: 'ti.amount', items: true);

        $perType = DB::query()
            ->fromSub($direct->unionAll($items), 'paid_lines')
            ->groupBy('alumni_id', 'fee_type_id', 'category_id', 'graduation_year')
            ->selectRaw('alumni_id, fee_type_id, category_id, graduation_year, MIN(amount) as amount');

        $requirementCounts = DB::query()
            ->fromSub($this->structureFeeTypes(), 'required_fees')
            ->groupBy('category_id', 'graduation_year')
            ->selectRaw('category_id, graduation_year, COUNT(DISTINCT fee_type_id) as required_count');

        $totals = DB::query()
            ->fromSub($perType, 'per_type')
            ->leftJoinSub($requirementCounts, 'required', function ($join) {
                $join->on('required.category_id', '=', 'per_type.category_id')
                    ->on('required.graduation_year', '=', 'per_type.graduation_year');
            })
            ->groupBy('per_type.alumni_id')
            ->selectRaw('per_type.alumni_id as alumni_id, COUNT(*) as paid_type_count, SUM(per_type.amount) as amount_paid, MAX(required.required_count) as structure_required_count');

        return DB::query()
            ->fromSub($totals, 'totals')
            ->selectRaw(
                'alumni_id, paid_type_count, amount_paid, COALESCE(structure_required_count, ?) as required_count',
                [$this->fallbackRequiredCount()]
            );
    }

    private function paidMandatoryLines(string $amountColumn, bool $items = false): QueryBuilder
    {
        $query = DB::table('transactions as t')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')
            ->where('t.status', 'paid')
            ->where('a.year_of_graduation', '>=', self::MIN_YEAR)
            ->whereNotNull('a.user_id');

        if ($items) {
            $query->join('transaction_items as ti', 'ti.transaction_id', '=', 't.id')
                ->join('fee_templates as ft', 'ft.id', '=', 'ti.fee_template_id');
        } else {
            $query->join('fee_templates as ft', 'ft.id', '=', 't.fee_template_id');
        }

        $query->join('fee_types as fty', 'fty.id', '=', 'ft.fee_type_id')
            ->whereColumn('ft.category_id', 'a.category_id')
            ->whereColumn('ft.graduation_year', 'a.year_of_graduation');

        $this->whereFeeIsMandatory($query);

        return $query->selectRaw("t.alumni_id as alumni_id, fty.id as fee_type_id, a.category_id as category_id, a.year_of_graduation as graduation_year, {$amountColumn} as amount");
    }

    private function whereFeeIsMandatory(QueryBuilder $query): void
    {
        $codes = FeeType::ONBOARDING_FEE_CODES;

        $query->where(function (QueryBuilder $match) use ($codes) {
            $match->whereExists(function (QueryBuilder $exists) {
                $exists->selectRaw('1')
                    ->fromSub($this->structureFeeTypes(), 'required_fees')
                    ->whereColumn('required_fees.category_id', 'a.category_id')
                    ->whereColumn('required_fees.graduation_year', 'a.year_of_graduation')
                    ->whereColumn('required_fees.fee_type_id', 'fty.id');
            })->orWhere(function (QueryBuilder $fallback) use ($codes) {
                $fallback->whereIn('fty.code', $codes)
                    ->whereNotExists(function (QueryBuilder $exists) {
                        $exists->selectRaw('1')
                            ->fromSub($this->structureFeeTypes(), 'covered_categories')
                            ->whereColumn('covered_categories.category_id', 'a.category_id')
                            ->whereColumn('covered_categories.graduation_year', 'a.year_of_graduation');
                    });
            });
        });
    }

    /**
     * Active fees on the combined structure for a category and graduation year.
     * Annual dues are not part of mandatory onboarding.
     */
    private function structureFeeTypes(): QueryBuilder
    {
        return DB::table('payment_structures as ps')
            ->join('payment_structure_items as psi', 'psi.payment_structure_id', '=', 'ps.id')
            ->join('fee_templates as sft', 'sft.id', '=', 'psi.fee_template_id')
            ->join('fee_types as sfty', 'sfty.id', '=', 'sft.fee_type_id')
            ->where('ps.is_active', true)
            ->where('ps.payment_mode', PaymentStructure::MODE_COMBINED)
            ->whereNotNull('ps.category_id')
            ->where('ps.graduation_year', '>=', self::MIN_YEAR)
            ->where('sft.is_active', true)
            ->where(function (QueryBuilder $valid) {
                $valid->whereNull('sft.valid_from')->orWhere('sft.valid_from', '<=', now());
            })
            ->where(function (QueryBuilder $valid) {
                $valid->whereNull('sft.valid_until')->orWhere('sft.valid_until', '>=', now());
            })
            ->where('sfty.code', '!=', FeeType::ANNUAL_DUE_CODE)
            ->whereColumn('sft.graduation_year', 'ps.graduation_year')
            ->where(function (QueryBuilder $category) {
                $category->whereColumn('sft.category_id', 'ps.category_id')
                    ->orWhereNull('sft.category_id');
            })
            ->select([
                'ps.category_id as category_id',
                'ps.graduation_year as graduation_year',
                'sft.fee_type_id as fee_type_id',
            ])
            ->distinct();
    }

    private function nyscIds(): Builder
    {
        return Alumni::query()
            ->nyscOnboarded()
            ->select('alumni.id as nysc_alumni_id');
    }

    private function fallbackRequiredCount(): int
    {
        return count(FeeType::ONBOARDING_FEE_CODES);
    }

    private function limitedText(mixed $value): string
    {
        return mb_substr(trim((string) $value), 0, 120);
    }
}
