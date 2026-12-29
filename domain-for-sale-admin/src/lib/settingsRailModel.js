import {
  AppWindow,
  ArrowLeftRight,
  Bell,
  Bot,
  Circle,
  CreditCard,
  FileText,
  Globe,
  Handshake,
  Key,
  LayoutTemplate,
  Mail,
  MessageSquare,
  Route,
  ShieldCheck,
  SlidersHorizontal,
} from "lucide-react";

/**
 * Flatten the settings schema into ordered panels and a rail model.
 *
 * - A tab with subs contributes one panel per sub (and a group header in the rail).
 * - A tab with subs marked `flat` contributes the same panels, but its subs
 *   become plain top-level rail items instead of children of a collapsible
 *   group — for an area whose sections are destinations in their own right and
 *   should not have to be uncovered before they can be reached. The tab itself
 *   becomes a `label` node the rail does not draw: it carries the grouping for
 *   the things that still need it, the panel eyebrow and ?section=<tab> links.
 * - A tab without subs is its own panel/rail item.
 *
 * Lives here rather than in Settings.jsx because the rail is now shared with
 * the Help page — both need the same model, and a second copy would drift the
 * first time a section was added.
 */
export function buildModel(schema) {
  const panels = [];
  const rail = [];
  schema.forEach((tab) => {
    if (tab.subs && tab.subs.length) {
      if (tab.flat) {
        // Keeps the tab's own id, so `?section=<tab>` still has something to
        // resolve against — see resolveSectionId, which sends it on to the
        // first item below.
        rail.push({
          type: "label",
          id: tab.id,
          title: tab.title,
          children: tab.subs.map((sub) => ({ id: sub.id, title: sub.title })),
        });
        tab.subs.forEach((sub) =>
          rail.push({
            type: "item",
            id: sub.id,
            title: sub.title,
            icon: sub.icon,
          }),
        );
      } else {
        rail.push({
          type: "group",
          id: tab.id,
          title: tab.title,
          icon: tab.icon,
          children: tab.subs.map((sub) => ({
            id: sub.id,
            title: sub.title,
            icon: sub.icon,
          })),
        });
      }
      // `pro_only` rides along so the panel can render its upgrade teaser
      // instead of its fields — see Settings.jsx. It is set per SECTION in the
      // schema (DomainForSalePayments), which is a different thing from the
      // per-field `pro_only` the renderer reads: that locks one control, this
      // withholds a whole screen.
      tab.subs.forEach((sub) =>
        panels.push({
          id: sub.id,
          title: sub.title,
          fields: sub.fields,
          pro_only: sub.pro_only,
        }),
      );
    } else {
      rail.push({ type: "item", id: tab.id, title: tab.title, icon: tab.icon });
      panels.push({
        id: tab.id,
        title: tab.title,
        fields: tab.fields,
        pro_only: tab.pro_only,
      });
    }
  });
  return { panels, rail };
}

const ICONS = {
  // Top level.
  // The group is the domain's own public page; its children are how that page
  // looks and which domains get it. Settings2's sliders said "options", which
  // every entry in this rail is.
  single_page: AppWindow,
  proposal: Handshake,
  payments: CreditCard,
  "domain-mapping": Globe,
  advanced: SlidersHorizontal,
  "import-export": ArrowLeftRight,
  license: Key,
  // AI & MCP (mcp/admin-src/McpSettings.jsx adds it to the rail).
  mcp: Bot,
  // Children. Sections declare no icon of their own, so these are keyed on
  // the section ids the rail is built from — a section's explicit `id` when it
  // declares one, otherwise sanitize_title() of its title. "offer-form" is the
  // Form Builder panel, which pins that id so old deep links keep resolving.
  // Single Page's two panels. "single-page" was this area's id while it was a
  // single top-level section; it became a parent with two children, and the ids
  // below are what the rail is built from now.
  "standard-page": LayoutTemplate,
  // A rule list that routes each domain to a design — the closest thing the
  // set has to "this goes there".
  "assign-template": Route,
  "offer-form": FileText,
  notifications: Bell,
  "messages-errors": MessageSquare,
  "escrow-settings": ShieldCheck,
  "invitation-notification": Mail,
};

/**
 * Nothing renders iconless: a section added later still gets a glyph, so the
 * rail's labels stay on one left edge.
 */
export function iconFor(id) {
  return ICONS[id] || Circle;
}

/**
 * The section a bare "go to settings" click should land on.
 *
 * A caption is not a destination, so the first real entry is what counts —
 * either the first child of a group or, past a label, the item following it.
 */
export function firstSectionId(rail) {
  const first = rail.find((node) => node.type !== "label");
  if (!first) return null;
  return first.type === "group" ? (first.children?.[0]?.id ?? null) : first.id;
}
