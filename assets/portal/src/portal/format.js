/*
 * Dates and money the way the portal says them (British English, 24-hour times). Written by hand
 * rather than with toLocaleDateString, so "Thu 4 Dec" reads the same in every browser and in tests.
 * Nothing here reaches the page or the API.
 */

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const MS_DAY = 86_400_000;

/** A date, a date and time, or a timestamp as a Date; a bare date means the start of that day where the customer is. */
export function toDate(value) {
  if (value instanceof Date) return Number.isNaN(value.getTime()) ? null : value;
  const text = String(value ?? '').trim();
  if (!text) return null;
  const bare = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
  const date = bare ? new Date(Number(bare[1]), Number(bare[2]) - 1, Number(bare[3])) : new Date(text);
  return Number.isNaN(date.getTime()) ? null : date;
}

const pad = (n) => String(n).padStart(2, '0');

/** "28 Oct". */
export function dayMonth(value) {
  const date = toDate(value);
  return date ? `${date.getDate()} ${MONTHS[date.getMonth()]}` : '';
}

/** "Thu 4 Dec". */
export function weekdayDate(value) {
  const date = toDate(value);
  return date ? `${DAYS[date.getDay()]} ${date.getDate()} ${MONTHS[date.getMonth()]}` : '';
}

/** "09:00". */
export function time24(value) {
  const date = toDate(value);
  return date ? `${pad(date.getHours())}:${pad(date.getMinutes())}` : '';
}

/** "Thu 4 Dec · 09:00". */
export function whenText(value) {
  const date = toDate(value);
  return date ? `${weekdayDate(date)} · ${time24(date)}` : '';
}

/**
 * "Fri 4 Dec · 09:00" in a named time zone: the business's own, which the API says, so that a visit reads the same
 * to a customer abroad as it does at the business. '' when the zone is not one this browser knows.
 */
export function whenInZone(value, zone) {
  const date = toDate(value);
  if (!date || !zone) return '';
  try {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
      timeZone: zone, weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(date).map((part) => [part.type, part.value]));
    return `${parts.weekday} ${parts.day} ${parts.month} · ${parts.hour}:${parts.minute}`;
  } catch {
    return '';
  }
}

const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate());

/** Calendar days from `from` to `to`; later is positive. */
export function daysBetween(from, to) {
  return Math.round((startOfDay(to).getTime() - startOfDay(from).getTime()) / MS_DAY);
}

/** Pence in a number of pounds, so sums are made on whole numbers. */
export const penceOf = (value) => Math.round((Number(value) || 0) * 100);

/** "£1,280.00". Always two decimals, in the business's currency. */
export function moneyText(value, currency = 'GBP') {
  const number = Number(value);
  if (!Number.isFinite(number)) return '';
  try {
    return new Intl.NumberFormat('en-GB', { style: 'currency', currency: String(currency || 'GBP').toUpperCase() }).format(number);
  } catch {
    return `£${number.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  }
}

/** Money from whole pence. */
export const moneyFromPence = (pence, currency) => moneyText(pence / 100, currency);

export const firstWord = (name) => String(name || '').trim().split(/\s+/)[0] || '';

/** "SH" for "Sarah Hargreaves"; the first letter of the address when there is no name. */
export function initialsOf(name, email = '') {
  const words = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (words.length) return words.slice(0, 2).map((word) => word[0]).join('').toUpperCase();
  return String(email || '?').trim().charAt(0).toUpperCase() || '?';
}

const WORDS = ['no', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];
/** "one", "two" … "ten", then digits. */
export const numberWord = (n) => (n >= 0 && n <= 10 ? WORDS[n] : String(n));
export const plural = (n, one, many = `${one}s`) => (n === 1 ? one : many);

export const humanise = (value) => {
  const text = String(value || '').replace(/[_-]+/g, ' ').trim();
  return text ? text.charAt(0).toUpperCase() + text.slice(1) : '';
};

/** A web address the page may link to: http(s) or nothing. */
export const webAddress = (value) => (typeof value === 'string' && /^https?:\/\//i.test(value.trim()) ? value.trim() : '');
