import { __ } from "@/lib/i18n";
import { cn } from "@/lib/utils";


/**
 * Single source of truth for the top-level nav, shared by AppHeader's desktop
 * bar and mobile sheet, and by Settings.jsx (which folds this same nav into
 * its own toolbar and mobile drawer instead of showing a second header) — so
 * none of them can drift apart. Split into its own module rather than living
 * in AppHeader.jsx because a file mixing component and non-component exports
 * breaks Fast Refresh for everything that imports from it.
 *
 * An entry with `children` is a group: the parent is a menu button, not a
 * destination. Grouping keeps the bar to six or so targets — the screens people
 * move between all day stay one click away, and the rest stop competing with
 * them for the same row of space.
 *
 * Settings is deliberately absent: it lives in the gear button on the right,
 * where a settings link is looked for regardless of what the nav says.
 */
export const NAV_LINKS = [
  // Dashboard leads — it is the plugin's landing screen. `end` keeps it from
  // matching every other route, since "/" is a prefix of all of them.
  { to: "/", end: true, label: __("Dashboard", "domain-for-sale") },
  // "Domains" is the domain records screen (domains). "Templates" lists the
  // designs that render them (dfs_template) — it keeps the historical
  // /domains route so existing links and bookmarks still resolve.
  {
    label: __("Domains", "domain-for-sale"),
    to: "/domain-records",
    children: [
      { to: "/domain-records", label: __("All Domains", "domain-for-sale") },
      { to: "/domain-categories", label: __("Categories", "domain-for-sale") },
      { to: "/domains", label: __("Templates", "domain-for-sale") },
    ],
  },
  { to: "/offers", label: __("Offers", "domain-for-sale") },
  { to: "/listings", label: __("Listing", "domain-for-sale") },
  {
    label: __("More", "domain-for-sale"),
    children: [
      // No Transactions entry here, unlike Pro. Escrow transactions are a pro
      // screen: this build registers no `/transactions` route and ships no page
      // to render at one, so the link would open a blank screen. It is keyed off
      // the escrow *setting* in Pro, and that setting exists here too — a site
      // that had escrow switched on under Pro still reads as enabled — so
      // gating on it would put the dead link in front of exactly the sellers
      // most likely to click it.
      { to: "/help", label: __("Get Help", "domain-for-sale") },
    ],
  },
];

/** True when `to` matches the current pathname (exact when `end`, else prefix). */
export function isPathActive(pathname, to, end) {
  if (!to) return false;
  if (end) return pathname === to;
  return pathname === to || pathname.startsWith(`${to}/`);
}

/** True when the item, or any of its children, matches the current route. */
export function isItemActive(pathname, item) {
  if (item.children) {
    return item.children.some((c) => isPathActive(pathname, c.to, c.end));
  }
  return isPathActive(pathname, item.to, item.end);
}

/** Flatten the nav to its real destinations (used by mobile menus). */
export function flatLinks() {
  return NAV_LINKS.flatMap((item) => (item.children ? item.children : [item]));
}

/** Nav item styling: a pill that fills on hover and on the active route.
 *
 * A pill rather than an underlined tab, because the editor's sub-header uses
 * underlines for the views of a single record — two underline strips stacked
 * on one screen read as one nav that has lost track of where it is.
 */
export const navItemClass = (active) =>
  cn(
    "inline-flex cursor-pointer items-center gap-1 whitespace-nowrap rounded-lg border border-transparent bg-transparent px-3 py-2.5 text-sm font-medium leading-none tracking-wide no-underline transition-colors",
    active
      ? "bg-accent text-accent-foreground"
      : "text-foreground/80 hover:bg-accent hover:text-accent-foreground",
  );

/** Vertical, pill-style item used inside mobile slide-in menus. */
export const mobileItemClass = (active) =>
  cn(
    "block rounded-md px-3 py-2.5 text-sm font-medium no-underline transition-colors",
    active
      ? "bg-accent text-accent-foreground"
      : "text-muted-foreground hover:bg-accent hover:text-foreground",
  );
