/*
 * The customer portal a customer opens: what needs them, then the quote, the invoice, the visit, the
 * conversation, how they get in, and the one quick check. Hosted on its own address (HostedPortal.jsx)
 * and inside a connected WordPress shop's My Account page (embed.jsx).
 *
 * The screens are the Portal* templates (src/v2/templates), fed here with what the API sends and nothing
 * else. Every template prop that has a sample default is passed explicitly, so no sample business can
 * reach a customer; src/portal/portal-live.test.jsx fails if one does.
 */
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '../v2/ui/Button.jsx';
import { PortalAccess, PortalCheck } from '../v2/templates/PortalAccess.jsx';
import { PortalDetails } from '../v2/templates/PortalDetails.jsx';
import { PortalHome } from '../v2/templates/PortalHome.jsx';
import { PortalMessage } from '../v2/templates/PortalMessage.jsx';
import { PortalNotice } from '../v2/templates/PortalEntry.jsx';
import { PortalPay } from '../v2/templates/PortalPay.jsx';
import { PortalQuote } from '../v2/templates/PortalQuote.jsx';
import { PortalVisit } from '../v2/templates/PortalVisit.jsx';
import { dayMonth, initialsOf, moneyFromPence, moneyText, whenInZone } from './format.js';
import { saveBlob } from './files.js';
import {
  allowed, bankOf, brandOf, detailRows, deviceWord, devicesOf, documentsOf, homeModel, invoiceModel, isOpenInvoice, isPreview, itemsShort,
  lineMeta, passNow, quoteFigures, sessionKind, siteOf, slotsOf, targetOf, threadsOf, visitModel,
} from './model.js';

const HOME = { screen: 'home', id: null, ctx: null };

/**
 * Which screen is showing. Hosted, each one is a step in the browser's history so Back goes where a
 * customer expects, while the address stays the one they opened. Inside a shop page nothing is pushed.
 */
