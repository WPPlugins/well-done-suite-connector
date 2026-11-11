import React, { useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { moveVisit } from '../visits.js';
import { useAction } from './portal-action.js';
import { PortalBack, PortalFrame, PoweredBy, PreviewLine, SAMPLE_BRAND, Waiting } from './PortalFrame.jsx';

const SHOWN = 24;

/**
 * Moving a visit offers only the free times. Anything sent from the job sits on the visit.
 *
 * The dev preview passes `visit` and `slots` and moves it locally. The live portal passes the real times
 * (`slots`, each worded by the API in the business's own time zone) with `slotsState`; `canChange` and
 * `message` when the business's notice has gone by (the message says why, with its number); and `onMove` /
 * `onCancel`, which answer `{ error }` in the API's own words when the business or the API said no.
 */
export function PortalVisit({
  brand = SAMPLE_BRAND,
  visit,
  slots = [],
  slotsState = 'ready',
  canChange = true,
  message = '',
  onRetry,
  sent = [],
  off = '',
  past = false,
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  onBack,
  onMove,
  onCancel,
}) {
  const [local, setLocal] = useState(null);
  const current = { ...(visit || { title: 'Visit', at: '' }), ...(local || {}) };
  const [open, setOpen] = useState(false);
  const [asking, setAsking] = useState(false);
  const [more, setMore] = useState(false);
  const [gone, setGone] = useState(false);
  const move = useAction(onMove);
  const cancel = useAction(onCancel);
  const barred = readOnly || !!off || past || gone || canChange === false;
  const free = slots.filter((slot) => slot.free);

  async function moveTo(slot) {
    if (!onMove) { setLocal(moveVisit(current, slot)); return; }
    const out = await move.run(slot);
    if (!out || !out.error) { setLocal({ at: (out && out.label) || slot.at, moved: true }); setOpen(false); }
  }
  async function cancelIt() {
    const out = await cancel.run();
    if (!out || !out.error) { setGone(true); setAsking(false); }
  }

  return <PortalFrame dark={dark}>
    <PortalBack brand={brand} onBack={onBack}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">{current.title}</h1>
    <Sentence>{gone ? 'Cancelled.' : current.at}</Sentence>
    {gone ? <Sentence>{brand.name} has been told.</Sentence> : null}
    {current.moved && !gone ? <Sentence>Moved. {brand.name} has the new time.</Sentence> : null}
    {sent.length ? <section aria-label="From the visit">
      <SectionLabel count={sent.length}>From the visit</SectionLabel>
      {sent.map((item) => <p key={item.name} className="v2-sentence"><b>{item.kind}</b> · {item.name}</p>)}
    </section> : null}
    {off && !gone ? <Sentence>{off}</Sentence> : null}
    {past && !gone ? <Sentence>This visit has passed.</Sentence> : null}
    {canChange === false && message && !gone && !past && !off ? <Sentence>{message}</Sentence> : null}
    {!barred ? <>
      <Button kind="secondary" aria-expanded={open} onClick={() => setOpen((on) => !on)}>Move it</Button>
      {open ? <section aria-label="Free times">
        <Waiting state={slotsState === 'loading' || slotsState === 'failed' ? slotsState : 'ready'} what="the free times" onRetry={onRetry}/>
        {slotsState === 'ready' && !free.length ? <Sentence>There are no free times to move it to just now.{brand.phone ? ` Call ${brand.name} on ${brand.phone} and they’ll find one.` : ` Contact ${brand.name} and they’ll find one.`}</Sentence> : null}
        {slotsState === 'ready' && free.length ? <>
          <SectionLabel count={free.length}>Free times</SectionLabel>
          {(more ? free : free.slice(0, SHOWN)).map((slot) => (
            <Button key={slot.key || slot.at} kind="text" disabled={move.busy} onClick={() => moveTo(slot)}>{slot.at}</Button>
          ))}
          {free.length > SHOWN && !more ? <Button kind="text" onClick={() => setMore(true)}>Show more times</Button> : null}
        </> : null}
      </section> : null}
      {onCancel ? (asking
        ? <>
          <Sentence>Cancel this visit?</Sentence>
          <Button kind="secondary" disabled={cancel.busy} onClick={cancelIt}>{cancel.busy ? 'Cancelling…' : 'Yes, cancel it'}</Button>
          <Button kind="text" onClick={() => { setAsking(false); cancel.reset(); }}>Keep it</Button>
        </>
        : <Button kind="text" onClick={() => setAsking(true)}>Cancel the visit</Button>) : null}
    </> : null}
    {move.error ? <p className="v2-sentence is-error" role="alert">{move.error}</p> : null}
    {cancel.error ? <p className="v2-sentence is-error" role="alert">{cancel.error}</p> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
