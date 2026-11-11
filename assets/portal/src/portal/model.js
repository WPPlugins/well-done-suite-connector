/*
 * What the portal's screens say, worked out from what the API sent and nothing else. Every function
 * here is pure: give it `me` (GET /v1/p/:tenant/me) and the portal config and it returns the words
 * and rows a screen draws. Nothing is invented. A thing the API did not send is not here, and a
 * screen that needs it says so in words.
 */
import {
  dayMonth, daysBetween, firstWord, humanise, initialsOf, moneyFromPence, moneyText, numberWord, penceOf, plural,
  time24, toDate, weekdayDate, webAddress, whenText,
} from './format.js';

const list = (value) => (Array.isArray(value) ? value : []);
const lower = (value) => String(value || '').toLowerCase();

/* The business -------------------------------------------------------------------------------- */

const HEX = /^#[0-9a-f]{6}$/i;

/** The business's name, mark, colour and way of being reached, from the portal config. */
export function brandOf(config, dark = false) {
  const brand = (config && config.brand) || {};
  const contact = (config && config.contact) || {};
  const name = String((config && config.name) || '').trim();
  return {
    name,
    initial: String(brand.initial || name.charAt(0) || 'P').toUpperCase().slice(0, 2),
    accent: HEX.test(String(brand.accent)) ? String(brand.accent) : '#1F3A5F',
    logo: webAddress(dark ? (brand.logo_dark_url || brand.logo_url) : brand.logo_url),
    phone: String(contact.phone || '').trim(),
    email: String(contact.email || '').trim(),
  };
}

/** Where the customer may go back to: the business's own website, when it is not WordPress. */
export function siteOf(config) {
  const site = config && config.website;
  return site && /^https?:\/\//i.test(String(site.url || '')) ? { url: site.url, label: site.label || site.url } : null;
}

/** The three things the business may switch off, and the one that is blocked until Karol decides. */
export function allowed(config) {
  const actions = (config && config.actions) || {};
  const on = (key) => actions[key] !== false;
  return { approve: on('quote_approve'), pay: on('invoice_pay'), booking: on('booking_change'), message: on('message') };
}

/* What kind of session this is -------------------------------------------------------------------- */

/** `device` (a remembered browser), `wp` (signed in by the shop), `preview` (the console) or `legacy`. */
export function sessionKind(me) {
  if (me && me.customer && me.customer.preview) return 'preview';
  return String((me && me.access && me.access.kind) || 'legacy');
}

export const isPreview = (me) => sessionKind(me) === 'preview';

/** "phone", "computer", "tablet" or "device": what a remembered browser is, in the customer's words. */
export function deviceWord(label) {
  const text = String(label || '');
  if (/iPhone|Android/.test(text)) return 'phone';
  if (/iPad/.test(text)) return 'tablet';
  if (/Mac|Windows|Linux|Chromebook/.test(text)) return 'computer';
  return 'device';
}

/* Money ----------------------------------------------------------------------------------------- */

/**
 * What a quote comes to, in whole pence. The API says it (`subtotal`, `discount`, `total`: its value less the
 * discount, the same figures the quote's PDF states); a quote without them is worked out the same way here,
 * on whole numbers.
 */
export function quoteFigures(quote) {
  if (quote && quote.total != null && quote.subtotal != null) {
    return { subtotal: penceOf(quote.subtotal), discount: penceOf(quote.discount), total: penceOf(quote.total) };
  }
  const subtotal = penceOf(quote && quote.value);
  const discount = Math.round((subtotal * (Number(quote && quote.discount_percent) || 0)) / 100);
  return { subtotal, discount, total: subtotal - discount };
}

/** "2 × £6,980.00": what a line is, when the API said its unit price; the quantity alone when it did not. */
export function lineMeta(item, currency) {
  const qty = Number(item.quantity) || 1;
  if (item.unit_price != null) return `${qty} × ${moneyText(item.unit_price, currency)}`;
  return qty > 1 ? `Quantity ${qty}` : '';
}