function useRoute(useHistory) {
  const [route, setRoute] = useState(() => (useHistory && window.history.state && window.history.state.wdsPortal) || HOME);
  useEffect(() => {
    if (!useHistory) return undefined;
    window.history.replaceState({ wdsPortal: route }, '');
    const back = (event) => setRoute((event.state && event.state.wdsPortal) || HOME);
    window.addEventListener('popstate', back);
    return () => window.removeEventListener('popstate', back);
    // The first screen is written into history once; later screens are pushed by `go`.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [useHistory]);
  const go = useCallback((screen, id = null, ctx = null) => {
    const next = { screen, id, ctx };
    setRoute(next);
    if (useHistory) window.history.pushState({ wdsPortal: next }, '');
    if (typeof window.scrollTo === 'function') window.scrollTo(0, 0);
  }, [useHistory]);
  return [route, go];
}

const firstLine = (text) => String(text).split('\n')[0].trim().slice(0, 70) || 'A message';

const currencyOf = (me, config) => (config && config.currency)
  || (me.invoices && me.invoices[0] && me.invoices[0].currency)
  || (me.orders && me.orders[0] && me.orders[0].currency)
  || 'GBP';

/**
 * A signed-in customer's portal. `mode` is 'hosted' (a remembered device), 'preview' (the console's
 * read-only look) or 'embed' (a WordPress shop page, signed in by the shop). `signOut` is left out when the
 * page around the portal owns sign-out. `classicUrl` is the shop's standard account page, the way out of the check a shop
 * session meets before its account opens.
 */
export function PortalView({ config, client, mode = 'hosted', initialTo = '', signOut, onSessionLost, links = [], classicUrl = '' }) {
  const [me, setMe] = useState(null);
  const [load, setLoad] = useState('loading');
  const [error, setError] = useState('');
  const [route, go] = useRoute(mode === 'hosted');
  const [documents, setDocuments] = useState({ state: 'loading', list: [] });
  const [devices, setDevices] = useState({ state: 'loading', list: [] });
  const [slots, setSlots] = useState({ state: 'loading', list: [], id: null, canChange: true, message: '', zone: '', current: null });
  const dirty = useRef(false);
  const [notice, setNotice] = useState('');
  const first = useRef(true);
  const lostRef = useRef(onSessionLost);
  lostRef.current = onSessionLost;
  const lost = useCallback(() => { if (lostRef.current) lostRef.current(); }, []);
  const brand = brandOf(config, config?.chrome?.theme_mode === 'dark');
  const dark = config?.chrome?.theme_mode === 'dark';
  const allow = allowed(config);
  const site = siteOf(config);
  const powered = !config?.white_label && config?.powered_by !== false;

  const reload = useCallback(async () => {
    try {
      const data = await client.me();
      setMe(data);
      setLoad('ready');
      setError('');
      return data;
    } catch (failure) {
      if (failure.status === 401 && lostRef.current) { lost(); return null; }
      setError(failure.status === 401 && mode === 'preview' ? 'This preview has expired. Open a new one from the console.' : failure.message);
      setLoad((was) => (was === 'ready' ? was : 'failed'));
      return null;
    }
  }, [client, lost, mode]);

  // A shop session that holds no pass is refused everything but the check, and says so: the account is read again,
  // and what that read says (held, with nothing in it) is what shows.
  useEffect(() => (client.onHeld ? client.onHeld(() => { void reload(); }) : undefined), [client, reload]);

  useEffect(() => {
    let live = true;
    reload().then((data) => {
      if (!live || !data || !first.current) return;
      first.current = false;
      const target = targetOf(initialTo, data);
      if (target) go(target.screen, target.id ?? null, target.ctx ?? null);
    });
    return () => { live = false; };
    // The first read decides where the link opens; reads after an action must not move the customer.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [client]);

  const loadDocuments = useCallback(async () => {
    setDocuments((was) => ({ ...was, state: 'loading' }));
    try {
      setDocuments({ state: 'ready', list: documentsOf(await client.documents()) });
    } catch (failure) {
      if (failure.status === 401) { lost(); return; }
      setDocuments({ state: 'failed', list: [] });
    }
  }, [client, lost]);

  // Nothing is read for a session that is held: there is only the check to show.
  const held = !!(me && me.check && me.check.held);
  const ready = load === 'ready' && !held;
  useEffect(() => { if (ready) void loadDocuments(); }, [ready, loadDocuments]);

  const loadDevices = useCallback(async () => {
    setDevices((was) => ({ ...was, state: 'loading' }));
    try { setDevices({ state: 'ready', list: devicesOf(await client.devices()) }); } catch (failure) {
      if (failure.status === 401) { lost(); return; }
      setDevices({ state: 'failed', list: [] });
    }
  }, [client, lost]);

  const loadSlots = useCallback(async (bookingId) => {
    setSlots((was) => ({ ...was, state: 'loading', list: [], id: bookingId }));
    try {
      const out = slotsOf(await client.bookingSlots(bookingId));
      setSlots({ state: 'ready', list: out.slots, id: bookingId, canChange: out.canChange, message: out.message, zone: out.zone, current: out.current });
    } catch (failure) {
      if (failure.status === 401) { lost(); return; }
      setSlots({ state: 'failed', list: [], id: bookingId, canChange: true, message: '', zone: '', current: null });
    }
  }, [client, lost]);

  const screen = route.screen;
  // A visit that was cancelled leaves the list: the screen keeps saying so until the customer goes back, and Home is read again then.
  useEffect(() => { if (screen === 'home' && dirty.current) { dirty.current = false; void reload(); } }, [screen, reload]);
  useEffect(() => { if (screen === 'access') void loadDevices(); }, [screen, loadDevices]);
  useEffect(() => { if (screen === 'visit' && route.id != null) void loadSlots(route.id); }, [screen, route.id, loadSlots]);

  if (!me) {
    return <PortalNotice brand={brand} dark={dark} title={load === 'failed' ? 'Couldn’t load your account' : 'Loading your account…'}
      line={load === 'failed' ? error || 'Check your connection and try again.' : undefined} powered={powered}>
      {load === 'failed' ? <Button big onClick={() => { setLoad('loading'); void reload(); }}>Try again</Button> : null}
    </PortalNotice>;
  }

  const kind = sessionKind(me);
  const preview = isPreview(me) || mode === 'preview';
  const previewWho = me.customer && me.customer.email;
  const check = me.check || {};
  const passed = passNow(check);
  const currency = currencyOf(me, config);
  const phoneLine = brand.phone ? ` on ${brand.phone}` : '';
  const common = { brand, dark, powered };
  const state = { readOnly: preview, previewWho };
  const home = () => go('home');
  const toTarget = (target) => go(target.screen, target.id ?? null, target.ctx ?? null);

  /* ── Doing things ───────────────────────────────────────────────────────────────────────────── */

  const approve = (quote) => async () => {
    try { await client.acceptQuote(quote.id); await reload(); return { ok: true }; } catch (failure) { return { error: failure.message }; }
  };

  const decline = (quote) => async (reason) => {
    try { await client.declineQuote(quote.id, reason); await reload(); return { ok: true }; } catch (failure) { return { error: failure.message }; }
  };

  const sendMessage = (thread, about) => async (text) => {
    try {
      if (thread && thread.open) await client.reply(thread.id, text);
      else await client.openTicket((about && about.subject) || firstLine(text), text);
      await reload();
      return { ok: true };
    } catch (failure) { return { error: failure.message }; }
  };

  /** The business's notice has gone by, or it takes no changes online: the controls go, and the API's own words stay on the screen. */
  const closed = (failure) => ['too_late', 'not_online', 'passed'].includes(failure.code);

  const moveVisit = (booking) => async (slot) => {
    try {
      const out = await client.moveBooking(booking.id, slot.startsAt);
      await reload();
      void loadSlots(booking.id);
      return { ok: true, label: out.booking && out.booking.label };
    } catch (failure) {
      if (failure.status === 401) lost();
      else if (closed(failure)) setSlots((was) => ({ ...was, canChange: false, message: '', list: [] }));
      // Someone else has the time, or it is no longer offered: the list changes under the customer, so it is read again.
      else if (['taken', 'not_offered', 'bad_time'].includes(failure.code)) void loadSlots(booking.id);
      return { error: failure.message };
    }
  };

  const cancelVisit = (booking) => async () => {
    try {
      await client.cancelBooking(booking.id);
      dirty.current = true;
      return { ok: true };
    } catch (failure) {
      if (failure.status === 401) lost();
      else if (closed(failure)) setSlots((was) => ({ ...was, canChange: false, message: '', list: [] }));
      return { error: failure.message };
    }
  };

  const removeDevice = async (device) => {
    try {
      const out = await client.removeDevice(device.id);
      if (out && out.current) { lost(); return { ok: true }; }
      await loadDevices();
      return { ok: true };
    } catch (failure) { return { error: failure.message }; }
  };

  const answerCheck = async (answer) => {
    try { await client.check(answer); await reload(); return { ok: true }; } catch (failure) {
      if (failure.code === 'check_failed') return { wrong: true, remaining: Number(failure.body.remaining) || 0, lock: !!failure.body.locked };
      if (failure.code === 'check_locked') {
        return { locked: true, untilNewLink: !!failure.body.until_new_link, minutes: Math.max(1, Math.ceil((Number(failure.body.retry_after) || 0) / 60)) };
      }
      if (failure.code === 'no_check_answer') return { noAnswer: true };
      return { error: failure.message };
    }
  };

  const saveDetails = async (changes) => {
    try { const out = await client.updateProfile(changes); await reload(); return { ok: true, ...out }; } catch (failure) {
      if (failure.code === 'check_required') {
        go('check', null, { purpose: 'details', then: { screen: 'details' } });
        return { error: 'Your quick check has run out. Answer it again to save.' };
      }
      if (failure.code === 'no_check_answer') return { error: `Call ${brand.name} to change your details.` };
      return { error: failure.message };
    }
  };

  const toCheck = (doc) => go('check', null, { purpose: 'document', then: { doc: doc.id } });

  /* A shop customer the shop did not vouch for sees the check first, and the account only after it. */
  if (held) {
    return <PortalCheck
      {...common} {...state}
      question={check.question || 'postcode'}
      hint=""
      purpose="open"
      noAnswer={check.answer_set === false}
      leave={classicUrl ? { href: classicUrl, label: 'Use the standard account page' } : null}
      onCheck={answerCheck}
      onPassed={() => {}}
    />;
  }

  const openDocument = async (doc) => {
    setNotice('');
    // A private file is opened only after the quick check. The device's own pass is looked at first; the API has the last word.
    if (doc.private && check.asked && !passed) { toCheck(doc); return; }
    try {
      if (!doc.private && client.mode === 'cookie') { window.open(client.documentUrl(doc.id), '_blank', 'noopener'); return; }
      saveBlob(await client.documentBlob(doc.id), doc.name);
    } catch (failure) {
      if (failure.code === 'check_required') { toCheck(doc); return; }
      setNotice(failure.message || 'Couldn’t open that document. Try again.');
    }
  };

  /** "Download as PDF": a plain link to the portal's own address for a cookie session, a fetched file for the shop and the preview. */
  const pdfFor = (kind, record) => (client.mode === 'cookie'
    ? { href: client.pdfUrl(kind, record.id) }
    : { onOpen: async () => saveBlob(await client.pdfBlob(kind, record.id), `${record.ref || kind}.pdf`) });

  /* ── Screens ──────────────────────────────────────────────────────────────────────────────────── */

  const notFound = (what) => <PortalNotice {...common} title={`We can’t find ${what}`} line={`It may have been changed or removed. Go back to ${brand.name} to see what is open.`}>
    <Button big onClick={home}>Back to {brand.name}</Button>
  </PortalNotice>;

  if (screen === 'quote') {
    const quote = (me.quotes || []).find((row) => String(row.id) === String(route.id));
    if (!quote) return notFound('that quote');
    const cur = quote.currency || currency;
    const money = quoteFigures(quote);
    const figures = money.discount > 0
      ? [
        { label: 'Subtotal', value: moneyFromPence(money.subtotal, cur) },
        { label: `Discount ${quote.discount_percent}%`, value: `-${moneyFromPence(money.discount, cur)}` },
        { label: 'Total', value: moneyFromPence(money.total, cur), total: true },
      ]
      : [{ label: 'Total', value: moneyFromPence(money.total, cur), total: true }];
    return <PortalQuote
      key={`quote-${quote.id}`} {...common} {...state}
      title={`Quote ${quote.ref}`}
      intro={`${quote.sender ? `Sent by ${quote.sender} at ${brand.name}` : `From ${brand.name}`}, dated ${dayMonth(quote.created_at)}.`}
      lines={(quote.items || []).map((item, index) => ({ key: index, name: item.name, meta: lineMeta(item, cur), total: moneyText(item.total, cur) }))}
      figures={figures}
      until=""
      validLine={quote.valid_until ? `Valid until ${dayMonth(quote.valid_until)}.` : ''}
      pdf={pdfFor('quote', quote)}
      state={quote.stage === 'won' ? 'won' : quote.stage === 'lost' ? 'lost' : quote.can_accept ? 'open' : 'closed'}
      canDecline={quote.can_decline !== false}
      off={allow.approve ? '' : `Approving a quote from here is switched off. Contact ${brand.name}${phoneLine} to go ahead.`}
      onBack={home}
      onApprove={approve(quote)}
      onDecline={decline(quote)}
      onAsk={() => go('message', null, { subject: `Question about quote ${quote.ref}` })}
    />;
  }

  if (screen === 'pay') {
    const invoice = (me.invoices || []).find((row) => String(row.id) === String(route.id));
    if (!invoice) return notFound('that invoice');
    const others = (me.invoices || []).filter((row) => row.id !== invoice.id && isOpenInvoice(row)).map((row) => ({
      key: row.id, id: row.id, name: `${row.ref}${itemsShort(row.items) ? `, ${itemsShort(row.items)}` : ''}`,
      meta: [moneyText(row.amount, row.currency), row.due_at ? `due ${dayMonth(row.due_at)}` : ''].filter(Boolean).join(' · '),
    }));
    return <PortalPay
      key={`pay-${invoice.id}`} {...common} {...state}
      invoice={invoiceModel(invoice)}
      bank={bankOf(invoice)}
      pdf={pdfFor('invoice', invoice)}
      others={others}
      cardAvailable={false}
      off={allow.pay ? '' : `Paying from here is switched off. Ask ${brand.name}${phoneLine} how to pay.`}
      onBack={home}
      onOpenOther={(other) => go('pay', other.id)}
    />;
  }

  if (screen === 'visit') {
    const booking = (me.bookings || []).find((row) => String(row.id) === String(route.id));
    if (!booking) return notFound('that visit');
    const visit = visitModel(booking);
    const mine = slots.id === booking.id;
    // The business's own time zone, from the API: the same wording every customer reads, wherever they are.
    const said = mine && slots.zone && slots.current ? whenInZone(slots.current.starts_at, slots.zone) : '';
    return <PortalVisit
      key={`visit-${booking.id}`} {...common} {...state}
      visit={{ title: visit.title, at: said || (mine && slots.state === 'loading' ? '' : visit.at) }}
      slots={mine ? slots.list : []}
      slotsState={mine ? slots.state : 'loading'}
      canChange={mine ? slots.canChange : true}
      message={mine ? slots.message : ''}
      onRetry={() => loadSlots(booking.id)}
      sent={[]}
      past={!visit.upcoming}
      off={allow.booking ? '' : `Moving or cancelling a visit from here is switched off. Call ${brand.name}${phoneLine}.`}
      onBack={home}
      onMove={moveVisit(booking)}
      onCancel={cancelVisit(booking)}
    />;
  }

  if (screen === 'message') {
    const threads = threadsOf(me);
    const ctx = route.ctx || {};
    const selected = ctx.ticketId != null ? threads.find((thread) => thread.id === ctx.ticketId) || null : null;
    return <PortalMessage
      key={`message-${selected ? selected.id : 'new'}`} {...common} {...state}
      threads={threads}
      selected={selected}
      onSelect={(id) => go('message', null, id == null ? null : { ticketId: id })}
      aboutLine={ctx.subject ? `About: ${ctx.subject}.` : ''}
      prefill={ctx.prefill || ''}
      off={allow.message ? '' : `Sending messages from here is switched off. Contact ${brand.name}${phoneLine || (brand.email ? ` at ${brand.email}` : '')}.`}
      onBack={home}
      onSend={sendMessage(selected, ctx)}
    />;
  }

  if (screen === 'access') {
    if (kind !== 'device') {
      return <PortalNotice {...common} title="Devices are managed where you signed in" line={`You came in through ${kind === 'wp' ? 'the shop' : 'a preview'}, so there is nothing to manage here.`}>
        <Button big onClick={home}>Back to {brand.name}</Button>
      </PortalNotice>;
    }
    const profile = me.profile || {};
    const word = deviceWord(me.device && me.device.label);
    return <PortalAccess
      {...common} {...state}
      rememberDays={(me.access && me.access.remember_days) || 180}
      thisDevice={word}
      devices={devices.list}
      devicesState={devices.state}
      onRetry={loadDevices}
      onRemove={removeDevice}
      onSignOut={signOut}
      onAskNewLink={() => go('message', null, { subject: 'A new link', prefill: 'Someone else may have my link. Please send me a new one.' })}
      onChangeDetails={() => go('details')}
      person={{ name: profile.name || me.customer.name || '', email: me.customer.email, initials: initialsOf(profile.name || me.customer.name, me.customer.email) }}
      onBack={home}
    />;
  }

  if (screen === 'details') {
    return <PortalDetails
      {...common} {...state}
      rows={detailRows(me.profile, passed)}
      passed={passed}
      canChange={!!check.asked}
      links={links}
      onBack={home}
      onCheck={(purpose) => go('check', null, { purpose, then: { screen: 'details' } })}
      onSave={saveDetails}
      onAskEmail={() => go('message', null, { subject: 'Changing my e-mail address', prefill: 'Please change the e-mail address on my account to ' })}
    />;
  }

  if (screen === 'check') {
    const ctx = route.ctx || {};
    const proceed = () => {
      const then = ctx.then || { screen: 'details' };
      if (then.doc != null) {
        // A new tab opened after a round trip to the API would be blocked as a pop-up, so the customer opens it themselves.
        home();
        setNotice('Thank you, that’s right. You can open the document now.');
        return;
      }
      go(then.screen || 'details', then.id ?? null, then.ctx ?? null);
    };
    const profile = me.profile || {};
    return <PortalCheck
      {...common} {...state}
      question={check.question || 'postcode'}
      hint={check.question === 'postcode' && profile.city ? `The address we have is in ${profile.city}.` : ''}
      purpose={ctx.purpose || 'details'}
      noAnswer={check.answer_set === false}
      onCheck={answerCheck}
      onPassed={proceed}
      onCancel={() => go(ctx.then && ctx.then.doc != null ? 'home' : 'details')}
    />;
  }

  /* ── Home ─────────────────────────────────────────────────────────────────────────────────────── */

  const model = homeModel(me, { currency });
  const word = deviceWord(me.device && me.device.label);
  const manage = <button type="button" className="v2-portal-link" onClick={() => go('access')}>Manage</button>;
  let footer = null;
  if (kind === 'device') footer = <>Opened from your link · This {word} is remembered · {manage}</>;
  else if (kind === 'wp') footer = signOut ? <>Signed in through the shop · <button type="button" className="v2-portal-link" onClick={signOut}>Sign out</button></> : 'Signed in through the shop';
  else if (kind === 'preview') footer = 'Preview · nothing is sent from here';

  return <PortalHome
    {...common}
    name={model.name}
    trade=""
    initials={initialsOf(model.fullName, me.customer.email)}
    whoLabel={`${model.fullName || me.customer.email}: ${kind === 'device' ? 'how you get in' : 'your account'}`}
    sentence={model.sentence}
    needs={model.needs}
    onTheWay={model.onTheWay}
    comingUp={model.comingUp}
    documents={documents.list}
    documentsState={documents.state}
    onRetryDocuments={loadDocuments}
    notice={notice}
    footer={footer}
    onOpen={(item) => { if (item.target) toTarget(item.target); }}
    onDocument={openDocument}
    onAccess={kind === 'device' ? () => go('access') : null}
    onMessage={() => go('message')}
    site={kind === 'preview' ? null : site}
    preview={preview}
    previewWho={previewWho}
  />;
}
