/*
 * Talks to the customer portal API (`/v1/p/<tenant>/…`). A portal session is a bearer token for one
 * customer of one business; it never carries a console session.
 */

export class PortalError extends Error {
  constructor(message, status) {
    super(message);
    this.status = status;
  }
}

const memory = new Map();
const safeStorage = kind => {
  try {
    const store = window[kind];
    const probe = '__wds_portal__';
    store.setItem(probe, '1');
    store.removeItem(probe);
    return store;
  } catch {
    return { getItem: k => memory.get(k) ?? null, setItem: (k, v) => memory.set(k, v), removeItem: k => memory.delete(k) };
  }
};

/**
 * `persist`: 'local' keeps a magic-link session across visits, 'none' keeps it in memory only
 * (console previews and the WordPress handoff, which is renewed on every page load).
 */
export function createPortalClient({ apiBase, tenantId }) {
  const base = `${String(apiBase).replace(/\/+$/, '')}/v1/p/${encodeURIComponent(tenantId)}`;
  const key = `wds-portal:${tenantId}`;
  const local = safeStorage('localStorage');
  let token = '';
  let persisted = false;

  try {
    const saved = JSON.parse(local.getItem(key) || 'null');
    if (saved?.token && (!saved.expires_at || new Date(saved.expires_at) > new Date())) {
      token = saved.token;
      persisted = true;
    }
  } catch { /* nothing saved */ }

  async function call(path, { method = 'GET', body } = {}) {
    let res;
    try {
      res = await fetch(`${base}${path}`, {
        method,
        headers: {
          ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
      });
    } catch {
      throw new PortalError('Could not reach the portal. Check your connection and try again.', 0);
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new PortalError(data.error || `Something went wrong (${res.status}).`, res.status);
    return data;
  }

  return {
    get token() { return token; },
    get persisted() { return persisted; },
    adopt(session, persist = 'none') {
      token = session.token;
      persisted = persist === 'local';
      if (persisted) local.setItem(key, JSON.stringify({ token, expires_at: session.expires_at }));
    },
    forget() {
      token = '';
      persisted = false;
      local.removeItem(key);
    },
    config: () => call('/config'),
    askForLink: (email, name, returnTo) => call('/auth/magic', { method: 'POST', body: { email, name, return_to: returnTo } }),
    verify: linkToken => call('/auth/verify', { method: 'POST', body: { token: linkToken } }),
    handoff: handoffToken => call('/auth/wp-handoff', { method: 'POST', body: { token: handoffToken } }),
    logout: () => call('/auth/logout', { method: 'POST' }).catch(() => null),
    me: () => call('/me'),
    openTicket: (subject, message) => call('/me/tickets', { method: 'POST', body: { subject, message } }),
    reply: (ticketId, message) => call(`/me/tickets/${encodeURIComponent(ticketId)}/messages`, { method: 'POST', body: { message } }),
    acceptQuote: quoteId => call(`/me/quotes/${encodeURIComponent(quoteId)}/accept`, { method: 'POST' }),
  };
}

export async function resolvePortal(apiBase, { tenant, host, path = '' }) {
  const query = tenant
    ? `tenant=${encodeURIComponent(tenant)}`
    : `host=${encodeURIComponent(host)}&path=${encodeURIComponent(path)}`;
  let res;
  try {
    res = await fetch(`${String(apiBase).replace(/\/+$/, '')}/v1/p/resolve?${query}`);
  } catch {
    throw new PortalError('Could not reach the portal. Check your connection and try again.', 0);
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new PortalError(data.error || 'No customer portal lives at this address.', res.status);
  return data;
}
