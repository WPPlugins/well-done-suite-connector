import React, { useState } from 'react';
import { Avatar } from '../ui/Avatar.jsx';
import { Button } from '../ui/Button.jsx';
import { Field } from '../ui/Field.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { PortalBack, PortalFrame, PortalMark, PoweredBy, PreviewLine, SAMPLE_BRAND, Waiting, telHref } from './PortalFrame.jsx';

/**
 * How a customer gets in, and the places it is open. Removing one forgets that one.
 *
 * The dev preview passes `devices` and `onChange` (a list in, a shorter list out). The live portal passes
 * `onRemove(device)` and `onSignOut()` and the rest of the real state; this device is a row of its own
 * whose button signs out here.
 */
export function PortalAccess({
  brand = SAMPLE_BRAND,
  business,
  rememberDays = 180,
  thisDevice = 'iPhone',
  devices = [],
  devicesState = 'ready',
  onRetry,
  onChange,
  onRemove,
  onSignOut,
  onAskNewLink,
  onChangeDetails,
  onBack,
  person = { name: 'Sarah Hargreaves', email: 'sarah@hargreaves-ltd.co.uk', initials: 'SH' },
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
}) {
  const [error, setError] = useState('');
  const [busyId, setBusyId] = useState('');
  const name = business ?? brand.name;
  const shown = { ...brand, name };

  async function remove(device) {
    setError('');
    if (!onRemove) { if (onChange) onChange(devices.filter((item) => item.id !== device.id)); return; }
    setBusyId(device.id);
    try {
      const out = await onRemove(device);
      if (out && out.error) setError(out.error);
    } catch (failure) {
      setError((failure && failure.message) || 'Couldn’t remove that. Try again.');
    } finally {
      setBusyId('');
    }
  }

  return <PortalFrame dark={dark}>
    <PortalBack brand={shown} href="#portal-preview" onBack={onBack}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">How you get in</h1>
    <Sentence>Every e-mail, PDF and text from {name} carries your own link. It opens your account straight away, with no password or code.</Sentence>
    <Sentence>This {thisDevice} is remembered for <span className="v2-mono">{rememberDays}</span> days, so next time the portal just opens. Changing your contact details asks one quick question first.</Sentence>
    <section>
      <SectionLabel count={devicesState === 'ready' ? devices.length : undefined}>Where it is open</SectionLabel>
      {devicesState === 'ready' ? devices.map((device) => <div key={device.id} className="v2-portal-row">
        <span><b>{device.label}</b>{device.meta ? <span>{device.meta}</span> : null}</span>
        {device.current && onSignOut
          ? <Button kind="secondary" disabled={readOnly} onClick={onSignOut}>Sign out here</Button>
          : <Button kind="secondary" disabled={readOnly || busyId === device.id} onClick={() => remove(device)}>Remove</Button>}
      </div>) : null}
      {devicesState === 'ready' && !devices.length ? <p className="v2-sentence">Nowhere now. The next link from {name} opens it again.</p> : null}
      <Waiting state={devicesState} what="your devices" onRetry={onRetry}/>
      {error ? <p className="v2-sentence is-error" role="alert">{error}</p> : null}
    </section>
    <Sentence>If someone else got your link, ask {name} for a new one. The old link stops working at once.</Sentence>
    <Button kind="text" onClick={() => { if (onAskNewLink) onAskNewLink(); }}>Ask for a new link</Button>
    <section>
      <SectionLabel>Your details</SectionLabel>
      <div className="v2-portal-row">
        <Avatar initials={person.initials} size={36} label={person.name || person.email}/>
        <span><b>{person.name || person.email}</b>{person.name && person.email ? <span>{person.email}</span> : null}</span>
        <Button kind="secondary" onClick={() => { if (onChangeDetails) onChangeDetails(); else location.hash = '#portal-check'; }}>Change</Button>
      </div>
    </section>
    <PoweredBy show={powered}/>
  </PortalFrame>;
}

const PURPOSE = {
  details: 'Before your contact details change',
  see: 'Before your details show',
  document: 'Before this document opens',
  // A shop session whose address the shop did not prove: nothing opens until the question is answered.
  open: 'Before your account opens',
};

const QUESTION = {
  postcode: { label: 'What is the postcode we have on file for you?', input: { autoCapitalize: 'characters', maxLength: 12 } },
  phone_last4: { label: 'What are the last four digits of your phone number?', input: { inputMode: 'numeric', maxLength: 4 } },
};

/**
 * One question, asked only before a private document or a change of details.
 * The answer is never written on the page: what is said back is only how many tries are left.
 *
 * `leave` ({ href, label }) is the way out of the check that comes before the account (`purpose="open"`), which has no screen to go back to.
 * Without `onCheck` this is the dev preview, which compares against `expected`. The live portal passes
 * `onCheck(answer)` and reads `{ ok }`, `{ wrong, remaining, locked }`, `{ locked, untilNewLink, minutes }`,
 * `{ noAnswer }` or `{ error }` back.
 */
