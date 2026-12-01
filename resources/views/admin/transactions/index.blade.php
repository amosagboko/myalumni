<x-alumniadmin-dashboard title="Transaction Management | FuLafia Alumni">
    <x-admin.surface-styles />
    <x-admin.data-table-styles />

    <div class="main-content admin-data-table txn-page">
        <div class="middle-sidebar-bottom">
            <div class="middle-sidebar-left pe-0">
                <div class="row">
                    <div class="col-12">

                        <div class="ads-page-header">
                            <div>
                                <h1 class="ads-page-title">Transactions</h1>
                                <p class="ads-page-subtitle">Review payment activity, filter by status or fee type, and manage pending transactions.</p>
                            </div>
                            <a href="{{ route('admin.transactions.export', request()->query()) }}" class="btn btn-sm ads-btn-primary">
                                <i data-feather="download" style="width: 14px; height: 14px;"></i>
                                Export
                            </a>
                        </div>

                        <div class="ads-stats">
                            <div class="ads-stat">
                                <span class="ads-stat-label">Total</span>
                                <span class="ads-stat-value">{{ number_format($stats['total']) }}</span>
                            </div>
                            <div class="ads-stat">
                                <span class="ads-stat-label">Paid</span>
                                <span class="ads-stat-value">{{ number_format($stats['paid']) }}</span>
                            </div>
                            <div class="ads-stat">
                                <span class="ads-stat-label">Pending</span>
                                <span class="ads-stat-value">{{ number_format($stats['pending']) }}</span>
                            </div>
                            <div class="ads-stat">
                                <span class="ads-stat-label">Failed</span>
                                <span class="ads-stat-value">{{ number_format($stats['failed']) }}</span>
                            </div>
                        </div>

                        <div class="adt-panel">
                            @if (session('success'))
                                <div class="adt-alert adt-alert-success mx-3 mt-3 mb-0" role="alert">
                                    {{ session('success') }}
                                </div>
                            @endif

                            @if (session('error'))
                                <div class="adt-alert adt-alert-error mx-3 mt-3 mb-0" role="alert">
                                    {{ session('error') }}
                                </div>
                            @endif

                            <div class="adt-toolbar">
                                <form method="GET" class="adt-filters">
                                    <div class="adt-search">
                                        <i data-feather="search" class="adt-search-icon"></i>
                                        <input
                                            type="text"
                                            name="search"
                                            value="{{ request('search') }}"
                                            placeholder="Reference, name, email"
                                            class="form-control form-control-sm"
                                        >
                                    </div>
                                    <select name="status" class="form-select form-select-sm adt-select adt-select-narrow">
                                        <option value="">All statuses</option>
                                        <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                                        <option value="paid" @selected(request('status') === 'paid')>Paid</option>
                                        <option value="failed" @selected(request('status') === 'failed')>Failed</option>
                                    </select>
                                    <select name="fee_type" class="form-select form-select-sm adt-select">
                                        <option value="">All fee types</option>
                                        @foreach ($feeTypes as $feeType)
                                            <option value="{{ $feeType->id }}" @selected(request('fee_type') == $feeType->id)>{{ $feeType->name }}</option>
                                        @endforeach
                                    </select>
                                    <input
                                        type="date"
                                        name="date_from"
                                        value="{{ request('date_from') }}"
                                        class="form-control form-control-sm adt-select adt-select-narrow"
                                        aria-label="Date from"
                                    >
                                    <button type="submit" class="btn btn-sm ads-btn-primary">
                                        <i data-feather="filter" style="width: 14px; height: 14px;"></i>
                                        Filter
                                    </button>
                                    @if ($annualDueFeeTypeId)
                                        <a
                                            href="{{ route('admin.transactions.index', ['status' => 'pending', 'fee_type' => $annualDueFeeTypeId, 'graduation_year' => 2026]) }}"
                                            class="btn btn-sm txn-due-filter @if (request('status') === 'pending' && (string) request('fee_type') === (string) $annualDueFeeTypeId && (string) request('graduation_year') === '2026') is-active @endif"
                                        >Pending ₦2,000 dues</a>
                                    @endif
                                    @if (request()->hasAny(['search', 'status', 'fee_type', 'date_from', 'graduation_year']))
                                        <a href="{{ route('admin.transactions.index') }}" class="btn btn-sm btn-outline-secondary">Clear</a>
                                    @endif
                                </form>
                            </div>

                            @if ($transactions->count() > 0)
                                <div class="adt-table-wrap">
                                    <table class="adt-table txn-table">
                                        <colgroup>
                                            <col class="txn-col-ref">
                                            <col class="txn-col-alumni">
                                            <col class="txn-col-fee">
                                            <col class="txn-col-amount">
                                            <col class="txn-col-status">
                                            <col class="txn-col-date">
                                            <col class="txn-col-actions">
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                <th>Reference</th>
                                                <th>Alumni</th>
                                                <th>Fee</th>
                                                <th class="txn-num">Amount</th>
                                                <th>Status</th>
                                                <th>Date</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($transactions as $transaction)
                                                <tr>
                                                    <td class="txn-wrap">
                                                        <div class="txn-ref">{{ $transaction->payment_reference }}</div>
                                                    </td>
                                                    <td class="txn-wrap">
                                                        <div class="txn-name">{{ $transaction->alumni->user->name ?? 'N/A' }}</div>
                                                        <div class="txn-email">{{ $transaction->alumni->user->email ?? 'N/A' }}</div>
                                                    </td>
                                                    <td class="txn-wrap">
                                                        <div class="txn-fee">{{ $transaction->display_description }}</div>
                                                        <div class="txn-email">
                                                            @if ($transaction->isCombined())
                                                                {{ $transaction->items->count() }} items
                                                            @else
                                                                {{ $transaction->fee_category_label }}
                                                            @endif
                                                        </div>
                                                    </td>
                                                    <td class="txn-num">₦{{ number_format($transaction->amount, 2) }}</td>
                                                    <td class="txn-fit">
                                                        @if ($transaction->status === 'paid')
                                                            <span class="adt-status adt-status-active">
                                                                <span class="adt-status-dot"></span>
                                                                Paid
                                                            </span>
                                                        @elseif ($transaction->status === 'pending')
                                                            <span class="adt-status adt-status-pending">
                                                                <span class="adt-status-dot"></span>
                                                                Pending
                                                            </span>
                                                        @else
                                                            <span class="adt-status adt-status-inactive">
                                                                <span class="adt-status-dot"></span>
                                                                Failed
                                                            </span>
                                                        @endif
                                                    </td>
                                                    <td class="txn-fit">
                                                        <div class="txn-name">{{ $transaction->created_at->format('M j, Y') }}</div>
                                                        <div class="txn-email">{{ $transaction->created_at->format('H:i') }}</div>
                                                    </td>
                                                    <td class="txn-actions">
                                                        <div class="adt-actions">
                                                            <a
                                                                href="{{ route('admin.transactions.show', $transaction) }}"
                                                                class="adt-action-btn"
                                                                title="View details"
                                                            >
                                                                <i data-feather="eye" style="width: 14px; height: 14px;"></i>
                                                            </a>
                                                            @if ($transaction->status === 'pending')
                                                                @if ($transaction->payment_provider === 'credocentral')
                                                                    <a
                                                                        href="{{ route('admin.transactions.show', $transaction) }}#reconcile"
                                                                        class="adt-action-btn"
                                                                        title="Reconcile with Credo"
                                                                    >
                                                                        <i data-feather="refresh-cw" style="width: 14px; height: 14px;"></i>
                                                                    </a>
                                                                @endif
                                                                <form
                                                                    action="{{ route('admin.transactions.mark-paid', $transaction) }}"
                                                                    method="POST"
                                                                    class="d-inline"
                                                                    onsubmit="return confirm('Mark this transaction as paid?')"
                                                                >
                                                                    @csrf
                                                                    <button type="submit" class="adt-action-btn" title="Mark as paid">
                                                                        <i data-feather="check" style="width: 14px; height: 14px;"></i>
                                                                    </button>
                                                                </form>
                                                                <form
                                                                    action="{{ route('admin.transactions.mark-failed', $transaction) }}"
                                                                    method="POST"
                                                                    class="d-inline"
                                                                    onsubmit="return confirm('Mark this transaction as failed?')"
                                                                >
                                                                    @csrf
                                                                    <button type="submit" class="adt-action-btn adt-action-danger" title="Mark as failed">
                                                                        <i data-feather="x" style="width: 14px; height: 14px;"></i>
                                                                    </button>
                                                                </form>
                                                                @if ($transaction->isRemovableAnnualDue())
                                                                    <form
                                                                        action="{{ route('admin.transactions.waive-annual-due', $transaction) }}"
                                                                        method="POST"
                                                                        class="txn-remove-form"
                                                                        onsubmit="return confirm('Remove this ₦2,000 annual due for this alumni? It will no longer be required for clearance.')"
                                                                    >
                                                                        @csrf
                                                                        <button type="submit" class="txn-remove-btn">Remove ₦2,000</button>
                                                                    </form>
                                                                @endif
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                @if ($transactions->hasPages())
                                    <div class="adt-footer">
                                        <span class="adt-footer-count">
                                            {{ $transactions->firstItem() }}–{{ $transactions->lastItem() }} of {{ $transactions->total() }}
                                        </span>
                                        <div class="adt-pagination">
                                            {{ $transactions->links('pagination::bootstrap-5') }}
                                        </div>
                                    </div>
                                @endif
                            @else
                                <div class="adt-empty">
                                    <div class="adt-empty-icon">
                                        <i data-feather="credit-card" style="width: 28px; height: 28px;"></i>
                                    </div>
                                    <h3 class="adt-empty-title">No transactions found</h3>
                                    <p class="adt-empty-text">Try adjusting your filters or check back after payments are recorded.</p>
                                </div>
                            @endif
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Ledger table. Keep this layout; see .cursor/rules/ledger-table.mdc. --}}
    @push('styles')
    <style>
        .txn-page .middle-sidebar-left {
            max-width: none;
            width: 100%;
        }

        .txn-page .adt-table-wrap {
            overflow-x: visible;
        }

        .txn-page .txn-table {
            table-layout: fixed;
            width: 100%;
        }

        .txn-page .txn-col-ref { width: 14%; }
        .txn-page .txn-col-alumni { width: 18%; }
        .txn-page .txn-col-fee { width: 18%; }
        .txn-page .txn-col-amount { width: 12%; }
        .txn-page .txn-col-status { width: 10%; }
        .txn-page .txn-col-date { width: 10%; }
        .txn-page .txn-col-actions { width: 18%; }

        .txn-page .txn-table th,
        .txn-page .txn-table td {
            padding: 0.75rem 0.65rem;
            vertical-align: top;
        }

        .txn-page .txn-table th {
            white-space: nowrap;
        }

        .txn-page .txn-wrap {
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .txn-page .txn-ref,
        .txn-page .txn-name,
        .txn-page .txn-fee {
            font-weight: 600;
            line-height: 1.35;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .txn-page .txn-email {
            margin-top: 0.15rem;
            color: var(--adt-text-muted);
            font-size: 0.75rem;
            line-height: 1.35;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .txn-page .txn-num,
        .txn-page .txn-fit {
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
        }

        .txn-page .txn-num {
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            text-align: right;
        }

        .txn-page .txn-table th.txn-num {
            text-align: right;
        }

        .txn-page .txn-actions .adt-actions {
            justify-content: flex-start;
            align-items: center;
            width: 100%;
        }

        .txn-page .txn-due-filter {
            border: 1px solid #fecaca;
            background: #fff;
            color: #b91c1c;
            font-weight: 700;
        }

        .txn-page .txn-due-filter.is-active,
        .txn-page .txn-due-filter:hover {
            background: #fef2f2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .txn-page .txn-remove-form {
            flex: 1 0 100%;
            margin: 0;
        }

        .txn-page .txn-remove-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 32px;
            padding: 0.35rem 0.5rem;
            border: 1px solid #b91c1c;
            border-radius: 6px;
            background: #b91c1c;
            color: #fff;
            font-size: 0.75rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: normal;
            cursor: pointer;
        }

        .txn-page .txn-remove-btn:hover {
            background: #991b1b;
            color: #fff;
        }
    </style>
    @endpush

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof feather !== 'undefined') {
                feather.replace();
            }
        });
    </script>
    @endpush
</x-alumniadmin-dashboard>
