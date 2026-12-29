import { useEffect, useMemo, useRef, useState } from "react";
import { Plus, Pencil, ChevronDown, Check, Loader2, X } from "lucide-react";

import { apiUrl } from "@/lib/api";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import DomainFormDrawer from "@/components/DomainFormDrawer";

const dfs = window.domainForSaleOffers || {};

/**
 * How many matches are put in the DOM at once.
 *
 * A site with a few thousand domains would otherwise render a few thousand
 * rows on every keystroke. The list is already filtered by then, so the cap is
 * only ever reached before the user has typed anything useful.
 */
const MAX_VISIBLE = 100;

/**
 * "Select Domain" — a searchable picker for the template's data source, plus
 * create/edit of that domain in a drawer.
 *
 * The choices are fetched here rather than read from the schema's baked-in
 * option map: a domain created from the drawer has to appear immediately, and
 * the schema was resolved server-side when the page loaded.
 */
export default function DomainSelectField({ field, value, onChange }) {
  const [domains, setDomains] = useState([]);
  const [loading, setLoading] = useState(true);
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [activeIndex, setActiveIndex] = useState(0);
  const [hasMore, setHasMore] = useState(false);
  // Held separately from the result list. Searching replaces that list, and the
  // selected domain often is not in the matches — without this the trigger
  // would fall back to the placeholder while a domain is still selected.
  const [selectedName, setSelectedName] = useState("");
  // Whether the stored id still points at a real domain. "unknown" until the
  // server answers, so the field never accuses a valid selection of being
  // broken during the first paint.
  const [selectionState, setSelectionState] = useState("unknown");

  const [drawerOpen, setDrawerOpen] = useState(false);
  // The id the drawer edits. Null means "create".
  const [editingId, setEditingId] = useState(null);

  const listRef = useRef(null);
  const selectedId = value ? String(value) : "";

  // Seeded from the schema so the current selection has a label on first paint,
  // then replaced by the live list.
  useEffect(() => {
    const seeded = Object.entries(field.options || {}).map(([id, name]) => ({
      id: String(id),
      name: String(name),
    }));
    setDomains(seeded);

    const current = seeded.find((d) => d.id === String(value ?? ""));
    if (current) setSelectedName(current.name);

    loadDomains();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  /**
   * Confirm the stored id against the server and label it.
   *
   * The result list is one page of matches, so absence from it proves nothing —
   * a domain sorted past the page, or filtered out by the current search, is
   * still perfectly valid. Asking for the id directly is the only answer that
   * distinguishes "further down the list" from "deleted", and a template
   * pointing at a deleted domain is exactly the state that rendered an empty
   * field beside an "Edit Domain" button.
   */
  const resolveSelection = (id) => {
    const wanted = String(id ?? "");

    if (wanted === "" || wanted === "0") {
      setSelectedName("");
      setSelectionState("empty");
      return;
    }

    fetch(apiUrl(dfs.restUrl, `/domain-options?include=${encodeURIComponent(wanted)}`), {
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        const match = (d?.items || []).find((x) => String(x.id) === wanted);
        if (match) {
          setSelectedName(String(match.name));
          setSelectionState("ok");
        } else {
          setSelectedName("");
          setSelectionState("missing");
        }
      })
      .catch(() => {
        // A failed request is not evidence the domain is gone; leave whatever
        // label the schema supplied rather than reporting a false break.
        setSelectionState("unknown");
      });
  };

  useEffect(() => {
    resolveSelection(value);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value]);

  // Searching happens on the server. Filtering a locally-cached page would
  // only ever search the domains that page happened to contain, so on a large
  // site a name further down the list could never be found.
  const loadDomains = (search = "") => {
    setLoading(true);
    const qs = new URLSearchParams({ per_page: "50" });
    if (search) qs.set("search", search);

    return fetch(apiUrl(dfs.restUrl, `/domain-options?${qs.toString()}`), {
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        if (!d?.items) return;
        const items = d.items.map((p) => ({ id: String(p.id), name: String(p.name) }));
        setDomains(items);
        setHasMore(!!d.has_more);

        // Refresh the label if the selection happens to be in this batch —
        // catches a rename made in the drawer.
        const current = items.find((x) => x.id === String(value ?? ""));
        if (current) setSelectedName(current.name);
      })
      .catch(() => {
        /* keep whatever is already listed */
      })
      .finally(() => setLoading(false));
  };

  // Debounced so a fast typist fires one request, not one per keystroke.
  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => loadDomains(query.trim()), 250);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [query, open]);

  const isMissing = selectionState === "missing";

  // A dangling id is presented as no selection at all: the domain behind it is
  // gone, so there is nothing to show and nothing to edit.
  const selectedLabel = isMissing
    ? ""
    : selectedName || domains.find((d) => d.id === selectedId)?.name || "";

  // The server has already filtered; this only narrows the visible rows in the
  // moment between a keystroke and the response landing.
  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return domains;
    return domains.filter((d) => d.name.toLowerCase().includes(q));
  }, [domains, query]);

  const visible = filtered.slice(0, MAX_VISIBLE);

  // Reset the highlight whenever the result set changes, so Enter never picks
  // a row that scrolled out of the filtered list.
  useEffect(() => setActiveIndex(0), [query, domains.length]);

  // Keep the highlighted row in view while arrowing through a long list.
  useEffect(() => {
    if (!open || !listRef.current) return;
    const row = listRef.current.querySelector(`[data-index="${activeIndex}"]`);
    if (row) row.scrollIntoView({ block: "nearest" });
  }, [activeIndex, open]);

  const choose = (domain) => {
    if (!domain) return;
    onChange(domain.id);
    setSelectedName(domain.name);
    setSelectionState("ok");
    setOpen(false);
    setQuery("");
  };

  const onSearchKeyDown = (e) => {
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setActiveIndex((i) => Math.min(i + 1, visible.length - 1));
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setActiveIndex((i) => Math.max(i - 1, 0));
    } else if (e.key === "Enter") {
      e.preventDefault();
      choose(visible[activeIndex]);
    } else if (e.key === "Escape") {
      e.preventDefault();
      setOpen(false);
    }
  };

  const openCreate = () => {
    setEditingId(null);
    setDrawerOpen(true);
  };

  const openEdit = () => {
    setEditingId(Number(selectedId));
    setDrawerOpen(true);
  };

  // Creating selects the new domain; editing keeps the current one but its
  // name may have changed, so the list is refreshed either way.
  const handleSaved = async (domain) => {
    if (domain?.name) {
      setSelectedName(domain.name);
      setSelectionState("ok");
    }
    await loadDomains();

    if (!editingId && domain?.id) {
      onChange(String(domain.id));
    }
  };

  // Drives Edit vs Create. Keyed off a resolved label, not off the raw id —
  // offering "Edit Domain" for a deleted domain opens a drawer that can only
  // fail to load.
  const hasSelection = selectedLabel !== "";

  const placeholder = isMissing
    ? __("No Domain Selected", "domain-for-sale")
    : field.placeholder || __("Select a Domain", "domain-for-sale");

  return (
    <div className="grid gap-2">
      <div className="flex flex-wrap items-center gap-3">
        <Popover
          open={open}
          onOpenChange={(o) => {
            setOpen(o);
            if (!o) setQuery("");
          }}
        >
          <PopoverTrigger asChild>
            <button
              type="button"
              role="combobox"
              aria-expanded={open}
              className={cn(
                "border-input flex h-9 w-full min-w-[260px] max-w-xs items-center justify-between gap-2 !rounded-lg border bg-transparent px-3.5 py-1 text-sm shadow-xs transition-[color,box-shadow] outline-none cursor-pointer",
                "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]",
              )}
            >
              <span
                className={cn(
                  "flex-1 truncate text-left",
                  !selectedLabel && "text-muted-foreground",
                )}
              >
                {selectedLabel || placeholder}
              </span>
              {/* Clearing is only reachable here: the list below sets a domain,
                  and while the field was required nothing ever needed to unset
                  one. It is a span rather than a nested button — buttons cannot
                  nest — and it stops the click from opening the popover it sits
                  inside. */}
              {selectedId ? (
                <span
                  role="button"
                  tabIndex={-1}
                  aria-label={__("Clear selected domain", "domain-for-sale")}
                  title={__("Clear selected domain", "domain-for-sale")}
                  onClick={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    setSelectedName("");
                    // "empty" is the state resolveSelection() settles on for an
                    // unset field; "unknown" means "the server has not answered
                    // yet" and would leave the field looking mid-flight.
                    setSelectionState("empty");
                    onChange("");
                  }}
                  className="flex size-4 shrink-0 items-center justify-center rounded-sm text-muted-foreground hover:text-foreground"
                >
                  <X className="size-3.5" />
                </span>
              ) : null}
              <ChevronDown className="size-4 shrink-0 opacity-50" />
            </button>
          </PopoverTrigger>

          <PopoverContent
            // Not portalled: this picker also renders inside dialogs, whose
            // scroll lock swallows the wheel over a portalled list.
            portal={false}
            className="w-[var(--radix-popover-trigger-width)] p-0"
            align="start"
            // The search box takes focus on open, so typing works immediately
            // without a second click.
            onOpenAutoFocus={(e) => {
              e.preventDefault();
              const input = e.currentTarget.querySelector("input");
              if (input) input.focus();
            }}
          >
            <div className="border-b p-2">
              <Input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={onSearchKeyDown}
                placeholder={__("Search domains…", "domain-for-sale")}
                className="h-8"
                aria-label={__("Search domains", "domain-for-sale")}
              />
            </div>

            <div ref={listRef} className="max-h-60 overflow-y-auto p-1" role="listbox">
              {loading && domains.length === 0 ? (
                <p className="flex items-center justify-center gap-2 px-2 py-4 text-sm text-muted-foreground">
                  <Loader2 className="size-3.5 animate-spin" />
                  {__("Loading domains…", "domain-for-sale")}
                </p>
              ) : visible.length === 0 ? (
                <p className="px-2 py-4 text-center text-sm text-muted-foreground">
                  {__("No domains found", "domain-for-sale")}
                </p>
              ) : (
                <>
                  {visible.map((d, i) => (
                    <button
                      key={d.id}
                      type="button"
                      role="option"
                      data-index={i}
                      aria-selected={d.id === selectedId}
                      onClick={() => choose(d)}
                      onMouseEnter={() => setActiveIndex(i)}
                      className={cn(
                        "flex w-full cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-left text-sm",
                        i === activeIndex && "bg-accent text-accent-foreground",
                      )}
                    >
                      <Check
                        className={cn(
                          "size-3.5 shrink-0",
                          d.id === selectedId ? "opacity-100" : "opacity-0",
                        )}
                      />
                      <span className="flex-1 truncate">{d.name}</span>
                    </button>
                  ))}
                  {(hasMore || filtered.length > visible.length) && (
                    <p className="px-2 py-2 text-center text-xs text-muted-foreground">
                      {__("More domains available — keep typing to narrow it down.", "domain-for-sale")}
                    </p>
                  )}
                </>
              )}
            </div>
          </PopoverContent>
        </Popover>

        <span className="text-sm text-muted-foreground">
          {__("Or", "domain-for-sale")}
        </span>

        {hasSelection ? (
          <Button type="button" variant="outline" onClick={openEdit}>
            <Pencil /> {__("Edit Domain", "domain-for-sale")}
          </Button>
        ) : (
          <Button type="button" variant="outline" onClick={openCreate}>
            <Plus /> {__("Create Domain", "domain-for-sale")}
          </Button>
        )}
      </div>

      {isMissing && (
        <p className="m-0 text-sm text-destructive">
          {__(
            "The domain this template pointed at no longer exists. Choose or create another one.",
            "domain-for-sale",
          )}
        </p>
      )}

      <DomainFormDrawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        domainId={editingId}
        onSaved={handleSaved}
      />
    </div>
  );
}
