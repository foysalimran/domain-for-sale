import {
  FileText,
  Globe,
  ListFilter,
  Paintbrush,
  Type as TypeIcon,
  SlidersHorizontal,
  Settings as SettingsIcon,
} from "lucide-react";

/**
 * Pick a lucide icon for a pill tab by its title.
 *
 * Shared by FieldRenderer's SectionTabField (Page Options → Content Options /
 * Select Domain) and PostEditor's Listing tab strip (Domains / Layout & style /
 * Buyer controls), so both draw icons from the same language instead of
 * drifting. Split into its own module rather than living in FieldRenderer.jsx
 * because a file mixing component and non-component exports breaks Fast Refresh
 * for everything that imports it.
 *
 * Matching is on substrings rather than exact titles because the same concept
 * is worded differently per editor — "Domains" and "Select Domain" are one
 * idea, and both should carry one glyph. The gear at the end is the fallback
 * for a tab nothing here recognises; a tab reaching it is a prompt to add a
 * rule, not a design choice, since a strip of identical gears tells a reader
 * nothing about where they are.
 *
 * Order matters: the first match wins, so narrower rules come first.
 */
export function sectionTabIcon(title = "") {
  const t = title.toLowerCase();
  // Before the "domain" rule: "Domain display" and similar are about how the
  // cards are drawn, not which domains are in them.
  if (t.includes("style") || t.includes("layout")) return Paintbrush;
  if (t.includes("typograph")) return TypeIcon;
  if (t.includes("content")) return FileText;
  // Which domains the listing contains — "Domains", "Select Domain".
  if (t.includes("domain")) return Globe;
  // What a visitor may narrow the listing by — "Buyer controls", "Filters".
  if (t.includes("buyer") || t.includes("filter")) return ListFilter;
  if (t.includes("pagination") || t.includes("display"))
    return SlidersHorizontal;
  return SettingsIcon;
}
