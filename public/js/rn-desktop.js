(function () {
  'use strict';
  var form = document.querySelector('[data-rn-quick-search]');
  if (!form) return;
  var input = form.querySelector('input[name="q"]');
  var results = form.querySelector('.rn-d-search-results');
  var timer = null;
  var active = -1;
  var items = [];
  var endpoint = form.action;
  var labels = {empty: document.documentElement.lang === 'bn' ? 'কোনো ফল পাওয়া যায়নি' : 'No results found'};

  var shell = document.querySelector('[data-desktop-shell]');
  var toggle = document.querySelector('[data-rn-search-toggle]');
  function openSearch() {
    if (shell) shell.classList.add('is-search-open');
    input.focus(); input.select();
  }
  function closeSearch() {
    close();
    if (shell) shell.classList.remove('is-search-open');
  }
  if (toggle) toggle.addEventListener('click', function () {
    if (shell && shell.classList.contains('is-search-open')) closeSearch(); else openSearch();
  });
  function close() {
    results.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    active = -1;
  }
  function select(index) {
    active = Math.max(0, Math.min(index, items.length - 1));
    results.querySelectorAll('.rn-d-search-result').forEach(function (item, i) {
      item.setAttribute('aria-selected', i === active ? 'true' : 'false');
    });
    if (items[active]) items[active].scrollIntoView({block: 'nearest'});
  }
  function render(data) {
    results.replaceChildren();
    items = [];
    (data.results || []).forEach(function (row) {
      var link = document.createElement('a');
      link.className = 'rn-d-search-result';
      link.href = row.url;
      link.setAttribute('role', 'option');
      var type = document.createElement('span'); type.className = 'rn-d-result-type'; type.textContent = row.type || '';
      var label = document.createElement('span'); label.className = 'rn-d-result-label'; label.textContent = row.label || '';
      var detail = document.createElement('span'); detail.className = 'rn-d-result-detail'; detail.textContent = row.detail || '';
      link.append(type, label, detail);
      results.appendChild(link); items.push(link);
    });
    if (!items.length) {
      var empty = document.createElement('div'); empty.className = 'rn-d-search-result'; empty.textContent = labels.empty; results.appendChild(empty);
    }
    results.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    active = -1;
  }
  function search() {
    var value = input.value.trim();
    if (value.length < 2) { close(); return; }
    fetch(endpoint + '?q=' + encodeURIComponent(value), {
      credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
    }).then(function (response) {
      if (!response.ok) throw new Error('Search unavailable');
      return response.json();
    }).then(render).catch(function () { close(); });
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 180); });
  input.addEventListener('keydown', function (event) {
    if (event.key === 'ArrowDown' && !results.hidden) { event.preventDefault(); select(active + 1); }
    else if (event.key === 'ArrowUp' && !results.hidden) { event.preventDefault(); select(active < 0 ? items.length - 1 : active - 1); }
    else if (event.key === 'Enter' && !results.hidden && items[active]) { event.preventDefault(); items[active].click(); }
    else if (event.key === 'Escape') { closeSearch(); if (toggle) toggle.focus(); }
  });
  document.addEventListener('click', function (event) {
    if (form.contains(event.target) || (toggle && toggle.contains(event.target))) return;
    if (input.value.trim() === '') closeSearch(); else close();
  });
  document.addEventListener('keydown', function (event) {
    var target = event.target;
    var typing = target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
    // The sale screen uses the function keys for its own work (quantity, customer, discount, hold…).
    if (/^F[0-9]{1,2}$/.test(event.key) && document.querySelector('[data-rn-desktop-pos]')) return;
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault(); openSearch();
    } else if (!typing && !event.ctrlKey && !event.metaKey && !event.altKey && event.key === 'F2') {
      var sale = document.querySelector('[data-desktop-hotkey="F2"]'); if (sale) { event.preventDefault(); window.location.assign(sale.href); }
    } else if (!typing && !event.ctrlKey && !event.metaKey && !event.altKey && event.key === 'F3') {
      var purchase = document.querySelector('[data-desktop-hotkey="F3"]'); if (purchase) { event.preventDefault(); window.location.assign(purchase.href); }
    } else if (!typing && !event.ctrlKey && !event.metaKey && !event.altKey && event.key === 'F4') {
      var product = document.querySelector('[data-desktop-hotkey="F4"]'); if (product) { event.preventDefault(); window.location.assign(product.href); }
    }
  });
})();

// Profile menu: close on outside click or Esc. Kept separate from quick search, which returns early on pages without it.
(function () {
  'use strict';
  var menu = document.querySelector('[data-rn-profile-menu]');
  if (!menu) return;
  document.addEventListener('pointerdown', function (event) {
    if (menu.open && !menu.contains(event.target)) menu.open = false;
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && menu.open) {
      menu.open = false;
      menu.querySelector('summary').focus();
    }
  });
})();

