import React, { useState } from 'react';
import { api } from '../api.js';
import { PageHead, useApi, Loader, useToast, Tag } from '../ui.jsx';

const Kz = (n) => Number(n || 0).toLocaleString('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Kz';
const KzShort = (n) => Number(n || 0).toLocaleString('pt-PT', { maximumFractionDigits: 0 }) + ' Kz';
const dmy = (d) => (d ? String(d).slice(0, 10).split('-').reverse().join('/') : '');

// Abre o comprovativo de pagamento (PDF) — o pedido leva o token, por isso é descarregado e aberto como blob
async function openInvoice(id, toast) {
  try {
    const res = await fetch(`/api/store/orders/${id}/invoice`, { headers: { Authorization: `Bearer ${localStorage.getItem('marksuite_token')}` } });
    if (!res.ok) throw new Error('Comprovativo de pagamento indisponível.');
    window.open(URL.createObjectURL(await res.blob()), '_blank');
  } catch (x) { toast(x.message, true); }
}

// Nome do pacote de uma encomenda (encomendas antigas, por módulo, mostram a lista de módulos)
const packOf = (o) => {
  const it = o.items || [];
  if (it[0]?.packName) return 'Pacote ' + it[0].packName + (it.some((i) => i.renew) ? ' (renovação)' : '');
  return it.map((i) => i.label + (i.renew ? ' (renovação)' : '')).join(', ');
};

const ST = { PENDENTE: ['Aguarda pagamento', 'amb'], COMPROVATIVO: ['Comprovativo em análise', 'blue'], PAGO: ['Pago', 'ok'], REJEITADO: ['Rejeitada', 'red'], CANCELADO: ['Cancelada', 'grey'] };

function Copy({ label, value }) {
  const toast = useToast();
  return (
    <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, padding: '8px 0', borderBottom: '1px solid var(--line)' }}>
      <span style={{ color: 'var(--muted)' }}>{label}</span>
      <span><strong style={{ wordBreak: 'break-all' }}>{value || '—'}</strong>{value && <button className="btn sm ghost" style={{ marginLeft: 8 }} onClick={() => navigator.clipboard?.writeText(String(value)).then(() => toast('Copiado'))}>Copiar</button>}</span>
    </div>
  );
}

