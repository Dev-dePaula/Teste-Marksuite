import React, { useEffect, useState } from 'react';
import { Confirm, Loader, PageHead, Tag, can, useAction, useApi, useToast } from '../ui.jsx';
import { api, getToken } from '../api.js';

const ST_L = { NOVO: 'Novo', APROVADA: 'Aprovada', ENVIADA: 'Enviada', RESPONDEU: 'Respondeu', DESCARTADO: 'Removido' };
const ST_K = { NOVO: 'blue', APROVADA: 'purple', ENVIADA: 'amber', RESPONDEU: 'green', DESCARTADO: 'red' };
const list = (s) => { try { return JSON.parse(s) || []; } catch { return []; } };

async function openPdf(id) {
  const res = await fetch(`${import.meta.env.VITE_API_URL || ''}/api/prospect/${id}/pdf`, { headers: { Authorization: `Bearer ${getToken()}` } });
  if (!res.ok) throw new Error('Não foi possível gerar o PDF.');
  window.open(URL.createObjectURL(await res.blob()), '_blank');
}

// Mensagem para o WhatsApp: enviada por uma pessoa, a partir do seu telemóvel (nunca automática).
const waLink = (p, run) => {
  const txt = `Bom dia! ${p.proposal ? p.proposal + '\n\n' : ''}Somos da ${run?.company?.name || 'nossa empresa'}. Preparámos uma proposta sem compromisso para o vosso sector (${run?.niche || ''}). Posso enviar-lha por aqui?\n\nSe não deseja receber mensagens nossas, responda PARAR.`;
  return `https://wa.me/${p.whatsapp}?text=${encodeURIComponent(txt)}`;
};

