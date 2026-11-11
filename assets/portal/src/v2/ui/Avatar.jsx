import React from 'react';

const SIZES = { 28: 11, 32: 12, 36: 12, 40: 13 };

export function Avatar({ initials, photo, size = 36, label }) {
  return <span className="v2-avatar" style={{ width: size, height: size, fontSize: SIZES[size] || 12 }} role="img" aria-label={label || initials}>
    {photo ? <img src={photo} alt=""/> : initials}
  </span>;
}
