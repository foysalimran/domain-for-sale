/**
 * Where "AI & MCP" sits in Settings: its id and the rail item and panel it
 * adds. Kept apart from McpSettings.jsx, which exports only the component
 * (React fast refresh needs that).
 */
import { __ } from "@/lib/i18n";

/** The section id in Settings (`?section=mcp`). */
export const MCP_SECTION = "mcp";

/**
 * Add "AI & MCP" to the settings model: a rail item before License (or
 * last) and a panel with no schema fields, which Settings renders as
 * McpPanel (McpSettings.jsx).
 *
 * @param {{panels: Array, rail: Array}} model buildModel(schema).
 * @returns {{panels: Array, rail: Array}}
 */
export function withMcpSection(model) {
  if (!model.panels.length || model.panels.some((p) => p.id === MCP_SECTION)) return model;
  const title = __("AI & MCP", "domain-for-sale");
  const item = { type: "item", id: MCP_SECTION, title };
  const panel = { id: MCP_SECTION, title, fields: [] };
  const at = model.rail.findIndex((n) => n.id === "license");
  const rail = at === -1 ? [...model.rail, item] : [...model.rail.slice(0, at), item, ...model.rail.slice(at)];
  const p = model.panels.findIndex((n) => n.id === "license");
  const panels = p === -1 ? [...model.panels, panel] : [...model.panels.slice(0, p), panel, ...model.panels.slice(p)];
  return { panels, rail };
}