/** "2 × Combi oven, Fitting and 1 more". */
export function itemsLine(items) {
  const names = list(items).filter((item) => item && item.name).map((item) => (item.quantity > 1 ? `${item.quantity} × ${item.name}` : item.name));
  if (names.length <= 2) return names.join(' and ');
  return `${names[0]}, ${names[1]} and ${names.length - 2} more`;
}

/** "Combi oven and 1 more": the first thing on it, and how many more, for a row that has little room. */
export function itemsShort(items) {
  const names = list(items).filter((item) => item && item.name).map((item) => item.name);
  if (!names.length) return '';
  return names.length === 1 ? names[0] : `${names[0]} and ${names.length - 1} more`;
}

/* Invoices ------------------------------------------------------------------------------------- */

export const isOpenInvoice = (invoice) => invoice.state === 'sent' || invoice.state === 'overdue';

/** Whether an unpaid invoice is late, and by how many days, counted where the customer is. */
export function lateness(invoice, now = new Date()) {
  const due = toDate(invoice && invoice.due_at);
  const days = due ? Math.max(daysBetween(due, now), 0) : 0;
  const late = !!invoice && isOpenInvoice(invoice) && (invoice.state === 'overdue' || days > 0);
  const text = !late ? '' : days > 0 ? `${days} ${plural(days, 'day')} late` : 'Overdue';
  return { late, days, text, due };
}

/**
 * The figures under an invoice's lines. VAT is shown as the API gave it: one row for each rate when it split the
 * lines by rate, the one total when it only had that, and none when it had neither.
 */
export function invoiceFigures(invoice) {
  const cur = invoice.currency;
  const open = isOpenInvoice(invoice);
  const rows = [];
  const byRate = list(invoice.vat).filter((row) => Number(row.tax) > 0);
  if (Number(invoice.tax_total) > 0 && Number(invoice.net_total) > 0) {
    rows.push({ label: 'Subtotal', value: moneyText(invoice.net_total, cur) });
    if (byRate.length) for (const row of byRate) rows.push({ label: `VAT ${row.rate}%`, value: moneyText(row.tax, cur) });
    else rows.push({ label: 'VAT', value: moneyText(invoice.tax_total, cur) });
  }
  rows.push({ label: open ? 'To pay' : 'Total', value: moneyText(invoice.amount, cur), total: true });
  return rows;
}

/** One invoice as the Pay screen draws it. */
export function invoiceModel(invoice, now = new Date()) {
  const cur = invoice.currency;
  const { late, text, due } = lateness(invoice, now);
  const open = isOpenInvoice(invoice);
  return {
    id: invoice.id,
    ref: invoice.ref,
    paid: invoice.state === 'paid',
    open,
    state: invoice.state,
    late,
    lateText: late ? `${text}${due ? ` · was due ${dayMonth(due)}` : ''}` : (open && due ? `Due ${dayMonth(due)}` : ''),
    amount: moneyText(invoice.amount, cur),
    note: String(invoice.note || '').trim(),
    lines: list(invoice.items).map((item, index) => ({
      key: `${index}-${item.name}`, name: item.name, meta: lineMeta(item, cur), total: moneyText(item.total, cur),
    })),
    figures: invoiceFigures(invoice),
  };
}

/** The bank details, only when all three are there. The server parses them; the portal never guesses. */
export function bankOf(source) {
  const bank = source && source.bank;
  if (!bank) return null;
  const name = String(bank.account_name || '').trim();
  const sort = String(bank.sort_code || '').trim();
  const number = String(bank.account_number || '').trim();
  return name && sort && number ? { name, sort, number } : null;
}

/* The orders, quotes and visits on Home ---------------------------------------------------------------- */

const ORDER_STEPS = ['Received', 'Being prepared', 'On its way', 'Done'];
const ORDER_ENDED = ['cancelled', 'refunded', 'failed'];

