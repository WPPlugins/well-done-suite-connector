/*
 * The customer portal a customer signs in to: their own orders, quotes, invoices, support tickets
 * and bookings, in the look the business set in the console. Hosted on its own address (main.jsx)
 * and inside a connected WordPress shop's My Account page (embed.jsx).
 */
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { AUD, ICON, MODS, MONO, SECTORS } from '../wds/client-portal-presets.js';
import { fontFor, Icon, PortalShell, themeTokens, toneColors } from '../wds/portal-shell.jsx';

const SUPPORTED = ['orders', 'quotes', 'invoices', 'bookings', 'tickets', 'messages'];
const DEFAULT_SECTOR = 'Professional';

const MOD_SUB = {
  orders: 'Everything you have ordered from us, newest first.',
  quotes: 'Nothing is started until you accept a quote.',
  invoices: 'Paid and due invoices, with the reference to pay against.',
  tickets: 'Questions and requests, and our replies.',
  messages: 'Every reply from our team, newest first.',
  bookings: 'What is booked, and when.',
  profile: 'The details we hold for you.',
};

const EMPTY = {
  orders: 'No orders yet. When you order from us, they show here.',
  quotes: 'No quotes for you at the moment.',
  invoices: 'No invoices for you at the moment.',
  tickets: 'No requests yet. Ask us anything with the form above.',
  messages: 'No messages yet.',
  bookings: 'Nothing booked.',
};

const humanise = value => {
  const text = String(value || '').replace(/[_-]+/g, ' ').trim();
  return text ? text.charAt(0).toUpperCase() + text.slice(1) : '';
};

function money(value, currency) {
  const amount = Number(value) || 0;
  try {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency: (currency || 'GBP').toUpperCase() }).format(amount);
  } catch {
    return `${amount.toFixed(2)} ${currency || ''}`.trim();
  }
}

