import React, { useState } from 'react';
import '../v2.css';
import '../ui.css';
import './portal-frame.css';
import { Button } from '../ui/Button.jsx';

/** The business the boards use. Real portals always pass their own `brand`; this is for the dev preview. */
export const SAMPLE_BRAND = { name: 'Pennine Supply', initial: 'P', accent: '#1F3A5F', logo: '', phone: '0113 496 0418', email: '' };

/** A telephone number as a tel: link, or '' when there are no digits to dial. */
export function telHref(phone) {
  const digits = String(phone || '').replace(/[^\d+]/g, '');
  return digits.replace(/\D/g, '').length >= 5 ? `tel:${digits}` : '';
}

/** White or near-black, whichever reads on the business's colour. */
export function readableOn(colour) {
  const hex = /^#([0-9a-f]{6})$/i.exec(String(colour || ''));
  if (!hex) return '#FFFFFF';
  const [r, g, b] = [0, 2, 4].map((at) => parseInt(hex[1].slice(at, at + 2), 16) / 255)
    .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.45 ? '#151A1F' : '#FFFFFF';
}

/** The business's logo, or its letter on its colour. A logo that fails to load falls back to the letter. */
export function PortalMark({ brand = SAMPLE_BRAND }) {
  const [broken, setBroken] = useState(false);
  if (brand.logo && !broken) return <img className="v2-portal-logo" src={brand.logo} alt="" onError={() => setBroken(true)}/>;
  const accent = brand.accent || SAMPLE_BRAND.accent;
  return <span className="v2-portal-mark" aria-hidden="true" style={{ background: accent, color: readableOn(accent) }}>{brand.initial || 'P'}</span>;
}

const Chevron = () => <svg width="8" height="14" viewBox="0 0 8 14" aria-hidden="true"><path d="M7 1 1.5 7 7 13" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round"/></svg>;

/** The way back to the portal's Home, in the business's name. */
export function PortalBack({ brand = SAMPLE_BRAND, label, href = '#portal-preview', onBack }) {
  const click = onBack ? (event) => { event.preventDefault(); onBack(); } : undefined;
  return <a className="v2-back" href={href} onClick={click}><Chevron/><PortalMark brand={brand}/>{label ?? brand.name}</a>;
}

/** "Powered by Well Done Suite" with the original black logo, unless the business turned it off. */
export function PoweredBy({ show = true }) {
  if (!show) return null;
  return <p className="v2-portal-powered">Powered by <svg width="21" height="12" viewBox="165.2 528.2 1669.6 943.5" aria-hidden="true"><path fill="#0A0D12" d="M 794.167332868,656.698686197 L 511.406902987,1471.44738505 L 338.953945132,1471.44738505 L 165.200671231,1003.87551845 L 308.70191739,969.839917527 L 429.373287319,1218.65564158 L 608.55231943,700.80808445 L 794.167332868,656.698686197 Z M 747.729868961,944.438583536 L 879.933526155,1218.70228965 C 879.933526155,1218.70228965 931.74645578,1069.91680019 933.027092155,1064.79498745 L 1025.94866808,797.107202008 L 1202.66336804,756.845540975 L 953.496136729,1471.75059753 L 796.362709511,1471.75059753 L 677.0864096,1146.25564425 L 747.729868961,944.438583536 Z"/><path fill="#0A0D12" d="M 1045.03210717,742.453881301 L 1100.43912784,583.991832015 C 1100.43912784,583.991832015 1182.34956334,558.743562016 1311.42633946,533.816726402 C 1447.23064759,507.59103348 1659.19236737,572.829093706 1763.66226585,754.25730175 C 1787.83327522,796.233279498 1813.55241872,831.33376848 1830.68175022,941.773812314 C 1843.86494323,1026.77243397 1822.59996529,1120.11814535 1806.63975203,1162.61089629 C 1784.01833453,1222.8364752 1735.98098625,1292.07096338 1692.10843948,1336.04916393 C 1648.23589271,1380.02736447 1615.02025227,1399.53573475 1554.56065827,1423.72932095 C 1494.10033539,1447.92363603 1379.15356312,1464.3605222 1305.93060909,1465.75194678 L 1006.88634469,1471.75059753 L 1060.12860153,1318.77771456 L 1312.76601485,1317.76093233 C 1376.85978812,1316.54298027 1432.78868451,1301.82478408 1480.5534329,1273.60780151 C 1528.31818129,1245.39009005 1564.06521053,1205.09417184 1591.06426153,1154.41687056 C 1601.66650211,1134.51563603 1657.85998075,1004.33179492 1605.00840182,883.749439392 C 1515.6663394,679.909747343 1346.35702679,672.997814768 1221.71765206,701.004881012 C 1152.64856639,716.524112098 1045.03210717,742.453881301 1045.03210717,742.453881301 Z"/></svg><span>Well Done Suite</span></p>;
}