/** Where an order is: a job moves through the steps of its own service, goods through four. */
export function orderProgress(order) {
  if (Array.isArray(order.steps) && order.steps.length) {
    const at = order.steps.indexOf(order.step);
    return { steps: order.steps, step: Math.max(0, at), done: at === order.steps.length - 1 };
  }
  const status = lower(order.status);
  let step = 0;
  if (['completed', 'done', 'delivered', 'collected'].includes(status)) step = 3;
  else if (['shipped', 'dispatched', 'ready', 'out_for_delivery', 'in_transit'].includes(status) || order.tracking_url || order.tracking_number) step = 2;
  else if (['processing', 'in_progress', 'in-progress', 'preparing', 'confirmed'].includes(status)) step = 1;
  return { steps: ORDER_STEPS, step, done: step >= 3 };
}

export const orderIsOnItsWay = (order) => !orderProgress(order).done && !ORDER_ENDED.includes(lower(order.status));

/** An order's row of ticks: done, the one it is at, and what is still to come. */
export function journeyOf(order) {
  const { steps, step, done } = orderProgress(order);
  return steps.map((name, index) => ({ name, when: !done && index === step ? 'Now' : '', state: done || index < step ? 'done' : index === step ? 'now' : 'next' }));
}

function orderRow(order) {
  const next = order.job && order.job.next;
  const said = next && next.label ? `Next: ${next.label}${next.at ? ` · ${next.at}` : ''}` : (order.updates && order.updates[0] && order.updates[0].text) || humanise(order.status);
  return {
    key: `order-${order.id}`,
    name: `${itemsShort(order.items) || 'Order'}, order ${order.ref}`,
    meta: said,
    steps: journeyOf(order),
    tracking: webAddress(order.tracking_url),
  };
}

function lastTeamWord(ticket) {
  const team = list(ticket.messages).filter((message) => message.from === 'team');
  return team[team.length - 1] || null;
}

/** A sentence of what is open, in the order of need: quotes, invoices, replies, orders, then visits. */
export function homeSentence({ quotes = 0, invoices = 0, replies = 0, orders = 0, visits = [] }) {
  const parts = [];
  const lead = (n, one, first) => (n === 1 ? (first ? one : 'one') : numberWord(n));
  const first = () => parts.length === 0;
  if (quotes) parts.push(`${lead(quotes, 'a', first())} ${plural(quotes, 'quote')} to approve`);
  if (invoices) parts.push(`${lead(invoices, 'one', first())} ${plural(invoices, 'invoice')} to pay`);
  if (replies) parts.push(`${lead(replies, 'a', first())} ${plural(replies, 'reply', 'replies')} to read`);
  if (orders) parts.push(orders === 1 ? `${first() ? 'an' : 'one'} order on its way` : `${numberWord(orders)} orders on their way`);
  if (visits.length) {
    const next = weekdayDate(visits[0]);
    parts.push(visits.length === 1 ? `a visit on ${next}` : `${numberWord(visits.length)} visits coming up, the next on ${next}`);
  }
  if (!parts.length) return 'Nothing needs you right now.';
  const joined = parts.length === 1 ? parts[0] : parts.length === 2 ? parts.join(' and ') : `${parts.slice(0, -1).join(', ')}, and ${parts[parts.length - 1]}`;
  return `${joined.charAt(0).toUpperCase()}${joined.slice(1)}.`;
}

/**
 * Everything Home draws from `me`. `needs` is quotes to approve, invoices to pay (the late ones first)
 * and replies waiting for the customer; only the first row is the one black button.
 */