function day(at) {
  if (!at) return '';
  const date = new Date(at);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

function time(at) {
  if (!at) return '';
  const date = new Date(at);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
}

const itemsLine = items => (items || []).map(i => (i.quantity > 1 ? `${i.quantity} × ${i.name}` : i.name)).filter(Boolean).join(', ');

function invoiceState(i) {
  if (i.state === 'overdue') return ['Overdue', 'warn'];
  if (i.state === 'sent') return [i.due_at ? `Due ${day(i.due_at)}` : 'Due', 'warn'];
  if (i.state === 'paid') return ['Paid', 'ok'];
  return [humanise(i.state), 'plain'];
}

function quoteState(q) {
  if (q.can_accept) return ['Waiting on you', 'warn'];
  if (q.stage === 'won') return ['Accepted', 'ok'];
  if (q.stage === 'lost') return ['Declined', 'plain'];
  return [humanise(q.stage), 'plain'];
}

function orderState(o) {
  const s = String(o.status || '').toLowerCase();
  if (['completed', 'done', 'delivered', 'collected'].includes(s)) return [humanise(s), 'ok'];
  if (['cancelled', 'refunded', 'failed'].includes(s)) return [humanise(s), 'plain'];
  if (['on-hold', 'pending', 'awaiting_payment'].includes(s) && !o.paid) return [humanise(s), 'warn'];
  return [humanise(s) || 'Received', 'plain'];
}

const ORDER_STEPS = ['Received', 'Being prepared', 'On its way', 'Done'];
function orderStep(o) {
  const s = String(o.status || '').toLowerCase();
  if (['completed', 'done', 'delivered', 'collected'].includes(s)) return 3;
  if (['shipped', 'dispatched', 'ready', 'out_for_delivery', 'in_transit'].includes(s) || o.tracking_url || o.tracking_number) return 2;
  if (['processing', 'in_progress', 'in-progress', 'preparing', 'confirmed'].includes(s)) return 1;
  return 0;
}

function ticketState(t) {
  if (t.waiting_on_you) return ['Reply from the team', 'warn'];
  if (t.open) return ['Open', 'plain'];
  return [humanise(t.status) || 'Closed', 'ok'];
}

/** Look and navigation from the portal settings the business saved in the console. */
export function usePortalLook(config) {
  return useMemo(() => {
    const chrome = config?.chrome || {};
    const sector = SECTORS[chrome.sector] ? chrome.sector : DEFAULT_SECTOR;
    const sec = SECTORS[sector];
    const audience = AUD[chrome.audience] ? chrome.audience : 'b2c';
    const dark = (chrome.theme_mode || 'light') === 'dark';
    const accent = config?.brand?.accent || '#0667CD';
    const t = themeTokens({ dark, accent, dense: chrome.density === 'compact', font: fontFor(chrome.font, sec.disp) });
    const saved = chrome.blocks?.[`${sector}:${audience}`];
    const blocks = Array.isArray(saved) ? saved : null;
    const on = id => (blocks ? blocks.some(b => b.id === id && b.on) : true);
    const home = id => (blocks ? blocks.some(b => b.id === id && b.on && b.home) : false);
    const modules = blocks
      ? blocks.filter(b => b.on && SUPPORTED.includes(b.id)).map(b => b.id)
      : AUD[audience].mods.filter(m => SUPPORTED.includes(m));
    const label = id => chrome.labels?.[`${sector}:${id}`] || sec.modLabels?.[id] || MODS[id]?.label || humanise(id);
    return {
      t, dark, sector, audience, modules, on, home, label,
      radius: Number(chrome.radius) || 10,
      header: chrome.header === 'stacked' ? 'stacked' : 'bar',
      nav: ['rail', 'tabs', 'tiles'].includes(chrome.nav) ? chrome.nav : 'rail',
      status: ['track', 'timeline', 'plate'].includes(chrome.status) ? chrome.status : 'track',
    };
  }, [config]);
}

function Chip({ tone, t, children }) {
  const [bg, fg, bd] = toneColors(tone, t);
  return <span className="wds-cp-chip" style={{ background: bg, color: fg, borderColor: bd }}>{children}</span>;
}

function Steps({ look, step, steps, notes = [] }) {
  const { t, status } = look;
  if (status === 'plate') {
    return (
      <div className="wds-cp-plate" style={{ background: t.tint, color: t.ink }}>
        <span style={{ width: 8, height: 8, borderRadius: 4, background: t.accent }}/>
        {steps[step]}{notes[step] ? ` · ${notes[step]}` : ''}
      </div>
    );
  }
  if (status === 'timeline') {
    return (
      <div className="wds-cp-timeline">
        {steps.map((label, i) => (
          <div className="wds-cp-tl" key={label}>
            <i style={{ background: i <= step ? (i === step ? t.accent : t.ok) : t.line }}/>
            <div><b style={{ fontWeight: i === step ? 600 : 500 }}>{label}</b></div>
          </div>
        ))}
      </div>
    );
  }
  return (
    <div className="wds-cp-track" style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}>
      {steps.map((label, i) => (
        <div className="wds-cp-step" key={label}>
          <div className="bar" style={{ background: i < step ? t.ok : i === step ? t.accent : t.line }}/>
          <b style={{ color: i === step ? t.ink : i < step ? t.ink2 : t.ink3, fontWeight: i === step ? 500 : 400 }}>{label}</b>
        </div>
      ))}
    </div>
  );
}

/** The one thing most worth the customer's attention right now. */
function nextUp(me) {
  const quote = me.quotes.find(q => q.can_accept);
  if (quote) return { kind: 'quote', item: quote };
  const invoice = me.invoices.find(i => i.state === 'overdue') || me.invoices.find(i => i.state === 'sent');
  if (invoice) return { kind: 'invoice', item: invoice };
  const ticket = me.tickets.find(t => t.waiting_on_you);
  if (ticket) return { kind: 'ticket', item: ticket };
  const booking = [...me.bookings].filter(b => b.upcoming).sort((a, b) => a.starts_at.localeCompare(b.starts_at))[0];
  if (booking) return { kind: 'booking', item: booking };
  const order = me.orders.find(o => orderStep(o) < 3 && !['cancelled', 'refunded', 'failed'].includes(String(o.status).toLowerCase()));
  if (order) return { kind: 'order', item: order };
  return null;
}

