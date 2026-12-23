<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AlumniAssociationRegistrationExport;
use App\Exports\TechnologyImplementationFeeExport;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\FeeType;
use App\Services\Alumni\AlumniAssociationRegistrationReport;
use App\Services\Alumni\TechnologyImplementationFeeReport;
use App\Services\AlumniDuesService;
use App\Services\PaymentReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class TransactionController extends Controller
{
    public function __construct(
        protected AlumniDuesService $dues,
        protected PaymentReconciliationService $reconciliation,
        protected AlumniAssociationRegistrationReport $associationReport,
        protected TechnologyImplementationFeeReport $technologyReport,
    ) {
    }
    public function index(Request $request)
    {
        $technologyFilter = $this->technologyReport->selected($request);
        if ($technologyFilter !== null) {
            return $this->technologyIndex($request, $technologyFilter);
        }

        $associationFilter = $this->associationReport->selected($request);
        if ($associationFilter !== null) {
            return $this->associationIndex($request, $associationFilter);
        }

        $query = Transaction::with(['alumni.user', 'feeTemplate.feeType', 'feeTemplate.category', 'items.feeType', 'paymentStructure']);

        // Apply search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('alumni.user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                             ->orWhere('email', 'like', "%{$search}%");
                })
                ->orWhereHas('alumni', function ($alumniQuery) use ($search) {
                    $alumniQuery->where('matric_number', 'like', "%{$search}%");
                })
                ->orWhere('payment_reference', 'like', "%{$search}%");
            });
        }

        // Apply status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Apply fee type filter
        if ($request->filled('fee_type')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('feeTemplate', function ($feeQuery) use ($request) {
                    $feeQuery->where('fee_type_id', $request->fee_type);
                })->orWhereHas('items', function ($itemQuery) use ($request) {
                    $itemQuery->where('fee_type_id', $request->fee_type);
                });
            });
        }

        // Apply date range filter
        if ($request->filled('date_range')) {
            $dateRange = $request->date_range;
            switch ($dateRange) {
                case 'today':
                    $query->whereDate('created_at', today());
                    break;
                case 'week':
                    $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                    break;
                case 'month':
                    $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
                    break;
                case 'year':
                    $query->whereYear('created_at', now()->year);
                    break;
            }
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('graduation_year')) {
            $graduationYear = (int) $request->graduation_year;
            $query->whereHas('alumni', function ($alumniQuery) use ($graduationYear) {
                $alumniQuery->where('year_of_graduation', $graduationYear);
            });
        }

        $transactions = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        // Get statistics
        $stats = [
            'total' => Transaction::count(),
            'paid' => Transaction::where('status', 'paid')->count(),
            'pending' => Transaction::where('status', 'pending')->count(),
            'failed' => Transaction::where('status', 'failed')->count(),
        ];

        // Get filter options
        $feeTypes = FeeType::where('is_active', true)->get();
        $annualDueFeeTypeId = FeeType::query()->where('code', FeeType::ANNUAL_DUE_CODE)->value('id');

        return view('admin.transactions.index', compact('transactions', 'stats', 'feeTypes', 'annualDueFeeTypeId'));
    }

    public function exportAssociation(Request $request)
    {
        $technologyFilter = $this->technologyReport->selected($request);
        if ($technologyFilter !== null) {
            return $this->exportTechnology($request, $technologyFilter);
        }

        $associationFilter = $this->associationReport->selected($request);
        if ($associationFilter === null) {
            return redirect()->route('admin.transactions.index');
        }

        $query = $this->associationReport->query($request);
        $summary = $this->associationReport->summary($query);
        $generatedAt = now();

        return Excel::download(
            new AlumniAssociationRegistrationExport(
                $query->get(),
                $this->associationReport->label($associationFilter),
                $summary,
                $generatedAt,
            ),
            $this->associationReport->filename($associationFilter),
        );
    }

    private function exportTechnology(Request $request, string $technologyFilter)
    {
        $query = $this->technologyReport->query($request);
        $summary = $this->technologyReport->summary($query);
        $generatedAt = now();

        return Excel::download(
            new TechnologyImplementationFeeExport(
                $query->get(),
                $this->technologyReport->label($technologyFilter),
                $summary,
                $generatedAt,
                $this->technologyReport->exceptions($request),
                $this->technologyReport,
            ),
            $this->technologyReport->filename($technologyFilter),
        );
    }

    private function technologyIndex(Request $request, string $technologyFilter)
    {
        $query = $this->technologyReport->query($request);
        $technologySummary = $this->technologyReport->summary($query);
        $technologyRows = $query->paginate(20)->withQueryString();
        $feeTypes = FeeType::where('is_active', true)->get();
        $annualDueFeeTypeId = FeeType::query()->where('code', FeeType::ANNUAL_DUE_CODE)->value('id');

        return view('admin.transactions.index', [
            'transactions' => $technologyRows,
            'stats' => [
                'total' => 0,
                'paid' => 0,
                'pending' => 0,
                'failed' => 0,
            ],
            'feeTypes' => $feeTypes,
            'annualDueFeeTypeId' => $annualDueFeeTypeId,
            'technologyFilter' => $technologyFilter,
            'technologySummary' => $technologySummary,
            'technologyExceptions' => $this->technologyReport->exceptions($request),
        ]);
    }

    private function associationIndex(Request $request, string $associationFilter)
    {
        $query = $this->associationReport->query($request);
        $associationSummary = $this->associationReport->summary($query);
        $associationRows = $query->paginate(20)->withQueryString();
        $feeTypes = FeeType::where('is_active', true)->get();
        $annualDueFeeTypeId = FeeType::query()->where('code', FeeType::ANNUAL_DUE_CODE)->value('id');

        return view('admin.transactions.index', [
            'transactions' => $associationRows,
            'stats' => [
                'total' => 0,
                'paid' => 0,
                'pending' => 0,
                'failed' => 0,
            ],
            'feeTypes' => $feeTypes,
            'annualDueFeeTypeId' => $annualDueFeeTypeId,
            'associationFilter' => $associationFilter,
            'associationSummary' => $associationSummary,
        ]);
    }

    public function show(Transaction $transaction)
    {
        $transaction->load(['alumni.user', 'feeTemplate.feeType', 'feeTemplate.category', 'items.feeType', 'paymentStructure']);
        
        return view('admin.transactions.show', compact('transaction'));
    }

    public function markPaid(Transaction $transaction)
    {
        try {
            DB::beginTransaction();

            if ($transaction->status !== 'pending') {
                return back()->with('error', 'Only pending transactions can be marked as paid.');
            }

            $transaction->update([
                'status' => 'paid',
                'paid_at' => now()
            ]);

            DB::commit();

            return back()->with('success', 'Transaction marked as paid successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Transaction mark as paid failed', [
                'error' => $e->getMessage(),
                'transaction_id' => $transaction->id
            ]);

            return back()->with('error', 'Failed to mark transaction as paid. Please try again.');
        }
    }

    public function waiveAnnualDue(Transaction $transaction)
    {
        $transaction->loadMissing(['feeTemplate.feeType', 'alumni']);

        if (! $transaction->alumni || ! $transaction->feeTemplate) {
            return back()->with('error', 'This annual due could not be matched to an alumni.');
        }

        if ($transaction->status === 'pending'
            && $transaction->feeTemplate?->feeType?->code === FeeType::ANNUAL_DUE_CODE
            && (int) $transaction->alumni->year_of_graduation !== 2026) {
            return back()->with('error', 'The ₦2,000 due can be removed only for the 2026 graduating class.');
        }

        if (! $transaction->isRemovableAnnualDue()) {
            return back()->with('error', 'Only a pending annual alumni due can be removed.');
        }

        try {
            $this->dues->waiveAnnualDue($transaction->alumni, $transaction->feeTemplate, request()->user());
        } catch (\Throwable $e) {
            Log::error('Annual due waiver failed', [
                'error' => $e->getMessage(),
                'transaction_id' => $transaction->id,
            ]);

            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Annual alumni due removed. It will no longer block clearance for this alumni.');
    }

    public function markFailed(Transaction $transaction)
    {
        try {
            DB::beginTransaction();

            if ($transaction->status !== 'pending') {
                return back()->with('error', 'Only pending transactions can be marked as failed.');
            }

            $transaction->update([
                'status' => 'failed',
                'failed_at' => now()
            ]);

            DB::commit();

            return back()->with('success', 'Transaction marked as failed successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Transaction mark as failed failed', [
                'error' => $e->getMessage(),
                'transaction_id' => $transaction->id
            ]);

            return back()->with('error', 'Failed to mark transaction as failed. Please try again.');
        }
    }

    /**
     * Verify a stuck payment with Credo Central and complete it when paid.
     */
    public function reconcile(Request $request, Transaction $transaction)
    {
        $this->authorize('verify', $transaction);

        $validated = $request->validate([
            'credo_reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $result = $this->reconciliation->reconcileAdmin(
                $transaction,
                $request->user(),
                $validated['credo_reference'] ?? null
            );
        } catch (\Exception $e) {
            Log::error('Admin payment reconciliation failed', [
                'transaction_id' => $transaction->id,
                'credo_reference' => $validated['credo_reference'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Reconciliation failed: '.$e->getMessage());
        }

        return back()->with($result['flash'], $result['message']);
    }

    public function export(Request $request)
    {
        $query = Transaction::with(['alumni.user', 'feeTemplate.feeType', 'feeTemplate.category', 'items.feeType', 'paymentStructure']);

        // Apply the same filters as index
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('alumni.user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                             ->orWhere('email', 'like', "%{$search}%");
                })
                ->orWhereHas('alumni', function ($alumniQuery) use ($search) {
                    $alumniQuery->where('matric_number', 'like', "%{$search}%");
                })
                ->orWhere('payment_reference', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('fee_type')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('feeTemplate', function ($feeQuery) use ($request) {
                    $feeQuery->where('fee_type_id', $request->fee_type);
                })->orWhereHas('items', function ($itemQuery) use ($request) {
                    $itemQuery->where('fee_type_id', $request->fee_type);
                });
            });
        }

        if ($request->filled('date_range')) {
            $dateRange = $request->date_range;
            switch ($dateRange) {
                case 'today':
                    $query->whereDate('created_at', today());
                    break;
                case 'week':
                    $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                    break;
                case 'month':
                    $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
                    break;
                case 'year':
                    $query->whereYear('created_at', now()->year);
                    break;
            }
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        $transactions = $query->get();

        $filename = 'transactions_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ];

        $callback = function() use ($transactions) {
            $file = fopen('php://output', 'w');
            
            // Add headers
            fputcsv($file, [
                'Reference',
                'Alumni Name',
                'Email',
                'Matric Number',
                'Combined',
                'Fee Type',
                'Line Items',
                'Category',
                'Amount',
                'Status',
                'Created Date',
                'Paid Date',
                'Failed Date'
            ]);

            // Add data
            foreach ($transactions as $transaction) {
                $lineItems = $transaction->isCombined()
                    ? $transaction->items->map(fn ($item) => ($item->description ?: $item->feeType?->name).' ('.$item->amount.')')->implode('; ')
                    : '';

                fputcsv($file, [
                    $transaction->payment_reference,
                    $transaction->alumni->user->name,
                    $transaction->alumni->user->email,
                    $transaction->alumni->matric_number,
                    $transaction->isCombined() ? 'Yes' : 'No',
                    $transaction->display_description,
                    $lineItems,
                    $transaction->feeTemplate?->category?->name
                        ?? $transaction->alumni?->category?->name
                        ?? 'N/A',
                    $transaction->amount,
                    $transaction->status,
                    $transaction->created_at->format('Y-m-d H:i:s'),
                    $transaction->paid_at ? $transaction->paid_at->format('Y-m-d H:i:s') : '',
                    $transaction->failed_at ? $transaction->failed_at->format('Y-m-d H:i:s') : ''
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
} 