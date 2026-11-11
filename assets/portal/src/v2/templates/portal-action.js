import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * One thing the customer does, with the three answers a screen has to show: working, said no, done.
 * `run` calls `fn` and expects `{ error: 'words' }` for a no and anything else for a yes. With no
 * `fn` (the dev preview, which has no business behind it) it says yes at once, as the samples always did.
 */
export function useAction(fn) {
  const [state, setState] = useState({ busy: false, error: '', done: null });
  const live = useRef(true);
  useEffect(() => { live.current = true; return () => { live.current = false; }; }, []);
  const run = useCallback(async (...args) => {
    setState({ busy: true, error: '', done: null });
    let out;
    try {
      out = fn ? await fn(...args) : { ok: true };
    } catch (failure) {
      out = { error: (failure && failure.message) || 'Something went wrong. Try again.' };
    }
    const bad = out && out.error;
    if (live.current) setState({ busy: false, error: bad ? String(out.error) : '', done: bad ? null : (out || { ok: true }) });
    return out;
  }, [fn]);
  const reset = useCallback(() => setState({ busy: false, error: '', done: null }), []);
  return { ...state, run, reset };
}