function Hero({ me, look, config, go, onAccept, readOnly }) {
  const { t } = look;
  const next = nextUp(me);
  const firstName = (me.customer.name || '').split(/\s+/)[0];
  const contact = config.contact || {};
  let body;
  if (!next) {
    body = (
      <>
        <div className="wds-cp-eyebrow">Your account</div>
        <h3>{firstName ? `Hello ${firstName}.` : 'Hello.'} Nothing is waiting on you.</h3>
        <p className="sub">Orders, quotes, invoices and replies from {config.name} appear here as soon as there is news.</p>
      </>
    );
  } else if (next.kind === 'quote') {
    const q = next.item;
    body = (
      <>
        <span className="wds-cp-ref">{q.ref}</span>
        <div className="wds-cp-eyebrow">Waiting on you</div>
        <h3>Quote {q.ref} · {money(q.value)}</h3>
        <p className="sub">{itemsLine(q.items) || 'Review the quote and accept it when you are ready.'}</p>
        <div className="wds-cp-acts">
          <button type="button" className="primary" style={{ background: t.accent }} disabled={readOnly} onClick={() => onAccept(q)}>Accept quote</button>
          <button type="button" onClick={() => go('quotes')}>See all quotes</button>
        </div>
      </>
    );
  } else if (next.kind === 'invoice') {
    const i = next.item;
    body = (
      <>
        <span className="wds-cp-ref">{i.ref}</span>
        <div className="wds-cp-eyebrow" style={{ color: t.warn }}>{invoiceState(i)[0]}</div>
        <h3>Invoice {i.ref} · {money(i.amount, i.currency)}</h3>
        <p className="sub">{itemsLine(i.items) || i.note || `Pay with the reference ${i.ref}.`}</p>
        <div className="wds-cp-acts">
          <button type="button" className="primary" style={{ background: t.accent }} onClick={() => go('invoices')}>View invoice</button>
        </div>
      </>
    );
  } else if (next.kind === 'ticket') {
    const tk = next.item;
    body = (
      <>
        <span className="wds-cp-ref">{tk.ref}</span>
        <div className="wds-cp-eyebrow">Reply from the team</div>
        <h3>{tk.subject || `Request ${tk.ref}`}</h3>
        <p className="sub">{tk.messages[tk.messages.length - 1]?.body?.slice(0, 220)}</p>
        <div className="wds-cp-acts">
          <button type="button" className="primary" style={{ background: t.accent }} onClick={() => go('tickets', tk.id)}>Read and reply</button>
        </div>
      </>
    );
  } else if (next.kind === 'booking') {
    const b = next.item;
    body = (
      <>
        <div className="wds-cp-eyebrow">Your next booking</div>
        <h3>{b.title || 'Booking'}</h3>
        <p className="sub">{day(b.starts_at)} at {time(b.starts_at)}{b.party > 1 ? ` · ${b.party} people` : ''}</p>
      </>
    );
  } else {
    const o = next.item;
    body = (
      <>
        <span className="wds-cp-ref">{o.ref}</span>
        <div className="wds-cp-eyebrow">Your latest order</div>
        <h3>Order {o.ref} · {money(o.total, o.currency)}</h3>
        <p className="sub">{itemsLine(o.items)}</p>
        <Steps look={look} step={orderStep(o)} steps={ORDER_STEPS}/>
        <div className="wds-cp-acts">
          {o.tracking_url ? <a className="wds-portal-link" href={o.tracking_url} target="_blank" rel="noreferrer" style={{ color: t.accent }}>Track the delivery ↗</a> : null}
          <button type="button" onClick={() => go('orders')}>All orders</button>
        </div>
      </>
    );
  }
  const counts = me.counts || {};
  const waiting = (counts.quotes || 0) + (counts.invoices || 0) + (counts.tickets || 0);
  return (
    <div className="wds-cp-hero">
      <section className="wds-cp-card">{body}</section>
      <aside className="wds-cp-card wds-cp-aside">
        <div className="wds-cp-eyebrow" style={{ color: waiting ? t.warn : t.ink3 }}>{waiting ? `${waiting} waiting on you` : 'All up to date'}</div>
        <h3>{config.name}</h3>
        <ul className="wds-cp-side-list">
          {look.modules.filter(m => m !== 'messages').map(m => (
            <li key={m}><b>{look.label(m)}</b><span>{(me[m] || []).length}</span></li>
          ))}
        </ul>
        {contact.email || contact.phone ? (
          <p className="sub" style={{ marginTop: 10 }}>
            {contact.phone ? <a href={`tel:${contact.phone.replace(/\s+/g, '')}`} style={{ color: t.accent }}>{contact.phone}</a> : null}
            {contact.phone && contact.email ? ' · ' : null}
            {contact.email ? <a href={`mailto:${contact.email}`} style={{ color: t.accent }}>{contact.email}</a> : null}
          </p>
        ) : null}
      </aside>
    </div>
  );
}

