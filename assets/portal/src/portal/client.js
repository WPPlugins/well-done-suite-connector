/*
 * Talks to the customer portal API (`/v1/p/<tenant>/…`).
 *
 * Two ways in, kept apart:
 *  - the hosted portal (portal.welldonesuite.com, or a business's own domain) is signed in by a
 *    first-party device cookie. Every call goes to the SAME origin's `/api/…`, which the portal worker
 *    passes to the API. The cookie is HttpOnly: this file never reads it, never writes it, and never
 *    keeps a token of any kind in storage.
 *  - the WordPress shop page and the console's preview have a bearer token the API still accepts for
 *    them (the shop's handoff, the console's preview token). It lives in memory for as long as the page
 *    does, and the calls go cross-origin with no cookies.
 */

export class PortalError extends Error {
  constructor(message, status, body = {}) {
    super(message);
    this.status = status;
    this.body = body && typeof body === 'object' ? body : {};
    /** The API's own word for what went wrong (`link_invalid`, `check_failed`, …), or ''. */
    this.code = typeof this.body.code === 'string' ? this.body.code : '';
  }
}

const OFFLINE = 'Could not reach the portal. Check your connection and try again.';

/**
 * `base` is '/api' for the hosted portal (same origin) and the API's own address for the shop page and
 * the console preview. `token` is a bearer for the last two; without one the device cookie is used.
 */
export function createPortalClient({ base, tenantId, token = '' }) {
  const root = `${String(base).replace(/\/+$/, '')}/v1/p/${encodeURIComponent(tenantId)}`;
  let bearer = token;
  let heldListener = null;

  /**
   * A shop session that has not passed the quick check is refused everything but the check, and the API says so
   * (`held: true`). Whoever is showing the account is told, so it can show the check instead of an error.
   */
  function heldBy(res, data) {
    if (res.status === 403 && data && data.held === true && heldListener) heldListener();
  }

  async function request(path, { method = 'GET', body } = {}) {
    try {
      return await fetch(`${root}${path}`, {
        method,
        // A bearer is the whole credential; the cookie is only ever sent to the page's own origin.
        credentials: bearer ? 'omit' : 'same-origin',
        headers: {
          ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
          ...(bearer ? { Authorization: `Bearer ${bearer}` } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
      });
    } catch {
      throw new PortalError(OFFLINE, 0);
    }
  }

  async function call(path, options) {
    const res = await request(path, options);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      heldBy(res, data);
      throw new PortalError((data && data.error) || `Something went wrong (${res.status}).`, res.status, data);
    }
    return data;
  }

  const id = (value) => encodeURIComponent(value);

  /** A file's bytes, with the same credentials as every other call; a refusal comes back as the API's own JSON. */
  async function fileBlob(path) {
    const res = await request(path);
    if (!res.ok) {
      const data = await res.json().catch(() => ({}));
      heldBy(res, data);
      throw new PortalError((data && data.error) || `Something went wrong (${res.status}).`, res.status, data);
    }
    return res.blob();
  }

  return {
    get mode() { return bearer ? 'bearer' : 'cookie'; },
    adopt(session) { bearer = session && session.token ? session.token : ''; },
    /** Called when the API refuses a call because the shop session holds no pass yet. Returns a function that stops listening. */
    onHeld(listener) {
      heldListener = typeof listener === 'function' ? listener : null;
      return () => { if (heldListener === listener) heldListener = null; };
    },
    config: () => call('/config'),
    /** Spends nothing: the same link opens the portal again until it expires or the business replaces it. */
    openLink: (linkToken, { switchTo = false } = {}) => call('/auth/link', { method: 'POST', body: switchTo ? { token: linkToken, switch: true } : { token: linkToken } }),
    /** "Get a new link by e-mail": the same answer whoever asks, and nothing is revoked. */
    askForLink: (email, name) => call('/auth/magic', { method: 'POST', body: name ? { email, name } : { email } }),
    handoff: (handoffToken) => call('/auth/wp-handoff', { method: 'POST', body: { token: handoffToken } }),
    logout: () => call('/auth/logout', { method: 'POST' }).catch(() => null),
    me: () => call('/me'),
    devices: () => call('/me/devices'),
    removeDevice: (deviceId) => call(`/me/devices/${id(deviceId)}`, { method: 'DELETE' }),
    check: (answer) => call('/me/check', { method: 'POST', body: { answer } }),
    updateProfile: (changes) => call('/me/profile', { method: 'PATCH', body: changes }),
    openTicket: (subject, message) => call('/me/tickets', { method: 'POST', body: { subject, message } }),
    reply: (ticketId, message) => call(`/me/tickets/${id(ticketId)}/messages`, { method: 'POST', body: { message } }),
    acceptQuote: (quoteId) => call(`/me/quotes/${id(quoteId)}/accept`, { method: 'POST' }),
    declineQuote: (quoteId, reason) => call(`/me/quotes/${id(quoteId)}/decline`, { method: 'POST', body: { reason } }),
    documents: () => call('/me/documents'),
    bookingSlots: (bookingId) => call(`/me/bookings/${id(bookingId)}/slots`),
    moveBooking: (bookingId, startsAt) => call(`/me/bookings/${id(bookingId)}/move`, { method: 'POST', body: { starts_at: startsAt } }),
    cancelBooking: (bookingId) => call(`/me/bookings/${id(bookingId)}/cancel`, { method: 'POST' }),
    /**
     * Where a file or a PDF is, for a cookie session: a plain link to the portal's own /api path opens it, and no
     * token is in the address. A bearer session (the shop, the console preview) cannot put a header on a link,
     * so it fetches the file and keeps the bytes (`fileBlob`).
     */
    documentUrl: (documentId) => `${root}/me/documents/${id(documentId)}`,
    pdfUrl: (kind, recordId) => `${root}/me/${kind === 'invoice' ? 'invoices' : 'quotes'}/${id(recordId)}/pdf`,
    fileBlob,
    documentBlob: (documentId) => fileBlob(`/me/documents/${id(documentId)}`),
    pdfBlob: (kind, recordId) => fileBlob(`/me/${kind === 'invoice' ? 'invoices' : 'quotes'}/${id(recordId)}/pdf`),
  };
}

/** Which business lives at this address. Public, so it carries no credentials. */
export async function resolvePortal(base, { tenant, host, path = '' }) {
  const query = tenant ? `tenant=${encodeURIComponent(tenant)}` : `host=${encodeURIComponent(host)}&path=${encodeURIComponent(path)}`;
  let res;
  try {
    res = await fetch(`${String(base).replace(/\/+$/, '')}/v1/p/resolve?${query}`, { credentials: 'omit' });
  } catch {
    throw new PortalError(OFFLINE, 0);
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new PortalError(data.error || 'No customer portal lives at this address.', res.status, data);
  return data;
}

/**
 * Before the personal link, the hosted portal kept a 14-day bearer in localStorage under this name.
 * Nothing reads it any more; a customer who has one is cleaned up here. This only ever removes.
 */
export function forgetOldToken(tenantId) {
  try { window.localStorage.removeItem(`wds-portal:${tenantId}`); } catch { /* storage is blocked: nothing to clean */ }
}
