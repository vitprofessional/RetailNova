{{--
    Desktop point of sale. Two layouts on one screen, chosen per counter and remembered by the browser:
      - Scan  (super shops): barcode-first, the cart is a large table, function keys along the bottom.
      - Grid  (small shops): product cards to click, the cart beside them.
    Every field keeps the id and name the sale scripts already use, so the sale rules and the POST stay the same.
    The old search controls stay in the page, hidden: the product grid and the scan box drive them.
--}}
@php
    $paymentMethod = in_array(old('payment_method'), \App\Models\SaleProduct::PAYMENT_METHODS, true) ? old('payment_method') : 'cash';
    $printer = in_array($defaultInvoicePrinter ?? '', ['a4', 'thermal80', 'thermal58'], true) ? $defaultInvoicePrinter : 'thermal80';
    $actor = auth('admin')->user();
    $storeKey = ($actor?->id ?? 'guest').'-'.($actor?->businessId ?? 'business');
@endphp
<div class="rn-pos is-scan" data-rn-desktop-pos data-store-key="{{ $storeKey }}"
     style="--rn-pos-currency: {{ json_encode(\App\Support\Currency::symbol(), JSON_UNESCAPED_UNICODE) }}"
     data-currency="{{ \App\Support\Currency::symbol() }}" data-currency-position="{{ \App\Support\Currency::position() }}"
     data-walk-in-id="{{ $walkingCustomerId ?? '' }}"
     data-i18n-items="{{ __('sales.pos_items_count') }}" data-i18n-change="{{ __('sales.pos_change') }}" data-i18n-due="{{ __('sales.pos_due_left') }}"
     data-i18n-unavailable="{{ __('mobile.not_available') }}"
     data-i18n-clear-confirm="{{ __('sales.pos_clear_confirm') }}" data-i18n-clear="{{ __('sales.pos_clear') }}" data-i18n-cancel="{{ __('common.cancel') }}"
     data-i18n-blocked-serial="{{ __('sales.pos_blocked_serial') }}" data-i18n-blocked-stock="{{ __('sales.pos_blocked_stock') }}" data-i18n-blocked-qty="{{ __('sales.pos_blocked_qty') }}"
     data-i18n-restored="{{ __('sales.pos_restored') }}" data-i18n-restore-failed="{{ __('sales.pos_restore_failed') }}"
     data-i18n-held="{{ __('sales.pos_held') }}" data-i18n-hold-empty="{{ __('sales.pos_hold_empty') }}" data-i18n-recalled="{{ __('sales.pos_recalled') }}"
     data-i18n-no-held="{{ __('sales.pos_no_held') }}" data-i18n-held-items="{{ __('sales.pos_held_items') }}" data-i18n-delete-held="{{ __('sales.pos_delete_held') }}"
     data-i18n-stock="{{ __('sales.pos_stock_left') }}" data-i18n-warranty="{{ __('sales.pos_warranty') }}" data-i18n-walk-in="{{ __('sales.use_walk_in_customer') }}">

    @if($errors->any())
        <div class="alert alert-danger rn-pos-alert" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    {{-- Search / scan (both layouts). In Scan layout the results open as a list under the box. --}}
    <section class="rn-pos-catalog" aria-label="{{ __('sales.add_products') }}">
        <div class="rn-pos-catalog-bar">
            <div class="rn-pos-qtyx" title="{{ __('sales.pos_qty_multiplier_hint') }}">
                <label for="rnPosQtyX">{{ __('sales.pos_qty_multiplier') }}</label>
                <input id="rnPosQtyX" type="number" min="1" step="1" value="1" inputmode="numeric" data-rn-pos-qtyx>
            </div>
            <div class="rn-pos-mode" role="group" aria-label="{{ __('sales.pos_layout') }}">
                <button type="button" data-rn-pos-mode="scan" aria-pressed="true"><i class="ri-barcode-line" aria-hidden="true"></i>{{ __('sales.pos_mode_scan') }}</button>
                <button type="button" data-rn-pos-mode="grid" aria-pressed="false"><i class="ri-layout-grid-line" aria-hidden="true"></i>{{ __('sales.pos_mode_grid') }}</button>
            </div>
        </div>
        <x-m.product-picker mode="sale" id="rnPosSearch" :label="__('sales.pos_search_placeholder')" />
        <p class="rn-pos-scan-status" data-rn-pos-status role="status" aria-live="polite" hidden></p>
        {{-- Hidden: the existing search, barcode and product selector that the sale scripts listen to. --}}
        <div class="rn-pos-legacy" hidden>@include('sale.new-sale.search')</div>
    </section>

    {{-- Customer --}}
    <section class="rn-pos-customer">
        <span class="rn-pos-avatar" data-rn-pos-avatar aria-hidden="true"><i class="ri-user-line"></i></span>
        <div class="rn-pos-customer-main">
            <label for="customerName" class="sr-only">{{ __('sales.select_customer') }}</label>
            <select id="customerName" name="customerId" class="form-control" required data-onchange="actSaleProduct()" data-products-url="{{ route('ajax.customer.products.public', ['id' => '__ID__']) }}">
                <option value="">{{ __('sales.select_customer') }}</option>
                @foreach($customerList ?? [] as $customerData)
                    <option value="{{ $customerData->id }}" data-mobile="{{ $customerData->mobile }}" @selected((string) old('customerId', '') === (string) $customerData->id)>{{ $customerData->name }}</option>
                @endforeach
            </select>
            <span class="rn-pos-customer-meta"><span data-rn-pos-customer-mobile></span><span id="prevDueDisplay" class="rn-pos-prev-due" data-rn-pos-prev-due>{{ __('common.previous_due') }}: 0.00</span></span>
        </div>
        <button type="button" class="rn-pos-icon-btn" id="useWalkingCustomerBtn" title="{{ __('sales.use_walk_in_customer') }}" aria-label="{{ __('sales.use_walk_in_customer') }}"><i class="ri-walk-line" aria-hidden="true"></i></button>
        <button type="button" class="rn-pos-icon-btn" data-toggle="modal" data-target="#customerModal" title="{{ __('sales.new_customer') }}" aria-label="{{ __('sales.new_customer') }}"><i class="ri-user-add-line" aria-hidden="true"></i></button>
        @error('customerId')<span class="rn-d-field-error">{{ $message }}</span>@enderror
        <p id="saleCustomerGateMessage" class="sr-only" role="status" aria-live="polite">{{ __('sales.customer_first_instruction') }}</p>
    </section>

    {{-- Cart --}}
    <section class="rn-pos-lines rn-sale-items" aria-label="{{ __('sales.pos_cart') }}">
        <div class="rn-pos-lines-head">
            <h2>{{ __('sales.pos_cart') }} · <span data-rn-pos-count>{{ __('sales.pos_items_count', ['count' => \App\Support\LocalizedNumber::digits(0)]) }}</span></h2>
            <span id="saleItemCount" class="sr-only" aria-live="polite">{{ \App\Support\LocalizedNumber::digits(0) }}</span>
            <button type="button" class="rn-pos-clear" data-rn-pos-clear hidden><i class="ri-delete-bin-6-line" aria-hidden="true"></i>{{ __('sales.pos_clear') }}</button>
        </div>
        <div class="rn-pos-colhead" aria-hidden="true">
            <span>#</span><span>{{ __('sales.pos_col_item') }}</span><span>{{ __('sales.pos_col_qty') }}</span><span>{{ __('sales.pos_col_price') }}</span><span>{{ __('sales.pos_col_discount') }}</span><span>{{ __('sales.pos_col_amount') }}</span><span></span>
        </div>
        <div class="rn-pos-scroll" data-rn-pos-scroll>
            <div id="saleEmptyState" class="rn-pos-empty"><i class="ri-barcode-box-line" aria-hidden="true"></i><strong>{{ __('sales.pos_empty_title') }}</strong><span>{{ __('sales.pos_empty_context') }}</span></div>
            <p class="rn-sale-table-hint sr-only">{{ __('sales.table_scroll_hint') }}</p>
            <div class="rn-sale-table-wrap rn-pos-table" role="region" aria-label="{{ __('sales.selected_products') }}">
                <table class="table rn-sale-mobile-table" id="newSaleItemsTable">
                    <thead class="sr-only"><tr>@foreach(['product_name','available_stock','serials','warranty_days','qty','sale_price','line_total','remove'] as $heading)<th scope="col">{{ __('sales.'.$heading) }}</th>@endforeach</tr></thead>
                    <tbody id="productDetails"></tbody>
                    <tbody id="saleAllocationRows" hidden aria-hidden="true"></tbody>
                </table>
            </div>
            <div id="saleErrorSummary" role="alert"></div>
        </div>
        <div class="rn-pos-lines-foot">
            <span>{{ __('sales.pos_lines') }} <b data-rn-pos-lines>0</b></span>
            <span>{{ __('sales.pos_total_qty') }} <b data-rn-pos-qty>0</b></span>
            <span class="rn-pos-last">{{ __('sales.pos_last_scanned') }} <b data-rn-pos-last>—</b></span>
            <span class="rn-pos-cashier"><i class="ri-user-3-line" aria-hidden="true"></i>{{ $actor?->fullName }}</span>
        </div>
    </section>

    {{-- Function keys (Scan layout) --}}
    <nav class="rn-pos-fkeys" aria-label="{{ __('sales.pos_shortcuts') }}">
        <button type="button" data-rn-pos-key="F2"><kbd>F2</kbd>{{ __('sales.pos_key_qty') }}</button>
        <button type="button" data-rn-pos-key="F3"><kbd>F3</kbd>{{ __('sales.pos_key_customer') }}</button>
        <button type="button" data-rn-pos-key="F4"><kbd>F4</kbd>{{ __('sales.pos_key_discount') }}</button>
        <button type="button" data-rn-pos-key="F6"><kbd>F6</kbd>{{ __('sales.pos_key_hold') }}</button>
        <button type="button" data-rn-pos-key="F7"><kbd>F7</kbd>{{ __('sales.pos_key_recall') }}<span class="rn-pos-badge" data-rn-pos-held-count hidden></span></button>
        <button type="button" data-rn-pos-key="Delete"><kbd>Del</kbd>{{ __('sales.pos_key_remove') }}</button>
        <button type="button" data-rn-pos-key="F8"><kbd>F8</kbd>{{ __('sales.pos_key_clear') }}</button>
    </nav>

    {{-- Checkout --}}
    <section class="rn-pos-checkout" id="paymentDetails" aria-label="{{ __('sales.billing_summary') }}">
        <div class="rn-pos-total">
            <span class="rn-pos-total-label">{{ __('sales.pos_total_payable') }}</span>
            <strong data-rn-pos-total>0</strong>
            <span class="rn-pos-total-meta"><span>{{ __('sales.pos_items_short') }} <b data-rn-pos-total-lines>0</b></span><span>{{ __('sales.pos_qty_short') }} <b data-rn-pos-total-qty>0</b></span><span data-rn-pos-saved-wrap hidden>{{ __('sales.pos_you_saved') }} <b data-rn-pos-saved>0</b></span></span>
            <input type="number" class="sr-only" id="grandTotal" name="grandTotal" value="0" step="0.01" min="0" readonly tabindex="-1" aria-hidden="true">
        </div>

        <div class="rn-pos-checkout-body" data-rn-pos-checkout-body>
        <dl class="rn-pos-sums">
            <div data-rn-pos-item-discount-row hidden><dt>{{ __('sales.pos_item_discounts') }}</dt><dd class="rn-pos-saved" data-rn-pos-item-discounts>0</dd></div>
            <div><dt>{{ __('sales.pos_subtotal') }}</dt><dd><span data-rn-pos-subtotal>0</span><input type="number" class="sr-only" id="totalSaleAmount" name="totalSaleAmount" value="0" step="0.01" min="0" readonly tabindex="-1" aria-hidden="true"></dd></div>
            <div><dt><label for="discountAmount">{{ __('sales.pos_bill_discount') }}</label></dt><dd><input type="number" class="form-control rn-pos-sum-input" id="discountAmount" name="discountAmount" value="0" step="0.01" min="0" inputmode="decimal"></dd></div>
            <div><dt><label for="additionalChargeAmount">{{ __('sales.pos_extra_charge_short') }}</label></dt><dd><input type="number" class="form-control rn-pos-sum-input" id="additionalChargeAmount" name="additionalChargeAmount" value="0" step="0.01" min="0" inputmode="decimal"></dd></div>
        </dl>
        @foreach(['totalSaleAmount', 'discountAmount', 'grandTotal', 'paidAmount', 'payment_method'] as $field)
            @error($field)<span class="rn-d-field-error">{{ $message }}</span>@enderror
        @endforeach

        <div class="rn-pos-payment">
            <fieldset class="rn-pos-methods">
                <legend class="sr-only">{{ __('sales.payment_method') }}</legend>
                @foreach(\App\Models\SaleProduct::PAYMENT_METHODS as $method)
                    <label><input type="radio" name="rnPosMethod" value="{{ $method }}" @checked($method === $paymentMethod) data-rn-pos-method><span>{{ __('sales.pos_method_'.$method) }}</span></label>
                @endforeach
            </fieldset>
            <select id="paymentMethodSelect" class="sr-only" tabindex="-1" aria-hidden="true">@foreach(\App\Models\SaleProduct::PAYMENT_METHODS as $method)<option value="{{ $method }}" @selected($method === $paymentMethod)>{{ $method }}</option>@endforeach</select>
            <input type="hidden" id="paymentMethod" name="payment_method" value="{{ $paymentMethod }}">

            <div class="rn-pos-money">
                <div>
                    <label for="rnPosReceived">{{ __('sales.pos_received') }}</label>
                    <input type="number" id="rnPosReceived" class="form-control rn-pos-received" min="0" step="0.01" inputmode="decimal" data-rn-pos-received>
                    <input type="hidden" id="paidAmount" name="paidAmount" value="{{ old('paidAmount', 0) }}">
                </div>
                <div>
                    <span class="rn-pos-money-label" data-rn-pos-result-label>{{ __('sales.pos_change') }}</span>
                    <output class="rn-pos-result" data-rn-pos-result for="rnPosReceived">0</output>
                    <input type="hidden" id="dueAmount" name="dueAmount" value="0">
                </div>
            </div>
            <div class="rn-pos-quick" role="group" aria-label="{{ __('sales.pos_quick_cash') }}" data-rn-pos-quick>
                <button type="button" id="rnReceiveAmountBtn" class="is-full">{{ __('sales.pos_full_payment') }}</button>
            </div>
        </div>
        <input type="hidden" id="prevDue" name="prevDue" value="0"><input type="hidden" id="curDue" name="curDue" value="0">

        <details class="rn-pos-more">
            <summary><i class="ri-file-list-3-line" aria-hidden="true"></i>{{ __('sales.pos_invoice_details') }}<span id="totalOutstandingDisplay" aria-live="polite">{{ __('common.total_outstanding_0_00') }}</span></summary>
            <div class="rn-pos-more-grid">
                <div><label for="invoice">{{ __('common.invoice') }}</label><input type="text" class="form-control" id="invoice" name="invoice" value="{{ $randomInvoiceNumber }}" readonly></div>
                <div><label for="saleDate">{{ __('sales.date') }}</label><input type="date" class="form-control" id="saleDate" name="date" value="{{ old('date', date('Y-m-d')) }}" required></div>
                <div><label for="printerProfile">{{ __('sales.pos_printer') }}</label>
                    <select class="form-control" id="printerProfile" name="printerProfile">
                        <option value="a4" @selected($printer === 'a4')>{{ __('sales.a4_invoice') }}</option>
                        <option value="thermal80" @selected($printer === 'thermal80')>{{ __('sales.pos_thermal_80mm') }}</option>
                        <option value="thermal58" @selected($printer === 'thermal58')>{{ __('sales.pos_thermal_58mm') }}</option>
                    </select>
                </div>
                <div><label for="additionalChargeName">{{ __('sales.charge_name') }}</label><input type="text" class="form-control" id="additionalChargeName" name="additionalChargeName" maxlength="190" placeholder="{{ __('sales.pos_extra_charge') }}"></div>
                <div class="rn-pos-business">@include('partials.business_selector', ['businessSelectionAllowed' => app(\App\Services\PurchaseWorkflow::class)->platform(), 'businesses' => $businesses ?? [], 'selectedBusinessId' => null, 'businessSelectorClass' => ''])</div>
                <div class="is-wide"><label for="note">{{ __('sales.pos_note') }}</label><textarea class="form-control" id="note" name="note" maxlength="1000" rows="2" placeholder="{{ __('common.enter_some_notes_if_you_have') }}">{{ old('note') }}</textarea></div>
            </div>
        </details>

        <p class="rn-pos-blocked" data-rn-pos-blocked role="status" aria-live="polite" hidden></p>
        </div>
        <div class="rn-pos-actions">
            <button type="button" class="btn btn-secondary rn-pos-hold" data-rn-pos-key="F6" title="F6"><i class="ri-pause-circle-line" aria-hidden="true"></i>{{ __('sales.pos_key_hold') }}</button>
            <button type="submit" id="saleSaveButton" data-sale-action="save" class="btn btn-secondary save-btn" disabled title="{{ __('sales.pos_save_hint') }}"><i class="ri-save-3-line" aria-hidden="true"></i>{{ __('sales.pos_save') }}</button>
            <button type="submit" id="saleSavePrintButton" data-sale-action="save_print" class="btn btn-warning save-btn rn-pos-pay-btn" disabled>{{ __('sales.pos_pay_print') }} <span data-rn-pos-pay-amount></span><kbd>F9</kbd></button>
        </div>
        <div id="saleSubmitStatus" class="rn-pos-submit-status" role="status" aria-live="polite"></div>
    </section>

    {{-- Held bills --}}
    <dialog class="rn-d-dialog rn-pos-held" data-rn-pos-held aria-labelledby="rnPosHeldTitle">
        <header class="rn-d-dialog-head">
            <div><h2 id="rnPosHeldTitle">{{ __('sales.pos_held_title') }}</h2><p>{{ __('sales.pos_held_help') }}</p></div>
            <button type="button" class="rn-d-panel-close" data-rn-dialog-close aria-label="{{ __('common.close') }}"><i class="ri-close-line" aria-hidden="true"></i></button>
        </header>
        <ul class="rn-pos-held-list" data-rn-pos-held-list></ul>
    </dialog>
</div>