function Stream({ me, look, go }) {
  const { t } = look;
  const [filter, setFilter] = useState('Everything');
  const events = me.activity.filter(e => filter === 'Everything' || (filter === 'Needs you' ? e.tone === 'warn' : e.tone !== 'plain'));
  return (
    <section className="wds-cp-stream">
      <div className="wds-cp-stream-head">
        <h4>Everything, newest first</h4>
        <div className="wds-cp-filters">
          {['Everything', 'Needs you', 'Updates'].map(f => (
            <button type="button" key={f} className={filter === f ? 'is-on' : ''} onClick={() => setFilter(f)}>{f}</button>
          ))}
        </div>
      </div>
      {events.map(ev => (
        <div key={`${ev.module}-${ev.id}-${ev.at}`} className="wds-cp-event" style={{ background: ev.action && ev.tone === 'warn' ? t.warnBg : 'transparent' }}>
          <div className="when"><b>{day(ev.at)}</b>{time(ev.at)}</div>
          <div>
            <Chip tone={ev.tone} t={t}>{ev.type}</Chip>
            <div className="title">{ev.title}</div>
            <div className="meta">{humanise(ev.meta)}</div>
          </div>
          {ev.action ? (
            <button
              type="button"
              className="act"
              style={ev.tone === 'warn' ? { background: t.accent, color: '#fff', borderColor: t.accent } : undefined}
              onClick={() => go(ev.module, ev.module === 'tickets' ? ev.id : undefined)}
            >{ev.action}</button>
          ) : <span/>}
        </div>
      ))}
      {!events.length ? <p className="wds-portal-empty">Nothing here yet.</p> : null}
    </section>
  );
}

function Table({ cols, rows, empty, t }) {
  return (
    <table className="wds-cp-modtable">
      <thead><tr>{cols.map(c => <th key={c}>{c}</th>)}</tr></thead>
      <tbody>
        {rows}
        {!rows.length ? <tr><td colSpan={cols.length} style={{ color: t.ink3 }}>{empty}</td></tr> : null}
      </tbody>
    </table>
  );
}

