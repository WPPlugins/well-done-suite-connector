/*
 * The customer portal inside a connected WordPress shop's My Account page.
 *
 * Built into wds-connector/assets/portal/ and shipped with the plugin, never loaded from elsewhere.
 * WordPress owns sign-in, registration and passwords: a signed-in shop customer is handed to the
 * portal with a short-lived token the plugin signs (fetched over the plugin's REST route, so it never
 * sits in cached HTML). The portal then calls the API cross-origin with the bearer it gets back, which
 * lives in memory for as long as the page does: this build has no cookie and writes nothing to storage.
 * Settings come from `window.welldosuPortal`, printed by the plugin.
 */
import React, { useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Button } from '../v2/ui/Button.jsx';
import { Field } from '../v2/ui/Field.jsx';
import { PortalNotice } from '../v2/templates/PortalEntry.jsx';
import { createPortalClient } from './client.js';
import { brandOf } from './model.js';
import { PortalView } from './PortalApp.jsx';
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
  const brand = brandOf(config);
  const [tab, setTab] = useState('login');
  const [username, setUsername] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [done, setDone] = useState('');

  const submit = async (event) => {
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

  if (done) return <PortalNotice brand={brand} title={brand.name} line={done} powered={config.powered_by !== false && !config.white_label}/>;
  return (
    <PortalNotice brand={brand} title={brand.name} line="Sign in to see your orders, quotes, invoices and messages." powered={config.powered_by !== false && !config.white_label}>
      {cfg.canRegister ? (
        <p className="v2-sentence">
          <Button kind={tab === 'login' ? 'secondary' : 'text'} onClick={() => setTab('login')}>Sign in</Button>
          <Button kind={tab === 'register' ? 'secondary' : 'text'} onClick={() => setTab('register')}>Create account</Button>
        </p>
      ) : null}
      <form className="v2-portal-form" onSubmit={submit}>
        {tab === 'login' ? (
          <>
            <Field label="E-mail or username"><input autoComplete="username" required value={username} onChange={(e) => setUsername(e.target.value)}/></Field>
            <Field label="Password"><input type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)}/></Field>
            <label className="v2-portal-check"><input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)}/> Keep me signed in</label>
          </>
        ) : (
          <>
            <Field label="E-mail"><input type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)}/></Field>
            {!cfg.generatePassword ? <Field label="Password"><input type="password" autoComplete="new-password" required value={password} onChange={(e) => setPassword(e.target.value)}/></Field> : null}
          </>
        )}
        {error ? <p className="v2-sentence is-error" role="alert">{error}</p> : null}
        <Button big disabled={busy} onClick={submit}>{busy ? 'One moment…' : tab === 'login' ? 'Sign in' : 'Create account'}</Button>
      </form>
      {tab === 'login' && cfg.lostPasswordUrl ? <p className="v2-row-meta"><a className="v2-portal-link" href={cfg.lostPasswordUrl}>Forgot your password?</a></p> : null}
      {tab === 'register' && cfg.generatePassword ? <p className="v2-row-meta">We e-mail you a link to set your password.</p> : null}
      {/* WooCommerce's own registration privacy text, already sanitised by the plugin (wp_kses_post). */}
      {tab === 'register' && cfg.privacyNote ? <p className="v2-row-meta" dangerouslySetInnerHTML={{ __html: cfg.privacyNote }}/> : null}
    </PortalNotice>
  );
}

function ShopPortal({ cfg }) {
  const [state, setState] = useState({ phase: cfg.loggedIn ? 'loading' : 'signin' });

  const boot = useCallback(async () => {
    if (!cfg.loggedIn) return;
    setState({ phase: 'loading' });
    try {
      const { token } = await wpRest(cfg, 'handoff');
      const client = createPortalClient({ base: cfg.apiBase, tenantId: cfg.tenantId });
      client.adopt(await client.handoff(token));
      setState({ phase: 'portal', client });
    } catch (err) {
      setState({ phase: 'error', message: err.message });
    }
  }, [cfg]);

  useEffect(() => { void boot(); }, [boot]);

  const brand = brandOf(cfg.config);
  if (state.phase === 'signin') return <WpSignIn cfg={cfg}/>;
  if (state.phase === 'loading') return <div className="wds-v2 wds-portal-v2" aria-busy="true"/>;
  if (state.phase === 'error') {
    return (
      <PortalNotice brand={brand} title={brand.name} line={`Your account could not be loaded just now. ${state.message}`} powered={false}>
        {cfg.classicUrl ? <p className="v2-row-meta"><a className="v2-portal-link" href={cfg.classicUrl}>Open the standard account page</a></p> : null}
        {cfg.logoutUrl ? <p className="v2-row-meta"><a className="v2-portal-link" href={cfg.logoutUrl}>Sign out</a></p> : null}
      </PortalNotice>
    );
  }
  return (
    <PortalView
      config={cfg.config}
      client={state.client}
      mode="embed"
      links={Array.isArray(cfg.links) ? cfg.links : []}
      classicUrl={typeof cfg.classicUrl === 'string' ? cfg.classicUrl : ''}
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
