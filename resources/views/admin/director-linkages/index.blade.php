<x-alumniadmin-dashboard title="Director Linkages | FuLafia Alumni">
    <x-admin.surface-styles />
    <x-admin.data-table-styles />

    <div class="main-content admin-surface admin-data-table">
        <div class="middle-sidebar-bottom">
            <div class="middle-sidebar-left pe-0">
                <div class="row">
                    <div class="col-12">
                        <div class="ads-page-header d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div>
                                <h1 class="ads-page-title">Director Linkages</h1>
                                <p class="ads-page-subtitle mb-0">Graduation years from 2026. Status is Completed when Student Affairs has recorded full NYSC onboarding.</p>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="{{ route('admin.director-linkages.export.pdf', request()->except('page')) }}" class="btn btn-sm btn-outline-secondary">Export to PDF</a>
                                <a href="{{ route('admin.director-linkages.export.excel', request()->except('page')) }}" class="btn btn-sm ads-btn-primary">Export to Excel</a>
                            </div>
                        </div>

                        <div class="adt-panel">
                            <div class="adt-toolbar">
                                <form method="GET" action="{{ route('admin.director-linkages.index') }}" class="adt-filters flex-wrap">
                                    <div class="adt-search">
                                        <i data-feather="search" class="adt-search-icon"></i>
                                        <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Matric, name, or email" class="form-control form-control-sm">
                                    </div>
                                    <select name="status" class="form-select form-select-sm adt-select adt-select-narrow" aria-label="NYSC status" onchange="this.form.submit()">
                                        <option value="" @selected($filters['status'] === '')>All statuses</option>
                                        <option value="completed" @selected($filters['status'] === 'completed')>Completed</option>
                                        <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Search</button>
                                    <a href="{{ route('admin.director-linkages.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                                </form>
                            </div>

                            <div class="adt-table-wrap">
                                <table class="adt-table">
                                    <thead>
                                        <tr>
                                            <th>Matric</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>GSM</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($alumni as $row)
                                            <tr>
                                                <td>{{ $row->matric_number }}</td>
                                                <td>{{ $row->report_name ?: '—' }}</td>
                                                <td>{{ $row->report_email ?: '—' }}</td>
                                                <td>{{ $row->phone_number ?: '—' }}</td>
                                                <td>{{ (int) $row->nysc_completed === 1 ? 'Completed' : 'Pending' }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center text-muted py-4">No alumni match this list.</td>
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
</x-alumniadmin-dashboard>