function Tickets({ me, look, client, readOnly, openId, reload }) {
  const { t } = look;
  const [openTicket, setOpenTicket] = useState(openId ?? null);
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [reply, setReply] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [note, setNote] = useState('');
  useEffect(() => { if (openId != null) setOpenTicket(openId); }, [openId]);
  const current = me.tickets.find(tk => tk.id === openTicket);

  const send = async event => {
    event.preventDefault();
    setBusy(true); setError(''); setNote('');
    try {
      const { ticket } = await client.openTicket(subject, message);
      setSubject(''); setMessage('');
      setNote(`Sent. Your reference is ${ticket.ref}.`);
      await reload();
      setOpenTicket(ticket.id);
    } catch (err) { setError(err.message); }
    finally { setBusy(false); }
  };

  const answer = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    try {
      await client.reply(current.id, reply);
      setReply('');
      await reload();
    } catch (err) { setError(err.message); }
    finally { setBusy(false); }
  };

  return (
    <>
      {error ? <p className="wds-cp-err">{error}</p> : null}
      {current ? (
        <section className="wds-cp-card">
          <button type="button" className="wds-portal-back" onClick={() => setOpenTicket(null)}>← All requests</button>
          <div className="wds-cp-eyebrow">{current.ref} · {ticketState(current)[0]}</div>
          <h3>{current.subject || `Request ${current.ref}`}</h3>
          <div className="wds-portal-thread">
            {current.messages.map(m => (
              <div key={m.id} className={`wds-portal-msg is-${m.from}`} style={m.from === 'you' ? { background: t.tint } : { background: t.card2 }}>
                <div className="who">{m.from === 'you' ? 'You' : m.author} · {day(m.at)} {time(m.at)}</div>
                <div className="body">{m.body}</div>
              </div>
            ))}
          </div>
          {current.open ? (
            <form className="wds-portal-form" onSubmit={answer}>
              <label>Your reply
                <textarea value={reply} onChange={e => setReply(e.target.value)} rows={4} required disabled={readOnly || busy}/>
              </label>
              <div className="wds-cp-acts">
                <button type="submit" className="primary" style={{ background: t.accent }} disabled={readOnly || busy || !reply.trim()}>{busy ? 'Sending…' : 'Send reply'}</button>
              </div>
            </form>
          ) : <p className="sub">This request is closed. Open a new one if you need anything else.</p>}
        </section>
      ) : (
        <>
          <section className="wds-cp-card">
            <div className="wds-cp-eyebrow">Ask us something</div>
            <form className="wds-portal-form" onSubmit={send}>
              <label>Subject<input value={subject} onChange={e => setSubject(e.target.value)} required maxLength={250} disabled={readOnly || busy}/></label>
              <label>Message<textarea value={message} onChange={e => setMessage(e.target.value)} rows={4} required disabled={readOnly || busy}/></label>
              <div className="wds-cp-acts">
                <button type="submit" className="primary" style={{ background: t.accent }} disabled={readOnly || busy || !subject.trim() || !message.trim()}>{busy ? 'Sending…' : 'Send'}</button>
                {note ? <span className="sub">{note}</span> : null}
              </div>
            </form>
          </section>
          <Table
            t={t}
            cols={['Ref', 'Subject', 'Updated', 'State']}
            empty={EMPTY.tickets}
            rows={me.tickets.map(tk => {
              const [state, tone] = ticketState(tk);
              return (
                <tr key={tk.id} className="wds-portal-row" onClick={() => setOpenTicket(tk.id)}>
                  <td style={{ fontFamily: MONO, fontSize: 12, color: t.ink2 }}>{tk.ref}</td>
                  <td>{tk.subject || '—'}</td>
                  <td>{day(tk.updated_at)}</td>
                  <td style={{ color: tone === 'warn' ? t.warn : tone === 'ok' ? t.ok : t.ink2, fontWeight: 500 }}>{state}</td>
                </tr>
              );
            })}
          />
        </>
      )}
    </>
  );
}

