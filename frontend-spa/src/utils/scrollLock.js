// Counter-based body scroll lock. Several overlays can be open at once; the page
// only scrolls again when the last one releases, and never restores a stale value.
let locks = 0;

export function lockBodyScroll() {
  locks += 1;
  document.body.style.overflow = 'hidden';
  let released = false;
  return () => {
    if (released) return;
    released = true;
    locks = Math.max(0, locks - 1);
    if (locks === 0) document.body.style.removeProperty('overflow');
  };
}
