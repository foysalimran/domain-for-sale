/**
 * What each kind of record is called, and the sentence a save confirms it with.
 *
 * A toast that only says "Saved." leaves the reader to remember which screen
 * they were on, which is no help at all when the save was a switch flipped in
 * passing. Every confirmation names its record instead — "Template has been
 * updated." — and they are phrased in one place so the whole admin says it the
 * same way.
 *
 * Keyed by the REST post type, not by screen: the type is what every editor,
 * list and drawer already has to hand.
 */

import { __, _n, sprintf } from "@/lib/i18n";

/**
 * Post type → its human name. The keys are historical and read oddly on their
 * own: `domain` is the *template* that renders a domain, while `domains` is a
 * domain record. Renaming them would break stored posts, so the mapping is
 * spelled out here rather than guessed at each call site.
 */
export const RECORD_LABELS = {
  domain: {
    one: __("Template", "domain-for-sale"),
    many: __("Templates", "domain-for-sale"),
  },
  domains: {
    one: __("Domain", "domain-for-sale"),
    many: __("Domains", "domain-for-sale"),
  },
  listing: {
    one: __("Domain Listing", "domain-for-sale"),
    many: __("Domain Listings", "domain-for-sale"),
  },
};

/**
 * The singular name of a record type, e.g. "Domain Listing".
 *
 * @param {string} type     Post type key.
 * @param {string} fallback Used when the type is not one of ours.
 */
export function recordLabel(type, fallback = __("Item", "domain-for-sale")) {
  return RECORD_LABELS[type]?.one || fallback;
}

/**
 * The name of a record type, singular or plural to match a count.
 */
export function recordLabelFor(count, type) {
  const labels = RECORD_LABELS[type];
  if (!labels) {
    return _n("item", "items", count, "domain-for-sale");
  }
  return count === 1 ? labels.one : labels.many;
}

/** "Domain Listing has been updated." */
export function updatedMessage(label) {
  /* translators: %s: the kind of record saved, e.g. "Template". */
  return sprintf(__("%s has been updated.", "domain-for-sale"), label);
}

/** "Domain has been created." */
export function createdMessage(label) {
  /* translators: %s: the kind of record created, e.g. "Category". */
  return sprintf(__("%s has been created.", "domain-for-sale"), label);
}
