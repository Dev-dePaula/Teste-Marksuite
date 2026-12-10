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

  // ---------- carrinho (só pacotes fechados: um pacote de cada vez, sem preço por módulo) ----------
  var KEY = 'ms_cart', VALID = /^[a-z]{3,12}$/, cart = [];
  try { cart = JSON.parse(localStorage.getItem(KEY) || '[]'); if (!Array.isArray(cart)) cart = []; } catch (e) { cart = []; }
  // carrinhos antigos (por módulo) ficam vazios
  cart = cart.filter(function (i) { return i && VALID.test(i.pack) && isFinite(i.price) && i.price > 0 && Array.isArray(i.mods); }).slice(0, 1);
  function save() { try { localStorage.setItem(KEY, JSON.stringify(cart)); } catch (e) {} }
  function kz(n) { return Math.round(n).toLocaleString('pt-PT') + ' Kz'; }
  function has(k) { return cart.some(function (i) { return i.pack === k; }); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function packOf(b) { return { pack: b.getAttribute('data-pack'), name: b.getAttribute('data-name'), price: parseFloat(b.getAttribute('data-price')), mods: (b.getAttribute('data-mods') || '').split('|').filter(Boolean) }; }

  // preço, nome e módulos do pacote seguem sempre o que a página mostra agora
  $$('.addcart-pack[data-pack]').forEach(function (b) { var p = packOf(b); cart.forEach(function (i, n) { if (i.pack === p.pack && p.price > 0) cart[n] = p; }); });

  var count = $('#cartCount'), list = $('#cartList'), total = $('#cartTotal'), go = $('#cartGo'), drawer = $('#cart'), bg = $('#cartBg'), toastEl = $('#toast'), tt;
  function toast(msg) {
    if (!toastEl) return;
    toastEl.textContent = msg; toastEl.hidden = false; toastEl.classList.add('on');
    clearTimeout(tt); tt = setTimeout(function () { toastEl.classList.remove('on'); toastEl.hidden = true; }, 2200);
  }
  function render() {
    $$('.cartCount').forEach(function (c) { c.textContent = cart.length; c.hidden = cart.length === 0; });
    $$('.addcart-pack').forEach(function (b) { b.classList.toggle('added', has(b.getAttribute('data-pack'))); });
    if (!list) return;
    list.innerHTML = cart.length ? cart.map(function (i) {
      return '<div class="ci"><div><strong>Pacote ' + esc(i.name) + '</strong><small>' + i.mods.length + ' módulos: ' + esc(i.mods.join(', ')) + '</small></div><button type="button" class="rm" data-rm="' + esc(i.pack) + '" aria-label="Remover o pacote ' + esc(i.name) + '">✕</button></div>';
    }).join('') : '<p class="empty">O carrinho está vazio.<br>Escolha um pacote em <b>Preços e pacotes</b>.</p>';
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
    var add = t.closest('.addcart-pack');
    if (add) {
      e.preventDefault();
      var p = packOf(add); // um pacote de cada vez: escolher outro substitui
      if (VALID.test(p.pack) && p.price > 0) { cart = [p]; save(); render(); toast('Pacote ' + p.name + ' no carrinho'); openCart(true); }
      return;
    }
    var rm = t.closest('[data-rm]');
    if (rm) { cart = cart.filter(function (i) { return i.pack !== rm.getAttribute('data-rm'); }); save(); render(); return; }
    if (t.closest('.cartOpen')) { openCart(true); return; }
    if (t.closest('#cartClose') || t === bg) { openCart(false); return; }
    if (t.closest('#cartClear')) { cart = []; save(); render(); return; }
    if (t.closest('#cartGo.off')) { e.preventDefault(); toast('Escolha um pacote'); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') openCart(false); });
  render();
})();
