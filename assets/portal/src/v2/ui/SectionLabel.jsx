import React from 'react';

export function SectionLabel({ children, count, action }) {
  return <h2 className="v2-section">{children}{count != null ? <span className="v2-count">{count}</span> : null}{action}</h2>;
}
