import React, { useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { money } from '../quote.js';
import { PdfLink, PortalBack, PortalFrame, PoweredBy, PreviewLine, SAMPLE_BRAND } from './PortalFrame.jsx';

const SAMPLE_BANK = { name: 'Pennine Supply Ltd', sort: '20-45-77', number: '41738294' };

/**
 * An invoice, and how to pay it. The dev preview shows the design as drawn, with a card button.
 * The live portal passes `invoice` (the API's own figures), `cardAvailable={false}` while card payment
 * is blocked (it says so in words, there is no button to press) and `bank` (the details the server parsed,
 * or null when the business has not filled all three in).
 */
export function PortalPay({
  brand = SAMPLE_BRAND,
  amount = 1280,
  reference = 'INV-0142',
  late = true,
  invoice,
  bank,
  others = [{ key: 'inv-0146', name: 'INV-0146, filters and descaler', meta: '£310.00 · due 4 Dec' }],
  cardAvailable = true,
  off = '',
  pdf = null,
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  onBack,
  onOpenOther,
}) {
  const [showBank, setShowBank] = useState(false);
  const sample = !invoice;
  const inv = invoice || {
    ref: reference, paid: false, open: true, late, lateText: late ? '9 days late · was due 28 Oct' : '', amount: money(amount),
    note: 'For the repair at Otley on 14 October.',
    lines: [
      { key: 'a', name: 'Repair visit and labour', meta: '14 Oct · Lee', total: '£480.00' },
      { key: 'b', name: 'Fan motor and door seals', meta: 'Oven 2', total: '£586.67' },
    ],
    figures: [{ label: 'Subtotal', value: '£1,066.67' }, { label: 'VAT 20%', value: '£213.33' }, { label: 'To pay', value: money(amount), total: true }],
  };
  const details = sample && bank === undefined ? SAMPLE_BANK : bank;
  const mono = (text) => <span className="v2-mono">{text}</span>;
  return <PortalFrame dark={dark}>
    <PortalBack brand={brand} onBack={onBack}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">{inv.ref}</h1>
    {inv.note ? <Sentence>{inv.note}</Sentence> : null}
    {inv.lateText ? <p className="v2-sentence" style={inv.late ? { color: 'var(--v2-late)' } : undefined}>{inv.lateText}</p> : null}
    <div>
      {inv.lines.map((line) => <div key={line.key || line.name} className="v2-portal-row">
        <span><b>{line.name}</b>{line.meta ? <span>{line.meta}</span> : null}</span>
        <span className="v2-mono">{line.total}</span>
      </div>)}
    </div>
    <div className="v2-totals">
      {inv.figures.map((row) => <React.Fragment key={row.label}>
        <span className={row.total ? 'is-total' : undefined}>{row.label}</span>
        <span className={`v2-mono${row.total ? ' is-total' : ''}`}>{row.value}</span>
      </React.Fragment>)}
    </div>
    {pdf ? <p className="v2-row-meta"><PdfLink {...pdf}/></p> : null}
    {inv.paid ? <Sentence>Paid. Thank you.</Sentence> : null}
    {!inv.paid && !inv.open ? <Sentence>This invoice is {String(inv.state || 'closed').replace(/[_-]+/g, ' ')}. If that looks wrong, ask {brand.name}.</Sentence> : null}
    {inv.open && off ? <Sentence>{off}</Sentence> : null}
    {inv.open && !off ? <>
      {cardAvailable ? <>
        <Button phone disabled={readOnly}>Pay {inv.amount}</Button>
        <p className="v2-row-meta">Apple Pay or card, on Stripe’s payment page. Your card details stay with Stripe.</p>
      </> : <Sentence>Card payment isn’t available yet. You can pay by bank transfer.</Sentence>}
      <Button kind={cardAvailable ? 'secondary' : 'primary'} phone aria-expanded={showBank} onClick={() => setShowBank((open) => !open)}>Pay by bank transfer</Button>
      {showBank
        ? (details
          ? <Sentence>Send {mono(inv.amount)} to {details.name}, sort code {mono(details.sort)}, account {mono(details.number)}, with {mono(inv.ref)} as the reference. It shows as paid here once {brand.name} sees it arrive.</Sentence>
          : <Sentence>Bank details aren’t shown here. Ask {brand.name}{brand.phone ? <> on {mono(brand.phone)}</> : null} for them, and use {mono(inv.ref)} as the reference.</Sentence>)
        : (cardAvailable ? <Sentence>Or pay by bank transfer and use {inv.ref} as the reference.</Sentence> : null)}
    </> : null}
    {others.length ? <section>
      <SectionLabel count={others.length}>Also open</SectionLabel>
      {others.map((other) => <div key={other.key || other.name} className="v2-portal-row">
        <span><b>{other.name}</b>{other.meta ? <span>{other.meta}</span> : null}</span>
        {onOpenOther ? <Button kind="text" onClick={() => onOpenOther(other)}>Open</Button> : null}
      </div>)}
    </section> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
