// Checkout público: 1) carrinho/pagamento  2) dados da empresa  3) cria a empresa e segue para a transferência.
(function () {
  var root = document.getElementById('ck');
  if (!root) return;
  var $ = function (s) { return document.querySelector(s); };
  var packs = {};
  try { packs = JSON.parse(root.getAttribute('data-packs') || '{}'); } catch (e) { packs = {}; }

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function kz(n) { return Math.round(n).toLocaleString('pt-PT') + ' Kz'; }

  // só pacotes fechados: um pacote no carrinho; preço e módulos vêm sempre do servidor (data-packs), sem preço por módulo
  var pack = null;
  try { var c = JSON.parse(localStorage.getItem('ms_cart') || '[]'); pack = c && c[0] && c[0].pack; } catch (e) { pack = null; }
  var q = new URLSearchParams(location.search).get('pacote');
  if (q && /^[a-z]{3,12}$/.test(q)) pack = q;
  if (!packs[pack]) pack = null;
  if (location.search) history.replaceState({}, '', location.pathname);

  function save() {
    try { localStorage.setItem('ms_cart', JSON.stringify(pack ? [{ pack: pack, name: packs[pack].name, price: packs[pack].price, mods: packs[pack].mods }] : [])); } catch (e) { /* ignorar */ }
  }
  save();

  function total() { return pack ? packs[pack].price : 0; }
  function render() {
    var p = pack && packs[pack];
    $('#ckList').innerHTML = p
      ? '<div class="ci"><div><strong>Pacote ' + esc(p.name) + '</strong><small>' + p.mods.length + ' módulos incluídos · subscrição mensal</small></div><button type="button" class="rm" data-rm="1" aria-label="Remover o pacote ' + esc(p.name) + '">✕</button></div>'
        + '<ul class="ck-mods">' + p.mods.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>'
      : '<p class="empty">O carrinho está vazio. <a href="/home#precos">Escolher um pacote</a></p>';
    $('#ckTotal').textContent = kz(total());
    $('#ckSideTotal').textContent = kz(total());
    $('#ckSide').innerHTML = p ? '<div class="si"><span>Pacote ' + esc(p.name) + '<br><small>' + esc(p.mods.join(', ')) + '</small></span><b>' + kz(p.price) + '</b></div>' : '';
    $('#toStep2').disabled = !p;
  }
  root.addEventListener('click', function (e) {
    var rm = e.target.closest && e.target.closest('[data-rm]');
    if (rm) { pack = null; save(); render(); }
  });

  function go(n) {
    $('#step1').classList.toggle('on', n === 1);
    $('#step2').classList.toggle('on', n === 2);
    document.querySelectorAll('#stepper li').forEach(function (li) {
      var s = +li.getAttribute('data-s');
      li.classList.toggle('on', s === n); li.classList.toggle('done', s < n);
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  $('#toStep2').addEventListener('click', function () { if (pack) go(2); });
  $('#back1').addEventListener('click', function () { go(1); });

  var form = $('#ckForm'), err = $('#ckErr'), btn = $('#ckSubmit');
  function showErr(m) { err.textContent = m; err.hidden = false; err.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  form.addEventListener('submit', function (e) {
    e.preventDefault(); err.hidden = true;
    if (!pack) return showErr('Escolha um pacote.');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    var f = new FormData(form), body = { pack: pack };
    f.forEach(function (v, k) { body[k] = v; });
    btn.disabled = true; btn.textContent = 'A criar a sua conta…';
    fetch('/api/public/checkout', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok && x.d.token) {
          try { localStorage.removeItem('ms_cart'); } catch (e) { /* ignorar */ }
          // Conversão para o Meta Pixel (conta criada). Pequeno atraso para o evento sair antes da navegação.
          try { if (window.fbq) window.fbq('track', 'Lead', { content_name: 'checkout' }); } catch (e) { /* ignorar */ }
          setTimeout(function () { location.href = '/home/pagamento/' + x.d.token; }, 300);
          return;
        }
        showErr(x.d.error || x.d.message || 'Não foi possível concluir. Tente novamente.');
        btn.disabled = false; btn.textContent = 'Criar conta e ver o IBAN';
      })
      .catch(function () { showErr('Sem ligação. Verifique a internet e tente novamente.'); btn.disabled = false; btn.textContent = 'Criar conta e ver o IBAN'; });
  });
  render();
})();
