import React, { useEffect, useId, useRef, useState } from 'react';

/**
 * A value inside a sentence. Choosing writes it; Escape puts the sentence back
 * and writes nothing, so a half-finished edit cannot stick.
 */
export function Value({ value, kind = 'list', options = [], onSave, label }) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(value);
  const pop = useRef(null);
  const field = useId();
  useEffect(() => { if (open) setDraft(value); }, [open, value]);
  useEffect(() => {
    if (!open) return undefined;
    const onKey = event => {
      if (event.key === 'Escape') { event.preventDefault(); setOpen(false); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);
  const choose = next => { onSave(next); setOpen(false); };
  return <span className="v2-value">
    <button type="button" aria-expanded={open} aria-controls={field} onClick={() => setOpen(current => !current)}>{value}</button>
    {open ? <span className="v2-popover" id={field} ref={pop} role="listbox" aria-label={label || 'Choose'}>
      {kind === 'list' ? options.map(option => <button type="button" role="option" key={option} onClick={() => choose(option)}>{option}</button>) : null}
      {kind === 'time' || kind === 'number' || kind === 'text' ? <input
        autoFocus
        type={kind === 'time' ? 'time' : kind === 'number' ? 'number' : 'text'}
        aria-label={label || 'Value'}
        value={draft}
        onChange={event => setDraft(event.target.value)}
        onKeyDown={event => { if (event.key === 'Enter') { event.preventDefault(); choose(draft); } }}
      /> : null}
    </span> : null}
  </span>;
}

export function Sentence({ children }) {
  return <p className="v2-sentence">{children}</p>;
}
