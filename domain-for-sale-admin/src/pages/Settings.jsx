import { useEffect, useMemo, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  Check,
  PanelLeft,
  Save,
  RotateCcw,
  EllipsisVertical,
} from "lucide-react";

import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { safeJson } from "@/lib/utils";
import FieldRenderer from "@/components/fields/FieldRenderer";
import SettingsImportExport from "@/components/SettingsImportExport";
import DomainMappingManager from "@/components/DomainMappingManager";
import SettingsRail from "@/components/layout/SettingsRail";
import ProUpgradeOverlay from "@/components/ProUpgradeOverlay";
import { buildModel } from "@/lib/settingsRailModel";
// AI & MCP: shared by Free and Pro (mcp/admin-src, synced by tools/sync-mcp.sh).
import McpPanel from "@mcp/McpSettings";
import { MCP_SECTION, withMcpSection } from "@mcp/section";
import { isPro, proUnlockDescription } from "@/lib/pro";
import { useSaveShortcut } from "@/hooks/useSaveShortcut";
import { useToast } from "@/hooks/use-toast";
import { __ } from "@/lib/i18n";

const dfs = window.domainForSaleOffers || {};

/* The settings sidebar, inlined into the page by PHP (SettingsRest::nav_tree)
   with every field stripped out. Seeding `schema` from it lets the rail, the
   section eyebrow and the panel title paint with the rest of the admin chrome
   instead of a network round-trip later — GET /settings then replaces it with
   the same tree carrying the fields. Absent (an older PHP side, a build served
   without it) it is simply empty, and the screen falls back to the full-card
   skeleton it showed before. */
const bootstrapNav = Array.isArray(window.dfsSettingsNav)
  ? window.dfsSettingsNav
  : [];

// Remembers the last-opened settings section across visits.
const SETTINGS_TAB_KEY = "dfs_settings_active_section";

/* ── Auto-save ────────────────────────────────────────────────────────────
   A field saves itself the moment it changes when two things hold: its value
   is committed by one deliberate action (a switch flipped, an option picked)
   rather than typed a character at a time, and the field carries no
   `dependency` of its own. A dependent field is one step of a group the
   seller is still assembling — the credentials under "Enable Escrow", say —
   so those keep the Save button, which commits the group as a unit. Being a
   dependency *parent* is no obstacle: "Show related domains" auto-saves and
   simply reveals its own dependents. */

// Committed in a single click.
const INSTANT_AUTOSAVE_TYPES = new Set([
  "switcher",
  "checkbox",
  "select",
  "button_set",
  "radio",
  "image_select",
]);

// Also click-committed, but reachable by dragging or press-and-hold, which
// emits a change per step. Saved once the value stops moving.
const SETTLED_AUTOSAVE_TYPES = new Set(["spinner", "slider", "color"]);

// How long a settled-type field must hold still before it saves.
const AUTOSAVE_SETTLE_MS = 600;

/**
 * Whether two field values are the same as far as saving is concerned.
 * Compared structurally because a multi-select holds an array.
 */
function sameValue(a, b) {
  if (a === b) return true;
  return JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
}

/**
 * Read the requested `section` from the URL. Prefers the router's parsed query,
 * but falls back to parsing the raw hash (`#/settings?section=…`) directly so the
 * deep link works regardless of how the HashRouter surfaces the query string.
 */
function readSectionParam(searchParams) {
  const fromRouter = searchParams.get("section");
  if (fromRouter) return fromRouter;
  try {
    const hash = window.location.hash || "";
    const q = hash.indexOf("?");
    if (q !== -1) return new URLSearchParams(hash.slice(q + 1)).get("section");
  } catch {
    /* ignore */
  }
  return null;
}

/**
 * Resolve a requested section id to a real panel id. Accepts either a panel id
 * directly, or the id of a rail GROUP or LABEL (e.g. "payments") — in which
 * case its first child panel is used (e.g. Payments → Escrow Settings).
 *
 * Labels count here as well as groups. A flattened area keeps its own id on the
 * caption precisely so that links written before it was flattened — the
 * "configure payments" link in the offer drawer, a bookmarked ?section=payments
 * — still land on one of its sections rather than nothing at all.
 */
