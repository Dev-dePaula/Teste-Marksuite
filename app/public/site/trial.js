// Teste grátis: cria a conta de teste e mostra o aviso para ver o email (sem JS inline: a CSP só permite scripts do próprio site).
(function () {
  var form = document.getElementById('trialForm');
  if (!form) return;
  var err = document.getElementById('trErr'), btn = document.getElementById('trSubmit');
  function showErr(m) { err.textContent = m; err.hidden = false; err.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  form.addEventListener('submit', function (e) {
    e.preventDefault(); err.hidden = true;
    if (!form.checkValidity()) { form.reportValidity(); return; }
    var body = {};
    new FormData(form).forEach(function (v, k) { body[k] = v; });
    btn.disabled = true; btn.textContent = 'A criar o seu teste…';
    fetch('/api/public/trial', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok && x.d.ok) {
          document.getElementById('trMail').textContent = x.d.email;
          document.getElementById('trForm').hidden = true; document.getElementById('trDone').hidden = false;
          window.scrollTo({ top: 0, behavior: 'smooth' });
          try { if (window.fbq) window.fbq('track', 'Lead', { content_name: 'teste' }); } catch (e) { /* ignorar */ }
          return;
        }
        var first = x.d.errors ? Object.values(x.d.errors)[0] : null;
        showErr(x.d.error || (first && first[0]) || x.d.message || 'Não foi possível concluir. Tente novamente.');
        btn.disabled = false; btn.textContent = 'Criar o meu teste grátis';
      })
      .catch(function () { showErr('Sem ligação. Verifique a internet e tente novamente.'); btn.disabled = false; btn.textContent = 'Criar o meu teste grátis'; });
  });
})();
