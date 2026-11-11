import React, { useEffect, useState } from 'react';
import { Button } from '../ui/Button.jsx';
import { Field } from '../ui/Field.jsx';
import { SectionLabel } from '../ui/SectionLabel.jsx';
import { Sentence } from '../ui/Value.jsx';
import { useAction } from './portal-action.js';
import { PortalBack, PortalFrame, PoweredBy, PreviewLine, SAMPLE_BRAND } from './PortalFrame.jsx';

/**
 * A message to the business. An empty one is not sent. The live portal also shows the conversations
 * (`threads`), opens one (`selected`) and sends into it or starts a new one through `onSend`, which
 * answers `{ error }` when the message did not go.
 */
export function PortalMessage({
  brand = SAMPLE_BRAND,
  business,
  threads = [],
  selected = null,
  onSelect,
  aboutLine = '',
  prefill = '',
  off = '',
  readOnly = false,
  previewWho = '',
  powered = true,
  dark = false,
  onBack,
  onSend,
}) {
  const [text, setText] = useState(prefill);
  const [sent, setSent] = useState(false);
  const send = useAction(onSend);
  const name = business ?? brand.name;
  useEffect(() => { setText(prefill); setSent(false); }, [prefill, selected && selected.id]);
  const barred = readOnly || !!off;

  async function go() {
    const out = await send.run(text.trim());
    if (out && out.error) return;
    setText('');
    setSent(true);
  }

  return <PortalFrame dark={dark}>
    <PortalBack brand={{ ...brand, name }} onBack={selected && onSelect ? () => onSelect(null) : onBack} label={selected ? 'All messages' : undefined}/>
    <PreviewLine show={readOnly} who={previewWho}/>
    <h1 className="v2-title">{selected ? selected.subject : `Message ${name}`}</h1>
    {selected ? <div className="v2-portal-thread">
      {selected.messages.map((message) => <div key={message.id} className={`v2-portal-msg is-${message.from}`}>
        <b>{message.author}{message.when ? <span className="v2-mono"> · {message.when}</span> : null}</b>
        <p className="v2-sentence">{message.body}</p>
      </div>)}
    </div> : null}
    {aboutLine && !selected ? <Sentence>{aboutLine}</Sentence> : null}
    {selected && !selected.open ? <Sentence>This conversation is closed. Start a new message if you need anything else.</Sentence> : null}
    {off ? <Sentence>{off}</Sentence> : (!selected || selected.open
      ? <>
        <Field label={selected ? 'Your reply' : 'Message'}>
          <textarea aria-label="Message" rows={5} maxLength={10000} disabled={readOnly} value={text} onChange={(event) => setText(event.target.value)}/>
        </Field>
        <Button phone disabled={barred || !text.trim() || send.busy || (!onSend && sent)} onClick={go}>{send.busy ? 'Sending…' : (!onSend && sent) ? 'Sent' : 'Send'}</Button>
        {send.error ? <p className="v2-sentence is-error" role="alert">{send.error}</p> : null}
        {sent ? <p className="v2-sentence" role="status">{name} has your message.</p> : null}
      </> : null)}
    {!selected && threads.length ? <section>
      <SectionLabel count={threads.length}>Your messages</SectionLabel>
      {threads.map((thread) => <div key={thread.id} className="v2-portal-row">
        <span><b>{thread.subject}</b><span className={thread.waiting ? 'is-soon' : ''}>{thread.waiting ? 'Reply waiting for you' : thread.when}{thread.last ? ` · ${thread.last}` : ''}</span></span>
        <Button kind="text" onClick={() => onSelect && onSelect(thread.id)}>Open</Button>
      </div>)}
    </section> : null}
    <PoweredBy show={powered}/>
  </PortalFrame>;
}