function ModuleView({ id, me, look, client, readOnly, openId, reload, onAccept, links = [] }) {
  const { t } = look;
  const stateCell = ([label, tone]) => <td style={{ color: tone === 'warn' ? t.warn : tone === 'ok' ? t.ok : t.ink2, fontWeight: 500 }}>{label}</td>;
  const ref = value => <td style={{ fontFamily: MONO, fontSize: 12, color: t.ink2 }}>{value}</td>;
  let content = null;
  if (id === 'orders') {
    content = (
      <Table t={t} cols={['Ref', 'What', 'Total', 'State']} empty={EMPTY.orders} rows={me.orders.map(o => (
        <tr key={o.id}>
          {ref(o.ref)}
          <td>{itemsLine(o.items) || day(o.created_at)}{o.tracking_url ? <> · <a href={o.tracking_url} target="_blank" rel="noreferrer" style={{ color: t.accent }}>Track ↗</a></> : null}</td>
          <td style={{ fontFamily: MONO, fontWeight: 500 }}>{money(o.total, o.currency)}</td>
          {stateCell(orderState(o))}
        </tr>
      ))}/>
    );
  } else if (id === 'quotes') {
    content = (
      <Table t={t} cols={['Ref', 'What for', 'Total', 'State']} empty={EMPTY.quotes} rows={me.quotes.map(q => (
        <tr key={q.id}>
          {ref(q.ref)}
          <td>{itemsLine(q.items) || day(q.created_at)}</td>
          <td style={{ fontFamily: MONO, fontWeight: 500 }}>{money(q.value)}</td>
          {q.can_accept ? (
            <td><button type="button" className="wds-portal-inline" style={{ background: t.accent }} disabled={readOnly} onClick={() => onAccept(q)}>Accept</button></td>
          ) : stateCell(quoteState(q))}
        </tr>
      ))}/>
    );
  } else if (id === 'invoices') {
    content = (
      <Table t={t} cols={['Ref', 'For', 'Amount', 'State']} empty={EMPTY.invoices} rows={me.invoices.map(i => (
        <tr key={i.id}>
          {ref(i.ref)}
          <td>{itemsLine(i.items) || i.note || day(i.created_at)}</td>
          <td style={{ fontFamily: MONO, fontWeight: 500 }}>{money(i.amount, i.currency)}</td>
          {stateCell(invoiceState(i))}
        </tr>
      ))}/>
    );
  } else if (id === 'bookings') {
    content = (
      <Table t={t} cols={['When', 'What', 'People', 'State']} empty={EMPTY.bookings} rows={me.bookings.map(b => (
        <tr key={b.id}>
          <td>{day(b.starts_at)} {time(b.starts_at)}</td>
          <td>{b.title || 'Booking'}</td>
          <td>{b.party || 1}</td>
          {stateCell(b.upcoming ? ['Upcoming', 'plain'] : ['Past', 'ok'])}
        </tr>
      ))}/>
    );
  } else if (id === 'messages') {
    const messages = me.tickets
      .flatMap(tk => tk.messages.filter(m => m.from === 'team').map(m => ({ ...m, ticket: tk })))
      .sort((a, b) => String(b.at).localeCompare(String(a.at)));
    content = (
      <Table t={t} cols={['When', 'Message', 'About', 'From']} empty={EMPTY.messages} rows={messages.map(m => (
        <tr key={`${m.ticket.id}-${m.id}`}>
          <td>{day(m.at)}</td>
          <td>{m.body.length > 160 ? `${m.body.slice(0, 160)}…` : m.body}</td>
          <td>{m.ticket.subject || m.ticket.ref}</td>
          <td>{m.author}</td>
        </tr>
      ))}/>
    );
  } else if (id === 'tickets') {
    content = <Tickets me={me} look={look} client={client} readOnly={readOnly} openId={openId} reload={reload}/>;
  } else if (id === 'profile') {
    const p = me.profile || {};
    const rows = [
      ['Name', p.name || me.customer.name], ['E-mail', p.email || me.customer.email], ['Phone', p.phone],
      ['Company', p.company], ['Address', [p.address, p.city, p.postcode].filter(Boolean).join(', ')],
      ['VAT number', p.vat_number], ['Account', p.account_ref],
    ].filter(([, v]) => v);
    content = (
      <section className="wds-cp-card">
        <ul className="wds-cp-side-list">{rows.map(([k, v]) => <li key={k}><b>{k}</b><span>{v}</span></li>)}</ul>
        {links.length ? (
          <div className="wds-cp-acts" style={{ marginTop: 12 }}>
            {links.map(link => <a key={link.url} className="wds-portal-pill" href={link.url}>{link.label}</a>)}
          </div>
        ) : (
          <p className="sub" style={{ marginTop: 12 }}>Something out of date? Send us a request under {look.label('tickets')} and we will change it.</p>
        )}
      </section>
    );
  }
  return (
    <>
      <div className="wds-cp-modhead">
        <div className="wds-cp-eyebrow">{id === 'profile' ? 'Your details' : look.label(id)}</div>
        <h3>{id === 'profile' ? 'Your details' : look.label(id)}</h3>
        <p>{MOD_SUB[id]}</p>
      </div>
      {content}
    </>
  );
}

/**
 * A signed-in customer's portal. `preview` marks a console preview (read-only, nothing is sent);
 * `onSignOut` is omitted when the page around the portal owns sign-out (WordPress).
 */
