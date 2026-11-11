import React from 'react';

const Plus = () => <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round"/></svg>;

/** One primary on a screen. `big` is the single 40 px button. `phone` is the bottom action. */
export function Button({ kind = 'primary', big = false, phone = false, plus = false, children, ...rest }) {
  const classes = ['v2-btn', `v2-btn-${kind}`, big ? 'v2-btn-big' : '', phone ? 'v2-btn-phone' : ''].filter(Boolean).join(' ');
  return <button type="button" className={classes} {...rest}>{plus ? <Plus/> : null}{children}</button>;
}
