import React, { useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { Field } from '../ui/Field.jsx';
import { Sentence } from '../ui/Value.jsx';
import { useAction } from './portal-action.js';
import { PortalFrame, PortalMark, PoweredBy, SAMPLE_BRAND, telHref } from './PortalFrame.jsx';

/** A plain page in the business's name: a notice, an error, a question. No navigation, nothing behind it. */
export function PortalNotice({ brand = SAMPLE_BRAND, title, line, children, powered = true, dark = false }) {
  return <PortalFrame dark={dark}>
    <header className="v2-portal-bar">
      <PortalMark brand={brand}/>
      <span className="who"><b>{brand.name}</b></span>
    </header>
    <h1 className="v2-title">{title}</h1>
    {line ? <Sentence>{line}</Sentence> : null}
    {children}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}

const WORDS = {
  invalid: { title: 'This link has expired or is not valid', line: 'A link works for 30 days. Ask for a new one and we’ll e-mail it to you.' },
  bare: { title: 'Your account opens from your link', line: (name) => `Use the link in the last e-mail or PDF from ${name}. Lost it? Ask for a new one and we’ll e-mail it to you.` },
  signedout: { title: 'You’re signed out here', line: 'Open the link in your e-mail to come back, or ask for a new one.' },
  rate: { title: 'Too many tries', line: 'Wait a few minutes, then ask for a new link.' },
};

/**
 * The one page a link that did not open lands on, whatever the reason: expired, revoked, unknown or
 * another business's. It never says which, and asking for a new link gets the same answer for every
 * address, so the form can't be used to find out who is a customer.
 */
export function PortalExpired({ brand = SAMPLE_BRAND, variant = 'invalid', line, magic = true, selfSignup = false, onAsk, powered = true, dark = false }) {
  const [asking, setAsking] = useState(false);
  const [email, setEmail] = useState('');
  const [name, setName] = useState('');
  const ask = useAction(onAsk);
  const words = WORDS[variant] || WORDS.invalid;
  const call = telHref(brand.phone);
  const body = line || (typeof words.line === 'function' ? words.line(brand.name) : words.line);

  async function send(event) {
    event.preventDefault();
    if (email.trim()) await ask.run(email.trim(), name.trim());
  }

  return <PortalNotice brand={brand} title={words.title} line={body} powered={powered} dark={dark}>
    {!magic ? <Sentence>Ask {brand.name} for a new link{brand.phone ? <>: {call ? <a className="v2-portal-link v2-mono" href={call}>{brand.phone}</a> : <span className="v2-mono">{brand.phone}</span>}</> : '.'}</Sentence> : null}
    {magic && ask.done ? <>
      <Sentence>{(ask.done && ask.done.message) || 'If that address is one we know, a link is on its way.'}</Sentence>
      <p className="v2-row-meta">It can take a minute. Check your spam folder too.</p>
    </> : null}
    {magic && !ask.done && !asking ? <Button big onClick={() => setAsking(true)}>Get a new link by e-mail</Button> : null}
    {magic && !ask.done && asking ? <form className="v2-portal-form" onSubmit={send}>
      <Field label="Your e-mail address"><input type="email" autoComplete="email" required value={email} onChange={(event) => setEmail(event.target.value)}/></Field>
      {selfSignup ? <Field label="Your name (new customers)"><input autoComplete="name" value={name} onChange={(event) => setName(event.target.value)}/></Field> : null}
      <Button big disabled={ask.busy || !email.trim()} onClick={send}>{ask.busy ? 'Sending…' : 'Send me a link'}</Button>
      {ask.error ? <p className="v2-sentence is-error" role="alert">{ask.error}</p> : null}
    </form> : null}
  </PortalNotice>;
}

/**
 * This browser already holds a different person's portal, and the link just opened is for someone else.
 * Nothing changes until they say so.
 */
export function PortalSwitch({ brand = SAMPLE_BRAND, current = 'Sarah', incoming = 'J…', onSwitch, onStay, powered = true, dark = false }) {
  const swap = useAction(onSwitch);
  return <PortalNotice brand={brand} title={`This link is for ${incoming} — switch from ${current}?`}
    line={`Switching signs ${current} out on this device and opens the portal for the person this link is for.`} powered={powered} dark={dark}>
    <Button big disabled={swap.busy} onClick={() => swap.run()}>{swap.busy ? 'Switching…' : 'Switch'}</Button>
    <Button kind="text" disabled={swap.busy} onClick={() => { if (onStay) onStay(); }}>Stay as {current}</Button>
    {swap.error ? <p className="v2-sentence is-error" role="alert">{swap.error}</p> : null}
  </PortalNotice>;
}