function RunView({ runId, canEdit, cfg, onBack }) {
  const run = useApi(`/prospect/runs/${runId}`);
  const act = useAction();
  const toast = useToast();
  const [sel, setSel] = useState(null);
  const [send, setSend] = useState(null);
  const [wa, setWa] = useState(null); // empresa para confirmar o envio por WhatsApp
  const [mail, setMail] = useState('');
  const running = run.data?.status === 'A_CORRER';
  useEffect(() => { if (!running) return undefined; const t = setInterval(run.reload, 5000); return () => clearInterval(t); }, [running]); // eslint-disable-line react-hooks/exhaustive-deps
  const summary = (() => { try { return JSON.parse(run.data?.summary || '{}'); } catch { return {}; } })();
  return (
    <>
      <PageHead title={run.data ? `${run.data.niche} · ${run.data.location}` : 'Pesquisa'} sub={run.data ? `Empresa: ${run.data.company.name}` : ''}>
        <button className="btn soft" onClick={onBack}>← Pesquisas</button>
      </PageHead>
      <Loader state={run}>{(r) => (
        <>
          {running && <div className="panel" style={{ padding: 16, marginBottom: 14 }}>A procurar empresas e a ler os seus sites… pode demorar até 2 minutos. Esta página actualiza sozinha.</div>}
          {r.status === 'FALHOU' && <div className="errbox">{r.error}</div>}
          {r.status === 'CONCLUIDA' && r.error && <div className="errbox">{r.error}</div>}
          {(summary.common?.length || summary.commonPains?.length) && (
            <div className="panel" style={{ marginBottom: 14 }}>
              <div className="hd"><h3>O que as empresas do nicho têm em comum</h3></div>
              <div style={{ padding: '0 16px 14px' }}>
                {!!summary.common?.length && <ul>{summary.common.map((x, i) => <li key={i}>{x}</li>)}</ul>}
                {!!summary.commonPains?.length && <><strong>Dores comuns</strong><ul>{summary.commonPains.map((x, i) => <li key={i}>{x}</li>)}</ul></>}
                {summary.opportunity && <p><strong>Oportunidade:</strong> {summary.opportunity}</p>}
              </div>
            </div>
          )}
          <div className="panel">
            <div className="hd"><h3>Empresas encontradas ({r.prospects.length})</h3></div>
            <div style={{ overflowX: 'auto' }}>
              <table>
                <thead><tr><th>Empresa</th><th>Telefone</th><th>E-mail</th><th>Estado</th><th /></tr></thead>
                <tbody>
                  {r.prospects.map((p) => (
                    <tr key={p.id}>
                      <td><strong>{p.name}</strong><br /><small style={{ color: 'var(--muted)' }}>{p.website ? <a href={p.website.startsWith('http') ? p.website : `https://${p.website}`} target="_blank" rel="noreferrer">{p.website}</a> : p.city || ''}</small></td>
                      <td>{p.phone || '—'}{p.whatsapp && <small style={{ color: 'var(--muted)' }}> · WhatsApp</small>}</td>
                      <td>{p.email || <em style={{ color: 'var(--muted)' }}>sem e-mail</em>}</td>
                      <td><Tag kind={ST_K[p.status]}>{ST_L[p.status] || p.status}</Tag></td>
                      <td style={{ whiteSpace: 'nowrap' }}>
                        <button className="btn sm soft" onClick={() => setSel(p)}>Proposta</button>{' '}
                        {canEdit && p.status === 'NOVO' && <button className="btn sm" onClick={() => (p.email ? setSel(p) : (setMail(''), setSel({ ...p, askMail: true })))}>Rever e aprovar</button>}
                        {canEdit && p.status === 'APROVADA' && (p.email || !p.whatsapp) && <button className="btn sm" onClick={() => (p.email ? setSend(p) : (setMail(''), setSel({ ...p, askMail: true })))}>Enviar por e-mail</button>}{' '}
                        {canEdit && p.status === 'APROVADA' && p.whatsapp && <button className="btn sm" onClick={() => { window.open(waLink(p, run.data), '_blank', 'noopener'); setWa(p); }}>WhatsApp</button>}
                        {canEdit && p.status === 'ENVIADA' && <button className="btn sm" onClick={() => act(() => api.post(`/prospect/${p.id}/reply`), 'Marcada como respondida — oportunidade passou para a equipa comercial.', run.reload)}>Respondeu</button>}
                      </td>
                    </tr>
                  ))}
                  {!r.prospects.length && !running && <tr><td colSpan={5}>Nenhuma empresa encontrada.</td></tr>}
                </tbody>
              </table>
            </div>
          </div>
          {sel && (
            <div className="modal-back" onClick={() => setSel(null)} style={{ position: 'fixed', inset: 0, background: 'rgba(15,23,42,.5)', display: 'grid', placeItems: 'center', zIndex: 60, padding: 12 }}>
              <div className="panel" onClick={(e) => e.stopPropagation()} style={{ maxWidth: 640, width: '100%', maxHeight: '90vh', overflow: 'auto', padding: 18 }}>
                <h3 style={{ marginTop: 0 }}>{sel.name}</h3>
                {sel.askMail && canEdit && (
                  <form style={{ display: 'flex', gap: 6, marginBottom: 12 }} onSubmit={async (e) => { e.preventDefault(); await act(() => api.put(`/prospect/${sel.id}`, { email: mail }), 'E-mail guardado.', run.reload); setSel(null); }}>
                    <input type="email" required placeholder="E-mail da empresa" value={mail} onChange={(e) => setMail(e.target.value)} style={{ flex: 1 }} /><button className="btn sm">Guardar</button>
                  </form>
                )}
                {sel.proposal && <p>{sel.proposal}</p>}
                <h4>Dores</h4><ul>{list(sel.pains).map((x, i) => <li key={i}>{x}</li>)}</ul>
                <h4>Soluções que oferecemos</h4><ul>{list(sel.solutions).map((x, i) => <li key={i}>{x}</li>)}</ul>
                {sel.sourceUrl && <small>Fonte: <a href={sel.sourceUrl} target="_blank" rel="noreferrer">{sel.sourceUrl}</a></small>}
                <div style={{ display: 'flex', gap: 6, marginTop: 14, flexWrap: 'wrap' }}>
                  <button className="btn sm soft" onClick={() => openPdf(sel.id).catch((e) => toast(e.message, true))}>Ver PDF</button>
                  {canEdit && sel.status === 'NOVO' && !sel.askMail && <button className="btn sm" onClick={() => act(() => api.post(`/prospect/${sel.id}/approve`), cfg?.autoSend && sel.email ? 'Proposta aprovada e enviada.' : 'Proposta aprovada. Já pode enviar.', () => { setSel(null); run.reload(); })}>Aprovar{cfg?.autoSend && sel.email ? ' e enviar' : ''}</button>}
                  {canEdit && sel.status === 'APROVADA' && <button className="btn sm soft" onClick={() => act(() => api.post(`/prospect/${sel.id}/approve`, { approved: false }), 'Aprovação retirada.', () => { setSel(null); run.reload(); })}>Retirar aprovação</button>}
                  {canEdit && sel.status !== 'DESCARTADO' && <button className="btn sm soft" onClick={() => act(() => api.post(`/prospect/${sel.id}/optout`), 'Empresa removida da prospecção.', () => { setSel(null); run.reload(); })}>Não contactar</button>}
                  <button className="btn sm soft" onClick={() => setSel(null)}>Fechar</button>
                </div>
              </div>
            </div>
          )}
          {wa && <Confirm message={`Enviou a mensagem no WhatsApp a ${wa.name} (${wa.phone})? Ao confirmar, a proposta fica marcada como enviada e entra no CRM.`} label="Sim, enviei"
            onClose={() => setWa(null)} onOk={async () => { await act(() => api.post(`/prospect/${wa.id}/whatsapp-sent`), 'Marcada como enviada por WhatsApp. Oportunidade criada no CRM.', run.reload); setWa(null); }} />}
          {send && <Confirm message={`Enviar a proposta em PDF para ${send.email} (${send.name})?${cfg?.sentToday != null ? ` Envios hoje: ${cfg.sentToday}/${cfg.dailyCap}.` : ''}`} label="Enviar"
            onClose={() => setSend(null)} onOk={async () => { await act(() => api.post(`/prospect/${send.id}/send`), 'Proposta enviada. Oportunidade criada no CRM.', run.reload); setSend(null); }} />}
        </>
      )}</Loader>
    </>
  );
}