// Instruções de pagamento por IBAN + envio do comprovativo
function Pay({ order, pay, onDone }) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const send = async (e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    const fd = new FormData(); fd.append('file', f);
    setBusy(true);
    try {
      const res = await fetch(`/api/store/orders/${order.id}/proof`, { method: 'POST', headers: { Authorization: `Bearer ${localStorage.getItem('marksuite_token')}`, Accept: 'application/json' }, body: fd });
      const d = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(d.error || d.message || `Erro ${res.status}`);
      toast('Comprovativo enviado. Vamos confirmar o pagamento e activar o pacote.');
      onDone();
    } catch (x) { toast(x.message, true); } finally { setBusy(false); e.target.value = ''; }
  };
  const open = order.status === 'PENDENTE' || order.status === 'COMPROVATIVO';
  return (
    <div className="panel" style={{ marginBottom: 16 }}>
      <div className="hd"><h3>Encomenda {order.reference} <Tag kind={ST[order.status][1]}>{ST[order.status][0]}</Tag></h3></div>
      <div className="bd">
        <p><strong>{packOf(order)}</strong> — <strong>{Kz(order.total)}</strong> <span style={{ color: 'var(--muted)' }}>· subscrição mensal</span></p>
        {open && <>
          <p style={{ color: 'var(--muted)' }}>Faça uma <strong>transferência bancária (IBAN)</strong> com os dados abaixo. Use a referência <strong>{order.reference}</strong> na descrição da transferência e depois envie o comprovativo.</p>
          <Copy label="Banco" value={pay.bank} /><Copy label="Titular" value={pay.holder} /><Copy label="IBAN" value={pay.iban} /><Copy label="Valor" value={Kz(order.total)} /><Copy label="Referência" value={order.reference} />
          {pay.instructions && <p style={{ marginTop: 10, color: 'var(--muted)' }}>{pay.instructions}</p>}
          <div style={{ marginTop: 14, display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
            <label className="btn">{busy ? 'A enviar…' : order.hasProof ? 'Substituir comprovativo' : 'Enviar comprovativo'}<input type="file" accept=".pdf,.jpg,.jpeg,.png" hidden disabled={busy} onChange={send} /></label>
            <button className="btn ghost" onClick={async () => { try { await api.post(`/store/orders/${order.id}/cancel`); toast('Encomenda cancelada'); onDone(); } catch (x) { toast(x.message, true); } }}>Cancelar encomenda</button>
            <small style={{ color: 'var(--muted)' }}>PDF, JPG ou PNG até 5 MB.</small>
          </div>
        </>}
        {order.status === 'REJEITADO' && <p className="errbox">Pagamento não confirmado{order.note ? `: ${order.note}` : '.'} Contacte a equipe MarkSuite.</p>}
        {order.status === 'PAGO' && <p>Pagamento confirmado — os módulos do pacote já estão activos no seu menu (recarregue a página). {order.invoiceNumber && <button className="btn sm ghost" onClick={() => openInvoice(order.id, toast)}>Comprovativo de pagamento {order.invoiceNumber}</button>}</p>}
      </div>
    </div>
  );
}

function Checkout({ data, pack, onBack, onCreated }) {
  const toast = useToast();
  const [f, setF] = useState({ billName: data.tenant.name || '', billNif: '', billEmail: data.user.email || '', billPhone: '', billAddress: '' });
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value });
  const submit = async (e) => {
    e.preventDefault(); setBusy(true);
    try { onCreated(await api.post('/store/orders', { ...f, pack: pack.key })); }
    catch (x) { toast(x.data?.errors ? Object.values(x.data.errors)[0][0] : x.message, true); } finally { setBusy(false); }
  };
  return (
    <form onSubmit={submit}>
      <div className="panel" style={{ marginBottom: 16 }}>
        <div className="hd"><h3>Carrinho</h3></div>
        <div className="bd">
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: 10 }}><strong style={{ fontSize: 17 }}>Pacote {pack.name}</strong><button type="button" className="btn sm ghost" onClick={onBack}>Trocar de pacote</button></div>
          <p style={{ color: 'var(--muted)', margin: '6px 0 8px' }}>{pack.modules.length} módulos incluídos:</p>
          <ul style={{ paddingLeft: 18, lineHeight: 1.7, margin: 0 }}>{pack.modules.map((m) => <li key={m.key}>{m.label}</li>)}</ul>
          <div style={{ display: 'flex', justifyContent: 'space-between', padding: '10px 0 0', marginTop: 10, borderTop: '1px solid var(--line)', fontSize: 18 }}><span>Total</span><strong>{Kz(pack.price)}<small style={{ color: 'var(--muted)', fontWeight: 400 }}> /mês</small></strong></div>
          <p style={{ color: 'var(--muted)', marginTop: 8 }}>Pagamento por transferência bancária (IBAN). A subscrição é mensal: os módulos ficam activos por 1 mês após a confirmação do pagamento e deve renovar antes do fim.</p>
        </div>
      </div>
      <div className="panel">
        <div className="hd"><h3>Dados para facturação</h3></div>
        <div className="bd">
          <div className="field"><label>Nome / Empresa</label><input value={f.billName} onChange={set('billName')} required minLength={2} maxLength={160} /></div>
          <div className="field"><label>NIF</label><input value={f.billNif} onChange={set('billNif')} required minLength={5} maxLength={30} /></div>
          <div className="field"><label>Email</label><input type="email" value={f.billEmail} onChange={set('billEmail')} required /></div>
          <div className="field"><label>Telefone</label><input value={f.billPhone} onChange={set('billPhone')} maxLength={40} /></div>
          <div className="field"><label>Morada</label><input value={f.billAddress} onChange={set('billAddress')} maxLength={250} /></div>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}><button className="btn" disabled={busy}>{busy ? 'A criar…' : 'Finalizar compra e ver dados de pagamento'}</button><button type="button" className="btn ghost" onClick={onBack}>Voltar</button></div>
        </div>
      </div>
    </form>
  );
}

