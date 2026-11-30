/**
 * App-wide guard for number fields: letters (including the "e" browsers allow in number inputs), "+", and
 * stray signs or decimal points can't be typed or pasted. Decimals are allowed only where the field takes them
 * (a decimal step, cost, latitude, longitude) and "-" only where the field allows a negative number.
 */
const allowsDecimal = (el) => {
  const step = el.getAttribute('step') ?? '';
  if (step === 'any' || /\./.test(step)) return true;
  return /(cost|price|amount|lat|lng|long|odometer)/i.test(`${el.name ?? ''} ${el.id ?? ''}`);
};
const allowsNegative = (el) => {
  const min = el.getAttribute('min');
  if (min !== null && min !== '') return Number(min) < 0;
  return /(lat|lng|long)/i.test(`${el.name ?? ''} ${el.id ?? ''}`);
};
const clean = (el, text) => {
  const decimal = allowsDecimal(el);
  const negative = allowsNegative(el);
  let out = String(text).replace(decimal ? /[^0-9.-]/g : /[^0-9-]/g, '');
  if (!negative) out = out.replace(/-/g, '');
  else out = out.replace(/(?!^)-/g, '');
  if (decimal) out = out.replace(/\./g, (m, i) => (out.indexOf('.') === i ? m : ''));
  return out;
};

const isNumberInput = (el) => el instanceof HTMLInputElement && el.type === 'number';

export function installNumberInputGuard() {
  if (typeof document === 'undefined' || window.__vmsNumberGuard) return;
  window.__vmsNumberGuard = true;

  document.addEventListener('beforeinput', (event) => {
    const el = event.target;
    if (!isNumberInput(el) || !event.data || event.inputType?.startsWith('delete')) return;
    if (clean(el, event.data) !== event.data) event.preventDefault();
  }, true);

  document.addEventListener('keydown', (event) => {
    const el = event.target;
    if (!isNumberInput(el) || event.ctrlKey || event.metaKey || event.altKey || event.key.length !== 1) return;
    if (clean(el, event.key) !== event.key) event.preventDefault();
  }, true);

  document.addEventListener('paste', (event) => {
    const el = event.target;
    if (!isNumberInput(el)) return;
    const text = event.clipboardData?.getData('text') ?? '';
    if (clean(el, text) !== text.trim()) {
      event.preventDefault();
      const cleaned = clean(el, text);
      if (cleaned) document.execCommand('insertText', false, cleaned);
    }
  }, true);

  // Mouse wheel must not silently change a focused number.
  document.addEventListener('wheel', (event) => {
    const el = document.activeElement;
    if (isNumberInput(el) && el === event.target) el.blur();
  }, { passive: true, capture: true });
}
