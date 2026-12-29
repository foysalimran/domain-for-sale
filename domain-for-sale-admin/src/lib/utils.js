import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";
import { format } from "date-fns";

export function cn(...inputs) {
  return twMerge(clsx(inputs));
}

// "YYYY-MM-DD" <-> Date helpers that avoid UTC/local timezone drift. Shared by
// the date-range filters (Domains list, Offers) so they stay consistent.
export function parseDateStr(str) {
  if (!str) return undefined;
  const [y, m, d] = str.split("-").map(Number);
  return new Date(y, m - 1, d);
}

export function formatDateStr(date) {
  return format(date, "yyyy-MM-dd");
}

/**
 * A currency code's symbol (case-insensitive; "euro" is accepted for EUR).
 *
 * The list comes from the server (window.dfsCurrencies, printed from
 * Includes\Currency), so the admin shows the same symbol as the front end. An
 * unknown code prints as itself, upper case, never as dollars.
 */
export function currencySymbol(code) {
  const c = (code || "").toLowerCase() === "euro" ? "eur" : (code || "").toLowerCase();
  const symbols = window.dfsCurrencies?.symbols || {};
  if (symbols[c]) return symbols[c];
  return c ? `${c.toUpperCase()}\u00a0` : "$";
}


/**
 * Parse JSON from a fetch Response, tolerating PHP notices/warnings that other
 * plugins may prepend to the body. Returns the parsed object, or null if the
 * body cannot be salvaged.
 */
export async function safeJson(response) {
  const text = await response.text();
  try {
    return JSON.parse(text);
  } catch {
    const idx = text.search(/[\[{]/);
    if (idx > 0) {
      try {
        return JSON.parse(text.slice(idx));
      } catch { /* still invalid */ }
    }
    return null;
  }
}
