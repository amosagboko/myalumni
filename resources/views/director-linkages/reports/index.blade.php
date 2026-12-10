<x-layouts.director-linkages title="Dashboard | Director Linkages">
    <x-admin.surface-styles />
    <x-admin.data-table-styles />

    @php
        $kept = request()->except('page');
        $sortLink = function (string $column) use ($filters, $kept) {
            $direction = ($filters['sort'] === $column && $filters['direction'] === 'asc') ? 'desc' : 'asc';

            return route('director-linkages.reports', array_merge($kept, [
                'sort' => $column,
                'direction' => $direction,
            ]));
        };
        $cardLink = function (string $report) use ($kept) {
            return route('director-linkages.reports', array_merge($kept, [
                'report' => $report,
                'payment_status' => '',
                'nysc_status' => '',
            ]));
        };
    @endphp

    <div class="main-content admin-surface admin-data-table txn-page">
        <div class="middle-sidebar-bottom">
            <div class="middle-sidebar-left pe-0">
                <div class="row">
                    <div class="col-12">
                        <div class="ads-page-header d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div>
                                <h1 class="ads-page-title">Dashboard</h1>
                                <p class="ads-page-subtitle mb-0">Graduation years from 2026. {{ $reportLabel }}.</p>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="{{ route('director-linkages.reports.export.pdf', request()->except('page')) }}" class="btn btn-sm btn-outline-secondary">Export to PDF</a>
                                <a href="{{ route('director-linkages.reports.export.excel', request()->except('page')) }}" class="btn btn-sm ads-btn-primary">Export to Excel</a>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <a href="{{ $cardLink('completed_payments') }}" class="text-decoration-none">
                                    <div class="border rounded p-3 h-100 {{ $filters['report'] === 'completed_payments' ? 'border-primary' : '' }}">
                                        <div class="text-muted small">Completed Mandatory Payments</div>
                                        <div class="fs-4 fw-semibold text-dark">{{ number_format($cards['completed_payments']) }}</div>
                                    </div>
                                </a>
                            </div>
                            <div class="col-md-4">
                                <a href="{{ $cardLink('pending_payments') }}" class="text-decoration-none">
                                    <div class="border rounded p-3 h-100 {{ $filters['report'] === 'pending_payments' ? 'border-primary' : '' }}">
                                        <div class="text-muted small">Pending Payments</div>
                                        <div class="fs-4 fw-semibold text-dark">{{ number_format($cards['pending_payments']) }}</div>
                                    </div>
                                </a>
                            </div>
                            <div class="col-md-4">
                                <a href="{{ $cardLink('completed_nysc') }}" class="text-decoration-none">
                                    <div class="border rounded p-3 h-100 {{ $filters['report'] === 'completed_nysc' ? 'border-primary' : '' }}">
                                        <div class="text-muted small">Completed NYSC Onboarding</div>
                                        <div class="fs-4 fw-semibold text-dark">{{ number_format($cards['completed_nysc']) }}</div>
                                    </div>
                                </a>
                            </div>
                        </div>

                        <div class="adt-panel">
                            <div class="adt-toolbar">
                                <form method="GET" action="{{ route('director-linkages.reports') }}" class="adt-filters flex-wrap">
                                    <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                                    <input type="hidden" name="direction" value="{{ $filters['direction'] }}">
                                    <div class="adt-search">
                                        <i data-feather="search" class="adt-search-icon"></i>
                                        <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Matric number or full name" class="form-control form-control-sm">
                                    </div>
                                    <select name="report" class="form-select form-select-sm adt-select" aria-label="Report type" onchange="this.form.submit()">
                                        <option value="all" @selected($filters['report'] === 'all')>All Eligible Alumni</option>
                                        <option value="completed_payments" @selected($filters['report'] === 'completed_payments')>Completed Mandatory Payments</option>
                                        <option value="pending_payments" @selected($filters['report'] === 'pending_payments')>Pending Payments</option>
                                        <option value="completed_nysc" @selected($filters['report'] === 'completed_nysc')>Completed NYSC Onboarding</option>
                                    </select>
                                    <select name="year" class="form-select form-select-sm adt-select adt-select-narrow" aria-label="Year" onchange="this.form.submit()">
                                        <option value="">2026 onwards</option>
                                        @foreach ($options['years'] as $year)
                                            <option value="{{ $year }}" @selected((string) $filters['year'] === (string) $year)>{{ $year }}</option>
                                        @endforeach
                                    </select>
                                    <select name="faculty" class="form-select form-select-sm adt-select" aria-label="Faculty" onchange="this.form.department.value=''; this.form.programme.value=''; this.form.submit();">
                                        <option value="">All Faculties</option>
                                        @foreach ($options['faculties'] as $faculty)
                                            <option value="{{ $faculty }}" @selected($filters['faculty'] === $faculty)>{{ $faculty }}</option>
                                        @endforeach
                                    </select>
                                    <select name="department" class="form-select form-select-sm adt-select" aria-label="Department" onchange="this.form.programme.value=''; this.form.submit();">
                                        <option value="">All Departments</option>
                                        @foreach ($options['departments'] as $department)
                                            <option value="{{ $department }}" @selected($filters['department'] === $department)>{{ $department }}</option>
                                        @endforeach
                                    </select>
                                    <select name="programme" class="form-select form-select-sm adt-select" aria-label="Programme" onchange="this.form.submit()">
                                        <option value="">All Programmes</option>
                                        @foreach ($options['programmes'] as $programme)
                                            <option value="{{ $programme }}" @selected($filters['programme'] === $programme)>{{ $programme }}</option>
                                        @endforeach
                                    </select>
                                    <select name="category" class="form-select form-select-sm adt-select adt-select-narrow" aria-label="Category" onchange="this.form.submit()">
                                        <option value="" @selected($filters['category'] === '')>All Categories</option>
                                        <option value="full-time" @selected($filters['category'] === 'full-time')>Full-time</option>
                                        <option value="part-time" @selected($filters['category'] === 'part-time')>Part-time</option>
                                    </select>
                                    <select name="payment_status" class="form-select form-select-sm adt-select adt-select-narrow" aria-label="Payment status" onchange="this.form.submit()">
                                        <option value="" @selected($filters['payment_status'] === '')>All payments</option>
                                        <option value="completed" @selected($filters['payment_status'] === 'completed')>Completed</option>
                                        <option value="pending" @selected($filters['payment_status'] === 'pending')>Pending</option>
                                    </select>
                                    <select name="nysc_status" class="form-select form-select-sm adt-select adt-select-narrow" aria-label="NYSC onboarding status" onchange="this.form.submit()">
                                        <option value="" @selected($filters['nysc_status'] === '')>All NYSC</option>
                                        <option value="completed" @selected($filters['nysc_status'] === 'completed')>Completed</option>
                                        <option value="pending" @selected($filters['nysc_status'] === 'pending')>Pending</option>
                                    </select>
                                    <a href="{{ route('director-linkages.reports') }}" class="btn btn-sm btn-outline-secondary">Reset Filters</a>
                                </form>
                            </div>

                            <div class="adt-table-wrap">
                                <table class="adt-table txn-table">
                                    <colgroup>
                                        <col class="txn-col-sno">
                                        <col class="txn-col-matric">
                                        <col class="txn-col-name">
                                        <col class="txn-col-email">
                                        <col class="txn-col-phone">
                                        <col class="txn-col-programme">
                                        <col class="txn-col-category">
                                        <col class="txn-col-amount">
                                        <col class="txn-col-nysc">
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th class="txn-fit">S/No.</th>
                                            <th><a href="{{ $sortLink('matric_number') }}">Matriculation Number</a></th>
                                            <th><a href="{{ $sortLink('name') }}">Full Name</a></th>
                                            <th><a href="{{ $sortLink('email') }}">Email</a></th>
                                            <th><a href="{{ $sortLink('phone') }}">Phone Number</a></th>
                                            <th><a href="{{ $sortLink('programme') }}">Programme</a></th>
                                            <th class="txn-fit"><a href="{{ $sortLink('category') }}">Category</a></th>
                                            <th class="txn-num"><a href="{{ $sortLink('amount_paid') }}">Amount Paid (₦)</a></th>
                                            <th><a href="{{ $sortLink('nysc_status') }}">NYSC Onboarding Status</a></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($alumni as $row)
                                            <tr>
                                                <td class="txn-fit">{{ $alumni->firstItem() + $loop->index }}</td>
                                                <td class="txn-wrap"><div class="txn-ref">{{ $row->matric_number }}</div></td>
                                                <td class="txn-wrap"><div class="txn-name">{{ $row->report_name ?: '—' }}</div></td>
                                                <td class="txn-wrap"><div class="txn-ref">{{ $row->report_email ?: '—' }}</div></td>
                                                <td class="txn-fit">{{ $row->phone_number ?: '—' }}</td>
                                                <td class="txn-wrap"><div class="txn-fee">{{ $row->programme ?: '—' }}</div></td>
                                                <td class="txn-fit">{{ app(\App\Services\Alumni\DirectorLinkagesReportService::class)->categoryLabel($row->report_category_slug, $row->report_category_name) }}</td>
                                                <td class="txn-num">{{ number_format((float) $row->amount_paid, 2) }}</td>
                                                <td class="txn-fit">{{ (int) $row->nysc_completed === 1 ? 'Completed' : 'Pending' }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="9" class="text-center text-muted py-4">No alumni match this report.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            @if ($alumni->hasPages())
                                <div class="p-3">{{ $alumni->links() }}</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Ledger table. Same fixed layout and wrapping as the admin transactions list. --}}
    <style>
        .admin-data-table.txn-page .middle-sidebar-left {
            max-width: none;
            width: 100%;
        }

        .admin-data-table.txn-page .adt-table-wrap {
            overflow-x: visible;
        }

        .admin-data-table.txn-page .txn-table {
            table-layout: fixed;
            width: 100%;
        }

        .admin-data-table.txn-page .txn-col-sno { width: 6%; }
        .admin-data-table.txn-page .txn-col-matric { width: 13%; }
        .admin-data-table.txn-page .txn-col-name { width: 13%; }
        .admin-data-table.txn-page .txn-col-email { width: 16%; }
        .admin-data-table.txn-page .txn-col-phone { width: 11%; }
        .admin-data-table.txn-page .txn-col-programme { width: 14%; }
        .admin-data-table.txn-page .txn-col-category { width: 9%; }
        .admin-data-table.txn-page .txn-col-amount { width: 10%; }
        .admin-data-table.txn-page .txn-col-nysc { width: 8%; }

        .admin-data-table.txn-page .txn-table th,
        .admin-data-table.txn-page .txn-table td {
            padding: 0.75rem 0.65rem;
            vertical-align: top;
        }

        .admin-data-table.txn-page .txn-table th {
            white-space: normal;
        }

        .admin-data-table.txn-page .txn-wrap {
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .admin-data-table.txn-page .txn-ref,
        .admin-data-table.txn-page .txn-name,
        .admin-data-table.txn-page .txn-fee {
            font-weight: 600;
            line-height: 1.35;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .admin-data-table.txn-page .txn-num,
        .admin-data-table.txn-page .txn-fit {
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }

        .admin-data-table.txn-page .txn-num {
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            text-align: right;
        }

        .admin-data-table.txn-page .txn-table th.txn-num {
            text-align: right;
        }
    </style>
</x-layouts.director-linkages>
