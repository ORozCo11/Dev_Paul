
// Label shown on the map/dashboard for any vehicle whose location does not
// match a known hub (kept identical to the map's FALLBACK_HUB name).
export const FALLBACK_HUB_NAME = 'Unassigned Location';

function normalizeLocationName(value = '') {
  return String(value).trim().toLowerCase().replace(/\s+/g, ' ');
}

// Resolves a raw vehicle current_location string to the canonical hub name
// used on the map. Returns FALLBACK_HUB_NAME when nothing matches.
export function resolveHubName(location, activeHubs = []) {
  const normalized = normalizeLocationName(location);
  if (!normalized) {
    return FALLBACK_HUB_NAME;
  }

  const hubs = activeHubs ?? [];

  // Exact alias match first.
  const exact = hubs.find((hub) => (
    (hub.matchNames ?? [hub.name]).some((name) => normalizeLocationName(name) === normalized)
  ));
  if (exact) {
    return exact.name;
  }

  // Loose contains-match for minor wording differences.
  const loose = hubs.find((hub) => (
    (hub.matchNames ?? [hub.name]).some((name) => {
      const n = normalizeLocationName(name);
      return normalized.includes(n) || n.includes(normalized);
    })
  ));

  return loose ? loose.name : FALLBACK_HUB_NAME;
}

// Re-groups raw {label, value} location rows (from the dashboard API) into
// the same hub buckets the map uses, so both views always agree.
export function groupLocationRowsByHub(rows = [], activeHubs = null) {
  const totals = new Map();

  rows.forEach((row) => {
    const hubName = resolveHubName(row.label, activeHubs);
    const count = Number(row.value) || 0;
    totals.set(hubName, (totals.get(hubName) ?? 0) + count);
  });

  return Array.from(totals.entries())
    .map(([label, value]) => ({ label, value }))
    .sort((a, b) => b.value - a.value);
}
