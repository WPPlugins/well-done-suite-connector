import React, { useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { Field } from '../ui/Field.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { Tick } from '../ui/Tick.jsx';
import { money, quoteTotals } from '../quote.js';
import { useAction } from './portal-action.js';
import { PdfLink, PortalBack, PortalFrame, PoweredBy, PreviewLine, SAMPLE_BRAND } from './PortalFrame.jsx';

/**
 * The customer approves or declines. Decline needs a reason. Nothing is sent until they choose.
 *
 * With no `onApprove` / `onDecline` this is the dev preview and says yes to everything. The live portal
 * passes both, plus `figures` (the totals as the API's own numbers say them) and `quote`, and an answer
 * of `{ error }` from either is shown in words.
 */
export function PortalQuote({
  brand = SAMPLE_BRAND,
  title = 'Quote 1181',
  intro = 'Two 10-grid combi ovens for the Otley site, fitted and commissioned. Sent today by James Dawson.',
  lines = [
    { name: 'Combi oven, 10-grid, electric', qty: 2, price: 6980 },
    { name: 'Fitting and commissioning', qty: 1, price: 900 },
  ],
  figures,
  until = '6 Dec',
  validLine,
  state = 'open',
  canDecline = true,
  pdf = null,
  off = '',
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  onBack,
  onApprove,
  onDecline,
  onAsk,
}) {
  const [choice, setChoice] = useState(state === 'won' ? 'approved' : state === 'lost' ? 'declined' : 'open');
  const [reason, setReason] = useState('');
  const [asking, setAsking] = useState(false);
  const approve = useAction(onApprove);
  const decline = useAction(onDecline);
  const totals = quoteTotals(lines.map((line) => ({ ...line, price: line.price ?? 0 })));
  const rows = figures || [
    { label: 'Subtotal', value: money(totals.net) },
    { label: 'VAT 20%', value: money(totals.vat) },
    { label: 'Total', value: money(totals.total), total: true },
  ];
  const closed = state === 'closed';
  const barred = readOnly || !!off;
  const valid = validLine ?? (until ? `Valid until ${until}.` : '');

  async function approveIt() {
    const out = await approve.run();
    if (!out || !out.error) setChoice('approved');
  }
  async function declineIt() {
    const out = await decline.run(reason.trim());
    if (!out || !out.error) setChoice('declined');
  }

  return <PortalFrame dark={dark}>
    <PortalBack brand={brand} onBack={onBack}/>
    <PreviewLine show={readOnly && !off} who={previewWho}/>
    <h1 className="v2-title">{title}</h1>
    {intro ? <Sentence>{intro}</Sentence> : null}
    <div>
      {lines.map((line, index) => <div key={`${index}-${line.name}`} className="v2-portal-row">
        <span><b>{line.name}</b>{line.meta !== undefined
          ? (line.meta ? <span className="v2-mono">{line.meta}</span> : null)
          : <span className="v2-mono">{line.qty} × {money(line.price)}</span>}</span>
        <span className="v2-mono">{line.total ?? money(line.qty * line.price)}</span>
      </div>)}
    </div>
    <div className="v2-totals">
      {rows.map((row) => <React.Fragment key={row.label}>
        <span className={row.total ? 'is-total' : undefined}>{row.label}</span>
        <span className={`v2-mono${row.total ? ' is-total' : ''}`}>{row.value}</span>
      </React.Fragment>)}
    </div>
    {valid || pdf ? <p className="v2-row-meta">{valid}{valid && pdf ? ' · ' : ''}{pdf ? <PdfLink {...pdf}/> : null}</p> : null}
    {figures ? null : <section>
      <SectionLabel>From James</SectionLabel>
      <Sentence>Hi Sarah, here is the quote for the two ovens at Otley. Happy to talk it through.</Sentence>
    </section>}
    {choice === 'approved' ? <>
      <button type="button" className="v2-btn v2-btn-big v2-btn-done" disabled><Tick state="done" onBlue/>Approved</button>
      <Sentence>{state === 'won' ? `Approved. ${brand.name} has this quote.` : `Approved. ${brand.name} hears straight away. Nothing is paid now.`}</Sentence>
    </> : null}
    {choice === 'declined' ? <Sentence>{decline.done && decline.done.said ? decline.done.said : 'Declined.'}</Sentence> : null}
    {closed && choice === 'open' ? <Sentence>This quote isn’t open for approval any more. If you still need it, ask {brand.name}.</Sentence> : null}
    {off && choice === 'open' && !closed ? <Sentence>{off}</Sentence> : null}
    {choice === 'open' && !closed && !off ? <>
      <Button big disabled={barred || approve.busy} onClick={approveIt}>{approve.busy ? 'Approving…' : 'Approve quote'}</Button>
      <p className="v2-row-meta v2-portal-centre">{readOnly ? 'A preview can’t approve a quote.' : `${brand.name} hears straight away. Nothing is paid now.`}</p>
      {approve.error ? <p className="v2-sentence is-error" role="alert">{approve.error}</p> : null}
    </> : null}
    {choice === 'open' && !closed ? <>
      <Button kind="text" disabled={readOnly} onClick={() => { if (onAsk) onAsk(); else setAsking(true); }}>Ask a question</Button>
      {asking ? <Field label="Question"><textarea aria-label="Question"/></Field> : null}
      {off || !canDecline ? null : <Button kind="text" disabled={barred} onClick={() => setChoice('declining')}>Decline</Button>}
    </> : null}
    {closed && choice === 'open' ? <Button kind="text" onClick={() => { if (onAsk) onAsk(); }}>Ask a question</Button> : null}
    {choice === 'declining' ? <>
      <Field label="Reason"><textarea aria-label="Reason" value={reason} maxLength={1000} onChange={(event) => setReason(event.target.value)}/></Field>
      <Button big disabled={!reason.trim() || decline.busy} onClick={declineIt}>{decline.busy ? 'Declining…' : 'Decline quote'}</Button>
      <Button kind="text" onClick={() => { setChoice('open'); decline.reset(); }}>Keep the quote</Button>
      {decline.error ? <p className="v2-sentence is-error" role="alert">{decline.error}</p> : null}
    </> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
