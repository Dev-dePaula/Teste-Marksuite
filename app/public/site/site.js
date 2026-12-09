// Landing MarkSuite: cabeçalho, revelar ao rolar, filtros, carrinho de compras e barra de compra fixa.
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // ---------- cabeçalho / barra fixa ----------
  var nav = $('#nav'), sbuy = $('#sbuy');
  function onScroll() {
    var y = window.scrollY || 0;
    if (nav) nav.classList.toggle('solid', y > 30);
    if (sbuy) sbuy.classList.toggle('on', y > 520);
  }
  var bar=document.createElement('div');bar.className='progress';document.body.appendChild(bar);
  function prog(){var h=document.documentElement.scrollHeight-innerHeight;bar.style.transform='scaleX('+(h>0?Math.min(1,(window.scrollY||0)/h):0)+')';}
  window.addEventListener('scroll', function(){prog();}, { passive: true });
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // ---------- menu do telemóvel ----------
  var menu = $('#menu');
  if (menu) {
    document.addEventListener('click', function (e) { if (menu.open && (!menu.contains(e.target) || e.target.closest('a'))) menu.open = false; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
  }

  // ---------- revelar ao rolar ----------
  $$('.grid,.feat,.steps').forEach(function(g){$$('.reveal',g).forEach(function(c,i){c.style.setProperty('--rd',(i%6)*0.08+'s');});});
  var els = $$('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { threshold: 0.12 });
    els.forEach(function (el) { io.observe(el); });
    document.documentElement.classList.add('reveal-on');
  }

  // ---------- filtros ----------
  var fil = $$('.fil');
  fil.forEach(function (b) {
    b.addEventListener('click', function () {
      fil.forEach(function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      var f = b.getAttribute('data-f');
      $$('.mcard[data-cat]').forEach(function (c) { c.classList.toggle('hide', f !== 'all' && c.getAttribute('data-cat') !== f); });
    });
  });

  // régua lateral com o progresso e a secção actual (só na home em grelha)
  var secs = $$('[data-rail]');
  if (secs.length) {
    var rail = document.createElement('div'); rail.className = 'rail'; rail.setAttribute('aria-hidden', 'true');
    for (var n = 0; n <= 20; n++) { var tick = document.createElement('i'); tick.style.top = (2 + n * 4.8) + '%'; if (n % 5 === 0) tick.className = 'l'; rail.appendChild(tick); }
    var mark = document.createElement('b'), name = document.createElement('span'); rail.appendChild(mark); rail.appendChild(name); document.body.appendChild(rail);
    var upd = function () {
      var h = document.documentElement.scrollHeight - innerHeight, p = h > 0 ? Math.min(1, (window.scrollY || 0) / h) : 0, cur = secs[0];
      secs.forEach(function (x) { if (x.getBoundingClientRect().top < innerHeight * 0.5) cur = x; });
      mark.style.top = (2 + p * 94) + '%'; mark.textContent = ('00' + Math.round(p * 100)).slice(-3) + '%';
      name.textContent = cur.getAttribute('data-rail');
    };
    window.addEventListener('scroll', upd, { passive: true }); window.addEventListener('resize', upd); upd();
  }

  // inclinação 3D leve nos cartões (só com rato)
  if (!secs.length && window.matchMedia && window.matchMedia('(hover:hover)').matches) {
    $$('.mcard').forEach(function (c) {
      c.addEventListener('mousemove', function (e) {
        var r = c.getBoundingClientRect();
        var x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
        c.style.transform = 'translateY(-6px) perspective(700px) rotateX(' + (-y * 4) + 'deg) rotateY(' + (x * 5) + 'deg)';
      });
      c.addEventListener('mouseleave', function () { c.style.transform = ''; });
    });
  }

  // paralaxe do topo com o rato
  var hv=$('.hero-vis');
  if(hv&&window.matchMedia&&window.matchMedia('(hover:hover)').matches){document.addEventListener('mousemove',function(e){var x=e.clientX/innerWidth-.5,y=e.clientY/innerHeight-.5;hv.style.transform='translate('+(x*-22)+'px,'+(y*-16)+'px)';});}

  // ---------- carrinho ----------
  var KEY = 'ms_cart';
  var cart = [];
  try { cart = JSON.parse(localStorage.getItem('ms_cart') || '[]'); if (!Array.isArray(cart)) cart = []; } catch (e) { cart = []; }
  var VALID = /^[a-z]{2,12}$/;
  cart = cart.filter(function (i) { return i && VALID.test(i.key) && isFinite(i.price) && i.price > 0; });

  function save() { try { localStorage.setItem(KEY, JSON.stringify(cart)); } catch (e) { /* sem armazenamento */ } }
  function kz(n) { return Math.round(n).toLocaleString('pt-PT') + ' Kz'; }
  function has(k) { return cart.some(function (i) { return i.key === k; }); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  // actualiza preços/nomes do carrinho com o que a página mostra agora
  $$('[data-key][data-price]').forEach(function (b) {
    cart.forEach(function (i) { if (i.key === b.getAttribute('data-key')) { i.price = parseFloat(b.getAttribute('data-price')) || i.price; i.name = b.getAttribute('data-name') || i.name; } });
  });

  var count = $('#cartCount'), list = $('#cartList'), total = $('#cartTotal'), go = $('#cartGo'), drawer = $('#cart'), bg = $('#cartBg');
  var toastEl = $('#toast'), tt;
  function toast(msg) {
    if (!toastEl) return;
    toastEl.textContent = msg; toastEl.hidden = false; toastEl.classList.add('on');
    clearTimeout(tt); tt = setTimeout(function () { toastEl.classList.remove('on'); toastEl.hidden = true; }, 2200);
  }

  function render() {
    if (count) { count.textContent = cart.length; count.hidden = cart.length === 0; }
    $$('.addcart,.addcart-inline').forEach(function (b) { b.classList.toggle('added', has(b.getAttribute('data-key'))); });
    if (!list) return;
    if (!cart.length) {
      list.innerHTML = '<p class="empty">O carrinho está vazio.<br>Adicione módulos com o botão <b>+ Carrinho</b>.</p>';
    } else {
      list.innerHTML = cart.map(function (i) {
        return '<div class="ci"><div><strong>' + esc(i.name) + '</strong><small>' + kz(i.price) + ' / mês</small></div><button type="button" class="rm" data-rm="' + esc(i.key) + '" aria-label="Remover ' + esc(i.name) + '">✕</button></div>';
      }).join('');
    }
    var sum = cart.reduce(function (s, i) { return s + i.price; }, 0);
    if (total) total.textContent = kz(sum);
    if (go) {
      go.href = '/home/checkout';
      go.classList.toggle('off', !cart.length);
    }
  }

  function openCart(o) {
    if (!drawer) return;
    drawer.classList.toggle('open', o);
    drawer.setAttribute('aria-hidden', o ? 'false' : 'true');
    if (bg) { bg.hidden = !o; bg.classList.toggle('on', o); }
    document.body.classList.toggle('noscroll', o);
  }

  document.addEventListener('click', function (e) {
    var add = e.target.closest ? e.target.closest('.addcart,.addcart-inline') : null;
    if (add) {
      e.preventDefault();
      var k = add.getAttribute('data-key');
      if (has(k)) { cart = cart.filter(function (i) { return i.key !== k; }); toast('Removido do carrinho'); }
      else {
        var p = parseFloat(add.getAttribute('data-price'));
        if (VALID.test(k) && p > 0) { cart.push({ key: k, name: add.getAttribute('data-name') || k, price: p }); toast('Adicionado ao carrinho'); }
      }
      save(); render(); return;
    }
    var rm = e.target.closest ? e.target.closest('[data-rm]') : null;
    if (rm) { cart = cart.filter(function (i) { return i.key !== rm.getAttribute('data-rm'); }); save(); render(); return; }
    if (e.target.closest && e.target.closest('#cartOpen')) { openCart(true); return; }
    if (e.target.closest && (e.target.closest('#cartClose') || e.target === bg)) { openCart(false); return; }
    if (e.target.closest && e.target.closest('#cartClear')) { cart = []; save(); render(); return; }
    if (e.target.closest && e.target.closest('#cartGo.off')) { e.preventDefault(); toast('Adicione pelo menos um módulo'); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') openCart(false); });
  render();
})();
