const KEY = 'marksuite_token';
let token = null;
try { token = localStorage.getItem(KEY); } catch { /* storage indisponível */ }

export const getToken = () => token;
export function setToken(t) {
  token = t;
  try { t ? localStorage.setItem(KEY, t) : localStorage.removeItem(KEY); } catch { /* ignorar */ }
}

async function request(method, path, body) {
  const res = await fetch(`${import.meta.env.VITE_API_URL || ''}/api${path}`, {
    method,
    headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (res.status === 204) return null;
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401 && path !== '/auth/login' && path !== '/auth/register') window.dispatchEvent(new Event('marksuite:logout'));
    throw Object.assign(new Error(data.error || `Erro ${res.status}`), { data, status: res.status });
  }
  return data;
}

async function download(path, filename) {
  const res = await fetch(`${import.meta.env.VITE_API_URL || ''}/api${path}`, { headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) } });
  if (!res.ok) {
    const data = await res.json().catch(() => ({}));
    throw new Error(data.error || data.message || `Erro ${res.status}`);
  }
  const url = URL.createObjectURL(await res.blob());
  Object.assign(document.createElement('a'), { href: url, download: filename }).click();
  URL.revokeObjectURL(url);
  return true;
}

// A janela abre logo (no clique) para o navegador não a bloquear; o documento chega depois.
async function print(path) {
  const w = window.open('', '_blank');
  if (!w) throw new Error('Permita janelas pop-up para imprimir.');
  try {
    const { html } = await request('GET', path);
    w.document.write(html);
    w.document.close();
    w.focus();
    w.print();
  } catch (e) { w.close(); throw e; }
  return true;
}

export const api = {
  print,
  download,
  get: (p) => request('GET', p),
  post: (p, b = {}) => request('POST', p, b),
  put: (p, b) => request('PUT', p, b),
  patch: (p, b = {}) => request('PATCH', p, b),
  del: (p) => request('DELETE', p),
};
