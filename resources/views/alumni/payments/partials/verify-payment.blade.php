@if(app(\App\Services\PaymentReconciliationService::class)->canAlumniVerify($transaction))
    <form
        method="POST"
        action="{{ route('alumni.payments.reconcile', $transaction) }}"
        class="d-inline"
        onsubmit="var button = this.querySelector('button'); if (button.disabled) { return false; } button.disabled = true; button.textContent = 'Verifying…';"
    >
        @csrf
        <button type="submit" class="btn btn-sm btn-outline-primary">Verify payment</button>
    </form>
@endif