export function homeModel(me, { now = new Date(), currency } = {}) {
  const quotes = list(me && me.quotes).filter((quote) => quote.can_accept);
  const invoices = list(me && me.invoices).filter(isOpenInvoice)
    .sort((a, b) => (lateness(b, now).late - lateness(a, now).late) || String(a.due_at).localeCompare(String(b.due_at)));
  const replies = list(me && me.tickets).filter((ticket) => ticket.waiting_on_you);
  const needs = [];
  for (const quote of quotes) {
    needs.push({
      key: `quote-${quote.id}`, name: `Quote ${quote.ref}${itemsShort(quote.items) ? ` for ${itemsShort(quote.items)}` : ''}`,
      meta: moneyFromPence(quoteFigures(quote).total, quote.currency || currency), action: 'Approve', target: { screen: 'quote', id: quote.id },
    });
  }
  for (const invoice of invoices) {
    const { late, text, due } = lateness(invoice, now);
    const what = String(invoice.note || '').trim() || itemsShort(invoice.items);
    needs.push({
      key: `invoice-${invoice.id}`,
      name: late ? `${invoice.ref} is ${text}` : due ? `${invoice.ref} is due ${dayMonth(due)}` : `${invoice.ref} to pay`,
      meta: [moneyText(invoice.amount, invoice.currency), late && due ? `was due ${dayMonth(due)}` : '', what].filter(Boolean).join(' · '),
      tone: late ? 'late' : '', action: 'Pay', target: { screen: 'pay', id: invoice.id },
    });
  }
  for (const ticket of replies) {
    const said = lastTeamWord(ticket);
    needs.push({
      key: `ticket-${ticket.id}`, name: ticket.subject || `Message ${ticket.ref}`,
      meta: said ? `${said.author || 'The team'}: ${String(said.body || '').slice(0, 90)}` : 'A reply is waiting', action: 'Read', target: { screen: 'message', ctx: { ticketId: ticket.id } },
    });
  }
  needs.forEach((row, index) => { row.primary = index === 0; });

  const onTheWay = list(me && me.orders).filter(orderIsOnItsWay).map(orderRow);
  const upcoming = list(me && me.bookings).filter((booking) => booking.upcoming).sort((a, b) => String(a.starts_at).localeCompare(String(b.starts_at)));
  const comingUp = upcoming.map((booking) => ({
    key: `booking-${booking.id}`, name: booking.title || 'Visit',
    meta: `${whenText(booking.starts_at)}${booking.party > 1 ? ` · ${booking.party} people` : ''}`, action: 'Move it', target: { screen: 'visit', id: booking.id },
  }));
  const profile = (me && me.profile) || {};
  const customer = (me && me.customer) || {};
  const name = String(profile.name || customer.name || '').trim();
  return {
    name: firstWord(name),
    fullName: name,
    needs,
    onTheWay,
    comingUp,
    sentence: homeSentence({ quotes: quotes.length, invoices: invoices.length, replies: replies.length, orders: onTheWay.length, visits: upcoming.map((b) => b.starts_at) }),
  };
}

/* Documents, visits, messages ----------------------------------------------------------------------- */

/** The documents the business shared with this customer, as rows. A private one says so. */
export function documentsOf(payload) {
  const rows = Array.isArray(payload) ? payload : list(payload && payload.documents);
  return rows.filter((doc) => doc && doc.id != null).map((doc) => {
    const isPrivate = doc.private === true || doc.private === 1;
    const shared = dayMonth(doc.shared_at || doc.created_at);
    return {
      key: `doc-${doc.id}`, id: doc.id, name: String(doc.title || doc.name || 'Document'), private: isPrivate,
      meta: [shared ? `Shared ${shared}` : '', isPrivate ? 'private, asks a quick check' : ''].filter(Boolean).join(' · '),
    };
  });
}

/** One booking as the Visit screen draws it. */
export function visitModel(booking) {
  return {
    id: booking.id, ref: booking.ref || '', title: booking.title || 'Visit', at: whenText(booking.starts_at),
    startsAt: booking.starts_at, party: booking.party || 1, upcoming: booking.upcoming !== false,
  };
}

/**
 * What the API says about moving a visit: the free times (each with its `label`, written in the business's own time
 * zone, which is the only way a time is ever worded here), whether it can be changed at all, and if not why, in
 * the business's words with its number. The API decides what is free, so a slot it marks taken, or gives no label
 * for, is dropped.
 */
export function slotsOf(payload) {
  const rows = Array.isArray(payload) ? payload : list(payload && payload.slots);
  const slots = rows
    .filter((slot) => slot && slot.free !== false && slot.starts_at && slot.label)
    .map((slot) => ({ key: slot.starts_at, startsAt: slot.starts_at, at: String(slot.label), free: true }));
  const data = (payload && !Array.isArray(payload) && payload) || {};
  return {
    slots,
    canChange: data.can_change !== false,
    message: data.message ? String(data.message) : '',
    code: data.code || '',
    zone: data.zone || '',
    current: data.current && data.current.starts_at ? data.current : null,
  };
}

