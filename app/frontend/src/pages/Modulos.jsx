import React, { useState } from 'react';
import { api } from '../api.js';
import { PageHead, useApi, Loader, useToast, Tag, Modal } from '../ui.jsx';
import { MODULE_INFO } from '../modulesInfo.js';

const Kz = (n) => Number(n || 0).toLocaleString('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Kz';
const dmy = (d) => (d ? String(d).slice(0, 10).split('-').reverse().join('/') : '');

// Abre o comprovativo de pagamento (PDF) — o pedido leva o token, por isso é descarregado e aberto como blob
async function openInvoice(id, toast) {
  try {
    const res = await fetch(`/api/store/orders/${id}/invoice`, { headers: { Authorization: `Bearer ${localStorage.getItem('marksuite_token')}` } });
    if (!res.ok) throw new Error('Comprovativo de pagamento indisponível.');
    window.open(URL.createObjectURL(await res.blob()), '_blank');
  } catch (x) { toast(x.message, true); }
}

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
      toast('Comprovativo enviado. Vamos confirmar o pagamento e activar os módulos.');
      onDone();
    } catch (x) { toast(x.message, true); } finally { setBusy(false); e.target.value = ''; }
  };
  const open = order.status === 'PENDENTE' || order.status === 'COMPROVATIVO';
  return (
    <div className="panel" style={{ marginBottom: 16 }}>
      <div className="hd"><h3>Encomenda {order.reference} <Tag kind={ST[order.status][1]}>{ST[order.status][0]}</Tag></h3></div>
      <div className="bd">
        <p>{order.items.map((i) => i.label + (i.renew ? ' (renovação)' : '')).join(', ')} — <strong>{Kz(order.total)}</strong> <span style={{ color: 'var(--muted)' }}>· subscrição mensal</span></p>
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
        {order.status === 'PAGO' && <p>Pagamento confirmado — os módulos já estão activos no seu menu (recarregue a página). {order.invoiceNumber && <button className="btn sm ghost" onClick={() => openInvoice(order.id, toast)}>Comprovativo de pagamento {order.invoiceNumber}</button>}</p>}
      </div>
    </div>
  );
}

function Checkout({ data, user, sel, onBack, onCreated }) {
  const toast = useToast();
  const items = data.modules.filter((m) => sel.includes(m.key));
  const total = items.reduce((s, m) => s + m.price, 0);
  const [f, setF] = useState({ billName: data.tenant.name || '', billNif: '', billEmail: data.user.email || '', billPhone: '', billAddress: '' });
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value });
  const submit = async (e) => {
    e.preventDefault(); setBusy(true);
    try { onCreated(await api.post('/store/orders', { ...f, modules: sel })); }
    catch (x) { toast(x.data?.errors ? Object.values(x.data.errors)[0][0] : x.message, true); } finally { setBusy(false); }
  };
  return (
    <form onSubmit={submit}>
      <div className="panel" style={{ marginBottom: 16 }}>
        <div className="hd"><h3>Resumo da compra</h3></div>
        <div className="bd">
          {items.map((m) => <div key={m.key} style={{ display: 'flex', justifyContent: 'space-between', padding: '6px 0' }}><span>{m.label}</span><strong>{Kz(m.price)}</strong></div>)}
          <div style={{ display: 'flex', justifyContent: 'space-between', padding: '10px 0 0', borderTop: '1px solid var(--line)', fontSize: 18 }}><span>Total</span><strong>{Kz(total)}</strong></div>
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
          <div style={{ display: 'flex', gap: 10 }}><button className="btn" disabled={busy}>{busy ? 'A criar…' : 'Finalizar e ver dados de pagamento'}</button><button type="button" className="btn ghost" onClick={onBack}>Voltar</button></div>
        </div>
      </div>
    </form>
  );
}

