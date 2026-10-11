/*
 * The customer portal's frame — theme, header and navigation — shared by the console's design
 * preview (client-portal.jsx) and the real portal customers sign in to (src/portal/).
 */
import React from 'react';
import { AUD, AUD_DEFAULT, MODS, ROWS, SANS, SECTORS } from './client-portal-presets.js';

export function Icon({ d, size = 16, color = 'currentColor' }) {
  return <svg viewBox="0 0 24 24" width={size} height={size} fill="none" stroke={color} strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={d}/></svg>;
}

export const FONTS = {
  onest: SANS,
  serif: "'Instrument Serif', Georgia, serif",
  grotesk: "'Space Grotesk', system-ui, sans-serif",
  plex: "'IBM Plex Sans', system-ui, sans-serif",
  archivo: "'Archivo', system-ui, sans-serif",
};

export const fontFor = (font, presetFont) => (font === 'preset' || !font ? presetFont : (FONTS[font] || presetFont));

export function themeTokens({ dark, accent, dense, font }) {
  return {
    dark, accent,
    page: dark ? '#101316' : '#F7F8F9',
    /* Dark cards need clear lift off the page — #171B1F sat almost flush with #101316 and
     * read as a black void once wp-admin/console ink tokens leaked onto the text. */
    card: dark ? '#22282F' : '#FFFFFF',
    card2: dark ? '#2A3138' : '#F2F4F6',
    ink: dark ? '#F2F4F6' : '#181C20',
    ink2: dark ? 'rgba(242,244,246,.78)' : '#4E555D',
    ink3: dark ? 'rgba(242,244,246,.58)' : '#6B727A',
    line: dark ? 'rgba(255,255,255,.14)' : '#E4E7EA',
    tint: accent + (dark ? '2E' : '14'),
    ok: dark ? '#42B56B' : '#0E803B',
    warn: dark ? '#FEC372' : '#9E5401',
    okBg: dark ? 'rgba(66,181,107,.14)' : '#DBFDE9',
    warnBg: dark ? 'rgba(254,195,114,.14)' : '#FFF2DD',
    warnLine: dark ? 'rgba(254,195,114,.34)' : '#FEC372',
    pad: dense ? '13px' : '18px',
    gap: dense ? '10px' : '14px',
    mainPad: dense ? '14px' : '22px',
    railW: dense ? '196px' : '218px',
    disp: font || SANS,
  };
}

/* Theme tokens must be set inline: console aliases --card/--ink/--ink2 onto its own palette,
 * and wp-admin and WordPress themes paint headings dark. */
export function portalStyle(t, radius = 10) {
  return {
    '--accent': t.accent,
    '--cp-disp': t.disp,
    '--pad': t.pad,
    '--gap': t.gap,
    '--main-pad': t.mainPad,
    '--rail-w': t.railW,
    '--radius': `${radius}px`,
    '--page': t.page,
    '--card': t.card,
    '--card2': t.card2,
    '--ink': t.ink,
    '--ink2': t.ink2,
    '--ink3': t.ink3,
    '--line': t.line,
    '--ok': t.ok,
    '--warn': t.warn,
    '--ok-bg': t.okBg,
    '--warn-bg': t.warnBg,
    '--warn-line': t.warnLine,
    color: t.ink,
    background: t.page,
  };
}

export function defaultBlocks(sectorKey, audKey) {
  const s = SECTORS[sectorKey] || SECTORS.Garage;
  const a = AUD[audKey || AUD_DEFAULT[sectorKey] || 'b2c'] || AUD.b2c;
  const bank = ROWS[sectorKey] || {};
  const has = m => !!MODS[m] && (!!bank[m] || !!s.lines);
  const live = a.mods.filter(has);
  const out = [
    { id: 'hero', on: true, home: true, span: 'full' },
    { id: 'stream', on: true, home: true, span: 'full' },
  ];
  live.forEach(m => out.push({ id: m, on: true, home: (s.homeCards || []).includes(m), span: 'half' }));
  out.push({ id: 'account', on: true, home: true, span: 'full' });
  out.push({ id: 'contact', on: true, home: true, span: 'full' });
  Object.keys(MODS).filter(m => !live.includes(m) && has(m)).forEach(m => out.push({ id: m, on: false, home: false, span: 'half' }));
  return out;
}