function resolveSectionId(requested, panels, rail) {
  if (!requested) return null;
  if (panels.some((p) => p.id === requested)) return requested;
  const parent = rail.find(
    (r) => (r.type === "group" || r.type === "label") && r.id === requested,
  );
  if (parent && parent.children?.length) return parent.children[0].id;
  return null;
}

export default function Settings() {
  const { toast } = useToast();
  const [schema, setSchema] = useState(bootstrapNav);
  const [values, setValues] = useState({});
  const [initial, setInitial] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState(false);
  // Server-side rejections, keyed by field id. Rendered against the control
  // that caused them rather than as a toast, so on a long settings screen the
  // message arrives where the fix has to be made.
  const [fieldErrors, setFieldErrors] = useState({});
  const [active, setActive] = useState(null);
  const [searchParams, setSearchParams] = useSearchParams();

  /* Pull the schema and the stored values from the server. Runs on mount, and
     again after an import writes settings underneath this screen. */
  const loadSettings = ({ silent = false } = {}) => {
    if (!silent) setLoading(true);

    return fetch(`${dfs.restUrl}/settings`, { headers: { "X-WP-Nonce": dfs.nonce } })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        setSchema(d.schema || []);
        setValues(d.values || {});
        setInitial(d.values || {});
        setFieldErrors({});
        setSaved(false);
        setLoading(false);
        return true;
      })
      .catch(() => {
        // A failed refresh must not blank a screen that is already working —
        // only the first load has nothing to fall back on.
        if (!silent) setError(true);
        setLoading(false);
        return false;
      });
  };

  useEffect(() => {
    loadSettings();
  }, []);

  /* An import can rewrite the very options this screen is displaying. Re-read
     them so the fields show what was imported instead of what they held when
     the page opened — silently, because the panel has already said what
     landed, and without the skeleton, which would throw the screen away and
     rebuild it for what is usually a sub-second fetch. */
  const handleImported = (sections) => {
    if (!Array.isArray(sections) || !sections.includes("settings")) return;
    loadSettings({ silent: true });
  };

  const { panels, rail } = useMemo(() => withMcpSection(buildModel(schema)), [schema]);

  // The URL `?section=` is the source of truth for the active tab. This effect
  // keeps `active` in sync with it — covering initial load, deep links (e.g.
  // Payments → Escrow Settings) and browser back/forward. When the URL has no
  // valid section, fall back to the last-opened (localStorage) or first tab and
  // write it back to the URL so every tab always has its own unique permalink.
  useEffect(() => {
    if (!panels.length) return;
    const resolved = resolveSectionId(
      readSectionParam(searchParams),
      panels,
      rail,
    );
    if (resolved) {
      setActive((cur) => (cur === resolved ? cur : resolved));
      return;
    }
    let stored = null;
    try {
      stored = localStorage.getItem(SETTINGS_TAB_KEY);
    } catch {
      stored = null;
    }
    const initial =
      stored && panels.some((p) => p.id === stored) ? stored : panels[0].id;
    setActive((cur) => (cur === initial ? cur : initial));
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        next.set("section", initial);
        return next;
      },
      { replace: true },
    );
  }, [panels, rail, searchParams, setSearchParams]);

  const selectSection = (id) => {
    try {
      localStorage.setItem(SETTINGS_TAB_KEY, id);
    } catch {
      /* ignore storage failures (private mode, etc.) */
    }
    // Push the tab into the URL (?section=) so each tab has a unique, shareable
    // permalink and browser back/forward steps through tabs. `active` then syncs
    // from the URL via the effect above; set it here too for an instant switch.
    setActive(id);
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        next.set("section", id);
        return next;
      },
      { replace: false },
    );
  };

  const dirty = useMemo(
    () => JSON.stringify(values) !== JSON.stringify(initial),
    [values, initial],
  );

  // Which fields save themselves, and how — see the type sets above. Built
  // from the schema rather than a hand-kept list of ids so a field added to a
  // section behaves like its neighbours without anyone remembering to come
  // back here. Only top-level panel fields qualify: the children of a
  // field_group or a repeater are parts of one composite value, not settings
  // in their own right.
  const autoSaveModes = useMemo(() => {
    const modes = {};
    panels.forEach((panel) => {
      (panel.fields || []).forEach((field) => {
        if (!field.id) return;
        // A schema `autosave` flag overrides the rule either way — see the
        // Escrow credential fields, which are checked against Escrow.com as a
        // set and so must be saved together rather than one at a time.
        if (field.autosave === false) return;
        if (field.dependency && field.autosave !== true) return;
        if (INSTANT_AUTOSAVE_TYPES.has(field.type)) modes[field.id] = "instant";
        else if (SETTLED_AUTOSAVE_TYPES.has(field.type))
          modes[field.id] = "settled";
      });
    });
    return modes;
  }, [panels]);

  // Pending saves for settled-type fields, keyed by field id.
  const settleTimers = useRef({});

  useEffect(() => {
    const timers = settleTimers.current;
    return () => {
      Object.values(timers).forEach(clearTimeout);
    };
  }, []);

  // The confirmation names what was saved, so a switch flipped in passing is
  // still identifiable a second later — see lib/recordLabels. A response
  // carrying a notice of its own (credentials verified, or
  // saved-but-unverifiable) says that instead: it already confirms the save,
  // and stacking both would put two toasts on screen for one action.
  const notifySaved = (payload) => {
    if (payload?.notice?.message) {
      toast({
        title:
          payload.notice.type === "success"
            ? __("Verified", "domain-for-sale")
            : __("Saved with a warning", "domain-for-sale"),
        description: payload.notice.message,
        variant: payload.notice.type === "success" ? "default" : "destructive",
        duration: payload.notice.type === "success" ? 5000 : 12000,
      });
      return;
    }
    toast({
      title: __("Success", "domain-for-sale"),
      description: __("Setting has been saved.", "domain-for-sale"),
    });
  };

  /* Persist one field on its own. The endpoint merges what it is given into
     the stored option, so the payload is just this field — a half-typed API
     key elsewhere on the page is not swept along with a switch being
     flipped, and the response is not allowed to overwrite it either. */
  const saveField = (id, val) => {
    setSaving(true);
    fetch(`${dfs.restUrl}/settings`, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
      body: JSON.stringify({ values: { [id]: val } }),
    })
      .then(async (r) => {
        const payload = await safeJson(r);

        if (r.status === 422 && payload) {
          setFieldErrors((prev) => ({ ...prev, ...(payload.errors || {}) }));
          toast({
            title: __("Not saved", "domain-for-sale"),
            description:
              payload.message ||
              __("Some settings could not be saved.", "domain-for-sale"),
            variant: "destructive",
          });
          return;
        }

        if (!r.ok || !payload) throw new Error();

        // Only this field's baseline moves, so the Save button still reflects
        // whatever else is genuinely unsaved. The stored value comes back from
        // the server because sanitizing can normalise what was sent.
        const stored = payload.values?.[id] !== undefined ? payload.values[id] : val;
        setValues((prev) =>
          sameValue(prev[id], val) ? { ...prev, [id]: stored } : prev,
        );
        setInitial((prev) => ({ ...prev, [id]: stored }));
        notifySaved(payload);
      })
      .catch(() =>
        toast({
          title: __("Error", "domain-for-sale"),
          description: __("Failed to save settings.", "domain-for-sale"),
          variant: "destructive",
        }),
      )
      .finally(() => setSaving(false));
  };

  const setField = (id, val) => {
    setValues((prev) => ({ ...prev, [id]: val }));
    setSaved(false);
    // Editing a rejected field clears its message: the objection was to the
    // old value, and leaving it there makes a corrected field still look wrong.
    setFieldErrors((prev) => {
      if (!(id in prev)) return prev;
      const next = { ...prev };
      delete next[id];
      return next;
    });

    const mode = autoSaveModes[id];
    if (!mode) return;

    // Re-picking the option a field already holds is not a change worth a
    // request. `initial` is the last value the server confirmed.
    const pending = settleTimers.current[id];
    if (!pending && sameValue(initial[id], val)) return;

    if (mode === "instant") {
      saveField(id, val);
      return;
    }

    if (pending) clearTimeout(pending);
    settleTimers.current[id] = setTimeout(() => {
      delete settleTimers.current[id];
      // The drag may have ended back where it started.
      if (sameValue(initial[id], val)) return;
      saveField(id, val);
    }, AUTOSAVE_SETTLE_MS);
  };

  const saveValues = (vals) => {
    setSaving(true);
    setFieldErrors({});
    fetch(`${dfs.restUrl}/settings`, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
      body: JSON.stringify({ values: vals }),
    })
      .then(async (r) => {
        const payload = await safeJson(r);

        // A validation rejection is not a failed request — it is the server
        // answering. The entered values are deliberately left untouched so the
        // seller can correct one field rather than retype the whole section.
        if (r.status === 422 && payload) {
          const errs = payload.errors || {};
          setFieldErrors(errs);

          // Ctrl+S saves from any section, so the rejected field may be one
          // the seller cannot currently see. Move to it — a message rendered
          // under a control on a hidden panel is no message at all.
          const firstBadField = Object.keys(errs)[0];
          if (firstBadField) {
            const panel = panels.find((p) =>
              (p.fields || []).some((f) => f.id === firstBadField),
            );
            if (panel && panel.id !== active) selectSection(panel.id);
          }

          toast({
            title: __("Not saved", "domain-for-sale"),
            description:
              payload.message ||
              __("Some settings could not be saved.", "domain-for-sale"),
            variant: "destructive",
          });
          return;
        }

        if (!r.ok || !payload) throw new Error();

        setValues(payload.values || vals);
        setInitial(payload.values || vals);
        setSaved(true);
        setTimeout(() => setSaved(false), 3000);
        notifySaved(payload);
      })
      .catch(() =>
        toast({
          title: __("Error", "domain-for-sale"),
          description: __("Failed to save settings.", "domain-for-sale"),
          variant: "destructive",
        }),
      )
      .finally(() => setSaving(false));
  };

  const save = () => saveValues(values);

  // Ctrl/Cmd+S saves from anywhere on the page. Held off until the values are
  // in: with the nav painting before them, the screen now looks ready to save
  // a beat before there is anything in `values` to save.
  useSaveShortcut(save, saving || loading);

  const activePanel = panels.find((p) => p.id === active);

  // The group owning the active panel, if any — the breadcrumb kicker above
  // the panel's own title ("Payments / Escrow Settings"). A top-level panel
  // that belongs to no group (e.g. License) has no kicker of its own.
  // The eyebrow above the panel title. Labels count as well as groups, so a
  // flattened area still names itself over its sections — the caption is the
  // only thing left in the rail saying they belong together.
  const activeGroup = rail.find(
    (r) =>
      (r.type === "group" || r.type === "label") &&
      r.children?.some((c) => c.id === active),
  );

  /* Reset the fields in the CURRENT section to their schema defaults and
     immediately save — no separate "Save Settings" click required. */
  const resetSection = () => {
    if (!activePanel) return;
    if (
      !window.confirm(
        __("Reset this section to its default values?", "domain-for-sale"),
      )
    )
      return;
    const next = { ...values };
    (activePanel.fields || []).forEach((f) => {
      if (f.id) next[f.id] = f.default ?? "";
    });
    setValues(next);
    saveValues(next);
  };

  const [mobileOpen, setMobileOpen] = useState(false);

  /* The field column's placeholder. Only the fields are ever missing at this
     point — the nav and the panel title come from the inlined tree — so the
     skeleton is scoped to them rather than thrown over the whole card. */
  const fieldSkeleton = (
    <div className="mx-auto flex w-full max-w-200 flex-col gap-6">
      {Array.from({ length: 5 }).map((_, i) => (
        <div key={i} className="flex flex-col gap-2">
          <Skeleton className="h-3 w-40" />
          <Skeleton className="h-9 w-full max-w-md rounded-md" />
        </div>
      ))}
    </div>
  );

  // Nothing inlined and nothing fetched yet: there is no nav to draw, so the
  // placeholder stands in for the card as a whole.
  if (loading && !panels.length) {
    return (
      <div className="">
        <Card className="overflow-clip rounded-none p-0">
          <div className="flex flex-col">
            <div className="flex min-h-15.25 items-center border-b px-4 py-2">
              <Skeleton className="h-4 w-32" />
            </div>
            <div className="p-5">{fieldSkeleton}</div>
          </div>
        </Card>
      </div>
    );
  }

  if (error) {
    return (
      <div className="">
        <Card className="border-destructive/30 bg-destructive/5">
          <CardContent className="text-sm text-destructive">
            {__(
              "Failed to load settings. Please refresh.",
              "domain-for-sale",
            )}
          </CardContent>
        </Card>
      </div>
    );
  }

  const isImportExportPanel = activePanel?.fields?.some(
    (f) => f.id === "settings_import_export",
  );
  const isLicensePanel = activePanel?.fields?.some((f) => f.type === "license");
  // Domain Mapping: another hand-built body rather than schema fields — every
  // action there (add/remove a mapping) persists immediately through its own
  // REST endpoint, so there is nothing for this screen's Save/Reset to do.
  const isDomainMappingPanel = activePanel?.fields?.some(
    (f) => f.id === "domain_mapping_manager",
  );
  // A whole section the pro plugin owns — Escrow Settings, whose every field is
  // meaningless without the Escrow.com integration that ships there. Shown as
  // an upgrade teaser over its own blurred fields rather than as a screen of
  // locked inputs, because there is nothing here to edit one control at a time.
  const isProPanel = !isPro() && !!activePanel?.pro_only;
  // AI & MCP: its switches save at once through their own REST route.
  const isMcpPanel = active === MCP_SECTION;
  // Nothing on a gated panel can be saved or reset, so the toolbar's buttons
  // would only be there to be pressed and do nothing — which is equally true
  // while the fields are still in flight, when there is not yet anything for
  // Save to write or for Reset to overwrite.
  const showButtons =
    !loading && !isImportExportPanel && !isLicensePanel && !isDomainMappingPanel && !isProPanel && !isMcpPanel;

  const actionButtons = (
    <div className="flex flex-wrap items-center gap-2">
      <Button
        type="button"
        onClick={save}
        disabled={saving || (!dirty && !saved)}
        className="min-w-25"
      >
        {saved ? <Check /> : <Save />}
        {saving
          ? __("Saving…", "domain-for-sale")
          : saved
            ? __("Saved", "domain-for-sale")
            : __("Save", "domain-for-sale")}
      </Button>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            type="button"
            variant="outline"
            size="icon"
            disabled={saving}
            aria-label={__("More actions", "domain-for-sale")}
          >
            <EllipsisVertical />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-52">
          <DropdownMenuItem
            variant="destructive"
            onSelect={resetSection}
          >
            <RotateCcw />
            {__("Reset this section", "domain-for-sale")}
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );

  return (
    // `dfs-settings-shell` (index.css) pins this to exactly the viewport
    // height below the admin bar and app header, with `overflow: hidden` — so
    // the PAGE itself never scrolls. The sidebar and the content column below
    // are then each their own scroll region (FluentCart's settings screen
    // does the same: the sidebar and the wp-admin bar never move, only the
    // fields under the toolbar do), rather than one long page where a sticky
    // sidebar rides along.
    <div className="dfs-settings-shell">
      {/* `rounded-none`: this card sits flush against the WP admin chrome —
          no page padding around it (see the outer div above) — so any
          rounding on it would show as a stray curve with nothing around to
          justify it, instead of reading as a floating card. */}
      <Card className="relative h-full overflow-clip rounded-none p-0">
        <div className="flex h-full items-stretch">
          <SettingsRail
            rail={rail}
            active={active}
            onSelect={selectSection}
            mobileOpen={mobileOpen}
            setMobileOpen={setMobileOpen}
          />

          {/* ── Content ──────────────────────────────── */}
          {/* `bg-background`, not `bg-card`: Darkify's page area behind the
              section cards is the app's muted background, not white — the
              toolbar strip below is the one part of this column that stays
              `bg-card`, matching Darkify's white toolbar over a grey page. A
              flex column of its own: the toolbar stays put (`shrink-0`) and
              only the scroll region below it moves — the sidebar (a sibling,
              not an ancestor) is never part of this scroll, which is what
              keeps it visually fixed while the fields scroll. */}
          <div className="flex h-full min-w-0 flex-1 flex-col bg-background">
            {activePanel && (
              <div className="flex min-h-15.25 shrink-0 flex-wrap items-center justify-between gap-3 border-b bg-card px-4 py-2">
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => setMobileOpen(true)}
                    aria-label={__("Open sections", "domain-for-sale")}
                    className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm font-medium text-foreground transition-colors hover:bg-accent md:hidden"
                  >
                    <PanelLeft className="size-4" />
                  </button>
                  <div className="flex min-w-0 flex-col">
                    {activeGroup && (
                      <span className="text-[11px] font-medium uppercase leading-none tracking-wide text-muted-foreground">
                        {activeGroup.title}
                      </span>
                    )}
                    <h2 className="m-0 mt-0.5 truncate text-sm font-semibold text-foreground 2xl:text-base">
                      {activePanel.title}
                    </h2>
                  </div>
                </div>
                {showButtons && actionButtons}
              </div>
            )}
            {activePanel && (
              <div className="dfs-scroll-hidden min-h-0 flex-1 overflow-y-auto">
                <div className="mx-auto w-full max-w-5xl p-5 pb-10">
                  {loading ? (
                    fieldSkeleton
                  ) : isMcpPanel ? (
                    <McpPanel />
                  ) : isProPanel ? (
                    <ProUpgradeOverlay
                      title={__("Upgrade to Pro", "domain-for-sale")}
                      description={proUnlockDescription(activePanel.title)}
                    >
                      <FieldRenderer
                        fields={activePanel.fields || []}
                        values={values}
                        onChange={setField}
                        variant="row-full"
                        errors={fieldErrors}
                        sectioned
                      />
                    </ProUpgradeOverlay>
                  ) : isImportExportPanel ? (
                    // This panel's body is a hand-built component rather than
                    // schema fields, so its intro line has to be rendered here
                    // — otherwise it would be the one section on the screen
                    // without one.
                    <div className="flex flex-col gap-7">
                      <FieldRenderer
                        fields={(activePanel.fields || []).filter(
                          (f) => f.type === "page_hint",
                        )}
                        values={values}
                        onChange={setField}
                        variant="row-full"
                        errors={fieldErrors}
                        sectioned
                      />
                      <SettingsImportExport onImported={handleImported} />
                    </div>
                  ) : isDomainMappingPanel ? (
                    <div className="flex flex-col gap-7">
                      <FieldRenderer
                        fields={(activePanel.fields || []).filter(
                          (f) => f.type === "page_hint",
                        )}
                        values={values}
                        onChange={setField}
                        variant="row-full"
                        errors={fieldErrors}
                        sectioned
                      />
                      <DomainMappingManager />
                    </div>
                  ) : (
                    <FieldRenderer
                      fields={activePanel.fields || []}
                      values={values}
                      onChange={setField}
                      variant="row-full"
                      errors={fieldErrors}
                      sectioned
                    />
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      </Card>
    </div>
  );
}
