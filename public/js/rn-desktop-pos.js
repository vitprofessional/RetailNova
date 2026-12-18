// Desktop point of sale. Two layouts (Scan for super shops, Grid for small shops) on the existing sale form:
// products are chosen through the hidden product selector, the cart is the existing sale rows, and payment
// writes the existing payment fields. No sale rule lives here.
(function () {
  'use strict';
  var pos = document.querySelector('[data-rn-desktop-pos]');
  var form = document.getElementById('saveSaleForm');
  if (!pos || !form) return;

  var el = function (id) { return document.getElementById(id); };
  var rows = el('productDetails');
  var customer = el('customerName');
  var product = el('productName');
  var grand = el('grandTotal');
  var paid = el('paidAmount');
  var received = pos.querySelector('[data-rn-pos-received]');
  var methodSelect = el('paymentMethodSelect');
  var status = pos.querySelector('[data-rn-pos-status]');
  var scroller = pos.querySelector('[data-rn-pos-scroll]');
  var catalog = pos.querySelector('.rn-pos-catalog');
  var picker = pos.querySelector('[data-rn-product-picker]');
  var search = pos.querySelector('[data-picker-search]');
  var results = pos.querySelector('[data-picker-results]');
  var qtyX = pos.querySelector('[data-rn-pos-qtyx]');
  var cartKey = picker && picker.dataset.cartKey ? picker.dataset.cartKey : '';
  var storeKey = pos.dataset.storeKey || 'pos';
  var currency = pos.dataset.currency || '';
  var currencyRight = pos.dataset.currencyPosition === 'right';
  var bn = (document.documentElement.lang || '').toLowerCase().indexOf('bn') === 0;
  var t = function (key) { return pos.dataset['i18n' + key] || ''; };

  function number(value) { var n = parseFloat(value); return isFinite(n) ? n : 0; }
  function digits(text) { return bn ? String(text).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : String(text); }
  function money(amount, keepCents) {
    var n = Math.round(number(amount) * 100) / 100;
    var text = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: keepCents ? 2 : 0, maximumFractionDigits: 2 });
    text = currencyRight ? text + currency : currency + text;
    return digits(n < 0 ? '-' + text : text);
  }
  function fire(input, type) { input.dispatchEvent(new Event(type || 'input', { bubbles: true })); }
  function toast(kind, message) { if (message && window.RNToast && window.RNToast[kind]) window.RNToast[kind](message); }
  function saleRows() { return Array.prototype.slice.call(rows.querySelectorAll('tr[data-product-summary]')); }
  function rowFor(id) { return rows.querySelector('tr[data-product-group="' + id + '"][data-product-summary]'); }
  function rowName(row) { var n = row.querySelector('.rn-sale-product-name'); return n ? n.textContent.trim() : ''; }
  function rowQty(row) { return number((row.querySelector('.qty') || {}).value); }
  function typing(target) { return target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable); }
  function say(message, isError) {
    if (!status) return;
    status.textContent = message;
    status.classList.toggle('is-error', !!isError);
    status.hidden = !message;
    clearTimeout(say.timer);
    say.timer = setTimeout(function () { status.hidden = true; }, 3500);
  }
  function waitFor(check, timeout) {
    return new Promise(function (resolve, reject) {
      var started = Date.now();
      (function poll() {
        var found = check();
        if (found) { resolve(found); return; }
        if (Date.now() - started > (timeout || 6000)) { reject(); return; }
        setTimeout(poll, 100);
      })();
    });
  }
  function store(key, value) { try { if (value === null) localStorage.removeItem(key); else localStorage.setItem(key, JSON.stringify(value)); } catch (_) {} }
  function load(key, fallback) { try { var v = JSON.parse(localStorage.getItem(key) || 'null'); return v === null ? fallback : v; } catch (_) { return fallback; } }

  // ---- Layout: Scan or Grid, remembered per counter (browser) ----
  var modeKey = 'rn-pos-mode-' + storeKey;
  function setMode(mode) {
    mode = mode === 'grid' ? 'grid' : 'scan';
    pos.classList.toggle('is-scan', mode === 'scan');
    pos.classList.toggle('is-grid', mode === 'grid');
    pos.querySelectorAll('[data-rn-pos-mode]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.rnPosMode === mode)); });
    store(modeKey, mode);
    openResults(false);
  }
  pos.querySelectorAll('[data-rn-pos-mode]').forEach(function (b) { b.addEventListener('click', function () { setMode(b.dataset.rnPosMode); if (search) search.focus(); }); });
  setMode(load(modeKey, 'scan'));
  function isScan() { return pos.classList.contains('is-scan'); }

  // ---- Customer ----
  function customerReady() { return customer && customer.value && customer.dataset.customerReady === '1'; }
  function selectCustomer(id) {
    if (!customer || !id || customer.value === String(id)) return;
    customer.value = String(id);
    fire(customer, 'change');
  }
  function ensureCustomer() {
    if (customer && !customer.value) selectCustomer(pos.dataset.walkInId);
    if (!customer || !customer.value) return Promise.reject();
    return waitFor(customerReady, 8000);
  }
  var avatar = pos.querySelector('[data-rn-pos-avatar]');
  var mobileOut = pos.querySelector('[data-rn-pos-customer-mobile]');
  function showCustomer() {
    var option = customer && customer.selectedOptions[0];
    var name = option && customer.value ? option.textContent.trim() : '';
    if (avatar) {
      var initial = name && window.RNAvatar ? window.RNAvatar.initial(name) : (name ? name.charAt(0).toUpperCase() : '');
      if (initial) avatar.textContent = initial; else avatar.innerHTML = '<i class="ri-user-line"></i>';
    }
    if (mobileOut) mobileOut.textContent = option && option.dataset.mobile ? option.dataset.mobile : '';
    var prev = pos.querySelector('[data-rn-pos-prev-due]');
    if (prev) prev.classList.toggle('has-due', number(el('prevDue') && el('prevDue').value) > 0);
  }
  if (customer) customer.addEventListener('change', function () { setTimeout(showCustomer, 0); setTimeout(saveCart, 0); });

  // ---- Cart lines ----
  var productInfo = load('rn-pos-info-' + storeKey, {});
  var currentId = null;
  function markCurrent(row) {
    saleRows().forEach(function (r) { r.classList.toggle('is-current', r === row); });
    if (!row) return;
    currentId = row.dataset.productGroup;
    row.classList.remove('is-flash'); void row.offsetWidth; row.classList.add('is-flash');
    if (scroller) {
      var top = row.offsetTop;
      if (top < scroller.scrollTop || top + row.offsetHeight > scroller.scrollTop + scroller.clientHeight) scroller.scrollTop = Math.max(0, top - 40);
    }
    var last = pos.querySelector('[data-rn-pos-last]');
    if (last) last.textContent = rowName(row) || '—';
  }
  function decorate(row) {
    var info = productInfo[row.dataset.productGroup] || {};
    var cell = row.querySelector('td');
    if (!cell) return;
    var meta = cell.querySelector('.rn-pos-line-meta');
    if (!meta) { meta = document.createElement('small'); meta.className = 'rn-pos-line-meta'; cell.appendChild(meta); }
    if (!cell.querySelector('.rn-pos-add-warranty') && row.querySelector('.warrantyDays')) {
      var add = document.createElement('button');
      add.type = 'button'; add.className = 'rn-pos-add-warranty'; add.textContent = '+ ' + t('Warranty');
      add.addEventListener('click', function () { row.classList.add('show-warranty'); var w = row.querySelector('.warrantyDays'); if (w) { w.focus(); } });
      cell.appendChild(add);
    }
    var w = row.querySelector('.warrantyDays');
    row.classList.toggle('has-warranty', !!(w && w.value));
    var stock = (row.querySelector('.rn-product-stock') || {}).textContent;
    var text = [info.brand, info.unit, stock && stock.trim() !== '' ? t('Stock').replace(':count', stock.trim()) : ''].filter(Boolean).join(' · ');
    // Only write when it changes: the cart observer would otherwise see every write as a new change.
    if (meta.textContent !== text) meta.textContent = text;
  }
  function multiplier() { return Math.max(1, Math.floor(number(qtyX && qtyX.value) || 1)); }
  function resetMultiplier() { if (qtyX) { qtyX.value = '1'; qtyX.parentElement.classList.remove('is-set'); } }
  if (qtyX) qtyX.addEventListener('input', function () { qtyX.parentElement.classList.toggle('is-set', multiplier() > 1); });
  if (qtyX) qtyX.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (search) search.focus(); } });
  function applyMultiplier(row, before) {
    var want = multiplier();
    resetMultiplier();
    if (!row || want <= 1) return;
    var qty = row.querySelector('.qty');
    qty.value = String(before + want);
    fire(qty);
  }
  // Choosing a product that is already in the cart adds one more (existing sale rule).
  function addProduct(id) {
    var before = rowFor(id) ? rowQty(rowFor(id)) : 0;
    return ensureCustomer()
      .then(function () { return waitFor(function () { return product && !product.disabled && product.querySelector('option[value="' + id + '"]'); }, 8000); })
      .then(function () {
        product.value = id;
        fire(product, 'change');
        return waitFor(function () { var row = rowFor(id); return row && rowQty(row) > before ? row : null; }, 8000);
      })
      .then(function (row) { decorate(row); applyMultiplier(row, before); markCurrent(row); return row; });
  }
  pos.addEventListener('rn:product-picker:selected', function (event) {
    var item = event.detail;
    if (!item || !item.product_id) return;
    productInfo[item.product_id] = { brand: item.brand || '', unit: item.unit || '' };
    store('rn-pos-info-' + storeKey, productInfo);
    if (isScan()) { search.value = ''; fire(search); openResults(false); search.focus(); }
    addProduct(String(item.product_id)).catch(function () {
      if (!document.querySelector('.rn-d-toast.is-error, .rn-d-toast.is-warning')) toast('error', item.name + ': ' + t('Unavailable'));
      saveCart();
    });
  });

  // ---- Scan box: barcode on Enter, name search opens a list (Scan layout) ----
  var legacyMessage = el('barcodeSearchMessage');
  var scanning = null;
  function looksLikeBarcode(text) { return /^[0-9A-Za-z\-]{4,}$/.test(text) && /\d{3,}/.test(text); }
  function openResults(open) { if (catalog) catalog.classList.toggle('is-searching', !!open && isScan()); pointed = -1; paintPointer(); }
  var pointed = -1;
  function cards() { return results ? Array.prototype.slice.call(results.querySelectorAll('.rn-m-picker-card')) : []; }
  function paintPointer() { cards().forEach(function (c, i) { c.classList.toggle('is-pointed', i === pointed); }); if (pointed >= 0 && cards()[pointed]) cards()[pointed].scrollIntoView({ block: 'nearest' }); }
  function scanBarcode(code) {
    var snapshot = {};
    saleRows().forEach(function (r) { snapshot[r.dataset.productGroup] = rowQty(r); });
    scanning = snapshot;
    return ensureCustomer()
      .then(function () { return waitFor(function () { var b = el('searchBarcodeBtn'); return b && !b.disabled && b; }); })
      .then(function (button) {
        var target = el('barcodeInput');
        target.value = code;
        fire(target);
        button.click();
      })
      .catch(function () { scanning = null; toast('error', t('Unavailable')); });
  }
  if (legacyMessage) new MutationObserver(function () {
    var text = legacyMessage.textContent.trim();
    if (!text || !scanning) return;
    var before = scanning;
    scanning = null;
    var found = el('barcodeInput') && el('barcodeInput').value === '';
    if (!found) { toast('warning', text); resetMultiplier(); return; }
    waitFor(function () {
      return saleRows().filter(function (r) { return rowQty(r) > (before[r.dataset.productGroup] || 0); })[0];
    }, 6000).then(function (row) {
      decorate(row); applyMultiplier(row, before[row.dataset.productGroup] || 0); markCurrent(row);
    }).catch(function () {});
    say(text, false);
  }).observe(legacyMessage, { childList: true, characterData: true, subtree: true });

  if (search) {
    search.addEventListener('input', function () { openResults(search.value.trim() !== ''); });
    search.addEventListener('focus', function () { if (search.value.trim()) openResults(true); });
    search.addEventListener('blur', function () { setTimeout(function () { if (document.activeElement !== search) openResults(false); }, 180); });
    search.addEventListener('keydown', function (event) {
      var list = cards();
      if (event.key === 'ArrowDown' && isScan()) { event.preventDefault(); openResults(true); pointed = Math.min(list.length - 1, pointed + 1); paintPointer(); return; }
      if (event.key === 'ArrowUp' && isScan()) { event.preventDefault(); pointed = Math.max(0, pointed - 1); paintPointer(); return; }
      if (event.key === 'Escape') { search.value = ''; fire(search); openResults(false); return; }
      if (event.key !== 'Enter') return;
      event.preventDefault();
      var code = search.value.trim();
      if (!code) return;
      if (pointed >= 0 && list[pointed]) { list[pointed].click(); return; }
      if (looksLikeBarcode(code)) { search.value = ''; fire(search); openResults(false); scanBarcode(code); return; }
      var first = list.filter(function (c) { return !c.classList.contains('is-unavailable'); })[0];
      if (first) first.click();
    });
  }

  // ---- Payment ----
  function method() { var checked = pos.querySelector('[data-rn-pos-method]:checked'); return checked ? checked.value : 'cash'; }
  var resultLabel = pos.querySelector('[data-rn-pos-result-label]');
  var result = pos.querySelector('[data-rn-pos-result]');
  var fullButton = el('rnReceiveAmountBtn');
  var quick = pos.querySelector('[data-rn-pos-quick]');
  var receivedTouched = false;
  function syncPayment() {
    var total = number(grand.value);
    var isDue = method() === 'due';
    received.disabled = isDue;
    if (isDue) { received.value = ''; receivedTouched = false; }
    received.placeholder = isDue ? digits('0') : String(total);
    // Untouched means "paid in full"; the stored payment never exceeds the bill.
    var given = isDue ? 0 : (receivedTouched && received.value !== '' ? number(received.value) : total);
    var nextPaid = Math.min(Math.max(given, 0), total);
    if (Math.abs(number(paid.value) - nextPaid) > 0.004) { paid.value = String(Math.round(nextPaid * 100) / 100); fire(paid); }
    var change = given - total;
    var showChange = change >= 0;
    result.textContent = money(Math.abs(showChange ? change : total - given));
    result.classList.toggle('is-due', !showChange);
    resultLabel.textContent = showChange ? t('Change') : t('Due');
    if (quick) quick.querySelectorAll('button').forEach(function (b) {
      b.disabled = isDue || total <= 0;
      b.classList.toggle('is-on', !!b.dataset.amount && receivedTouched && number(received.value) === number(b.dataset.amount));
    });
  }
  // Notes a customer is likely to hand over for this bill.
  var lastQuickFor = null;
  function quickNotes() {
    var total = number(grand.value);
    if (!quick || total === lastQuickFor) return;
    lastQuickFor = total;
    quick.querySelectorAll('[data-amount]').forEach(function (b) { b.remove(); });
    if (total <= 0) return;
    var picks = [];
    [100, 500, 1000, 5000].forEach(function (step) {
      var v = Math.ceil(total / step) * step;
      if (v <= total) v += step;
      if (picks.indexOf(v) === -1) picks.push(v);
    });
    picks.sort(function (a, b) { return a - b; }).slice(0, 3).forEach(function (v) {
      var b = document.createElement('button');
      b.type = 'button'; b.dataset.amount = String(v); b.textContent = money(v);
      quick.appendChild(b);
    });
  }
  if (quick) quick.addEventListener('click', function (event) {
    var b = event.target.closest('button[data-amount]');
    if (!b) return;
    receivedTouched = true; received.value = b.dataset.amount; syncPayment();
  });
  pos.querySelectorAll('[data-rn-pos-method]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      methodSelect.value = method();
      fire(methodSelect, 'change');
      el('paymentMethod').value = method();
      syncPayment();
    });
  });
  received.addEventListener('input', function () { receivedTouched = received.value !== ''; syncPayment(); });
  // "Full payment": the whole bill is received now.
  fullButton.addEventListener('click', function () {
    receivedTouched = true;
    received.value = String(number(grand.value));
    setTimeout(syncPayment, 0);
  });

  // ---- Clear, remove ----
  function withoutConfirm(fn) {
    var confirmRemoval = window.RNConfirmItemRemoval;
    window.RNConfirmItemRemoval = function (row, remove) { if (row && row.isConnected) remove(); };
    try { fn(); } finally { window.RNConfirmItemRemoval = confirmRemoval; }
  }
  function removeAll() {
    withoutConfirm(function () { saleRows().forEach(function (row) { var b = row.querySelector('.remove-product-row'); if (b) b.click(); }); });
    ['discountAmount', 'additionalChargeAmount'].forEach(function (id) { el(id).value = '0'; fire(el(id)); });
    receivedTouched = false; received.value = '';
    currentId = null;
    var last = pos.querySelector('[data-rn-pos-last]'); if (last) last.textContent = '—';
    saveCart();
  }
  function ask(text, confirmLabel) {
    if (window.Swal && window.Swal.fire) {
      return window.Swal.fire({ text: text, icon: 'warning', showCancelButton: true, confirmButtonText: confirmLabel, cancelButtonText: t('Cancel') })
        .then(function (answer) { return !!(answer && answer.isConfirmed); });
    }
    return Promise.resolve(window.confirm(text));
  }
  function clearCart() {
    if (!saleRows().length) return;
    ask(t('ClearConfirm'), t('Clear')).then(function (ok) { if (ok) removeAll(); });
  }
  var clearButton = pos.querySelector('[data-rn-pos-clear]');
  if (clearButton) clearButton.addEventListener('click', clearCart);
  rows.addEventListener('click', function (event) { var row = event.target.closest('tr[data-product-summary]'); if (row && !event.target.closest('.remove-product-row')) markCurrentQuiet(row); });
  rows.addEventListener('focusin', function (event) { var row = event.target.closest('tr[data-product-summary]'); if (row) markCurrentQuiet(row); });
  function markCurrentQuiet(row) { currentId = row.dataset.productGroup; saleRows().forEach(function (r) { r.classList.toggle('is-current', r === row); }); }
  function currentRow() { return (currentId && rowFor(currentId)) || saleRows()[saleRows().length - 1] || null; }

  // ---- Why "Pay" is not available ----
  var blocked = pos.querySelector('[data-rn-pos-blocked]');
  function explainBlocked() {
    if (!blocked) return;
    var groups = { Serial: [], Stock: [], Qty: [] };
    saleRows().forEach(function (row) {
      if (row.classList.contains('serial-mismatch')) groups.Serial.push(rowName(row));
      else if (row.classList.contains('stock-exceeded')) groups.Stock.push(rowName(row));
      else if (row.classList.contains('quantity-invalid')) groups.Qty.push(rowName(row));
    });
    var lines = Object.keys(groups).filter(function (k) { return groups[k].length; })
      .map(function (k) { return t('Blocked' + k).replace(':items', groups[k].join(', ')); });
    blocked.textContent = lines.join(' · ');
    blocked.hidden = lines.length === 0;
  }

  // ---- Remember the unfinished sale; hold and recall bills ----
  var busy = Boolean(cartKey);
  function snapshot() {
    var lines = saleRows().map(function (row) {
      return {
        product_id: row.dataset.productGroup,
        name: rowName(row),
        quantity: rowQty(row) || 1,
        sale_price: (row.querySelector('.salePrice') || {}).value || '',
        discount: (row.querySelector('.itemDiscount') || {}).value || '',
        warranty: (row.querySelector('.warrantyDays') || {}).value || ''
      };
    });
    var option = customer && customer.selectedOptions[0];
    return {
      customer_id: customer ? customer.value : '',
      customer_name: option && customer.value ? option.textContent.trim() : '',
      lines: lines,
      discount: el('discountAmount').value || '0',
      charge: el('additionalChargeAmount').value || '0',
      total: number(grand.value)
    };
  }
  function saveCart() {
    if (!cartKey || busy) return;
    var saved = snapshot();
    var counts = {};
    saved.lines.forEach(function (line) { counts[line.product_id] = Number(line.quantity) || 1; });
    saved.counts = counts;
    store(cartKey, saved.lines.length ? saved : null);
    // Grid badges always show what is really in the cart.
    if (picker) {
      picker.dispatchEvent(new CustomEvent('rn:product-picker:sync', { detail: { counts: counts } }));
      picker.querySelectorAll('[data-picker-count]').forEach(function (badge) {
        var count = Number(counts[badge.dataset.pickerCount] || 0);
        badge.textContent = count ? digits(count) : '';
        badge.hidden = !count;
      });
    }
  }
  function loadCart(saved) {
    var lines = Array.isArray(saved && saved.lines) ? saved.lines.filter(function (line) { return line && line.product_id; }) : [];
    busy = true;
    if (saved && saved.customer_id && customer && customer.querySelector('option[value="' + saved.customer_id + '"]')) selectCustomer(saved.customer_id);
    else if (customer && !customer.value) selectCustomer(pos.dataset.walkInId);
    var failed = 0;
    var chain = ensureCustomer();
    lines.forEach(function (line) {
      chain = chain.then(function () {
        var row = rowFor(line.product_id);
        var start = row ? Promise.resolve(row) : addProduct(String(line.product_id));
        return start.then(function (row) {
          var qty = row.querySelector('.qty');
          var wanted = Math.max(1, Number(line.quantity) || 1);
          if (qty && rowQty(row) !== wanted) { qty.value = String(wanted); fire(qty); }
          var price = row.querySelector('.salePrice');
          if (price && line.sale_price !== '' && line.sale_price !== undefined && price.value !== line.sale_price) { price.value = line.sale_price; fire(price); }
          var warranty = row.querySelector('.warrantyDays');
          if (warranty && line.warranty) { warranty.value = line.warranty; fire(warranty); }
          var lineDiscount = row.querySelector('.itemDiscount');
          if (lineDiscount && number(line.discount) > 0) { lineDiscount.value = line.discount; fire(lineDiscount); }
        }).catch(function () { failed++; });
      });
    });
    return chain.catch(function () { failed = lines.length; }).then(function () {
      if (saved && number(saved.discount) > 0) { el('discountAmount').value = saved.discount; fire(el('discountAmount')); }
      if (saved && number(saved.charge) > 0) { el('additionalChargeAmount').value = saved.charge; fire(el('additionalChargeAmount')); }
      busy = false;
      saveCart();
      refresh(true);
      if (scroller) scroller.scrollTop = 0;
      return { count: saleRows().length, failed: failed };
    });
  }
  function restoreCart() {
    var saved = load(cartKey, null);
    if (!saved || !Array.isArray(saved.lines) || !saved.lines.length) {
      busy = false;
      if (customer && !customer.value) selectCustomer(pos.dataset.walkInId);
      saveCart();
      return;
    }
    loadCart(saved).then(function (r) {
      if (r.count) toast('info', t('Restored').replace(':count', digits(r.count)));
      if (r.failed) toast('warning', t('RestoreFailed'));
    });
  }

  var heldKey = 'rn-pos-held-' + storeKey;
  var heldBadge = pos.querySelector('[data-rn-pos-held-count]');
  function heldBills() { var list = load(heldKey, []); return Array.isArray(list) ? list : []; }
  function showHeldCount() { var n = heldBills().length; if (heldBadge) { heldBadge.textContent = digits(n); heldBadge.hidden = n === 0; } }
  function holdBill(silent) {
    if (!saleRows().length) { if (!silent) toast('info', t('HoldEmpty')); return false; }
    var bill = snapshot();
    bill.id = String(Date.now());
    bill.at = new Date().toISOString();
    var list = heldBills(); list.push(bill); store(heldKey, list);
    removeAll();
    selectCustomer(pos.dataset.walkInId);
    showHeldCount();
    toast('success', t('Held'));
    if (search) search.focus();
    return true;
  }
  var heldDialog = pos.querySelector('[data-rn-pos-held]');
  var heldList = pos.querySelector('[data-rn-pos-held-list]');
  function renderHeld() {
    heldList.innerHTML = '';
    var list = heldBills().slice().reverse();
    if (!list.length) { var li = document.createElement('li'); li.className = 'is-empty'; li.textContent = t('NoHeld'); heldList.appendChild(li); return; }
    list.forEach(function (bill) {
      var li = document.createElement('li');
      var main = document.createElement('button'); main.type = 'button'; main.className = 'rn-pos-held-main'; main.dataset.id = bill.id;
      var when = new Date(bill.at);
      var strong = document.createElement('strong'); strong.textContent = (bill.customer_name || t('WalkIn'));
      var small = document.createElement('small');
      small.textContent = digits(when.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })) + ' · ' + t('HeldItems').replace(':count', digits(bill.lines.length)) + ' · ' + bill.lines.slice(0, 3).map(function (l) { return l.name; }).join(', ');
      main.appendChild(strong); main.appendChild(small);
      var total = document.createElement('span'); total.className = 'rn-pos-held-total'; total.textContent = money(bill.total);
      var del = document.createElement('button'); del.type = 'button'; del.className = 'rn-pos-held-delete'; del.dataset.delete = bill.id; del.textContent = t('DeleteHeld');
      li.appendChild(main); li.appendChild(total); li.appendChild(del);
      heldList.appendChild(li);
    });
  }
  function openRecall() { renderHeld(); if (heldDialog && heldDialog.showModal) heldDialog.showModal(); }
  if (heldDialog) heldDialog.addEventListener('click', function (event) {
    if (event.target === heldDialog || event.target.closest('[data-rn-dialog-close]')) { heldDialog.close(); return; }
    var del = event.target.closest('[data-delete]');
    if (del) { store(heldKey, heldBills().filter(function (b) { return b.id !== del.dataset.delete; })); renderHeld(); showHeldCount(); return; }
    var pick = event.target.closest('.rn-pos-held-main');
    if (!pick) return;
    var bill = heldBills().filter(function (b) { return b.id === pick.dataset.id; })[0];
    if (!bill) return;
    heldDialog.close();
    store(heldKey, heldBills().filter(function (b) { return b.id !== bill.id; }));
    if (saleRows().length) holdBill(true);
    selectCustomer(bill.customer_id || pos.dataset.walkInId);
    loadCart(bill).then(function (r) {
      showHeldCount();
      toast('success', t('Recalled'));
      if (r.failed) toast('warning', t('RestoreFailed'));
    });
  });

  // ---- Totals, counts, pay button ----
  var last = '';
  function refresh(force) {
    var list = saleRows();
    var count = list.length;
    var qtySum = list.reduce(function (s, r) { return s + rowQty(r); }, 0);
    var snap = [count, qtySum, grand.value, el('totalSaleAmount').value, el('prevDue') ? el('prevDue').value : '',
      list.map(function (r) { return r.dataset.productGroup + ':' + r.className; }).join(',')].join('|');
    syncPayment();
    explainBlocked();
    list.forEach(decorate);
    if (snap === last && force !== true) return;
    last = snap;
    pos.querySelector('[data-rn-pos-count]').textContent = String(t('Items') || ':count').replace(':count', digits(count));
    pos.querySelector('[data-rn-pos-total]').textContent = money(grand.value, true);
    pos.querySelector('[data-rn-pos-subtotal]').textContent = money(el('totalSaleAmount').value, true);
    pos.querySelector('[data-rn-pos-total-lines]').textContent = digits(count);
    pos.querySelector('[data-rn-pos-total-qty]').textContent = digits(Math.round(qtySum * 100) / 100);
    pos.querySelector('[data-rn-pos-lines]').textContent = digits(count);
    pos.querySelector('[data-rn-pos-qty]').textContent = digits(Math.round(qtySum * 100) / 100);
    pos.querySelector('[data-rn-pos-pay-amount]').textContent = count ? money(grand.value) : '';
    var saved = list.reduce(function (sum, r) { return sum + number((r.querySelector('.itemDiscount') || {}).value); }, 0);
    pos.querySelector('[data-rn-pos-item-discount-row]').hidden = saved <= 0;
    pos.querySelector('[data-rn-pos-item-discounts]').textContent = '−' + money(saved, true);
    pos.querySelector('[data-rn-pos-saved-wrap]').hidden = saved <= 0;
    pos.querySelector('[data-rn-pos-saved]').textContent = money(saved);
    if (clearButton) clearButton.hidden = count === 0;
    quickNotes();
    syncPayment();
    showCustomer();
    saveCart();
    if (typeof shadeCheckout === 'function') shadeCheckout();
  }
  new MutationObserver(function () { refresh(); }).observe(rows, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
  form.addEventListener('input', function () { setTimeout(refresh, 0); });
  form.addEventListener('change', function () { setTimeout(refresh, 0); });
  setInterval(refresh, 700);

  // Fit the screen to the window: the cart and the checkout scroll inside, the page itself never does.
  var checkout = pos.querySelector('.rn-pos-checkout');
  var checkoutBody = pos.querySelector('[data-rn-pos-checkout-body]');
  function fit() {
    if (window.innerWidth < 1024) { pos.style.removeProperty('--rn-pos-height'); return; }
    var top = pos.getBoundingClientRect().top + window.scrollY;
    pos.style.setProperty('--rn-pos-height', Math.max(500, Math.floor(window.innerHeight - top - 12)) + 'px');
    shadeCheckout();
  }
  function shadeCheckout() {
    if (!checkoutBody || !checkout) return;
    checkout.classList.toggle('has-more-below', checkoutBody.scrollHeight - checkoutBody.scrollTop - checkoutBody.clientHeight > 2);
  }
  if (checkoutBody) checkoutBody.addEventListener('scroll', shadeCheckout);
  window.addEventListener('resize', fit);
  fit();
  // Opening "Invoice, date, printer & note" brings it into view.
  var more = pos.querySelector('.rn-pos-more');
  if (more) more.addEventListener('toggle', function () {
    if (more.open && checkoutBody) setTimeout(function () { more.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); setTimeout(shadeCheckout, 350); }, 30);
    else shadeCheckout();
  });

  window.addEventListener('load', function () { fit(); restoreCart(); showCustomer(); showHeldCount(); refresh(true); if (search) search.focus(); });

  // ---- Keyboard ----
  var keys = {
    F1: function () { if (search) { search.focus(); search.select(); } },
    F2: function () { var row = currentRow(); var q = row && row.querySelector('.qty'); if (q) { q.focus(); q.select(); } },
    F3: function () { if (customer) { customer.focus(); try { customer.showPicker && customer.showPicker(); } catch (_) {} } },
    F4: function () { var row = currentRow(); var d = (row && row.querySelector('.itemDiscount')) || el('discountAmount'); d.focus(); d.select(); },
    F6: function () { holdBill(false); },
    F7: openRecall,
    F8: clearCart,
    Delete: function () { var row = currentRow(); var b = row && row.querySelector('.remove-product-row'); if (b) b.click(); },
    F9: function () {
      var pay = el('saleSavePrintButton');
      if (pay && !pay.disabled) pay.click();
      else { explainBlocked(); if (blocked && !blocked.hidden) toast('warning', blocked.textContent); }
    }
  };
  document.addEventListener('keydown', function (event) {
    if (heldDialog && heldDialog.open) return;
    if (document.querySelector('.swal2-container, .modal.show')) return;
    if (event.key === 'Delete' && typing(event.target)) return;
    var action = keys[event.key];
    if (!action) return;
    event.preventDefault();
    action();
  });
  pos.querySelectorAll('[data-rn-pos-key]').forEach(function (b) { b.addEventListener('click', function () { var a = keys[b.dataset.rnPosKey]; if (a) a(); }); });
})();
