import { useState } from 'react';
import { useLocation } from 'react-router-dom';

// Filters that wait for the Filter button: ticks and picks are held as a draft, and the
// table changes only when the button is pressed.
// fields: { name: [appliedValue, setAppliedValue] }; children(draft, change({ name: value })).
export default function DeferredFilters({ fields, children }) {
  const { pathname, search } = useLocation();
  const applied = Object.fromEntries(Object.entries(fields).map(([name, [value]]) => [name, value]));
  const appliedKey = JSON.stringify([pathname, search, applied]);
  const [draft, setDraft] = useState(applied);
  const [seenKey, setSeenKey] = useState(appliedKey);
  // Start over when the applied filters are reset elsewhere or another page is opened.
  if (seenKey !== appliedKey) {
    setSeenKey(appliedKey);
    setDraft(applied);
  }

  const changed = Object.keys(fields).filter((name) => JSON.stringify(draft[name]) !== JSON.stringify(applied[name]));

  return (
    <>
      {children({ ...applied, ...draft }, (patch) => setDraft((current) => ({ ...current, ...patch })))}
      <button type="button" className="filter-apply-btn deferred-apply" disabled={!changed.length} onClick={() => changed.forEach((name) => fields[name][1](draft[name]))}>Filter</button>
    </>
  );
}
