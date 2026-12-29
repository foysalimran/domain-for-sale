import { useEffect, useState } from "react";
import {
  ArrowLeft,
  ArrowRight,
  Check,
  ChevronDown,
  ExternalLink,
  Loader2,
  Pencil,
  Plus,
  Search,
  Trash2,
  X,
} from "lucide-react";

import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

const dfs = window.domainForSaleOffers || {};

// Step-by-step setup for the parts of mapping that live outside
// WordPress: the DNS record, the host-side alias, and the certificate.
const DOCS_URL = "https://wpdomainforsale.com/docs/domain-mapping/";
const PER_PAGE = 20;

/**
 * The "map to" picker — a searchable combobox across every mappable post
 * type (see HostnameMapping::mappable_post_types() on the server: pages,
 * posts, domains, templates, listings, and anything else public a site
 * happens to have). Modeled on DomainSelectField's popover+debounced-search
 * shape, but choosing a `{id, post_type}` pair rather than a single id, since
 * this searches across types that share overlapping numeric ids.
 */
function PostPicker({ value, onChange }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [results, setResults] = useState([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!open) return;
    setLoading(true);
    const t = setTimeout(() => {
      fetch(
        apiUrl(
          dfs.restUrl,
          `/hostname-mappings/searchable-posts?search=${encodeURIComponent(query.trim())}`,
        ),
        { headers: { "X-WP-Nonce": dfs.nonce } },
      )
        .then((r) => (r.ok ? r.json() : []))
        .then((d) => setResults(Array.isArray(d) ? d : []))
        .catch(() => {})
        .finally(() => setLoading(false));
    }, 250);
    return () => clearTimeout(t);
  }, [query, open]);

  const isSelected = (post) =>
    value && value.id === post.id && value.post_type === post.post_type;

  const choose = (post) => {
    onChange(post);
    setOpen(false);
    setQuery("");
  };

  return (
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
            "border-input flex h-9 w-full min-w-[260px] max-w-sm items-center justify-between gap-2 !rounded-lg border bg-transparent px-3.5 py-1 text-sm shadow-xs transition-[color,box-shadow] outline-none cursor-pointer",
            "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]",
          )}
        >
          <span className={cn("flex-1 truncate text-left", !value && "text-muted-foreground")}>
            {value
              ? `${value.title} — ${value.post_type_label}`
              : __("Search what to map to…", "domain-for-sale")}
          </span>
          {value ? (
            <span
              role="button"
              tabIndex={-1}
              aria-label={__("Clear selection", "domain-for-sale")}
              onClick={(e) => {
                e.preventDefault();
                e.stopPropagation();
                onChange(null);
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
        // Portalled (the default) rather than inline: this picker is used
        // both on its own and inside the Edit dialog, and Radix's dialog
        // applies a CSS transform for its open/close animation — any
        // transformed ancestor becomes a new containing block for a
        // `position: fixed` child, so an inline popover here gets trapped
        // and clipped by the dialog's own scroll box instead of floating
        // freely over the page. Portalling renders it into `document.body`,
        // outside that subtree, where it positions against the real viewport.
        className="w-[var(--radix-popover-trigger-width)] p-0"
        align="start"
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
            placeholder={__("Search…", "domain-for-sale")}
            className="h-8"
            aria-label={__("Search content to map", "domain-for-sale")}
          />
        </div>
        <div className="max-h-60 overflow-y-auto p-1" role="listbox">
          {loading ? (
            <p className="flex items-center justify-center gap-2 px-2 py-4 text-sm text-muted-foreground">
              <Loader2 className="size-3.5 animate-spin" />
              {__("Searching…", "domain-for-sale")}
            </p>
          ) : results.length === 0 ? (
            <p className="px-2 py-4 text-center text-sm text-muted-foreground">
              {__("No matches", "domain-for-sale")}
            </p>
          ) : (
            results.map((post) => (
              <button
                key={`${post.post_type}-${post.id}`}
                type="button"
                role="option"
                aria-selected={isSelected(post)}
                onClick={() => choose(post)}
                className="flex w-full cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-left text-sm hover:bg-accent hover:text-accent-foreground"
              >
                <Check
                  className={cn("size-3.5 shrink-0", isSelected(post) ? "opacity-100" : "opacity-0")}
                />
                <span className="flex-1 truncate">{post.title}</span>
                <Badge variant="secondary" className="shrink-0">
                  {post.post_type_label}
                </Badge>
              </button>
            ))
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}

/**
 * The Domain Mapping settings screen — the whole "point any domain at any
 * page, post, domain, listing or template" system in one place. Rendered by
 * Settings.jsx in place of the generic field list when its panel carries the
 * `domain_mapping_manager` marker field (see DomainForSaleDomainMapping.php),
 * because there is nothing here that fits the field/value/save contract every
 * other settings panel uses — every action here talks straight to its own
 * REST endpoint and persists immediately.
 */
export default function DomainMappingManager() {
  const { toast } = useToast();
  const base = dfs.restUrl || "";
  const nonce = dfs.nonce || "";

  // ── Add form ───────────────────────────────────────────────────────────
  const [hostname, setHostname] = useState("");
  const [target, setTarget] = useState(null);
  const [adding, setAdding] = useState(false);
  const [addError, setAddError] = useState("");

  // ── List ───────────────────────────────────────────────────────────────
  const [items, setItems] = useState([]);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [removing, setRemoving] = useState(null);
  const [checking, setChecking] = useState(null);
  const [liveStatus, setLiveStatus] = useState({});

  // ── Edit dialog ────────────────────────────────────────────────────────
  // `editingItem` is the row being edited (its own id is what the save call
  // targets); the two fields below are the dialog's working draft, seeded
  // from it when the dialog opens rather than bound to it directly, so a
  // cancelled edit never touches what is on screen.
  const [editingItem, setEditingItem] = useState(null);
  const [editHostname, setEditHostname] = useState("");
  const [editTarget, setEditTarget] = useState(null);
  const [editSaving, setEditSaving] = useState(false);
  const [editError, setEditError] = useState("");

  const totalPages = Math.max(1, Math.ceil(total / PER_PAGE));

  const load = () => {
    setLoading(true);
    const qs = new URLSearchParams({
      page: String(page),
      per_page: String(PER_PAGE),
      ...(search ? { search } : {}),
    });
    fetch(apiUrl(base, `/hostname-mappings?${qs.toString()}`), {
      headers: { "X-WP-Nonce": nonce },
    })
      .then((r) => (r.ok ? r.json() : { items: [], total: 0 }))
      .then((d) => {
        setItems(Array.isArray(d.items) ? d.items : []);
        setTotal(Number(d.total) || 0);
      })
      .catch(() => {})
      .finally(() => setLoading(false));
  };

  useEffect(load, [page, search, base, nonce]);

  // A search resets to page 1, so it never lands on an empty page left over
  // from a longer unfiltered list.
  useEffect(() => {
    setPage(1);
  }, [search]);

  const addMapping = async () => {
    const host = hostname.trim();
    if (!host || !target) return;
    setAdding(true);
    setAddError("");
    try {
      const res = await fetch(apiUrl(base, "/hostname-mappings"), {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce },
        body: JSON.stringify({
          hostname: host,
          post_id: target.id,
          post_type: target.post_type,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || __("Could not add mapping.", "domain-for-sale"));
      }
      setHostname("");
      setTarget(null);
      setPage(1);
      load();
      toast({
        title: __("Mapping added", "domain-for-sale"),
        description: `${host} → ${target.title}`,
      });
    } catch (e) {
      setAddError(e.message);
    } finally {
      setAdding(false);
    }
  };

  const remove = async (item) => {
    setRemoving(item.id);
    try {
      const res = await fetch(apiUrl(base, `/hostname-mappings/${item.id}`), {
        method: "DELETE",
        headers: { "X-WP-Nonce": nonce },
      });
      if (!res.ok) throw new Error();
      setItems((prev) => prev.filter((i) => i.id !== item.id));
      setTotal((t) => Math.max(0, t - 1));
      toast({ title: __("Mapping removed", "domain-for-sale"), description: item.hostname });
    } catch {
      toast({
        title: __("Could not remove mapping", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setRemoving(null);
    }
  };

  const checkLive = async (item) => {
    setChecking(item.id);
    try {
      const res = await fetch(
        apiUrl(base, `/hostname-mappings/check?hostname=${encodeURIComponent(item.hostname)}`),
        { headers: { "X-WP-Nonce": nonce } },
      );
      const data = await res.json();
      setLiveStatus((prev) => ({ ...prev, [item.id]: !!data.live }));
    } catch {
      setLiveStatus((prev) => ({ ...prev, [item.id]: false }));
    } finally {
      setChecking(null);
    }
  };

  const openEdit = (item) => {
    setEditingItem(item);
    setEditHostname(item.hostname);
    setEditTarget({
      id: item.post_id,
      title: item.post_title || sprintf("#%d", item.post_id),
      post_type: item.post_type,
      post_type_label: item.post_type_label,
    });
    setEditError("");
  };

  const saveEdit = async () => {
    if (!editingItem) return;
    const host = editHostname.trim();
    if (!host || !editTarget) return;
    setEditSaving(true);
    setEditError("");
    try {
      const res = await fetch(apiUrl(base, `/hostname-mappings/${editingItem.id}`), {
        method: "PUT",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce },
        body: JSON.stringify({
          hostname: host,
          post_id: editTarget.id,
          post_type: editTarget.post_type,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || __("Could not save changes.", "domain-for-sale"));
      }
      setItems((prev) => prev.map((i) => (i.id === editingItem.id ? data : i)));
      // A rename may have moved the row out of the current search filter —
      // simplest to just refresh rather than guess whether it still matches.
      if (search) load();
      setEditingItem(null);
      toast({ title: __("Mapping updated", "domain-for-sale"), description: host });
    } catch (e) {
      setEditError(e.message);
    } finally {
      setEditSaving(false);
    }
  };

  return (
    <div className="flex flex-col gap-6">
      <div className="rounded-xl border border-border bg-card p-5">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 className="m-0 text-sm font-semibold text-foreground">
            {__("Add a mapping", "domain-for-sale")}
          </h3>
          {/* Mapping is the one feature here whose hard part happens outside
              WordPress — DNS, the host's alias/addon domain, the certificate —
              so the setup guide is linked from the panel itself rather than
              left to be searched for after the first attempt fails. */}
          <a
            href={DOCS_URL}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 text-xs font-medium text-primary no-underline hover:underline"
          >
            {__("Setup guide", "domain-for-sale")}
            <ExternalLink className="size-3" aria-hidden="true" />
          </a>
        </div>
        <div className="flex flex-wrap items-start gap-2">
          <Input
            value={hostname}
            onChange={(e) => setHostname(e.target.value)}
            placeholder="my-cool-domain.com"
            className="w-full max-w-xs"
            aria-label={__("Hostname", "domain-for-sale")}
          />
          <PostPicker value={target} onChange={setTarget} />
          <Button
            type="button"
            onClick={addMapping}
            disabled={adding || !hostname.trim() || !target}
          >
            {adding ? <Loader2 className="size-4 animate-spin" /> : <Plus className="size-4" />}
            {__("Add mapping", "domain-for-sale")}
          </Button>
        </div>
        {addError && <p className="m-0 mt-2 text-sm text-destructive">{addError}</p>}
        <p className="m-0 mt-3 text-xs text-muted-foreground">
          {__(
            "Point the domain's A record at this server and add it there as an alias/addon domain sharing this site's files, then add it here. Visitors see the mapped content with no redirect — the domain stays in their address bar. It also needs its own SSL certificate on the server.",
            "domain-for-sale",
          )}
        </p>
        {/* Free only: read the global directly rather than importing lib/pro
            (a Free-only module) so this component stays byte-for-byte
            shareable with the Pro plugin, which sets no such global at all —
            `window.dfsPro` being entirely absent there already makes this
            false without any Pro-side change needed. */}
        {typeof window !== "undefined" && window.dfsPro && !window.dfsPro.isPro && (
          <p className="m-0 mt-2 text-xs text-muted-foreground">
            {__("Only domains and templates can be mapped here.", "domain-for-sale")}{" "}
            <a
              href={window.dfsPro.upgradeUrl || "https://wpdomainforsale.com/pricing"}
              target="_blank"
              rel="noreferrer"
              className="text-primary hover:underline"
            >
              {__("Domain For Sale Pro", "domain-for-sale")}
            </a>{" "}
            {__("also lets you map pages, posts, listings, and any other content on your site.", "domain-for-sale")}
          </p>
        )}
      </div>

      <div className="overflow-hidden rounded-xl border border-border bg-card">
        <div className="border-b p-3">
          <div className="relative max-w-xs">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={__("Search hostnames…", "domain-for-sale")}
              className="pl-8"
            />
          </div>
        </div>

        {loading ? (
          <div className="flex items-center justify-center gap-2 p-10 text-sm text-muted-foreground">
            <Loader2 className="size-4 animate-spin" />
            {__("Loading…", "domain-for-sale")}
          </div>
        ) : items.length === 0 ? (
          <p className="m-0 p-10 text-center text-sm text-muted-foreground">
            {search
              ? __("No hostnames match your search.", "domain-for-sale")
              : __("No hostnames mapped yet — add one above.", "domain-for-sale")}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{__("Hostname", "domain-for-sale")}</TableHead>
                <TableHead>{__("Status", "domain-for-sale")}</TableHead>
                <TableHead>{__("Mapped to", "domain-for-sale")}</TableHead>
                <TableHead>{__("Type", "domain-for-sale")}</TableHead>
                <TableHead className="text-right">{__("Actions", "domain-for-sale")}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {items.map((item) => (
                <TableRow key={item.id}>
                  <TableCell className="font-mono">
                    <a
                      href={`http://${item.hostname}/`}
                      target="_blank"
                      rel="noreferrer"
                      className="inline-flex items-center gap-1.5 text-foreground hover:text-primary hover:underline"
                    >
                      {item.hostname}
                      <ExternalLink className="size-3 text-muted-foreground" />
                    </a>
                  </TableCell>
                  <TableCell>
                    {liveStatus[item.id] === true && (
                      <Badge variant="success">{__("Live", "domain-for-sale")}</Badge>
                    )}
                    {liveStatus[item.id] === false && (
                      <Badge variant="secondary">{__("Not detected", "domain-for-sale")}</Badge>
                    )}
                    {liveStatus[item.id] === undefined && (
                      <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => checkLive(item)}
                        disabled={checking === item.id}
                      >
                        {checking === item.id ? (
                          <Loader2 className="size-3.5 animate-spin" />
                        ) : (
                          __("Check", "domain-for-sale")
                        )}
                      </Button>
                    )}
                  </TableCell>
                  <TableCell>
                    {item.edit_url ? (
                      <a href={item.edit_url} className="text-primary hover:underline">
                        {item.post_title || sprintf("#%d", item.post_id)}
                      </a>
                    ) : (
                      <span className="text-muted-foreground">
                        {sprintf(
                          /* translators: %d: post id of a deleted post. */
                          __("(deleted) #%d", "domain-for-sale"),
                          item.post_id,
                        )}
                      </span>
                    )}
                    {item.post_status && item.post_status !== "publish" && (
                      <Badge variant="secondary" className="ml-2 align-middle">
                        {item.post_status}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {item.post_type_label}
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      type="button"
                      size="icon"
                      variant="ghost"
                      title={__("Edit mapping", "domain-for-sale")}
                      onClick={() => openEdit(item)}
                    >
                      <Pencil className="size-4" />
                    </Button>
                    <Button
                      type="button"
                      size="icon"
                      variant="ghost"
                      title={__("Remove mapping", "domain-for-sale")}
                      onClick={() => remove(item)}
                      disabled={removing === item.id}
                    >
                      {removing === item.id ? (
                        <Loader2 className="size-4 animate-spin" />
                      ) : (
                        <Trash2 className="size-4" />
                      )}
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}

        {!loading && total > PER_PAGE && (
          <div className="flex items-center justify-between gap-3 border-t p-3">
            <span className="text-sm text-muted-foreground">
              {sprintf(
                /* translators: %d: total number of hostname mappings. */
                __("%d total", "domain-for-sale"),
                total,
              )}
            </span>
            <div className="flex items-center gap-2 text-sm">
              <Button
                variant="outline"
                size="icon"
                disabled={page === 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
              >
                <ArrowLeft />
              </Button>
              <span className="text-muted-foreground">
                {sprintf(
                  /* translators: 1: current page, 2: total pages. */
                  __("Page %1$d of %2$d", "domain-for-sale"),
                  page,
                  totalPages,
                )}
              </span>
              <Button
                variant="outline"
                size="icon"
                disabled={page === totalPages}
                onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
              >
                <ArrowRight />
              </Button>
            </div>
          </div>
        )}
      </div>

      <Dialog open={!!editingItem} onOpenChange={(o) => !o && setEditingItem(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{__("Edit mapping", "domain-for-sale")}</DialogTitle>
            <DialogDescription>
              {__(
                "Change the hostname or what it points to, without removing and re-adding it.",
                "domain-for-sale",
              )}
            </DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="grid gap-1.5">
                <span className="text-xs text-muted-foreground">
                  {__("Hostname", "domain-for-sale")}
                </span>
                <Input
                  value={editHostname}
                  onChange={(e) => setEditHostname(e.target.value)}
                  autoFocus
                />
              </div>
              <div className="grid gap-1.5">
                <span className="text-xs text-muted-foreground">
                  {__("Maps to", "domain-for-sale")}
                </span>
                <PostPicker value={editTarget} onChange={setEditTarget} />
              </div>
            </div>
            {editError && <p className="m-0 text-sm text-destructive">{editError}</p>}
          </div>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => setEditingItem(null)}
              disabled={editSaving}
            >
              {__("Cancel", "domain-for-sale")}
            </Button>
            <Button
              type="button"
              onClick={saveEdit}
              disabled={editSaving || !editHostname.trim() || !editTarget}
            >
              {editSaving ? <Loader2 className="size-4 animate-spin" /> : null}
              {__("Save changes", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
