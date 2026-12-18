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
