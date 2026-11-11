import React from 'react';
import { Button } from '../ui/Button.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { Tick } from '../ui/Tick.jsx';
import { PortalFrame, PortalMark, PoweredBy, PreviewLine, RowIcon, SAMPLE_BRAND, Waiting, telHref } from './PortalFrame.jsx';

/**
 * The customer's portal. No dock and no Ask. A private document says so.
 * The check answer is never printed here.
 *
 * The defaults below are the sample business for the dev preview. The live portal
 * (src/portal/PortalApp.jsx) passes every one of these props, so none of it can reach a customer.
 */
const SAMPLE_STEPS = [
  { name: 'Paid', when: '3 Nov', state: 'done' },
  { name: 'Picked', when: '5 Nov', state: 'done' },
  { name: 'Packed', when: 'Now', state: 'now' },
  { name: 'On the van', when: 'Tue 11', state: 'next' },
  { name: 'Fitted', when: 'Tue 11', state: 'next' },
];

const TICK = { done: 'done', now: 'current', next: 'open' };

export function PortalHome({
  name = 'Sarah',
  brand = SAMPLE_BRAND,
  business,
  trade = 'Catering equipment, Leeds',
  phone,
  initials = 'SH',
  whoLabel = 'Sarah Hargreaves: how you get in',
  sentence = 'A quote to approve, one invoice to pay, and the fryer arrives on Tuesday.',
  needs = [
    { name: 'Quote 1181 for two 10-grid combi ovens', meta: '£14,860.00 + VAT · valid until 6 Dec · from James', action: 'Approve', primary: true, href: '#portal-quote' },
    { name: 'INV-0142 is 9 days late', meta: '£1,280.00 · was due 28 Oct · the repair at Otley', action: 'Pay', href: '#portal-pay', tone: 'late' },
  ],
  onTheWay = [{ key: 'order-4417', name: 'Twin-tank fryer, order 4417', meta: 'Fitted on Tuesday 11 November', steps: SAMPLE_STEPS }],
  comingUp = [{ key: 'visit', name: 'Annual oven service', meta: 'Thu 4 Dec · 09:00 · with Lee, at Otley', action: 'Move it', href: '#portal-visit' }],
  documents = [
    { name: 'Hargreaves service contract', private: true, meta: 'Signed 4 Nov · asks a quick check' },
    { name: 'Twin-tank fryer warranty', meta: 'PDF · from order 4417' },
  ],
  documentsState = 'ready',
  onRetryDocuments,
  notice = '',
  footer = <>Opened from the link in your e-mail · This computer is remembered · <a href="#portal-access">Manage</a></>,
  messageLabel,
  onMessage,
  onOpen,
  onDocument,
  onAccess,
  site,
  preview = false,
  previewWho = '',
  powered = true,
  dark = false,
}) {
  const shown = { ...brand, name: business ?? brand.name, phone: phone ?? brand.phone };
  const call = telHref(shown.phone);
  const open = (item) => { if (onOpen) onOpen(item); else if (item.href) location.hash = item.href; };
  const download = (doc) => { if (onDocument) onDocument(doc); else if (doc.private) location.hash = '#portal-check'; };
  return <PortalFrame dark={dark}>
    <header className="v2-portal-bar">
      <PortalMark brand={shown}/>
      <span className="who"><b>{shown.name}</b>{trade ? <span>{trade}</span> : null}</span>
      {shown.phone ? (call ? <a className="is-phone" href={call}>{shown.phone}</a> : <span className="is-phone">{shown.phone}</span>) : null}
      {onAccess
        ? <a href="#portal-access" aria-label={whoLabel} onClick={(event) => { event.preventDefault(); onAccess(); }}>{initials}</a>
        : onAccess === null
          ? <span className="v2-portal-me" aria-label={whoLabel} role="img">{initials}</span>
          : <a href="#portal-access" aria-label={whoLabel}>{initials}</a>}
    </header>
    <PreviewLine show={preview} who={previewWho}/>
    {notice ? <p className="v2-sentence" role="status">{notice}</p> : null}
    <h1 className="v2-greeting">{name ? `Hello, ${name}.` : 'Hello.'}</h1>
    <Sentence>{sentence}</Sentence>
    <section>
      <SectionLabel count={needs.length}>Needs you</SectionLabel>
      {needs.length ? needs.map((item) => <div key={item.key || item.name} className="v2-portal-row">
        <RowIcon kind={/^Quote/.test(item.name) ? 'quote' : /^(INV|Invoice)/i.test(item.name) ? 'invoice' : 'message'}/>
        <span><b>{item.name}</b>{item.meta ? <span className={item.tone === 'late' ? 'is-late' : ''}>{item.meta}</span> : null}</span>
        <Button kind={item.primary ? 'primary' : 'secondary'} onClick={() => open(item)}>{item.action || item.name}</Button>
      </div>) : <p className="v2-sentence">Nothing is waiting on you.</p>}
    </section>
    {onTheWay.length ? <section>
      <SectionLabel count={onTheWay.length}>On its way</SectionLabel>
      {onTheWay.map((order) => <div key={order.key || order.name} className="v2-portal-order">
        <div className="v2-portal-row">
          <RowIcon kind="order"/>
          <span><b>{order.name}</b>{order.meta ? <span>{order.meta}</span> : null}</span>
          {order.tracking ? <a className="v2-portal-link" href={order.tracking} target="_blank" rel="noreferrer noopener">Track it</a> : null}
        </div>
        <div className="v2-portal-ticks" role="img" aria-label={`${order.steps.find((step) => step.state === 'now')?.name || 'Done'}: step ${order.steps.findIndex((step) => step.state === 'now') + 1} of ${order.steps.length}`}>
          {order.steps.map((step) => <Tick key={step.name} state={TICK[step.state]}/>)}
          <span>{order.steps.find((step) => step.state === 'now') ? `${order.steps.find((step) => step.state === 'now').name} now` : ''}</span>
        </div>
        <ol className="v2-journey" aria-label={`Where ${order.name} is`}>
          {order.steps.map((step) => <li key={step.name} className={`is-${step.state}`} aria-current={step.state === 'now' ? 'step' : undefined}>
            <Tick state={TICK[step.state]}/>
            <b>{step.name}</b>
            {step.when ? <span className="v2-mono">{step.when}</span> : null}
          </li>)}
        </ol>
      </div>)}
    </section> : null}
    {comingUp.length ? <section>
      <SectionLabel count={comingUp.length}>Coming up</SectionLabel>
      {comingUp.map((visit) => <div key={visit.key || visit.name} className="v2-portal-row">
        <RowIcon kind="visit"/>
        <span><b>{visit.name}</b>{visit.meta ? <span><span className="v2-mono">{visit.meta}</span></span> : null}</span>
        <Button kind="secondary" onClick={() => open(visit)}>{visit.action || 'Move it'}</Button>
      </div>)}
    </section> : null}
    <section>
      <SectionLabel count={documentsState === 'ready' ? documents.length : undefined}>Your documents</SectionLabel>
      {documentsState === 'ready' && documents.length ? documents.map((doc) => <div key={doc.key || doc.name} className="v2-portal-row">
        <RowIcon kind="document"/>
        <span><b>{doc.name}{doc.private ? ' · Private' : ''}</b>{doc.meta ? <span>{doc.meta}</span> : null}</span>
        <Button kind="text" onClick={() => download(doc)}>Download</Button>
      </div>) : null}
      {documentsState === 'ready' && !documents.length ? <p className="v2-sentence">Files {shown.name} shares with you show here.</p> : null}
      <Waiting state={documentsState} what="your documents" onRetry={onRetryDocuments}/>
    </section>
    <Button kind="text" onClick={() => { if (onMessage) onMessage(); else location.hash = '#portal-message'; }}>{messageLabel || `Message ${shown.name}`}</Button>
    {footer ? <p className="v2-day-line">{footer}</p> : null}
    {site ? <p className="v2-row-meta"><a className="v2-portal-link" href={site.url} rel="noopener">Back to {site.label}</a></p> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
