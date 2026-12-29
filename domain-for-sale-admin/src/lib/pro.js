/**
 * Free vs Pro gating helpers.
 *
 * The Free admin SPA shares its entire architecture with the Pro plugin, but
 * Pro-only options/pages must stay visible while being locked. The PHP side
 * (Assets.php) injects `window.dfsPro = { isPro, upgradeUrl }`; this is the
 * single source of truth the React layer reads. Field-level Pro markers come
 * from the schema: a `pro_only` boolean or a `class` string containing
 * `pro_only` (e.g. `switcher_pro_only`, `verification_pro_only`).
 */

import { __, sprintf } from "@/lib/i18n";

export function getProConfig() {
  const cfg = (typeof window !== "undefined" && window.dfsPro) || {};
  return {
    isPro: !!cfg.isPro,
    upgradeUrl: cfg.upgradeUrl || "https://wpdomainforsale.com/pricing",
  };
}

/** Whether the Pro plugin is active (unlocks every gated control/page). */
export function isPro() {
  return getProConfig().isPro;
}

/** The marketing/upgrade URL the Pro badges/teasers link to. */
export function getUpgradeUrl() {
  return getProConfig().upgradeUrl;
}

function classTokens(field) {
  const cls = field?.class ?? field?.className ?? "";
  return typeof cls === "string" ? cls.split(/\s+/).filter(Boolean) : [];
}

/**
 * True when an ENTIRE field is Pro-only.
 *
 * Only the exact `pro_only` and `switcher_pro_only` class tokens (or an explicit
 * `field.pro_only` flag) lock the whole field. Prefixed tokens such as
 * `dfs_pro_only` / `verification_pro_only` / `color_scheme_type` mark a field
 * that merely *contains* Pro options — those are handled per-option (see
 * {@link isProOption}) so the field's free options stay usable.
 */
export function isProField(field) {
  if (!field) return false;
  if (field.pro_only === true || field.pro_only === "true" || field.pro_only === 1) {
    return true;
  }
  const tokens = classTokens(field);
  return tokens.includes("pro_only") || tokens.includes("switcher_pro_only");
}

/**
 * True when a single field OPTION is Pro-only. Options can be objects in the
 * legacy framework (`{ text, pro_only }` for button_set/radio/checkbox, or
 * `{ image, text, pro_only }` for layout cards); the `pro_only` flag marks the
 * individual choice as locked.
 */
export function isProOption(option) {
  if (!option || typeof option !== "object") return false;
  return option.pro_only === true || option.pro_only === "true" || option.pro_only === 1;
}

/** True when a field should be rendered locked (Pro-only and Pro not active). */
export function isFieldLocked(field) {
  return !isPro() && isProField(field);
}

/** True when a single option should be rendered locked (Pro-only, Pro inactive). */
export function isOptionLocked(option) {
  return !isPro() && isProOption(option);
}

/**
 * The standard "what this unlocks" line, named after the thing being gated.
 *
 * Lives here rather than at each call site so a settings panel (Escrow
 * Settings) and a section within a panel (Accepting bids) make the same promise
 * in the same words — they are the same offer, and two copies of the sentence
 * would only drift apart.
 *
 * @param {string} name The gated section's own title.
 */
export function proUnlockDescription(name) {
  return sprintf(
    /* translators: %s: settings section name, e.g. "Escrow Settings". */
    __(
      "Unlock %s and take full control of how your domains are bought and paid for with Domain For Sale Pro.",
      "domain-for-sale",
    ),
    name,
  );
}