export function PortalCheck({
  brand = SAMPLE_BRAND,
  expected,
  phone,
  question = 'postcode',
  hint = 'The site at Otley.',
  purpose = 'details',
  noAnswer = false,
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  leave = null,
  onCheck,
  onPassed,
  onCancel,
}) {
  const [value, setValue] = useState('');
  const [wrong, setWrong] = useState(0);
  const [passed, setPassed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [said, setSaid] = useState('');
  const [lock, setLock] = useState(false);
  const number = phone ?? brand.phone;
  const call = telHref(number);
  const ask = QUESTION[question] || QUESTION.postcode;
  const locked = lock || (!onCheck && wrong >= 5);
  // The check that comes before the account: there is no screen to go back to, and it guards everything, not two things.
  const opening = purpose === 'open';

  const offer = (out) => {
    if (out.ok) { setPassed(true); setSaid(''); if (onPassed) onPassed(); return; }
    if (out.noAnswer) { setSaid(`There’s nothing on file to check against. Call ${brand.name} to ${opening ? 'open your account' : 'change your details'}.`); return; }
    if (out.locked) {
      setLock(true);
      setSaid(out.untilNewLink
        ? `The check is locked until ${brand.name} sends you a new link.${number ? ` Call them on ${number}.` : ''}`
        : `The check waits${out.minutes ? ` for ${out.minutes} ${out.minutes === 1 ? 'minute' : 'minutes'}` : ' for a while'}. Try again then.`);
      return;
    }
    if (out.wrong) {
      if (out.lock) setLock(true);
      setSaid(out.lock
        ? `That isn’t the answer we have on file. The check waits an hour now.${number ? ` If it wasn’t you, call ${brand.name} on ${number}.` : ''}`
        : `That isn’t the answer we have on file. ${out.remaining === 1 ? 'One more try' : `${out.remaining} more tries`} before it waits an hour.`);
      return;
    }
    setSaid(out.error || 'The check didn’t go through. Try again.');
  };

  async function go() {
    if (locked || passed || busy) return;
    if (!onCheck) {
      if (value.trim().toLowerCase() === String(expected).trim().toLowerCase()) setPassed(true);
      else setWrong((count) => count + 1);
      return;
    }
    if (!value.trim()) { setSaid('Type your answer first.'); return; }
    setBusy(true);
    try { offer(await onCheck(value.trim())); } catch (failure) { setSaid((failure && failure.message) || 'The check didn’t go through. Try again.'); } finally { setBusy(false); }
  }

  return <PortalFrame dark={dark}>
    {opening ? null : <a className="v2-back" href="#portal-access" onClick={onCancel ? (event) => { event.preventDefault(); onCancel(); } : undefined}>Cancel</a>}
    <PortalMark brand={brand}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">Quick check</h1>
    {noAnswer ? <>
      <Sentence>{PURPOSE[purpose] || PURPOSE.details}, {brand.name} asks one question. There’s nothing on file to check against yet.</Sentence>
      <Sentence>Call {brand.name} to {opening ? 'open your account' : 'change your details'}{number ? <>: {call ? <a className="v2-portal-link v2-mono" href={call}>{number}</a> : <span className="v2-mono">{number}</span>}</> : '.'}</Sentence>
    </> : <>
      <Sentence>{PURPOSE[purpose] || PURPOSE.details}, one question from {brand.name}. {opening ? 'It’s there in case someone else signed up with your address.' : 'It’s there in case your link is ever forwarded.'}</Sentence>
      <Field label={ask.label}>
        <input aria-label="Answer" autoComplete="off" disabled={readOnly || locked || passed} value={value}
          onChange={(event) => setValue(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); go(); } }} {...ask.input}/>
      </Field>
      {hint ? <p className="v2-row-meta">{hint}</p> : null}
      {said ? <p className="v2-sentence is-error" role="alert">{said}</p> : null}
      <Button phone disabled={readOnly || locked || passed || busy} onClick={go}>{passed ? 'That is right' : busy ? 'Checking…' : 'Continue'}</Button>
      <p className="v2-sentence">Not sure? {brand.name} can help{number ? <>: {call ? <a className="v2-portal-link v2-mono" href={call}>{number}</a> : <span className="v2-mono">{number}</span>}</> : '.'}</p>
      <p className="v2-row-meta">{locked || opening ? 'After five wrong answers it waits an hour.' : 'After five wrong answers it waits an hour. Only contact details and private documents ask this.'}</p>
    </>}
    {opening && leave ? <p className="v2-row-meta"><a className="v2-portal-link" href={leave.href}>{leave.label}</a></p> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
