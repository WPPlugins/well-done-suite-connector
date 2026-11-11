/** A visit can move only onto a free slot. */
export function moveVisit(visit, slot) {
  if (!slot.free) return visit;
  return { ...visit, at: slot.at, moved: true };
}

/** The floor plan is only for a place that serves people at tables. */
export function showFloor(sector) {
  return sector === 'hospitality';
}
