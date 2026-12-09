// Home de vendas MarkSuite: menu, FAQ, explorador de módulos, revelar ao rolar e carrinho (partilhado com o checkout via localStorage 'ms_cart').
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // menu do telemóvel
  var menuBtn = $('#menuBtn'), mobileMenu = $('#mobileMenu');
  if (menuBtn && mobileMenu) {
    menuBtn.addEventListener('click', function () { var o = mobileMenu.classList.toggle('open'); menuBtn.setAttribute('aria-expanded', o ? 'true' : 'false'); });
    $$('a', mobileMenu).forEach(function (a) { a.addEventListener('click', function () { mobileMenu.classList.remove('open'); }); });
  }

  // FAQ
  $$('.faq-q').forEach(function (b) { b.addEventListener('click', function () { var it = b.parentElement; it.classList.toggle('open'); b.setAttribute('aria-expanded', it.classList.contains('open') ? 'true' : 'false'); }); });

  // explorador de módulos
  var tabs = $$('.theatre-tab'), panels = $$('.theatre-panel');
  function showTab(key) {
    tabs.forEach(function (t) { var on = t.getAttribute('data-key') === key; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
    panels.forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== key; });
  }
  tabs.forEach(function (t) { t.addEventListener('click', function () { showTab(t.getAttribute('data-key')); }); });
  // pílulas das categorias abrem o módulo no explorador
  $$('[data-open]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var k = a.getAttribute('data-open'), t = $('.theatre-tab[data-key="' + k + '"]');
      if (!t) return;
      e.preventDefault(); showTab(k);
      var sec = $('#explorar'); if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  // revelar ao rolar
  var els = $$('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('on'); io.unobserve(e.target); } });
    }, { threshold: .08 });
    els.forEach(function (el) { io.observe(el); });
  } else { els.forEach(function (el) { el.classList.add('on'); }); }

  // ---------- carrinho ----------
  var KEY = 'ms_cart', VALID = /^[a-z]{2,12}$/, cart = [];
  try { cart = JSON.parse(localStorage.getItem(KEY) || '[]'); if (!Array.isArray(cart)) cart = []; } catch (e) { cart = []; }
  cart = cart.filter(function (i) { return i && VALID.test(i.key) && isFinite(i.price) && i.price > 0; });
  function save() { try { localStorage.setItem(KEY, JSON.stringify(cart)); } catch (e) {} }
  function kz(n) { return Math.round(n).toLocaleString('pt-PT') + ' Kz'; }
  function has(k) { return cart.some(function (i) { return i.key === k; }); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  // preços e nomes do carrinho seguem sempre o que a página mostra agora
  var catalog = {};
  $$('.addcart[data-key][data-price]').forEach(function (b) { catalog[b.getAttribute('data-key')] = { name: b.getAttribute('data-name'), price: parseFloat(b.getAttribute('data-price')) }; });
  cart.forEach(function (i) { var c = catalog[i.key]; if (c && c.price > 0) { i.price = c.price; i.name = c.name || i.name; } });

  var count = $('#cartCount'), list = $('#cartList'), total = $('#cartTotal'), go = $('#cartGo'), drawer = $('#cart'), bg = $('#cartBg'), toastEl = $('#toast'), tt;
  function toast(msg) {
    if (!toastEl) return;
    toastEl.textContent = msg; toastEl.hidden = false; toastEl.classList.add('on');
    clearTimeout(tt); tt = setTimeout(function () { toastEl.classList.remove('on'); toastEl.hidden = true; }, 2200);
  }
  function render() {
    $$('.cartCount').forEach(function (c) { c.textContent = cart.length; c.hidden = cart.length === 0; });
    $$('.addcart').forEach(function (b) { b.classList.toggle('added', has(b.getAttribute('data-key'))); });
    $$('.addcart-plan').forEach(function (b) { var ks = b.getAttribute('data-keys').split(','); b.classList.toggle('added', ks.every(has)); });
    if (!list) return;
    list.innerHTML = cart.length ? cart.map(function (i) {
      return '<div class="ci"><div><strong>' + esc(i.name) + '</strong><small>' + kz(i.price) + ' / mês</small></div><button type="button" class="rm" data-rm="' + esc(i.key) + '" aria-label="Remover ' + esc(i.name) + '">✕</button></div>';
    }).join('') : '<p class="empty">O carrinho está vazio.<br>Adicione módulos com o botão <b>Adicionar ao carrinho</b>.</p>';
    if (total) total.textContent = kz(cart.reduce(function (s, i) { return s + i.price; }, 0));
    if (go) go.classList.toggle('off', !cart.length);
  }
  function openCart(o) {
    if (!drawer) return;
    drawer.classList.toggle('open', o); drawer.setAttribute('aria-hidden', o ? 'false' : 'true');
    if (bg) { bg.hidden = !o; bg.classList.toggle('on', o); }
    document.body.classList.toggle('noscroll', o);
  }
  document.addEventListener('click', function (e) {
    var t = e.target; if (!t.closest) return;
    var add = t.closest('.addcart');
    if (add) {
      e.preventDefault();
      var k = add.getAttribute('data-key');
      if (has(k)) { cart = cart.filter(function (i) { return i.key !== k; }); toast('Removido do carrinho'); }
      else { var p = parseFloat(add.getAttribute('data-price')); if (VALID.test(k) && p > 0) { cart.push({ key: k, name: add.getAttribute('data-name') || k, price: p }); toast('Adicionado ao carrinho'); } }
      save(); render(); return;
    }
    var plan = t.closest('.addcart-plan');
    if (plan) {
      e.preventDefault();
      plan.getAttribute('data-keys').split(',').forEach(function (k) { var c = catalog[k]; if (c && VALID.test(k) && c.price > 0 && !has(k)) cart.push({ key: k, name: c.name || k, price: c.price }); });
      save(); render(); toast('Módulos adicionados ao carrinho'); openCart(true); return;
    }
    var rm = t.closest('[data-rm]');
    if (rm) { cart = cart.filter(function (i) { return i.key !== rm.getAttribute('data-rm'); }); save(); render(); return; }
    if (t.closest('.cartOpen')) { openCart(true); return; }
    if (t.closest('#cartClose') || t === bg) { openCart(false); return; }
    if (t.closest('#cartClear')) { cart = []; save(); render(); return; }
    if (t.closest('#cartGo.off')) { e.preventDefault(); toast('Adicione pelo menos um módulo'); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') openCart(false); });
  render();
})();