/** The page every portal screen sits in: one column, no dock, no Ask, no Desk mate. */
export function PortalFrame({ children, dark = false, className = '' }) {
  return <div className={`wds-v2 wds-portal-v2 ${className}`.trim()} data-theme={dark ? 'dark' : undefined}><main className="v2-portal">{children}</main></div>;
}

/** What a read that is not ready says: it is on its way, or it failed and can be tried again. */
export function Waiting({ state, what = 'this', onRetry }) {
  if (state === 'loading') return <p className="v2-sentence" aria-busy="true">Loading {what}…</p>;
  if (state === 'failed') return <p className="v2-sentence">Couldn’t load {what}. {onRetry ? <Button kind="text" onClick={onRetry}>Try again</Button> : null}</p>;
  return null;
}

/**
 * "Download as PDF". For a cookie session it is a plain link to the portal's own address, which carries no token;
 * for the shop and the console preview (a bearer, which a link cannot send) it is a button that fetches the file.
 */
export function PdfLink({ href, onOpen, label = 'Download as PDF' }) {
  const [state, setState] = useState({ busy: false, error: '' });
  if (href) return <a className="v2-portal-link" href={href} target="_blank" rel="noopener noreferrer">{label}</a>;
  async function go() {
    setState({ busy: true, error: '' });
    try { await onOpen(); setState({ busy: false, error: '' }); } catch (failure) { setState({ busy: false, error: (failure && failure.message) || 'Couldn’t get the PDF. Try again.' }); }
  }
  return <>
    <button type="button" className="v2-portal-link" disabled={state.busy} onClick={go}>{state.busy ? 'Getting the PDF…' : label}</button>
    {state.error ? <span className="is-error" role="alert"> {state.error}</span> : null}
  </>;
}

/** Said at the top of every screen of a console preview, where buttons look right and send nothing. */
export function PreviewLine({ show, who }) {
  if (!show) return null;
  return <p className="v2-portal-preview" role="note">This is a preview{who ? ` as ${who}` : ''}. It shows what the customer sees; nothing is sent from it.</p>;
}

/** The small line icons beside a row on a wide screen. A phone leaves them out. */
const ICONS = {
  quote: <><rect x="4.5" y="3.75" width="15" height="16.5" rx="2"/><path d="M8 8.5h8M8 12h8M8 15.5h4"/></>,
  invoice: <><path d="M6 3.75h12v16.5l-3-1.75-3 1.75-3-1.75-3 1.75z"/><path d="M9.5 8.5h5M9.5 12h5M9.5 15.5h3"/></>,
  order: <><path d="M2.75 6.5h11v9h-11z"/><path d="M13.75 9.5h3.6l3.4 3.4v2.6h-7"/><circle cx="6.5" cy="17.25" r="1.75"/><circle cx="17" cy="17.25" r="1.75"/></>,
  visit: <><rect x="3.75" y="5" width="16.5" height="15" rx="2.5"/><path d="M3.75 9.5h16.5M8 3v4M16 3v4"/></>,
  document: <><path d="M6.5 3.75h7l4 4v12.5h-11z"/><path d="M13.5 3.75v4h4"/><path d="M9 13h6M9 16.5h4"/></>,
  message: <path d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.5 3.5V17H6.5A2.5 2.5 0 0 1 4 14.5z"/>,
};

export function RowIcon({ kind = 'document' }) {
  return <span className="v2-portal-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">{ICONS[kind] || ICONS.document}</svg></span>;
}