/** Conversations, newest first, each with what was last said. */
export function threadsOf(me) {
  return list(me && me.tickets).slice().sort((a, b) => String(b.updated_at).localeCompare(String(a.updated_at))).map((ticket) => {
    const messages = list(ticket.messages);
    const last = messages[messages.length - 1];
    return {
      id: ticket.id, ref: ticket.ref, subject: ticket.subject || `Message ${ticket.ref}`, open: ticket.open !== false,
      waiting: !!ticket.waiting_on_you, at: ticket.updated_at, when: dayMonth(ticket.updated_at),
      last: last ? String(last.body || '').slice(0, 120) : '',
      messages: messages.map((message) => ({
        id: message.id, from: message.from, author: message.from === 'you' ? 'You' : (message.author || 'The team'), body: message.body, at: message.at,
        when: [dayMonth(message.at), time24(message.at)].filter(Boolean).join(' · '),
      })),
    };
  });
}

/** Devices as the Access screen draws them: this one first, as "This device". */
export function devicesOf(payload) {
  return list(payload && payload.devices).map((device) => ({
    id: device.id,
    current: device.current === true,
    label: device.current ? 'This device' : (device.label || 'Unknown device'),
    meta: device.current
      ? `${device.label || 'Unknown device'} · open now`
      : `${weekdayDate(device.last_seen) ? `Last used ${weekdayDate(device.last_seen)}` : 'Not used lately'}`,
  })).sort((a, b) => Number(b.current) - Number(a.current));
}

/* Where an e-mailed or PDF link goes ------------------------------------------------------------------ */

const TARGET = /^(invoice|quote|order|booking|ticket|document):([A-Za-z0-9._-]{1,60})$/;

/** `invoice:INV-0142` from the link's `&to=` as a screen, or null when it points at nothing this customer has. */
export function targetOf(to, me) {
  const match = TARGET.exec(String(to || ''));
  if (!match) return null;
  const [, kind, ref] = match;
  if (kind === 'invoice') { const row = list(me && me.invoices).find((item) => item.ref === ref); return row ? { screen: 'pay', id: row.id } : null; }
  if (kind === 'quote') { const row = list(me && me.quotes).find((item) => item.ref === ref); return row ? { screen: 'quote', id: row.id } : null; }
  if (kind === 'booking') { const row = list(me && me.bookings).find((item) => String(item.ref) === ref || String(item.id) === ref); return row ? { screen: 'visit', id: row.id } : null; }
  if (kind === 'ticket') { const row = list(me && me.tickets).find((item) => item.ref === ref); return row ? { screen: 'message', ctx: { ticketId: row.id } } : null; }
  return null;
}

/* Your details ----------------------------------------------------------------------------------------- */

/** Whether this device holds a pass right now: the API's word, unless the time it gave has gone. */
export function passNow(check, now = new Date()) {
  if (!check || !check.passed) return false;
  return !check.passed_until || new Date(check.passed_until) > now;
}

/** The four details the API keeps back until the device holds a pass. */
export const GUARDED = [['phone', 'Phone'], ['address', 'Address'], ['postcode', 'Postcode'], ['account_ref', 'Account number']];

/**
 * The customer's details as rows. A guarded detail the API withheld is a row that says so
 * (`withheld: true`), never an empty value or a zero.
 */
export function detailRows(profile, passed) {
  const p = profile || {};
  const kept = new Set(list(p.withheld));
  const rows = [
    { key: 'name', label: 'Name', value: p.name || '' },
    { key: 'email', label: 'E-mail', value: p.email || '' },
    { key: 'company', label: 'Company', value: p.company || '' },
    { key: 'city', label: 'Town', value: p.city || '' },
  ];
  for (const [key, label] of GUARDED) {
    const hidden = kept.has(key) || (!passed && p[key] === undefined);
    rows.push({ key, label, value: hidden ? '' : String(p[key] ?? ''), withheld: hidden });
  }
  return rows;
}

export { initialsOf };