export function PortalView({ config, client, preview = false, signOut, signOutLabel = 'Sign out', onSessionLost, links = [] }) {
  const look = usePortalLook(config);
  const { t } = look;
  const [me, setMe] = useState(null);
  const [error, setError] = useState('');
  const [module, setModule] = useState('home');
  const [openId, setOpenId] = useState(null);
  const [toast, setToast] = useState('');

  const reload = useCallback(async () => {
    try {
      setMe(await client.me());
      setError('');
    } catch (err) {
      if (err.status === 401) onSessionLost?.();
      else setError(err.message);
    }
  }, [client, onSessionLost]);

  useEffect(() => { void reload(); }, [reload]);

  const go = (id, item) => {
    setModule(id);
    setOpenId(item ?? null);
    if (typeof window !== 'undefined') window.scrollTo?.({ top: 0, behavior: 'smooth' });
  };

  const accept = async quote => {
    if (preview) return;
    if (!window.confirm(`Accept quote ${quote.ref} for ${money(quote.value)}?`)) return;
    try {
      await client.acceptQuote(quote.id);
      setToast(`Quote ${quote.ref} accepted. We will be in touch.`);
      await reload();
    } catch (err) { setError(err.message); }
  };

  const brand = { initial: config.brand?.initial || 'P', name: config.name, logo: look.dark ? (config.brand?.logo_dark_url || config.brand?.logo_url) : config.brand?.logo_url };

  if (!me) {
    return (
      <PortalShell t={t} dark={look.dark} radius={look.radius} header={look.header} nav="tabs" brand={brand} navItems={[]} module="home" onModule={() => {}} className="wds-portal-live">
        {error ? <p className="wds-cp-err">{error}</p> : <p className="wds-portal-empty">Loading your account…</p>}
      </PortalShell>
    );
  }

  const counts = me.counts || {};
  const navItems = [
    { id: 'home', label: 'Activity', icon: ICON.stream },
    ...look.modules.map(id => ({ id, label: look.label(id), icon: MODS[id].icon })),
    { id: 'profile', label: 'Your details', icon: ICON.contact },
  ];
  const initials = (me.customer.name || me.customer.email || '?').split(/[\s@.]+/).filter(Boolean).slice(0, 2).map(s => s[0].toUpperCase()).join('');
  const homeCards = look.modules.filter(look.home).map(id => ({ id, rows: (me[id] || []).slice(0, 3) }));

  return (
    <PortalShell
      t={t}
      dark={look.dark}
      radius={look.radius}
      header={look.header}
      nav={look.nav}
      brand={brand}
      navItems={navItems}
      module={module}
      onModule={id => go(id)}
      counts={counts}
      className="wds-portal-live"
      right={(
        <>
          <span className="wds-portal-who">{me.customer.name || me.customer.email}</span>
          <span className="wds-cp-avatar">{initials}</span>
          {signOut ? <button type="button" className="wds-portal-signout" onClick={signOut}>{signOutLabel}</button> : null}
        </>
      )}
    >
      {preview ? (
        <div className="wds-cp-warn">
          Preview as {me.customer.email || 'a customer with no records'}. This is what they see; nothing can be sent from a preview.
        </div>
      ) : null}
      {error ? <p className="wds-cp-err">{error}</p> : null}
      {toast ? <div className="wds-portal-toast" style={{ background: t.okBg, color: t.ok }}>{toast}</div> : null}

      {module === 'home' ? (
        <>
          {look.on('hero') ? <Hero me={me} look={look} config={config} go={go} onAccept={accept} readOnly={preview}/> : null}
          {look.on('account') && me.profile ? (
            (() => {
              const facts = [['E-mail', me.profile.email], ['Phone', me.profile.phone], ['Company', me.profile.company], ['Account', me.profile.account_ref]].filter(([, v]) => v);
              return facts.length ? (
                <div className="wds-cp-strip" style={{ gridTemplateColumns: `repeat(${facts.length}, minmax(0, 1fr))` }}>
                  {facts.map(([k, v]) => <div key={k}><b>{k}</b><span>{v}</span></div>)}
                </div>
              ) : null;
            })()
          ) : null}
          {homeCards.length ? (
            <div className="wds-cp-home-cards">
              {homeCards.map(card => (
                <article key={card.id}>
                  <header>
                    <b>{look.label(card.id)}</b>
                    <button type="button" onClick={() => go(card.id)}>Open</button>
                  </header>
                  <ul>
                    {card.rows.map(r => (
                      <li key={r.id}><span>{r.ref || r.title || r.subject}</span><span>{r.total != null ? money(r.total, r.currency) : r.amount != null ? money(r.amount, r.currency) : r.value != null ? money(r.value) : day(r.starts_at || r.updated_at)}</span></li>
                    ))}
                    {!card.rows.length ? <li><span style={{ color: t.ink3 }}>Nothing yet</span></li> : null}
                  </ul>
                </article>
              ))}
            </div>
          ) : null}
          {look.on('stream') ? <Stream me={me} look={look} go={go}/> : null}
        </>
      ) : (
        <ModuleView id={module} me={me} look={look} client={client} readOnly={preview} openId={openId} reload={reload} onAccept={accept} links={links}/>
      )}
      {config.white_label ? null : <p className="wds-portal-foot">Runs on <a href="https://welldonesuite.com" target="_blank" rel="noreferrer">Well Done Suite</a></p>}
    </PortalShell>
  );
}

