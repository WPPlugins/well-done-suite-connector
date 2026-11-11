import React, { useEffect, useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { Field } from '../ui/Field.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { useAction } from './portal-action.js';
import { PortalBack, PortalFrame, PoweredBy, PreviewLine, SAMPLE_BRAND } from './PortalFrame.jsx';

/** The details a customer may change themselves. Their e-mail address is a request to the business, never a field. */
const EDITABLE = ['name', 'phone', 'company', 'address', 'city', 'postcode'];
const LABEL = { name: 'Name', phone: 'Phone', company: 'Company', address: 'Address', city: 'Town', postcode: 'Postcode' };

/**
 * What the business holds for the customer. The phone, address, postcode and account number are kept
 * back until the device has passed the quick check: a row for one says "Check to see this" and opens the
 * check, it is never drawn empty or as a zero. After a pass the details can be changed, and every change
 * is e-mailed to the address on record.
 */
export function PortalDetails({
  brand = SAMPLE_BRAND,
  rows = [],
  passed = false,
  canChange = true,
  links = [],
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  onBack,
  onCheck,
  onSave,
  onAskEmail,
}) {
  const [draft, setDraft] = useState({});
  const save = useAction(onSave);
  const byKey = Object.fromEntries(rows.map((row) => [row.key, row]));
  useEffect(() => {
    setDraft(Object.fromEntries(EDITABLE.map((key) => [key, byKey[key] ? byKey[key].value : ''])));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [passed, rows.map((row) => `${row.key}=${row.value}`).join('|')]);
  const editing = passed && !readOnly;
  const changes = Object.fromEntries(EDITABLE.filter((key) => byKey[key] && !byKey[key].withheld && draft[key] !== undefined && draft[key] !== byKey[key].value).map((key) => [key, draft[key]]));
  const dirty = Object.keys(changes).length > 0;

  const submit = async (event) => {
    event.preventDefault();
    if (dirty) await save.run(changes);
  };

  return <PortalFrame dark={dark}>
    <PortalBack brand={brand} onBack={onBack}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">Your details</h1>
    <Sentence>{passed
      ? `These are the details ${brand.name} has for you. Change any of them and save.`
      : `These are the details ${brand.name} keeps for you. Your phone number, address, postcode and account number show after a quick check.`}</Sentence>
    {editing ? <form className="v2-portal-form" onSubmit={submit}>
      {EDITABLE.map((key) => <Field key={key} label={LABEL[key]}>
        {key === 'address'
          ? <textarea aria-label={LABEL[key]} value={draft[key] ?? ''} maxLength={300} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })}/>
          : <input aria-label={LABEL[key]} value={draft[key] ?? ''} maxLength={key === 'postcode' ? 12 : key === 'phone' ? 30 : 120} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })}/>}
      </Field>)}
      <Button big disabled={!dirty || save.busy} onClick={submit}>{save.busy ? 'Saving…' : 'Save changes'}</Button>
      {save.error ? <p className="v2-sentence is-error" role="alert">{save.error}</p> : null}
      {save.done ? <p className="v2-sentence" role="status">Saved. We’ve e-mailed you to say your details changed.</p> : null}
    </form> : <section>
      <SectionLabel>On file</SectionLabel>
      {rows.map((row) => <div key={row.key} className="v2-portal-row">
        <span><b>{row.label}</b>{row.withheld
          ? <span><button type="button" className="v2-portal-link" onClick={() => onCheck && onCheck('see')}>Check to see this</button></span>
          : <span className={row.value ? '' : 'is-none'}>{row.value || 'Not on file'}</span>}</span>
      </div>)}
      {readOnly || !canChange ? null : <Button big onClick={() => onCheck && onCheck('details')}>Change my details</Button>}
    </section>}
    {editing ? <section>
      <SectionLabel>Not changed here</SectionLabel>
      {rows.filter((row) => !EDITABLE.includes(row.key)).map((row) => <div key={row.key} className="v2-portal-row">
        <span><b>{row.label}</b>{row.withheld
          ? <span><button type="button" className="v2-portal-link" onClick={() => onCheck && onCheck('see')}>Check to see this</button></span>
          : <span>{row.value || 'Not on file'}</span>}</span>
      </div>)}
    </section> : null}
    <Sentence>Need a different e-mail address? That’s a request to {brand.name}, who check with you first.</Sentence>
    <Button kind="text" disabled={readOnly} onClick={() => { if (onAskEmail) onAskEmail(); }}>Ask {brand.name} to change it</Button>
    {links.length ? <section>
      {links.map((link) => <p key={link.url} className="v2-row-meta"><a className="v2-portal-link" href={link.url}>{link.label}</a></p>)}
    </section> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