// Show/hide a panel (e.g. the "Add customer" form) from a button with data-rn-toggle-panel="<id>".
(function () {
  'use strict';
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-rn-toggle-panel]');
    if (!button) return;
    var panel = document.getElementById(button.getAttribute('data-rn-toggle-panel'));
    if (!panel) return;
    var open = panel.hidden;
    panel.hidden = !open;
    document.querySelectorAll('[data-rn-toggle-panel="' + panel.id + '"][aria-expanded]').forEach(function (control) {
      control.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    if (open) {
      var field = panel.querySelector('input:not([type=hidden]):not([type=file]), select, textarea');
      panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (field) field.focus({ preventScroll: true });
    }
  });
})();

// "Receive payment" dialog for customers (list rows and the customer profile).
(function () {
  'use strict';
  var dialog = document.getElementById('rn-receive-payment');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  var form = dialog.querySelector('[data-rn-receive-payment-form]');
  var amount = dialog.querySelector('input[name="amount"]');
  var due = 0;
  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[data-rn-receive-payment]');
    if (opener) {
      event.preventDefault();
      form.action = opener.getAttribute('data-url');
      due = parseFloat(opener.getAttribute('data-due') || '0') || 0;
      dialog.querySelector('[data-rn-payment-name]').textContent = opener.getAttribute('data-name') || '';
      dialog.querySelector('[data-rn-payment-due]').textContent = opener.getAttribute('data-due-label') || '';
      amount.max = due > 0 ? String(due) : '';
      amount.value = '';
      dialog.showModal();
      amount.focus();
      return;
    }
    if (event.target.closest('[data-rn-payment-full]')) { amount.value = due > 0 ? String(due) : ''; amount.focus(); return; }
    if (event.target.closest('[data-rn-dialog-close]')) { dialog.close(); return; }
    if (event.target === dialog) dialog.close();
  });
  var reopen = document.querySelector('[data-rn-receive-payment][data-open-on-load]');
  if (reopen) reopen.click();
})();

// Desktop toasts: one place for warnings, errors and confirmations, shown under the top bar.
(function () {
  'use strict';
  if (window.RNToast && window.RNToast.desktop) return;
  var host = null;
  function container() {
    if (host && host.isConnected) return host;
    host = document.createElement('div');
    host.className = 'rn-d-toasts';
    host.setAttribute('aria-live', 'polite');
    document.body.appendChild(host);
    return host;
  }
  var icons = { success: 'ri-checkbox-circle-line', warning: 'ri-error-warning-line', error: 'ri-close-circle-line', info: 'ri-information-line' };
  function show(kind, title, message, options) {
    options = options || {};
    if (!title && !message) return null;
    var box = container();
    var key = kind + '|' + (title || '') + '|' + (message || '');
    // The same message twice in a row only refreshes the one on screen.
    var existing = box.querySelector('[data-key="' + (window.CSS && CSS.escape ? CSS.escape(key) : key) + '"]');
    if (existing) existing.remove();
    var toast = document.createElement('div');
    toast.className = 'rn-d-toast is-' + kind;
    toast.dataset.key = key;
    toast.setAttribute('role', kind === 'error' || kind === 'warning' ? 'alert' : 'status');
    var icon = document.createElement('i'); icon.className = icons[kind] || icons.info; icon.setAttribute('aria-hidden', 'true');
    var body = document.createElement('div');
    if (title && message) { var strong = document.createElement('strong'); strong.textContent = title; body.appendChild(strong); }
    var text = document.createElement('span'); text.textContent = message || title; body.appendChild(text);
    toast.appendChild(icon); toast.appendChild(body);
    if (options.action) {
      var action = document.createElement('button'); action.type = 'button'; action.className = 'rn-d-toast-action'; action.textContent = options.action.label;
      action.addEventListener('click', function () { toast.remove(); options.action.run(); });
      toast.appendChild(action);
    }
    var close = document.createElement('button'); close.type = 'button'; close.setAttribute('aria-label', 'Close'); close.textContent = '×';
    close.addEventListener('click', function () { toast.remove(); });
    toast.appendChild(close);
    box.appendChild(toast);
    while (box.children.length > 4) box.firstChild.remove();
    var duration = options.duration || (kind === 'error' ? 7000 : kind === 'warning' ? 5500 : 2600);
    setTimeout(function () { toast.remove(); }, duration);
    return toast;
  }
  window.RNToast = {
    desktop: true,
    success: function (message, options) { return show('success', '', message, options); },
    info: function (message, options) { return show('info', '', message, options); },
    warning: function (message, options) { return show('warning', '', message, options); },
    error: function (message, options) { return show('error', '', message, options); },
    undo: function (message, callback) { return show('info', '', message, { action: { label: 'Undo', run: callback }, duration: 6000 }); },
    show: show
  };
  window.showToast = function (title, message, icon) {
    var kind = icon === 'error' ? 'error' : icon === 'warning' ? 'warning' : icon === 'success' ? 'success' : 'info';
    show(kind, title, message);
  };

  // A finished sale or purchase ends the remembered cart, so the next one starts empty.
  try {
    if (/\/generate\/invoice\/|\/purchase\/invoices\//.test(location.pathname) && /\/new\/sale|\/add\/purchase/.test(document.referrer || '')) {
      Object.keys(localStorage).filter(function (key) { return key.indexOf('rn-cart-sale-') === 0 || key.indexOf('rn-cart-purchase-') === 0; })
        .forEach(function (key) { localStorage.removeItem(key); });
    }
  } catch (_) {}
})();
