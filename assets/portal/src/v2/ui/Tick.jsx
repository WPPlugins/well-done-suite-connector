import React from 'react';

/** The first stroke of the W, kept apart from the logo so the mark itself stays black or white. */
export function Tick({ state = 'done', onBlue = false }) {
  const done = state === 'done';
  const fill = done ? (onBlue ? '#FFFFFF' : '#0683E8') : 'none';
  const stroke = state === 'current' ? '#0683E8' : '#B9C0C8';
  return <svg width="11" height="14" viewBox="150 640 660 850" aria-hidden="true">
    <path d="M794,657 L511,1471 L339,1471 L165,1004 L309,970 L429,1219 L609,701 Z" fill={fill} stroke={done ? 'none' : stroke} strokeWidth={done ? 0 : 60} strokeLinejoin="round"/>
  </svg>;
}

export function TickSteps({ steps }) {
  return <div className="v2-steps">
    {steps.map(step => <div className="v2-step-item" key={step.name}>
      <Tick state={step.state}/>
      <span className="name">{step.name}</span>
      {step.when ? <span className="when">{step.when}</span> : null}
    </div>)}
  </div>;
}

export function TickProgress({ done, total }) {
  return <div className="v2-progress" role="img" aria-label={`${done} of ${total}`}>
    {Array.from({ length: total }, (_, index) => <Tick key={index} state={index < done ? 'done' : 'open'}/>)}
  </div>;
}