export default function Modulos({ user }) {
  const cat = useApi('/store');
  const ord = useApi('/store/orders');
  const [sel, setSel] = useState([]);
  const [step, setStep] = useState('list');
  const [current, setCurrent] = useState(null);
  const [info, setInfo] = useState(null);
  const toast = useToast();
  const isDG = user.role === 'DIRECTOR_GERAL';
  const pre = React.useRef(null);
  if (pre.current === null) { try { pre.current = JSON.parse(sessionStorage.getItem('ms_buy') || '[]'); sessionStorage.removeItem('ms_buy'); } catch { pre.current = []; } }
  const refresh = () => { cat.reload(); ord.reload(); };
  React.useEffect(() => {
    const mods = cat.data?.modules;
    if (!mods || !pre.current.length) return;
    const ok = pre.current.filter((k) => { const m = mods.find((x) => x.key === k); return m && isDG && (!m.active || m.renewable) && !m.pending && m.price !== null; });
    pre.current = [];
    if (ok.length && cat.data.payment.configured) { setSel(ok); setStep('checkout'); }
  }, [cat.data]); // eslint-disable-line react-hooks/exhaustive-deps
  const toggle = (k) => setSel((s) => (s.includes(k) ? s.filter((x) => x !== k) : [...s, k]));

  return (
    <>
      <PageHead title="Módulos" sub="Escolha os módulos que quer acrescentar ao seu sistema." />
      <Loader state={cat}>{(d) => {
        const total = d.modules.filter((m) => sel.includes(m.key)).reduce((s, m) => s + m.price, 0);
        if (step === 'checkout') return <Checkout data={d} user={user} sel={sel} onBack={() => setStep('list')} onCreated={(o) => { try { localStorage.removeItem('ms_cart'); } catch { /* ignorar */ } setCurrent(o); setSel([]); setStep('list'); refresh(); }} />;
        const orders = ord.data || [];
        const shown = current ? orders.find((o) => o.id === current.id) || current : null;
        return (
          <>
            {info && (() => {
              const m = d.modules.find((x) => x.key === info); const c = MODULE_INFO[info] || { resumo: '', itens: [] };
              const can = isDG && (!m.active || m.renewable) && !m.pending && m.price !== null;
              return (
                <Modal title={m.label} onClose={() => setInfo(null)} footer={<>
                  <button className="btn ghost" onClick={() => setInfo(null)}>Fechar</button>
                  {can && <button className="btn" onClick={() => { if (!sel.includes(m.key)) toggle(m.key); setInfo(null); }}>{sel.includes(m.key) ? 'Já seleccionado' : m.active ? 'Seleccionar para renovar' : 'Seleccionar para comprar'}</button>}
                </>}>
                  <p style={{ fontWeight: 600 }}>{c.resumo}</p>
                  <ul style={{ paddingLeft: 18, lineHeight: 1.7 }}>{c.itens.map((t) => <li key={t}>{t}</li>)}</ul>
                  <p style={{ color: 'var(--muted)' }}>{m.soon ? 'Em breve: ainda não está disponível para compra.' : m.price === null ? 'Preço por definir.' : `${Kz(m.price)} por mês.`}{m.active && m.expiresAt ? ` Activo até ${dmy(m.expiresAt)}.` : m.active ? ' Já activo.' : ''}{m.pending ? ' Tem uma encomenda em curso.' : ''}</p>
                  {!isDG && !m.active && <p className="errbox">Só o Director-Geral pode comprar módulos.</p>}
                </Modal>
              );
            })()}
            {shown && <Pay order={shown} pay={d.payment} onDone={refresh} />}
            <div className="grid" style={{ gridTemplateColumns: 'repeat(auto-fill,minmax(250px,1fr))', marginBottom: 16 }}>
              {d.modules.map((m) => {
                const can = isDG && (!m.active || m.renewable) && !m.pending && m.price !== null;
                return (
                  <div key={m.key} className="panel" role="button" tabIndex={0} onClick={() => setInfo(m.key)} onKeyDown={(e) => e.key === 'Enter' && setInfo(m.key)} style={{ cursor: 'pointer', outline: sel.includes(m.key) ? '2px solid var(--blue)' : 'none', opacity: m.active ? 0.9 : 1 }}>
                    <div className="bd" style={{ display: 'flex', gap: 10, alignItems: 'flex-start' }}>
                      <input type="checkbox" aria-label={`Seleccionar ${m.label}`} disabled={!can} checked={sel.includes(m.key)} onClick={(e) => e.stopPropagation()} onChange={() => toggle(m.key)} style={{ marginTop: 4 }} />
                      <div>
                        <strong>{m.label}</strong><br />
                        {m.pending ? <Tag kind="blue">Encomenda em curso</Tag> : m.active ? <><Tag kind={m.renewable ? 'amb' : 'ok'}>{m.expiresAt ? `Activo até ${dmy(m.expiresAt)}` : 'Activo'}</Tag>{m.renewable && m.price !== null && <span style={{ color: 'var(--muted)' }}> · Renovar {Kz(m.price)}/mês</span>}</> : m.soon ? <Tag kind="grey">Em breve</Tag> : m.price === null ? <Tag kind="grey">Preço por definir</Tag> : <>{m.expired && <Tag kind="red">Expirou</Tag>} <span style={{ color: 'var(--muted)' }}>{Kz(m.price)}/mês</span></>}
                        <small style={{ color: 'var(--blue)' }}>Ver funcionalidades →</small>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
            <p style={{ color: 'var(--muted)' }}>Sempre incluídos: Centro de Comando, Empresas, Tutorial, Configurações e Monitorização.</p>
            {!isDG && <p className="errbox">Só o Director-Geral pode comprar módulos.</p>}
            {!d.payment.configured && <p className="errbox">Os pagamentos ainda não estão disponíveis. Contacte a equipe MarkSuite.</p>}
            <div className="panel" style={{ position: 'sticky', bottom: 12, marginBottom: 20 }}>
              <div className="bd" style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
                <span>{sel.length} seleccionado(s) · <strong>{Kz(total)}</strong></span><div className="spacer" style={{ flex: 1 }} />
                <button className="btn" disabled={!sel.length || !d.payment.configured} onClick={() => setStep('checkout')}>Comprar</button>
              </div>
            </div>
            {orders.length > 0 && (
              <div className="panel"><div className="hd"><h3>As minhas encomendas</h3></div>
                <div className="bd"><table className="tbl"><thead><tr><th>Ref.</th><th>Módulos</th><th>Total</th><th>Estado</th><th /></tr></thead><tbody>
                  {orders.map((o) => <tr key={o.id}><td>{o.reference}</td><td>{o.items.map((i) => i.label + (i.renew ? ' (renovação)' : '')).join(', ')}</td><td>{Kz(o.total)}</td><td><Tag kind={ST[o.status][1]}>{ST[o.status][0]}</Tag></td><td><button className="btn sm ghost" onClick={() => setCurrent(o)}>Abrir</button> {o.invoiceNumber && <button className="btn sm ghost" onClick={() => openInvoice(o.id, toast)}>Comprovativo de pagamento</button>}</td></tr>)}
                </tbody></table></div></div>
            )}
          </>
        );
      }}</Loader>
    </>
  );
}
