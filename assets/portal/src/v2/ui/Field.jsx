import React from 'react';

export function Field({ label, children }) {
  return <label className="v2-field"><span>{label}</span>{children}</label>;
}