export default function Prospect({ user }) {
  const runs = useApi('/prospect/runs');
  const comps = useApi('/companies');
  const cfg = useApi('/prospect/config');
  const act = useAction();
  const toast = useToast();
  const [open, setOpen] = useState(null);
  const [f, setF] = useState({ companyId: '', max: 8 });
  const [nv, setNv] = useState(null); // nicho guardado da empresa escolhida
  const [retry, setRetry] = useState(0);
  const [edit, setEdit] = useState(null); // { niche, location } enquanto o Director-Geral altera
  const [busy, setBusy] = useState(false);
  const w = can(user, 'opportunities');
  const isDG = user.role === 'DIRECTOR_GERAL';
  const c = cfg.data;

  useEffect(() => { if (!f.companyId && comps.data?.length) setF((x) => ({ ...x, companyId: comps.data[0].id })); }, [comps.data]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!f.companyId) return;
    let off = false;
    setNv(null); setEdit(null);
    (async () => {
      try {
        let n = await api.get(`/prospect/companies/${f.companyId}/niche`);
        if (!n.niche && w) { setBusy(true); try { n = await api.post(`/prospect/companies/${f.companyId}/niche/learn`); toast(`Nicho aprendido: ${n.niche}`); } finally { setBusy(false); } }
        if (!off) setNv(n);
      } catch (e) { if (!off) { setNv({ niche: null, error: e.message }); } }
    })();
    return () => { off = true; };
  }, [f.companyId, retry]); // eslint-disable-line react-hooks/exhaustive-deps

  if (open) return <RunView runId={open} canEdit={w} cfg={c} onBack={() => { setOpen(null); runs.reload(); cfg.reload(); }} />;

  const saveNiche = async (e) => {
    e.preventDefault();
    try { const n = await api.put(`/prospect/companies/${f.companyId}/niche`, edit); setNv(n); setEdit(null); toast('Nicho de prospecção actualizado.'); } catch (er) { toast(er.message, true); }
  };
  const start = async (e) => {
    e.preventDefault();
    setBusy(true);
    try { const r = await api.post('/prospect/runs', { companyId: +f.companyId, max: +f.max }); setOpen(r.id); } catch (er) { toast(er.message, true); } finally { setBusy(false); }
  };

  return (
    <>
      <PageHead title="Prospecção com IA" sub="Aprende o nicho da empresa, encontra empresas reais e os seus contactos, escreve as dores e envia propostas em PDF (só depois de aprovadas)" />
      {c && (!c.gemini || !c.smtp) && <div className="errbox" style={{ marginBottom: 14 }}>
        {!c.gemini && 'Sem GEMINI_API_KEY no servidor: as empresas são encontradas, mas sem dores e sugestões de proposta escritas pela IA. '}{!c.smtp && 'Falta configurar SMTP (envio de propostas indisponível).'}</div>}
      {w && nv?.error && !nv.niche && <div className="errbox" style={{ marginBottom: 14 }}>Não foi possível aprender o nicho desta empresa: {nv.error}{' '}
        <button type="button" className="btn soft" onClick={() => setRetry((x) => x + 1)}>Tentar de novo</button>{isDG ? ' Ou clique em "Alterar nicho" para o definir à mão.' : ' Peça ao Director-Geral para o definir.'}</div>}
      {w && (
        <form className="panel" onSubmit={start} style={{ padding: 16, marginBottom: 14, display: 'grid', gap: 10, gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', alignItems: 'end' }}>
          <div className="field"><label>Empresa que opera</label>
            <select value={f.companyId} onChange={(e) => setF({ ...f, companyId: e.target.value })} required>{(comps.data || []).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></div>
          <div className="field"><label>Nicho a prospectar {nv?.source && <small style={{ color: 'var(--muted)' }}>({nv.source === 'AUTO' ? 'aprendido pela IA' : 'definido manualmente'})</small>}</label>
            <input value={nv?.niche ? `${nv.niche} · ${nv.location}` : (busy ? 'A aprender o nicho da empresa…' : 'Sem nicho definido')} readOnly /></div>
          <div className="field"><label>Nº de empresas</label><input type="number" min={3} max={15} value={f.max} onChange={(e) => setF({ ...f, max: e.target.value })} /></div>
          <div style={{ display: 'flex', gap: 6 }}>
            {isDG && f.companyId && <button type="button" className="btn soft" disabled={busy} onClick={() => setEdit({ niche: nv?.niche || '', location: nv?.location || '' })}>Alterar nicho</button>}
            <button className="btn" disabled={busy || !nv?.niche}>{busy ? 'A iniciar…' : 'Pesquisar'}</button>
          </div>
        </form>
      )}
      {edit && isDG && (
        <form className="panel" onSubmit={saveNiche} style={{ padding: 16, marginBottom: 14, display: 'grid', gap: 10, gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', alignItems: 'end' }}>
          <div className="field"><label>Novo nicho de prospecção</label><input value={edit.niche} onChange={(e) => setEdit({ ...edit, niche: e.target.value })} placeholder="ex.: construção civil" required minLength={2} /></div>
          <div className="field"><label>Cidade / País</label><input value={edit.location} onChange={(e) => setEdit({ ...edit, location: e.target.value })} required minLength={2} /></div>
          <div style={{ display: 'flex', gap: 6 }}><button className="btn">Guardar</button><button type="button" className="btn soft" onClick={() => setEdit(null)}>Cancelar</button></div>
          <small style={{ gridColumn: '1/-1', color: 'var(--muted)' }}>Depois de guardado, a IA deixa de alterar o nicho desta empresa. A alteração fica registada.</small>
        </form>
      )}
      {c && (
        <div className="panel" style={{ padding: 12, marginBottom: 14, display: 'flex', gap: 16, alignItems: 'center', flexWrap: 'wrap' }}>
          <span>Pesquisas hoje: <strong>{c.runsToday}/{c.runsPerDay}</strong></span>
          {isDG && <label style={{ display: 'flex', gap: 6, alignItems: 'center' }}>Limite diário de pesquisas
            <input type="number" min={1} max={20} defaultValue={c.runsPerDay} key={c.runsPerDay} style={{ width: 64 }} onBlur={(e) => { const v = +e.target.value; if (v >= 1 && v <= 20 && v !== c.runsPerDay) act(() => api.put('/prospect/config', { runsPerDay: v }), 'Limite de pesquisas actualizado.', cfg.reload); }} /></label>}
          <span>Envios hoje: <strong>{c.sentToday}/{c.dailyCap}</strong></span>
          <label style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
            <input type="checkbox" checked={c.autoSend} disabled={!isDG} onChange={(e) => act(() => api.put('/prospect/config', { autoSend: e.target.checked }), e.target.checked ? 'Envio automático ligado.' : 'Envio automático desligado.', cfg.reload)} />
            Ao aprovar uma proposta, enviá-la logo (só empresas com e-mail). Nada é enviado sem aprovação.</label>
          {!isDG && <small style={{ color: 'var(--muted)' }}>Só o Director-Geral altera.</small>}
        </div>
      )}
      <div className="panel">
        <div className="hd"><h3>Pesquisas</h3></div>
        <div style={{ padding: '0 16px 8px', color: 'var(--muted)', fontSize: 12 }}>Dados de empresas: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">colaboradores do OpenStreetMap</a> (licença ODbL), e os sites das próprias empresas.</div>
        <Loader state={runs}>{(rows) => (
          <table>
            <thead><tr><th>Data</th><th>Empresa</th><th>Nicho</th><th>Local</th><th>Empresas</th><th>Estado</th><th /></tr></thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.id}><td>{String(r.createdAt).slice(0, 10)}</td><td>{r.company.name}</td><td>{r.niche}</td><td>{r.location}</td><td>{r._count.prospects}</td>
                  <td><Tag kind={r.status === 'CONCLUIDA' ? 'green' : r.status === 'FALHOU' ? 'red' : 'amber'}>{r.status === 'A_CORRER' ? 'A correr' : r.status === 'CONCLUIDA' ? 'Concluída' : 'Falhou'}</Tag></td>
                  <td><button className="btn sm soft" onClick={() => setOpen(r.id)}>Abrir</button></td></tr>
              ))}
              {!rows.length && <tr><td colSpan={7}>Ainda sem pesquisas.</td></tr>}
            </tbody>
          </table>
        )}</Loader>
      </div>
    </>
  );
}
