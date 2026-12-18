{{-- Payment dialog. "Receive payment" from a customer, or "Pay supplier" when $mode is 'supplier'.
     Opened by any [data-rn-receive-payment] button, which carries the name, due and form URL. --}}
@php
    $mode = ($mode ?? 'customer') === 'supplier' ? 'supplier' : 'customer';
    $words = $mode === 'supplier'
        ? ['title' => __('suppliers.pay_supplier'), 'amount' => __('suppliers.amount_paid'), 'help' => __('suppliers.payment_allocation_help'), 'save' => __('suppliers.save_payment'), 'due' => __('suppliers.you_owe')]
        : ['title' => __('customers.receive_payment'), 'amount' => __('customers.amount_received'), 'help' => __('customers.payment_allocation_help'), 'save' => __('customers.save_payment'), 'due' => __('customers.due_now')];
@endphp
<dialog class="rn-d-dialog" id="rn-receive-payment" aria-labelledby="rn-receive-payment-title">
    <form method="POST" action="" data-rn-receive-payment-form>
        @csrf
        <input type="hidden" name="return_to" value="{{ url()->full() }}">
        <header class="rn-d-dialog-head">
            <div>
                <h2 id="rn-receive-payment-title">{{ $words['title'] }}</h2>
                <p><strong data-rn-payment-name></strong> · {{ $words['due'] }} <strong class="rn-d-amount is-negative" data-rn-payment-due></strong></p>
            </div>
            <button type="button" class="rn-d-panel-close" data-rn-dialog-close aria-label="{{ __('customers.close') }}"><i class="ri-close-line" aria-hidden="true"></i></button>
        </header>
        <div class="rn-d-dialog-body">
            <label for="rn-payment-amount">{{ $words['amount'] }} *</label>
            <div class="rn-d-amount-field">
                <span aria-hidden="true">{{ \App\Support\Currency::symbol() }}</span>
                <input class="form-control" id="rn-payment-amount" type="number" name="amount" min="0.01" step="0.01" inputmode="decimal" required>
                <button type="button" class="btn btn-secondary btn-sm" data-rn-payment-full>{{ __('customers.full_due') }}</button>
            </div>
            @error('amount')<span class="rn-d-field-error">{{ $message }}</span>@enderror
            <fieldset class="rn-d-method">
                <legend>{{ __('customers.payment_method') }}</legend>
                @foreach(($mode === 'supplier' ? \App\Models\SupplierPayment::METHODS : \App\Models\CustomerPayment::METHODS) as $method)
                    <label><input type="radio" name="payment_method" value="{{ $method }}" @checked($loop->first)><span>{{ __('customers.method_'.$method) }}</span></label>
                @endforeach
            </fieldset>
            <div class="rn-d-dialog-grid">
                <div><label for="rn-payment-date">{{ __('common.date') }}</label><input class="form-control" id="rn-payment-date" type="date" name="paid_at" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div><label for="rn-payment-note">{{ __('customers.payment_note') }}</label><input class="form-control" id="rn-payment-note" type="text" name="note" maxlength="500" placeholder="{{ __('customers.payment_note_placeholder') }}"></div>
            </div>
            <p class="rn-d-dialog-help">{{ $words['help'] }}</p>
        </div>
        <footer class="rn-d-dialog-foot">
            <button type="button" class="btn btn-secondary" data-rn-dialog-close>{{ __('customers.cancel') }}</button>
            <button type="submit" class="btn btn-warning"><i class="ri-hand-coin-line" aria-hidden="true"></i>{{ $words['save'] }}</button>
        </footer>
    </form>
</dialog>