/** A centred card for signing in, notices and errors, in the business's colours. */
export function PortalCard({ config, title, line, children, foot = true }) {
  const accent = config?.brand?.accent || '#0667CD';
  const logo = config?.brand?.logo_url;
  return (
    <div className="wds-cp-entry wds-portal-entry">
      <div className="wds-cp-entry-card">
        {logo ? <img className="wds-portal-entry-logo" src={logo} alt=""/> : <div className="mark" style={{ background: accent }}>{config?.brand?.initial || 'P'}</div>}
        <b>{title}</b>
        {line ? <div className="line">{line}</div> : null}
        {children}
        {foot && !config?.white_label ? <div className="wds-cp-entry-foot"><span>Runs on</span><i/><strong>Well Done Suite</strong></div> : null}
      </div>
    </div>
  );
}

/** Hosted sign-in: a one-time link by e-mail. */
export function MagicSignIn({ config, client, returnTo }) {
  const accent = config.brand?.accent || '#0667CD';
  const [email, setEmail] = useState('');
  const [name, setName] = useState('');
  const [sent, setSent] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const selfSignup = !!config.sign_in?.self_signup;

  if (!config.sign_in?.magic) {
    return <PortalCard config={config} title={config.name} line={`Sign-in is not open here yet. Contact ${config.name} for access.`}/>;
  }
  if (sent) {
    return (
      <PortalCard config={config} title="Check your e-mail" line={sent}>
        <p className="note">The link works once and expires after 15 minutes. Nothing arrived? Check spam, or try again.</p>
        <button type="button" className="wds-cp-entry-cta" style={{ background: accent }} onClick={() => setSent('')}>Use another address</button>
      </PortalCard>
    );
  }
  const submit = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    try {
      const res = await client.askForLink(email.trim(), name.trim(), returnTo);
      setSent(res.message || 'If that address is one we know, a sign-in link is on its way.');
    } catch (err) { setError(err.message); }
    finally { setBusy(false); }
  };
  return (
    <PortalCard config={config} title={config.name} line="Sign in to see your orders, quotes, invoices and messages. We e-mail you a link — no password to keep.">
      <form onSubmit={submit}>
        <label>E-mail<input type="email" autoComplete="email" required value={email} onChange={e => setEmail(e.target.value)} placeholder="you@example.com"/></label>
        {selfSignup ? <label>Your name <em className="wds-portal-optional">(new customers)</em><input autoComplete="name" value={name} onChange={e => setName(e.target.value)}/></label> : null}
        {error ? <p className="wds-cp-err">{error}</p> : null}
        <button type="submit" className="wds-cp-entry-cta" style={{ background: accent }} disabled={busy}>{busy ? 'Sending…' : 'Send me a sign-in link'}</button>
      </form>
      <p className="note">{selfSignup ? 'New here? Enter your e-mail and name and we will open an account for you.' : `Use the e-mail address you gave ${config.name}.`}</p>
    </PortalCard>
  );
}
