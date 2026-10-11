/*
 * The customer portal inside a connected WordPress shop's My Account page.
 *
 * Built into wds-connector/assets/portal/ and shipped with the plugin, never loaded from elsewhere.
 * WordPress owns sign-in, registration and passwords: a signed-in shop customer is handed to the
 * portal with a short-lived token the plugin signs (fetched over the plugin's REST route, so it never
 * sits in cached HTML). Settings come from `window.welldosuPortal`, printed by the plugin.
 */
import React, { useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { createPortalClient } from './client.js';
import { PortalCard, PortalView } from './PortalApp.jsx';
import '../wds/client-portal.css';
import './portal.css';

async function wpRest(cfg, route, body) {
  let res;
  try {
    res = await fetch(`${cfg.restUrl}${route}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
      body: JSON.stringify(body || {}),
    });
  } catch {
    throw new Error(cfg.i18n?.offline || 'Could not reach the shop. Check your connection and try again.');
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.message || data.error || `Something went wrong (${res.status}).`);
  return data;
}

function WpSignIn({ cfg }) {
  const config = cfg.config;
  const accent = config.brand?.accent || '#0667CD';
  const [tab, setTab] = useState('login');
  const [username, setUsername] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [done, setDone] = useState('');

  const submit = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    try {
      if (tab === 'login') {
        await wpRest(cfg, 'login', { username, password, remember });
        window.location.reload();
        return;
      }
      const res = await wpRest(cfg, 'register', { email, password: cfg.generatePassword ? '' : password });
      if (res.signed_in) { window.location.reload(); return; }
      setDone(res.message || 'Your account is ready. Check your e-mail to set a password.');
    } catch (err) { setError(err.message); }
    finally { setBusy(false); }
  };

  if (done) return <PortalCard config={config} title={config.name} line={done}/>;
  return (
    <PortalCard config={config} title={config.name} line="Sign in to see your orders, quotes, invoices and messages.">
      {cfg.canRegister ? (
        <div className="wds-cp-entry-tabs" role="tablist">
          <button type="button" role="tab" className={tab === 'login' ? 'is-on' : ''} onClick={() => setTab('login')}>Sign in</button>
          <button type="button" role="tab" className={tab === 'register' ? 'is-on' : ''} onClick={() => setTab('register')}>Create account</button>
        </div>
      ) : null}
      <form onSubmit={submit}>
        {tab === 'login' ? (
          <>
            <label>E-mail or username<input autoComplete="username" required value={username} onChange={e => setUsername(e.target.value)}/></label>
            <label>Password<input type="password" autoComplete="current-password" required value={password} onChange={e => setPassword(e.target.value)}/></label>
            <label className="wds-portal-check"><input type="checkbox" checked={remember} onChange={e => setRemember(e.target.checked)}/> Keep me signed in</label>
          </>
        ) : (
          <>
            <label>E-mail<input type="email" autoComplete="email" required value={email} onChange={e => setEmail(e.target.value)}/></label>
            {!cfg.generatePassword ? <label>Password<input type="password" autoComplete="new-password" required value={password} onChange={e => setPassword(e.target.value)}/></label> : null}
          </>
        )}
        {error ? <p className="wds-cp-err">{error}</p> : null}
        <button type="submit" className="wds-cp-entry-cta" style={{ background: accent }} disabled={busy}>
          {busy ? 'One moment…' : tab === 'login' ? 'Sign in' : 'Create account'}
        </button>
      </form>
      {tab === 'login' && cfg.lostPasswordUrl ? <p className="note"><a href={cfg.lostPasswordUrl}>Forgot your password?</a></p> : null}
      {tab === 'register' && cfg.generatePassword ? <p className="note">We e-mail you a link to set your password.</p> : null}
      {/* WooCommerce's own registration privacy text, already sanitised by the plugin (wp_kses_post). */}
      {tab === 'register' && cfg.privacyNote ? <p className="note" dangerouslySetInnerHTML={{ __html: cfg.privacyNote }}/> : null}
    </PortalCard>
  );
}

function ShopPortal({ cfg }) {
  const [state, setState] = useState({ phase: cfg.loggedIn ? 'loading' : 'signin' });

  const boot = useCallback(async () => {
    if (!cfg.loggedIn) return;
    setState({ phase: 'loading' });
    try {
      const { token } = await wpRest(cfg, 'handoff');
      const client = createPortalClient({ apiBase: cfg.apiBase, tenantId: cfg.tenantId });
      client.adopt(await client.handoff(token), 'none');
      setState({ phase: 'portal', client });
    } catch (err) {
      setState({ phase: 'error', message: err.message });
    }
  }, [cfg]);

  useEffect(() => { void boot(); }, [boot]);

  if (state.phase === 'signin') return <WpSignIn cfg={cfg}/>;
  if (state.phase === 'loading') return <div className="wds-portal-loading" aria-busy="true"/>;
  if (state.phase === 'error') {
    return (
      <PortalCard config={cfg.config} title={cfg.config.name} line={`Your account could not be loaded just now. ${state.message}`}>
        {cfg.classicUrl ? <p className="note"><a href={cfg.classicUrl}>Open the standard account page</a></p> : null}
        {cfg.logoutUrl ? <p className="note"><a href={cfg.logoutUrl}>Sign out</a></p> : null}
      </PortalCard>
    );
  }
  return (
    <PortalView
      config={cfg.config}
      client={state.client}
      links={Array.isArray(cfg.links) ? cfg.links : []}
      signOut={cfg.logoutUrl ? () => { window.location.href = cfg.logoutUrl; } : undefined}
      onSessionLost={boot}
    />
  );
}

const cfg = window.welldosuPortal;
const mount = document.getElementById('wds-portal-root');
if (cfg && mount && cfg.config) {
  mount.classList.add('wds-portal-embed');
  createRoot(mount).render(<ShopPortal cfg={cfg}/>);
}