const COLORS = { blue: 'var(--blue)', purple: 'var(--purple)', green: 'var(--green)', teal: 'var(--teal)', amber: 'var(--amber)' };

function PackCard({ p, isDG, payOk, inCart, onAdd }) {
  const can = isDG && payOk && p.buyable;
  const renew = p.buyable && p.modules.some((m) => m.active);
  const label = !isDG ? 'Só o Director-Geral pode comprar' : p.pending ? 'Encomenda em curso' : p.covered ? 'Pacote activo' : inCart ? 'No carrinho ✓' : renew ? 'Renovar pacote' : 'Adicionar ao carrinho';
  const c = COLORS[p.color] || 'var(--blue)';
  return (
    <div className="panel" style={{ position: 'relative', display: 'flex', flexDirection: 'column', outline: inCart ? '2px solid var(--blue)' : p.feat ? `2px solid ${c}` : 'none' }}>
      {p.feat && <span style={{ position: 'absolute', top: -11, left: 18, background: c, color: '#fff', fontSize: 11, fontWeight: 700, padding: '3px 10px', borderRadius: 20, textTransform: 'uppercase', letterSpacing: '.04em' }}>Mais equilibrado</span>}
      <div className="bd" style={{ display: 'flex', flexDirection: 'column', gap: 10, flex: 1 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <span style={{ width: 38, height: 38, borderRadius: 10, background: c, color: '#fff', display: 'grid', placeItems: 'center', fontWeight: 800 }}>{p.letter}</span>
          <div><strong style={{ fontSize: 18 }}>{p.name}</strong><br /><small style={{ color: 'var(--muted)' }}>{p.modules.length} módulos</small></div>
        </div>
        {p.desc && <p style={{ color: 'var(--muted)', margin: 0 }}>{p.desc}</p>}
        <div><strong style={{ fontSize: 26 }}>{KzShort(p.price)}</strong> <span style={{ color: 'var(--muted)' }}>/mês</span></div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>{p.modules.map((m) => <span key={m.key} style={{ fontSize: 12, padding: '3px 9px', borderRadius: 20, background: 'var(--blue-s)', border: '1px solid var(--line)' }}>{m.label}</span>)}</div>
        <div style={{ flex: 1 }} />
        {p.covered && p.until && <small style={{ color: 'var(--muted)' }}>Activo até {dmy(p.until)}</small>}
        <button className={`btn${p.feat || inCart ? '' : ' ghost'}`} style={{ width: '100%' }} disabled={!can} onClick={onAdd}>{label}</button>
      </div>
    </div>
  );
}

export default function Modulos({ user }) {
  const cat = useApi('/store');
  const ord = useApi('/store/orders');
  const [cart, setCart] = useState(null);
  const [step, setStep] = useState('list');
  const [current, setCurrent] = useState(null);
  const toast = useToast();
  const isDG = user.role === 'DIRECTOR_GERAL';
  // pacote pré-escolhido no site (sessionStorage ms_buy: chave do pacote)
  const pre = React.useRef(null);
  if (pre.current === null) { try { const v = sessionStorage.getItem('ms_buy') || ''; sessionStorage.removeItem('ms_buy'); pre.current = v.startsWith('[') ? String(JSON.parse(v)[0] || '') : v; } catch { pre.current = ''; } }
  const refresh = () => { cat.reload(); ord.reload(); };
  React.useEffect(() => {
    const packs = cat.data?.packs;
    if (!packs || !pre.current) return;
    const p = packs.find((x) => x.key === pre.current);
    pre.current = '';
    if (p && isDG && p.buyable && cat.data.payment.configured) { setCart(p.key); setStep('checkout'); }
  }, [cat.data]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      <PageHead title="Módulos" sub="Escolha o pacote que melhor serve a empresa." />
      <Loader state={cat}>{(d) => {
        const st = (k) => d.modules.find((x) => x.key === k) || {};
        const packs = d.packs.map((p) => {
          const modules = p.modules.map((m) => ({ ...st(m.key), ...m }));
          const until = modules.map((m) => m.expiresAt).filter(Boolean).sort()[0];
          return { ...p, modules, until };
        });
        const inCart = packs.find((p) => p.key === cart);
        if (step === 'checkout' && inCart) return <Checkout data={d} pack={inCart} onBack={() => setStep('list')} onCreated={(o) => { try { localStorage.removeItem('ms_cart'); } catch { /* ignorar */ } setCurrent(o); setCart(null); setStep('list'); refresh(); toast('Encomenda criada. Veja os dados de pagamento.'); }} />;
        const orders = ord.data || [];
        const shown = current ? orders.find((o) => o.id === current.id) || current : null;
        const active = d.modules.filter((m) => m.active);
        return (
          <>
            {shown && <Pay order={shown} pay={d.payment} onDone={refresh} />}
            <div style={{ textAlign: 'center', margin: '6px 0 24px' }}>
              <div style={{ color: 'var(--blue)', fontWeight: 700, fontSize: 12, letterSpacing: '.12em', textTransform: 'uppercase' }}>Preços e pacotes</div>
              <h2 style={{ margin: '6px 0 4px' }}>Escolha a cobertura certa para o momento da empresa.</h2>
              <p style={{ color: 'var(--muted)', margin: 0 }}>Subscrição mensal, paga por transferência bancária (IBAN).</p>
            </div>
            <div className="grid" style={{ gridTemplateColumns: 'repeat(auto-fit,minmax(260px,1fr))', gap: 18, marginBottom: 18, alignItems: 'stretch' }}>
              {packs.map((p) => <PackCard key={p.key} p={p} isDG={isDG} payOk={d.payment.configured} inCart={cart === p.key} onAdd={() => setCart(p.key)} />)}
            </div>
            <p style={{ color: 'var(--muted)' }}>Sempre incluídos: Centro de Comando, Empresas, Tutorial, Configurações e Monitorização.{active.length > 0 && <> Activos na sua conta: {active.map((m) => m.label).join(', ')}.</>}</p>
            {!isDG && <p className="errbox">Só o Director-Geral pode comprar pacotes.</p>}
            {!d.payment.configured && <p className="errbox">Os pagamentos ainda não estão disponíveis. Contacte a equipe MarkSuite.</p>}
            {inCart && (
              <div className="panel" style={{ position: 'sticky', bottom: 12, marginBottom: 20 }}>
                <div className="bd" style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
                  <span>Carrinho: <strong>Pacote {inCart.name}</strong> · {inCart.modules.length} módulos · <strong>{Kz(inCart.price)}</strong>/mês</span><div className="spacer" style={{ flex: 1 }} />
                  <button className="btn ghost" onClick={() => setCart(null)}>Remover</button>
                  <button className="btn" disabled={!d.payment.configured} onClick={() => setStep('checkout')}>Finalizar compra</button>
                </div>
              </div>
            )}
            {orders.length > 0 && (
              <div className="panel"><div className="hd"><h3>As minhas encomendas</h3></div>
                <div className="bd"><table className="tbl"><thead><tr><th>Ref.</th><th>Pacote</th><th>Total</th><th>Estado</th><th /></tr></thead><tbody>
                  {orders.map((o) => <tr key={o.id}><td>{o.reference}</td><td>{packOf(o)}</td><td>{Kz(o.total)}</td><td><Tag kind={ST[o.status][1]}>{ST[o.status][0]}</Tag></td><td><button className="btn sm ghost" onClick={() => setCurrent(o)}>Abrir</button> {o.invoiceNumber && <button className="btn sm ghost" onClick={() => openInvoice(o.id, toast)}>Comprovativo de pagamento</button>}</td></tr>)}
                </tbody></table></div></div>
            )}
          </>
        );
      }}</Loader>
    </>
  );
}
