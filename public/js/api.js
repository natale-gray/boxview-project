const localDevelopment = ['localhost', '127.0.0.1'].includes(location.hostname);

export function apiUrl(path){
    return localDevelopment
    ? '/api' + path
    : new URL('../../php/api.php/api' + path, import.meta.url).href;
}

export async function api(path, opts = {}) {
  const res = await fetch(apiUrl(path), { headers: { 'Content-Type': 'application/json' }, ...opts });
  const body = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(body.error || res.statusText);
  return body;
}

export const send = (method, data) => ({ method, body: JSON.stringify(data) });