export function stateFg(v, t) {
  if (v === 'Waiting on you' || v === 'Your review') return t.warn;
  if (v === 'Done' || v === 'Served' || v === 'Approved' || v === 'Delivered' || v === 'Completed' || v === 'Paid' || v === 'Accepted' || v === 'Confirmed') return t.ok;
  return t.ink2;
}

export function toneColors(x, t) {
  if (x === 'ok') return [t.okBg, t.ok, 'transparent'];
  if (x === 'warn') return [t.warnBg, t.warn, t.warnLine];
  return [t.card2, t.ink2, t.line];
}

/**
 * Header, navigation (rail, tabs or tiles) and the main column. `navItems` are
 * `{ id, label, icon }`; `counts[id]` puts a "waiting on you" badge on an item.
 */
export function PortalShell({
  t, dark, radius = 10, header = 'bar', nav = 'rail', brand, subtitle = 'Client portal', right = null,
  navItems, module, onModule, counts = {}, className = '', children,
}) {
  const stacked = header === 'stacked';
  return (
    <div className={`wds-cp-portal${dark ? ' is-dark' : ''}${className ? ` ${className}` : ''}`} style={portalStyle(t, radius)}>
      <header className="wds-cp-top" style={stacked ? { flexDirection: 'column', textAlign: 'center' } : undefined}>
        <div className="wds-cp-lockup" style={stacked ? { flexDirection: 'column' } : undefined}>
          {brand.logo
            ? <img className="wds-cp-logo" src={brand.logo} alt="" />
            : <span className="wds-cp-mark" style={{ background: t.accent }}>{brand.initial}</span>}
          <div>
            <b>{brand.name}</b>
            <em>{subtitle}</em>
          </div>
        </div>
        <div className="wds-cp-user">{right}</div>
      </header>

      {nav === 'tabs' ? (
        <div className="wds-cp-tabs">
          {navItems.map(n => {
            const act = module === n.id;
            return (
              <button type="button" key={n.id} className={act ? 'is-on' : ''} style={act ? { background: t.accent, color: '#fff' } : undefined} onClick={() => onModule(n.id)}>
                {n.label}{counts[n.id] ? ` · ${counts[n.id]}` : ''}
              </button>
            );
          })}
        </div>
      ) : null}

      <div className={`wds-cp-body nav-${nav}`}>
        {nav === 'rail' ? (
          <nav className="wds-cp-rail" aria-label="Portal sections">
            {navItems.map(n => {
              const act = module === n.id;
              const count = counts[n.id];
              return (
                <button
                  type="button"
                  key={n.id}
                  className={`wds-cp-navbtn${act ? ' is-on' : ''}`}
                  style={{ background: act ? t.tint : 'transparent' }}
                  onClick={() => onModule(n.id)}
                  aria-current={act ? 'page' : undefined}
                >
                  <span className="rail" style={{ background: act ? t.accent : 'transparent' }}/>
                  <Icon d={n.icon}/>
                  <span>{n.label}</span>
                  {count ? <span className="count" style={{ background: t.warnBg, color: t.warn }}>{count}</span> : null}
                </button>
              );
            })}
          </nav>
        ) : null}

        <main className="wds-cp-main">
          {nav === 'tiles' && module === 'home' ? (
            <div className="wds-cp-tiles">
              {navItems.filter(n => n.id !== 'home').map(n => (
                <button type="button" key={n.id} className="wds-cp-tile" onClick={() => onModule(n.id)}>
                  <Icon d={n.icon} size={20}/>
                  <b>{n.label}</b>
                  <span style={{ color: counts[n.id] ? t.warn : t.ink3 }}>
                    {counts[n.id] ? `${counts[n.id]} waiting on you` : 'up to date'}
                  </span>
                </button>
              ))}
            </div>
          ) : null}
          {children}
        </main>
      </div>
    </div>
  );
}
