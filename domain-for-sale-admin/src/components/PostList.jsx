import { useEffect, useRef, useState } from "react";
import { Link, useLocation, useSearchParams } from "react-router-dom";
import {
  Search,
  Copy,
  Check,
  Pencil,
  CopyPlus,
  Trash2,
  RotateCcw,
  ExternalLink,
  Eye,
  MoreHorizontal,
  ArrowLeft,
  ArrowRight,
  Globe,
  List,
  LayoutGrid,
  Download,
  Upload,
  Plus,
  ArrowUpDown,
  ArrowUp,
  ArrowDown,
  LayoutTemplate,
} from "lucide-react";
import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";

import { Card } from "@/components/ui/card";
import BulkEditDialog from "@/components/BulkEditDialog";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import AddDomainDialog from "@/components/AddDomainDialog";
import ImportExportModal from "@/components/ImportExportModal";
import PortalTooltip from "@/components/PortalTooltip";
import { cn, safeJson } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";
import { recordLabel, recordLabelFor } from "@/lib/recordLabels";
import { isPro } from "@/lib/pro";
import { ProTag } from "@/components/ProGate";

const dfs = window.domainForSaleOffers || {};

// The sale models a domain can be listed under, mirroring DomainModel's
// SALE_* constants. A fixed set, so — like STATUS_FILTERS below — it is
// declared here rather than fetched; the extensions beside it in the toolbar
// are derived from the domains themselves and do need a request.
//
// Accepting bids is Pro's: this build refuses to store it (PostsRest strips the
// value on save), so on a Free-only site the option would filter to nothing
// every time. It stays in the map below — a domain configured while Pro was
// active keeps its method, and the column has to be able to name it — but it is
// only offered as a filter when Pro is there to have set it.
const SALE_METHOD_FILTERS = [
  { key: "fixed_price", label: __("Fixed price", "domain-for-sale") },
  { key: "make_offer", label: __("Make an offer", "domain-for-sale") },
  ...(isPro()
    ? [{ key: "accepting_bids", label: __("Accepting bids", "domain-for-sale") }]
    : []),
];

/** Every sale method, filterable or not — what a row's own column reads from. */
const SALE_METHOD_ALL = [
  ...SALE_METHOD_FILTERS,
  { key: "accepting_bids", label: __("Accepting bids", "domain-for-sale") },
];

/** Where a domain is in its sale, mirroring DomainModel's STATUS_* constants. */
const SALE_STATUS_FILTERS = [
  { key: "available", label: __("Available", "domain-for-sale") },
  { key: "reserved", label: __("Reserved", "domain-for-sale") },
  { key: "sold", label: __("Sold", "domain-for-sale") },
];

/** The filter lists keyed by value, for rendering a row's own sale state. */
const SALE_METHOD_LABELS = Object.fromEntries(
  SALE_METHOD_ALL.map((m) => [m.key, m.label])
);

const SALE_STATUS_LABELS = Object.fromEntries(
  SALE_STATUS_FILTERS.map((m) => [m.key, m.label])
);

const STATUS_FILTERS = [
  { key: "all", label: __("All", "domain-for-sale") },
  { key: "publish", label: __("Published", "domain-for-sale") },
  { key: "draft", label: __("Draft", "domain-for-sale") },
  { key: "trash", label: __("Trash", "domain-for-sale") },
];

/*
 * The badge the sale columns use. Deliberately neutral: StatusPill further along
 * the row is the one carrying colour, and three coloured badges across adjacent
 * cells read as a comparison that isn't being made.
 */
/**
 * Read the requested `category` slug from the URL. Prefers the router's parsed
 * query, but falls back to parsing the raw hash (`#/domains?category=…`)
 * directly so a pasted or refreshed link resolves regardless of how the
 * HashRouter surfaces the query string.
 */
function readCategoryParam(searchParams) {
  const fromRouter = searchParams.get("category");
  if (fromRouter) return fromRouter;
  try {
    const hash = window.location.hash || "";
    const q = hash.indexOf("?");
    if (q !== -1) return new URLSearchParams(hash.slice(q + 1)).get("category");
  } catch {
    /* ignore */
  }
  return null;
}

function MetaChip({ children }) {
  return (
    <span className="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium text-muted-foreground">
      {children}
    </span>
  );
}

function StatusPill({ status }) {
  const map = {
    publish: "bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-400",
    draft: "bg-muted text-muted-foreground",
    pending: "bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400",
    private: "bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-400",
    trash: "bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-400",
  };
  const label =
    status === "publish" ? "Published" : status.charAt(0).toUpperCase() + status.slice(1);
  return (
    <span
      className={cn(
        "inline-flex items-center rounded-full px-3 py-1 text-xs font-medium",
        map[status] || "bg-muted text-muted-foreground"
      )}
    >
      {label}
    </span>
  );
}

function ShortcodeChip({ code, toast }) {
  const [copied, setCopied] = useState(false);
  const copy = async (e) => {
    e.preventDefault();
    e.stopPropagation();
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(code);
      } else {
        // Fallback for non-HTTPS or older browsers
        const textarea = document.createElement("textarea");
        textarea.value = code;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand("copy");
        document.body.removeChild(textarea);
      }
      setCopied(true);
      setTimeout(() => setCopied(false), 1200);
      toast({
        title: __("Success", "domain-for-sale"),
        description: __("Shortcode copied to clipboard!", "domain-for-sale"),
      });
    } catch (err) {
      console.error("Failed to copy:", err);
      toast({
        title: __("Error", "domain-for-sale"),
        description: __("Failed to copy shortcode", "domain-for-sale"),
        variant: "destructive",
      });
    }
  };
  return (
    <button
      type="button"
      onClick={copy}
      title={__("Copy shortcode", "domain-for-sale")}
      className="inline-flex items-center gap-1.5 rounded-md border bg-muted/40 px-3 py-2 font-mono text-xs text-muted-foreground transition hover:bg-muted cursor-pointer"
    >
      {copied ? <Check className="size-3 text-green-600" /> : <Copy className="size-3" />}
      <span className="max-w-[200px] truncate">{code}</span>
    </button>
  );
}

function Thumb({ item, Icon, className }) {
  return (
    <div
      className={cn(
        "flex shrink-0 items-center justify-center overflow-hidden rounded-md bg-accent text-primary",
        className
      )}
    >
      {item.thumbnail ? (
        <img
          src={item.thumbnail}
          alt=""
          className="size-full object-contain"
          onError={(e) => { e.currentTarget.style.display = "none"; }}
        />
      ) : (
        <Icon className="size-5" />
      )}
    </div>
  );
}

/**
 * Skeleton loading state for the list — mirrors the table layout so the page
 * keeps its shape while data loads (same shimmer system as the Dashboard).
 */
function ListSkeleton({ rows = 8, isListings = false, showThumb = true }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full border-collapse text-sm">
        <thead>
          <tr className="border-b bg-muted/40">
            <th className="w-12 px-5 py-3.5"><Skeleton className="size-4" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-16" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-20" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-14" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-12" /></th>
            <th className="px-5 py-3.5"><Skeleton className="ml-auto h-3 w-12" /></th>
          </tr>
        </thead>
        <tbody>
          {Array.from({ length: rows }).map((_, i) => (
            <tr key={i} className="border-b last:border-0">
              <td className="px-5 py-4 align-middle"><Skeleton className="size-4" /></td>
              <td className="px-5 py-4 align-middle">
                <div className="flex items-center gap-3">
                  {showThumb && <Skeleton className="h-9 w-[72px] rounded-md" />}
                  <div className="min-w-0 space-y-1.5">
                    <Skeleton className="h-4 w-40" />
                    {!isListings && <Skeleton className="h-3 w-24" />}
                  </div>
                </div>
              </td>
              <td className="px-5 py-4 align-middle"><Skeleton className="h-8 w-40 rounded-md" /></td>
              <td className="px-5 py-4 align-middle">
                {isListings ? (
                  <Skeleton className="h-5 w-16 rounded-full" />
                ) : (
                  <div className="space-y-1.5">
                    <Skeleton className="h-3 w-16" />
                    <Skeleton className="h-3 w-24" />
                  </div>
                )}
              </td>
              <td className="px-5 py-4 align-middle">
                <div className="space-y-1.5">
                  {!isListings && <Skeleton className="h-5 w-16 rounded-full" />}
                  <Skeleton className="h-3 w-20" />
                </div>
              </td>
              <td className="px-5 py-4 align-middle">
                <div className="flex items-center justify-end gap-2">
                  <Skeleton className="size-8 rounded-md" />
                  <Skeleton className="size-8 rounded-md" />
                  <Skeleton className="size-8 rounded-md" />
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/**
 * Eventin-style list table for both CPTs.
 *
 * @param {string} type      REST type slug ("domain" | "listing")
 * @param {string} routeBase SPA route base ("domains" | "listings")
 * @param {boolean} showInfo Show the domain meta line under the title
 */
export default function PostList({ type, routeBase, showInfo = false }) {
  const { toast } = useToast();
  const [items, setItems] = useState([]);
  const [counts, setCounts] = useState({ all: 0, publish: 0, draft: 0, trash: 0 });
  const [loading, setLoading] = useState(true);
  const hasLoaded = useRef(false);
  const [status, setStatus] = useState("all");
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");
  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);
  const [total, setTotal] = useState(0);
  const [perPage, setPerPage] = useState(10);
  const [selected, setSelected] = useState([]);
  const [bulkAction, setBulkAction] = useState("");
  // "Edit selected" opens a dialog rather than running immediately: it is the
  // one bulk action that needs to ask what to change before it changes it.
  const [bulkEditing, setBulkEditing] = useState(false);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);
  const [dummyOpen, setDummyOpen] = useState(false);
  const [dummyBusy, setDummyBusy] = useState(false);
  const [dummyProgress, setDummyProgress] = useState({ current: 0, total: 0 });
  const [addOpen, setAddOpen] = useState(false);
  const [ieOpen, setIeOpen] = useState(false);
  const [ieAction, setIeAction] = useState("import");
  const [sortBy, setSortBy] = useState("date");
  const [sortOrder, setSortOrder] = useState("desc");
  const [extension, setExtension] = useState("all");
  const [saleMethod, setSaleMethod] = useState("all");
  const [saleStatus, setSaleStatus] = useState("all");
  const [extensions, setExtensions] = useState([]);

  // The category filter lives in the URL, not in component state: a category
  // link has to be a real address that can be pasted, bookmarked and refreshed.
  // Everything else on this toolbar is a within-session choice and stays local.
  const location = useLocation();
  const [searchParams, setSearchParams] = useSearchParams();
  const category = readCategoryParam(searchParams) || "";
  const categoryLabel = items.find((i) =>
    i.category_terms?.some((t) => t.slug === category),
  )?.category_terms?.find((t) => t.slug === category)?.name || category;

  const setCategory = (slug) => {
    const next = new URLSearchParams(searchParams);
    if (slug) {
      next.set("category", slug);
    } else {
      next.delete("category");
    }
    setSearchParams(next, { replace: false });
  };

  /** The address a category name links to — same route, category applied. */
  const categoryHref = (slug) => {
    const next = new URLSearchParams(searchParams);
    next.set("category", slug);
    return { pathname: location.pathname, search: `?${next.toString()}` };
  };

  // Placeholder icon for a row's thumbnail. Listings reflect their selected
  // layout (Grid vs List); future presets map to their own icons here. Domains
  // always use the globe.
  const rowIcon = (item) => {
    if (routeBase !== "listings") return Globe;
    switch (item.layout_type) {
      case "list_layout":
        return List;
      case "grid_layout":
      default:
        return LayoutGrid;
    }
  };
  // Three screens share this component. Since 3.7.0 a domain is its own post
  // type, so anything that acts on domains — the Add Domain form, the CSV
  // import/export, the bundled sample import, the extension filter — belongs to
  // the Domains screen. The Templates screen lists designs, not domains, and
  // shows none of it.
  const isListings = routeBase === "listings";
  const isDomains = routeBase === "domain-records";
  const isTemplates = routeBase === "domains";

  const noun = isListings ? "listing" : isTemplates ? "template" : "domain";
  const pageTitle = isListings
    ? __("Listings", "domain-for-sale")
    : isTemplates
      ? __("Templates", "domain-for-sale")
      : __("Domains", "domain-for-sale");
  const addLabel = isListings
    ? __("Add Listing", "domain-for-sale")
    : isTemplates
      ? __("Add Template", "domain-for-sale")
      : __("Add Domain", "domain-for-sale");

  // Extensions are derived from domain names, which templates no longer own.
  // A Status column of its own. Listings already spend their middle column on
  // Status, so only the other two need one — and Date is then just a date
  // everywhere rather than a pill stacked on top of one.
  const showStatusColumn = !isListings;

  const showExtensionFilter = isDomains;
  // Only a domain carries a sale model; a template renders whichever domain
  // selects it, and a listing is a collection of them.
  const showSaleMethodFilter = isDomains;
  // Every list has its own import/export and its own bundled sample since
  // 3.7.0 — templates included, now that a template is an entity in its own
  // right rather than a facet of a domain.
  const showImportExport = true;
  const showSampleImport = true;
  // Only the domain form prefills a name; templates and listings open blank.
  const useAddDialog = isDomains;
  // A domain is not embeddable: [dfs] renders a template, and the template
  // is what selects a domain. A shortcode column here would offer a code
  // that resolves to nothing.
  const showShortcode = !isDomains;
  // Only a domain has a picture of its own. A template is a design, not a
  // site, and a listing's tile only ever showed which layout it used — the
  // same two icons repeated down the column, which the Layout line in the row
  // already states in words.
  const showRowThumb = isDomains;

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search), 350);
    return () => clearTimeout(t);
  }, [search]);

  const loadExtensions = () => {
    if (!showExtensionFilter) return;
    fetch(`${dfs.restUrl}/posts/${type}/extensions`, { headers: { "X-WP-Nonce": dfs.nonce } })
      .then((r) => (r.ok ? r.json() : { extensions: [] }))
      .then((d) => setExtensions(d.extensions || []))
      .catch(() => setExtensions([]));
  };

  useEffect(() => {
    loadExtensions();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [type]);

  const load = () => {
    setLoading(true);
    const params = new URLSearchParams({
      status,
      search: debounced,
      page: String(page),
      per_page: String(perPage),
      orderby: sortBy,
      order: sortOrder,
    });
    if (showExtensionFilter && extension && extension !== "all") params.set("extension", extension);
    if (showSaleMethodFilter && saleMethod && saleMethod !== "all") params.set("sale_method", saleMethod);
    if (showSaleMethodFilter && saleStatus && saleStatus !== "all") params.set("sale_status", saleStatus);
    if (isDomains && category) params.set("category", category);
    const url = apiUrl(dfs.restUrl, `/posts/${type}?${params.toString()}`);
    fetch(url, { headers: { "X-WP-Nonce": dfs.nonce } })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        setItems(d.items || []);
        setCounts(d.counts || counts);
        setPages(d.pages || 1);
        setTotal(d.total || 0);
        setSelected([]);
        setBulkAction("");
        setLoading(false);
        hasLoaded.current = true;
      })
      .catch(() => setLoading(false));
  };

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [type, status, debounced, page, perPage, extension, saleMethod, saleStatus, sortBy, sortOrder, category]);

  useEffect(() => setPage(1), [status, debounced, perPage, extension, saleMethod, saleStatus, sortBy, sortOrder, category]);

  // All and Published are the screen's two normal states and always show, empty
  // or not. Draft and Trash are only worth a tab once something is in them —
  // otherwise every screen opens offering two ways to see nothing. The one in
  // force stays visible even when it empties out, so the tab a visitor is
  // standing on cannot disappear from under them (emptying the trash, say).
  const visibleStatusFilters = STATUS_FILTERS.filter(
    (f) =>
      f.key === "all" ||
      f.key === "publish" ||
      status === f.key ||
      (counts[f.key] ?? 0) > 0
  );

  const editUrl = (id) => `/${routeBase}/${id}`;

  // Matching importer endpoint per CPT. "Add Dummy Domains/Listing" seeds
  // the list from the bundled CSV without an upload.
  // What "Add Dummy …" seeds on this screen.
  //
  // Domains seed with "ignore" because a domain name is unique across the
  // plugin — DomainRegistry treats it as the identity, offers are stored
  // against it, and templates resolve by it. "keepboth" would put a second
  // foxhub.com on the site every time the button was pressed, leaving those
  // lookups to pick between identical rows. Templates have no such identity,
  // so a repeat there is harmless.
  //
  // The Templates seed runs the domains pass first: a sample template names its
  // domain rather than pointing at an id, so the domains have to exist for the
  // templates to attach to the full records instead of bare ones.
  const sampleSteps = isListings
    ? [{ endpoint: "listings", file: "listings-demo.csv", conflict: "keepboth" }]
    : isTemplates
      ? [
          { endpoint: "domains", file: "domain-sample-data.csv", conflict: "ignore" },
          { endpoint: "templates", file: "templates-demo.csv", conflict: "keepboth" },
        ]
      : [{ endpoint: "domains", file: "domain-sample-data.csv", conflict: "ignore" }];

  /**
   * Split CSV text into records, honouring quoted fields.
   *
   * A plain split on newlines tears a record in half whenever a field contains
   * one — which a Domain Description or Sale Content routinely does — sending
   * the server two malformed halves instead of one row.
   */
  const splitCsvRecords = (text) => {
    const records = [];
    let current = "";
    let inQuotes = false;

    for (let i = 0; i < text.length; i++) {
      const ch = text[i];

      if (ch === '"') {
        // A doubled quote inside a quoted field is an escaped quote.
        if (inQuotes && text[i + 1] === '"') {
          current += '""';
          i++;
          continue;
        }
        inQuotes = !inQuotes;
        current += ch;
        continue;
      }

      if (!inQuotes && (ch === "\n" || ch === "\r")) {
        if (ch === "\r" && text[i + 1] === "\n") i++;
        if (current.trim() !== "") records.push(current);
        current = "";
        continue;
      }

      current += ch;
    }

    if (current.trim() !== "") records.push(current);

    return records;
  };

  // Imports the bundled sample CSVs through the same REST endpoints the Add
  // screen uses, so "Add Dummy …" seeds the list with no upload. Rows go one
  // at a time (header + a single row) so we can show live "inserting X of N"
  // progress instead of one opaque request.
  const importSample = async () => {
    const ie = window.domainForSaleImportExport || {};
    const restUrl = ie.restUrl || dfs.restUrl;
    const nonce = ie.nonce || dfs.nonce;
    setDummyBusy(true);
    setDummyProgress({ current: 0, total: 0 });

    try {
      // Fetch every step's CSV up front so the progress total covers the whole
      // seed rather than restarting at each step.
      const steps = [];
      for (const step of sampleSteps) {
        // Read through REST, not as a static file: some hosts don't serve raw
        // .csv and route the request to WP, which 404s.
        const res = await fetch(`${restUrl}/tools/sample/${step.endpoint}`, {
          headers: { "X-WP-Nonce": nonce },
          credentials: "same-origin",
        });
        if (!res.ok) throw new Error("csv");

        const data = await safeJson(res);
        if (!data) throw new Error("csv");

        const [header, ...rows] = splitCsvRecords(data.csv || "");
        if (!header || rows.length === 0) throw new Error("empty");

        steps.push({ ...step, header, rows });
      }

      const total = steps.reduce((n, step) => n + step.rows.length, 0);
      setDummyProgress({ current: 0, total });

      let done = 0;
      let inserted = 0;

      for (const step of steps) {
        for (const row of step.rows) {
          const file = new File([`${step.header}\n${row}\n`], step.file, {
            type: "text/csv",
          });
          const formData = new FormData();
          formData.append("file", file);
          formData.append("conflict_action", step.conflict);

          // Tolerate individual rows the server rejects so one bad row doesn't
          // abort the whole seed.
          const res = await fetch(`${restUrl}/tools/import/${step.endpoint}`, {
            method: "POST",
            headers: { "X-WP-Nonce": nonce },
            body: formData,
          });
          if (res.ok) inserted++;

          setDummyProgress({ current: ++done, total });
        }
      }

      if (inserted === 0) throw new Error("import");

      toast({
        title: __("Success", "domain-for-sale"),
        description: isListings
          ? __("Sample listings imported successfully", "domain-for-sale")
          : isTemplates
            ? __("Sample templates imported successfully", "domain-for-sale")
            : __("Sample domains imported successfully", "domain-for-sale"),
      });
      setDummyOpen(false);
      load();
    } catch (err) {
      console.error(err);
      toast({
        title: __("Error", "domain-for-sale"),
        description: isListings
          ? __("Failed to import sample listings", "domain-for-sale")
          : isTemplates
            ? __("Failed to import sample templates", "domain-for-sale")
            : __("Failed to import sample domains", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setDummyBusy(false);
      setDummyProgress({ current: 0, total: 0 });
    }
  };

  const allChecked = items.length > 0 && selected.length === items.length;
  const toggleAll = () => setSelected(allChecked ? [] : items.map((i) => i.id));
  const toggleOne = (id) =>
    setSelected((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));

  const runAction = (action, ids) => {
    if (!action || ids.length === 0) {
      toast({
        title: __("Warning", "domain-for-sale"),
        description: __("Please select items and an action", "domain-for-sale"),
      });
      return;
    }
    setBusy(true);
    const single =
      ids.length === 1 && action !== "delete-bulk" && action !== "publish" && action !== "draft" && action !== "duplicate";
    const doFetch = () => {
      if (action === "restore" && single) {
        return fetch(`${dfs.restUrl}/posts/${type}/${ids[0]}/restore`, {
          method: "POST",
          headers: { "X-WP-Nonce": dfs.nonce },
        });
      }
      if (action !== "restore" && single) {
        const force = action === "delete";
        return fetch(apiUrl(dfs.restUrl, `/posts/${type}/${ids[0]}${force ? "?force=1" : ""}`), {
          method: "DELETE",
          headers: { "X-WP-Nonce": dfs.nonce },
        });
      }
      return fetch(`${dfs.restUrl}/posts/${type}/bulk`, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
        body: JSON.stringify({ action: action === "delete-bulk" ? "delete" : action, ids }),
      });
    };
    doFetch()
      .then((r) => {
        if (!r.ok) {
          const status = r.status;
          if (status === 403) throw new Error("Permission denied");
          if (status === 404) throw new Error("Resource not found");
          throw new Error(`Request failed with status ${status}`);
        }
        return r.json();
      })
      .then(() => {
        const actionLabel = {
          trash: __("moved to trash", "domain-for-sale"),
          restore: __("restored", "domain-for-sale"),
          delete: __("permanently deleted", "domain-for-sale"),
          "delete-bulk": __("permanently deleted", "domain-for-sale"),
          publish: __("published", "domain-for-sale"),
          draft: __("moved to draft", "domain-for-sale"),
          duplicate: __("duplicated", "domain-for-sale"),
        }[action] || __("updated", "domain-for-sale");
        toast({
          title: __("Success", "domain-for-sale"),
          description: sprintf(
            /* translators: 1: how many records, 2: their kind, e.g. "Domain
               Listings", 3: what happened to them, e.g. "published". */
            __("%1$d %2$s %3$s", "domain-for-sale"),
            ids.length,
            recordLabelFor(ids.length, type),
            actionLabel,
          ),
        });
        setConfirm(null);
        setBulkAction("");
        load();
        if (action === "delete" || action === "delete-bulk") loadExtensions();
      })
      .catch((err) => {
        console.error("Action error:", err);
        toast({
          title: __("Error", "domain-for-sale"),
          description: err.message || __("Action failed. Please try again.", "domain-for-sale"),
          variant: "destructive",
        });
      })
      .finally(() => setBusy(false));
  };

  const duplicatePost = (id) => {
    setBusy(true);
    fetch(`${dfs.restUrl}/posts/${type}/${id}/duplicate`, {
      method: "POST",
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => {
        if (!r.ok) throw new Error(`Request failed with status ${r.status}`);
        return r.json();
      })
      .then(() => {
        toast({
          title: __("Success", "domain-for-sale"),
          description: sprintf(
            /* translators: %s: the kind of record duplicated, e.g. "Template". */
            __("%s duplicated as a draft", "domain-for-sale"),
            recordLabel(type),
          ),
        });
        load();
      })
      .catch((err) => {
        console.error("Duplicate error:", err);
        toast({
          title: __("Error", "domain-for-sale"),
          description: err.message || __("Duplicate failed. Please try again.", "domain-for-sale"),
          variant: "destructive",
        });
      })
      .finally(() => setBusy(false));
  };

  const setReplaceTheme = (id) => {
    setBusy(true);
    fetch(`${dfs.restUrl}/posts/${type}/${id}/set-replace-theme`, {
      method: "POST",
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => {
        if (!r.ok) throw new Error();
        toast({
          title: __("Success", "domain-for-sale"),
          description: __("Replace Theme has been set for this template", "domain-for-sale"),
        });
        load();
      })
      .catch(() => {
        toast({
          title: __("Error", "domain-for-sale"),
          description: __("Failed to set Replace Theme", "domain-for-sale"),
          variant: "destructive",
        });
      })
      .finally(() => setBusy(false));
  };

  const removeReplaceTheme = (id) => {
    setBusy(true);
    fetch(`${dfs.restUrl}/posts/${type}/${id}/remove-replace-theme`, {
      method: "POST",
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => {
        if (!r.ok) throw new Error();
        toast({
          title: __("Success", "domain-for-sale"),
          description: __("Replace Theme has been removed", "domain-for-sale"),
        });
        load();
      })
      .catch(() => {
        toast({
          title: __("Error", "domain-for-sale"),
          description: __("Failed to remove Replace Theme", "domain-for-sale"),
          variant: "destructive",
        });
      })
      .finally(() => setBusy(false));
  };

  const applyBulk = () => {
    if (!bulkAction) {
      toast({
        title: __("Warning", "domain-for-sale"),
        description: __("Please select an action", "domain-for-sale"),
      });
      return;
    }
    if (selected.length === 0) {
      toast({
        title: __("Warning", "domain-for-sale"),
        description: __("Please select at least one item", "domain-for-sale"),
      });
      return;
    }
    if (bulkAction === "edit") {
      setBulkEditing(true);
    } else if (bulkAction === "delete-bulk") {
      setConfirm({ action: "delete-bulk", ids: selected });
    } else {
      runAction(bulkAction, selected);
    }
  };

  const bulkOptions =
    status === "trash"
      ? [
          { value: "restore", label: __("Restore", "domain-for-sale") },
          { value: "delete-bulk", label: __("Delete permanently", "domain-for-sale") },
        ]
      : [
          // Domains only for now: they are the records a seller has hundreds of
          // and edits the same way. See PostsRest::BULK_EDITABLE, which decides
          // what a bulk edit may touch.
          // Shown, not hidden: the dialog behind it is a Pro teaser (see
          // BulkEditDialog), so the entry has to be reachable for the pitch to
          // land. `pro` draws the crown beside the label.
          ...(type === "domains"
            ? [{ value: "edit", label: __("Edit selected", "domain-for-sale"), pro: !isPro() }]
            : []),
          { value: "trash", label: __("Move To Trash", "domain-for-sale") },
          { value: "delete-bulk", label: __("Delete Permanently", "domain-for-sale") },
          { value: "publish", label: __("Publish", "domain-for-sale") },
          { value: "draft", label: __("Draft", "domain-for-sale") },
          { value: "duplicate", label: __("Duplicate", "domain-for-sale") },
        ];

  const toggleSort = (col) => {
    if (sortBy === col) {
      setSortOrder((o) => (o === "asc" ? "desc" : "asc"));
    } else {
      setSortBy(col);
      setSortOrder(col === "title" ? "asc" : "desc");
    }
  };

  const SortIcon = ({ col }) => {
    if (sortBy !== col) return <ArrowUpDown className="size-3.5 opacity-40" />;
    return sortOrder === "asc"
      ? <ArrowUp className="size-3.5" />
      : <ArrowDown className="size-3.5" />;
  };

  const fromN = total === 0 ? 0 : (page - 1) * perPage + 1;
  const toN = (page - 1) * perPage + items.length;

  const RowActions = ({ item }) => (
    <div className="flex items-center justify-end gap-2">
      {/* View lives in the menu below, not out here: it is the least-used of
          the three and was the only action whose button came and went from row
          to row, leaving Edit and More at a different x on every line. */}
      <Button asChild size="icon" variant="outline" title={__("Edit", "domain-for-sale")}>
        <Link to={editUrl(item.id)}><Pencil /></Link>
      </Button>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button size="icon" variant="outline" title={__("More", "domain-for-sale")}><MoreHorizontal /></Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          {item.status === "trash" ? (
            <>
              <DropdownMenuItem onClick={() => runAction("restore", [item.id])}>
                <RotateCcw /> {__("Restore", "domain-for-sale")}
              </DropdownMenuItem>
              <DropdownMenuItem variant="destructive" onClick={() => setConfirm({ action: "delete", ids: [item.id] })}>
                <Trash2 /> {__("Delete permanently", "domain-for-sale")}
              </DropdownMenuItem>
            </>
          ) : (
            <>
              {/* Same target as the View button beside the row. It is repeated
                  here so the menu reads as the row's full set of actions
                  rather than all of them bar one. */}
              {item.view_url && (
                <DropdownMenuItem asChild>
                  <a href={item.view_url} target="_blank" rel="noreferrer">
                    <ExternalLink /> {__("View", "domain-for-sale")}
                  </a>
                </DropdownMenuItem>
              )}
              <DropdownMenuItem asChild>
                <Link to={editUrl(item.id)}><Pencil /> {__("Edit", "domain-for-sale")}</Link>
              </DropdownMenuItem>
              <DropdownMenuItem onClick={() => duplicatePost(item.id)}>
                <CopyPlus /> {__("Duplicate", "domain-for-sale")}
              </DropdownMenuItem>
              {isTemplates && item.status === "publish" && item.apply_on_raw !== "replace_theme" && (
                <DropdownMenuItem onClick={() => setReplaceTheme(item.id)}>
                  <span className="dashicons dashicons-admin-appearance text-gray-500" style={{ fontSize: 16, width: 16, height: 16 }} /> {__("Set as Replace Theme", "domain-for-sale")}
                </DropdownMenuItem>
              )}
              {isTemplates && item.apply_on_raw === "replace_theme" && (
                <DropdownMenuItem onClick={() => removeReplaceTheme(item.id)}>
                  <span className="dashicons dashicons-admin-appearance text-gray-500" style={{ fontSize: 16, width: 16, height: 16 }} /> {__("Remove from Replace Theme", "domain-for-sale")}
                </DropdownMenuItem>
              )}
              <DropdownMenuItem variant="destructive" onClick={() => runAction("trash", [item.id])}>
                <Trash2 /> {__("Move to Trash", "domain-for-sale")}
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );

  return (
    <div className="mx-auto w-full max-w-[1350px] px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1600px]">
      {/* Page header */}
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 className="m-0 text-xl font-semibold text-foreground">{pageTitle}</h1>
        <div className="flex items-center gap-2">
          {showSampleImport && (
            <Button variant="outline" onClick={() => setDummyOpen(true)}>
              <Download />{" "}
              {isListings
                ? __("Add Dummy Listings", "domain-for-sale")
                : isTemplates
                  ? __("Add Dummy Templates", "domain-for-sale")
                  : __("Add Dummy Domains", "domain-for-sale")}
            </Button>
          )}
          {useAddDialog ? (
            <Button onClick={() => setAddOpen(true)}>
              <Plus /> {addLabel}
            </Button>
          ) : (
            <Button asChild>
              <Link to={`/${routeBase}/new`}><Plus /> {addLabel}</Link>
            </Button>
          )}
        </div>
      </div>

      {/* Toolbar, bulk actions and list share one card: they are one control
          surface, and splitting them left a strip of page showing between the
          filters and the rows they filter. */}
      <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
          {/* Filters */}
          <div className="flex flex-wrap items-center gap-2">
            {/* Status tabs. A dropdown hid how the items were split until it
                was opened; there are only ever four statuses, so they all show
                at once and the one in force is visible without a click. */}
            <div
              role="tablist"
              aria-label={__("Status", "domain-for-sale")}
              className="inline-flex items-center gap-1"
            >
              {visibleStatusFilters.map((f) => {
                const active = status === f.key;
                return (
                  <button
                    key={f.key}
                    type="button"
                    role="tab"
                    aria-selected={active}
                    onClick={() => setStatus(f.key)}
                    className={cn(
                      "inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-sm font-medium transition cursor-pointer",
                      active
                        ? "bg-muted text-foreground"
                        : "text-muted-foreground hover:bg-muted/60 hover:text-foreground"
                    )}
                  >
                    {f.label}
                    <span className={cn("text-xs", active ? "text-muted-foreground" : "text-muted-foreground/70")}>
                      ({counts[f.key] ?? 0})
                    </span>
                  </button>
                );
              })}
            </div>

            {showExtensionFilter && (
              <Select value={extension} onValueChange={setExtension}>
                <SelectTrigger className="min-w-50">
                  <SelectValue placeholder={__("Domain Extension", "domain-for-sale")} />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">{__("All Extensions", "domain-for-sale")}</SelectItem>
                  {extensions.map((ext) => (
                    <SelectItem key={ext} value={ext}>.{ext}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}

            {showSaleMethodFilter && (
              <Select value={saleMethod} onValueChange={setSaleMethod}>
                <SelectTrigger className="min-w-50">
                  <SelectValue placeholder={__("Sale Method", "domain-for-sale")} />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">{__("All Sale Methods", "domain-for-sale")}</SelectItem>
                  {SALE_METHOD_FILTERS.map((m) => (
                    <SelectItem key={m.key} value={m.key}>{m.label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}

            {showSaleMethodFilter && (
              <Select value={saleStatus} onValueChange={setSaleStatus}>
                <SelectTrigger className="min-w-50">
                  <SelectValue placeholder={__("Sale Status", "domain-for-sale")} />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">{__("All Sale Statuses", "domain-for-sale")}</SelectItem>
                  {SALE_STATUS_FILTERS.map((m) => (
                    <SelectItem key={m.key} value={m.key}>{m.label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}

            {/* Which category is being shown, and the way back out of it.
                Named rather than a bare "Reset" because the filter is arrived
                at by clicking a row, not by setting a control up here. */}
            {isDomains && category && (
              <span className="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs text-muted-foreground">
                {sprintf(__("Category: %s", "domain-for-sale"), categoryLabel)}
              </span>
            )}

            {(status !== "all" ||
              (isDomains && category) ||
              (showExtensionFilter && extension !== "all") ||
              (showSaleMethodFilter && (saleMethod !== "all" || saleStatus !== "all"))) && (
              <Button
                variant="ghost"
                onClick={() => {
                  setStatus("all");
                  if (isDomains && category) setCategory("");
                  if (showExtensionFilter) setExtension("all");
                  if (showSaleMethodFilter) {
                    setSaleMethod("all");
                    setSaleStatus("all");
                  }
                }}
              >
                {__("Reset", "domain-for-sale")}
              </Button>
            )}
          </div>

          {/* Search, import/export */}
          <div className="flex flex-wrap items-center gap-2">
            <div className="relative">
              <Search className="pointer-events-none absolute !left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                type="search"
                placeholder={sprintf(__("Search %s by name", "domain-for-sale"), noun)}
                className="w-full appearance-none !pl-9 sm:w-64 [&::-webkit-search-cancel-button]:appearance-none [&::-webkit-search-decoration]:appearance-none"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>

            {showImportExport && (
              <>
                <Button size="icon-lg" variant="outline" title={__("Export", "domain-for-sale")} onClick={() => { setIeAction("export"); setIeOpen(true); }}>
                  <Upload />
                </Button>
                <Button size="icon-lg" variant="outline" title={__("Import", "domain-for-sale")} onClick={() => { setIeAction("import"); setIeOpen(true); }}>
                  <Download />
                </Button>
              </>
            )}
          </div>
        </div>

        {/* Bulk Actions — animated open/close */}
        <div className={cn(
          "grid transition-[grid-template-rows,opacity] duration-250 ease-in-out",
          selected.length > 0 ? "grid-rows-[1fr] opacity-100" : "grid-rows-[0fr] opacity-0"
        )}>
          <div className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-b px-4 py-3">
              <Select value={bulkAction} onValueChange={setBulkAction}>
                <SelectTrigger className="min-w-50">
                  <SelectValue placeholder={__("Bulk Actions", "domain-for-sale")} />
                </SelectTrigger>
                <SelectContent>
                  {bulkOptions.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                      <span className="flex items-center gap-1.5">
                        {o.label}
                        {o.pro && <ProTag />}
                      </span>
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Button variant="secondary" onClick={applyBulk} disabled={!bulkAction || busy}>
                {__("Apply", "domain-for-sale")}
              </Button>
              <span className="text-sm text-muted-foreground">
                {sprintf(__("%d selected", "domain-for-sale"), selected.length)}
              </span>
            </div>
          </div>
        </div>

        {/* List */}
        {loading && !hasLoaded.current ? (
          <ListSkeleton rows={Math.min(perPage, 8)} isListings={isListings} showThumb={showRowThumb} />
        ) : items.length === 0 && !loading ? (
          <div className="p-12 text-center text-base text-muted-foreground">
            {__("No items found.", "domain-for-sale")}
          </div>
        ) : (
          <div className={cn("overflow-x-auto transition-opacity", loading && "opacity-50 pointer-events-none")}>
            <table className="w-full min-w-180 border-collapse text-sm">
              {/* One <col> per column actually rendered below. The shortcode
                  column is dropped on the Domains screen, and a colgroup that
                  still declared it left an empty sixth column parked on the
                  right with the actions floating short of the edge. The title
                  column is left unsized so it absorbs the slack and the table
                  fills its container. */}
              <colgroup>
                <col className="w-12" />
                <col />
                {isDomains && <col className="w-44" />}
                {showShortcode && <col className="w-40 sm:w-44" />}
                <col className={isListings ? "w-24" : "w-44"} />
                {isDomains && <col className="w-36" />}
                {isDomains && <col className="w-32" />}
                {showStatusColumn && <col className="w-28" />}
                <col className="w-28 sm:w-36" />
                <col className="w-32" />
              </colgroup>
              <thead>
                <tr className="border-b bg-muted/40 text-muted-foreground">
                  <th className="px-5 py-3.5 text-left font-medium">
                    <input
                      type="checkbox"
                      className="size-4 align-middle accent-[var(--primary)]"
                      checked={allChecked}
                      onChange={toggleAll}
                    />
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button type="button" onClick={() => toggleSort("title")} className="inline-flex items-center gap-1 cursor-pointer hover:text-foreground transition-colors">
                      {isListings
                        ? __("Listing", "domain-for-sale")
                        : isTemplates
                          ? __("Template", "domain-for-sale")
                          : __("Domain", "domain-for-sale")}
                      <SortIcon col="title" />
                    </button>
                  </th>
                  {isDomains && (
                    <th className="px-5 py-3.5 text-left font-medium">{__("Category", "domain-for-sale")}</th>
                  )}
                  {showShortcode && <th className="px-5 py-3.5 text-left font-medium">{__("Shortcode", "domain-for-sale")}</th>}
                  {isListings ? (
                    <th className="px-5 py-3.5 text-left font-medium">{__("Status", "domain-for-sale")}</th>
                  ) : (
                    <th className="px-5 py-3.5 text-left font-medium">
                      {/* This column carries nothing but the offer count on the
                          Domains screen, so it says so; elsewhere it is a
                          catch-all for how a template is applied. */}
                      {isDomains
                        ? __("Offers", "domain-for-sale")
                        : __("Info", "domain-for-sale")}
                    </th>
                  )}
                  {isDomains && (
                    <th className="px-5 py-3.5 text-left font-medium">{__("Sale Method", "domain-for-sale")}</th>
                  )}
                  {isDomains && (
                    <th className="px-5 py-3.5 text-left font-medium">{__("Sale Status", "domain-for-sale")}</th>
                  )}
                  {showStatusColumn && (
                    <th className="px-5 py-3.5 text-left font-medium">{__("Status", "domain-for-sale")}</th>
                  )}
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button type="button" onClick={() => toggleSort("date")} className="inline-flex items-center gap-1 cursor-pointer hover:text-foreground transition-colors">
                      {__("Date", "domain-for-sale")}
                      <SortIcon col="date" />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-right font-medium">{__("Action", "domain-for-sale")}</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr key={item.id} className="group border-b last:border-0 transition-colors hover:bg-muted/30">
                    <td className="px-5 py-4 align-middle">
                      <input
                        type="checkbox"
                        className="size-4 align-middle accent-[var(--primary)]"
                        checked={selected.includes(item.id)}
                        onChange={() => toggleOne(item.id)}
                      />
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <div className="flex items-center gap-3">
                        {/* Domains only — a small square crop of the domain's
                            own screenshot, falling back to the globe when it
                            has none. */}
                        {showRowThumb && (
                          <Thumb
                            item={item}
                            Icon={rowIcon(item)}
                            className="size-7 [&>img]:object-cover"
                          />
                        )}
                        <div className="min-w-0">
                          <div className="flex min-w-0 items-center gap-1.5">
                            <Link
                              to={editUrl(item.id)}
                              className="truncate font-semibold text-foreground no-underline hover:text-primary"
                            >
                              {item.title}
                            </Link>
                            {/* Domains only — opening the live page was buried
                                in the row menu. Sitting beside the title it is
                                one click from the domain it belongs to, and it
                                stays out of the way until the row is hovered so
                                the column still reads as a list of names.
                                focus-visible keeps it reachable by keyboard,
                                where there is no hover to trigger. */}
                            {isDomains && item.view_url && (
                              <a
                                href={item.view_url}
                                target="_blank"
                                rel="noreferrer"
                                title={__("View", "domain-for-sale")}
                                aria-label={__("View", "domain-for-sale")}
                                className="shrink-0 text-muted-foreground opacity-0 no-underline transition-[opacity,color] hover:text-primary focus-visible:opacity-100 group-hover:opacity-100"
                              >
                                <Eye className="size-3.5" />
                              </a>
                            )}
                          </div>
                          {/* The meta line names the domain a row points at.
                              A domain record points at itself, so on that
                              screen it only repeated the title above it. */}
                          {showInfo && !isDomains && (item.domain_name || isTemplates) && (
                            <div
                              className={cn(
                                "truncate text-xs",
                                item.domain_name ? "text-muted-foreground" : "text-muted-foreground/70 italic",
                              )}
                            >
                              {item.domain_name || __("No domain selected", "domain-for-sale")}
                            </div>
                          )}
                        </div>
                      </div>
                    </td>
                    {/* Domains only. Each category is a real link to this same
                        list filtered to that category — the admin equivalent of
                        a taxonomy archive — so it can be pasted or refreshed,
                        and several read as one comma-separated line. */}
                    {isDomains && (
                      <td className="px-5 py-4 align-middle">
                        {item.category_terms?.length ? (
                          <span className="text-xs">
                            {item.category_terms.map((term, i) => (
                              <span key={term.slug}>
                                {i > 0 && ", "}
                                <Link
                                  to={categoryHref(term.slug)}
                                  className="text-primary no-underline hover:underline"
                                  title={sprintf(__("Show only domains in %s", "domain-for-sale"), term.name)}
                                >
                                  {term.name}
                                </Link>
                              </span>
                            ))}
                          </span>
                        ) : (
                          <span className="text-xs text-muted-foreground">{"\u2014"}</span>
                        )}
                      </td>
                    )}
                    {showShortcode && <td className="px-5 py-4 align-middle"><ShortcodeChip code={item.shortcode} toast={toast} /></td>}
                    {isListings ? (
                      <td className="px-5 py-4 align-middle"><StatusPill status={item.status} /></td>
                    ) : (
                      <td className="px-5 py-4 align-middle">
                        <div className="space-y-0.5 text-xs text-muted-foreground">
                          {/* Offers live on the domain record, so only that
                              list links into the Offers tab. */}
                          {showInfo && isDomains && (
                            <Link
                              to={editUrl(item.id)}
                              state={{ openOffers: true }}
                              title={__("View offers for this domain", "domain-for-sale")}
                              className="inline-block font-medium text-primary no-underline hover:underline"
                            >
                              {sprintf(__("%d Offer(s)", "domain-for-sale"), item.offers || 0)}
                            </Link>
                          )}
                          {item.apply_on && (
                            <div>{__("Apply With:", "domain-for-sale")} {item.apply_on}</div>
                          )}
                          {item.layout && (
                            <div>{__("Layout:", "domain-for-sale")} {item.layout}</div>
                          )}
                        </div>
                      </td>
                    )}
                    {isDomains && (
                      <td className="px-5 py-4 align-middle">
                        <MetaChip>{SALE_METHOD_LABELS[item.sale_method] || "\u2014"}</MetaChip>
                      </td>
                    )}
                    {isDomains && (
                      <td className="px-5 py-4 align-middle">
                        <MetaChip>{SALE_STATUS_LABELS[item.sale_status] || "\u2014"}</MetaChip>
                      </td>
                    )}
                    {showStatusColumn && (
                      <td className="px-5 py-4 align-middle">
                        <div className="flex items-center gap-1.5">
                          <StatusPill status={item.status} />
                          {/* Travels with the status because that is what it
                              qualifies: this template is the one drawing the
                              site, whatever its post status says. */}
                          {item.apply_on_raw === "replace_theme" && (
                            <PortalTooltip content={__("Replace Theme Active", "domain-for-sale")}>
                              <span className="dashicons dashicons-admin-appearance text-primary" style={{ fontSize: 16, width: 16, height: 16 }} />
                            </PortalTooltip>
                          )}
                        </div>
                      </td>
                    )}
                    <td className="px-5 py-4 align-middle">
                      <span className="text-xs text-muted-foreground">{item.date}</span>
                    </td>
                    <td className="px-5 py-4 align-middle"><RowActions item={item} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {/* Footer — deliberately unstyled: it sits below the table as page
          furniture, not as another panel. */}
      <div className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
        <div className="flex items-center gap-2">
          <span>{__("Rows per page:", "domain-for-sale")}</span>
          <Select value={String(perPage)} onValueChange={(v) => setPerPage(Number(v))}>
            {/* Default height and an explicit background: the footer sits on the
                page, not on a card, so a transparent control would read grey
                next to the white ones in the toolbar. */}
            <SelectTrigger className="min-w-37.5 bg-background"><SelectValue /></SelectTrigger>
            <SelectContent>
              {[10, 20, 50, 100].map((n) => (
                <SelectItem key={n} value={String(n)}>{n}</SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        <div className="flex items-center gap-3">
          <span>{sprintf(__("%1$s-%2$s of %3$s", "domain-for-sale"), fromN, toN, total)}</span>
          <Button variant="outline" disabled={page <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>
            <ArrowLeft /> {__("Previous", "domain-for-sale")}
          </Button>
          <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10 font-medium text-primary">
            {page}
          </span>
          <Button variant="outline" disabled={page >= pages} onClick={() => setPage((p) => Math.min(pages, p + 1))}>
            {__("Next", "domain-for-sale")} <ArrowRight />
          </Button>
        </div>
      </div>

      {/* Permanent delete confirm */}
      <Dialog open={!!confirm} onOpenChange={(o) => !o && setConfirm(null)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{__("Delete permanently?", "domain-for-sale")}</DialogTitle>
            <DialogDescription>
              {sprintf(__("This will permanently delete %d item(s). This action cannot be undone.", "domain-for-sale"), confirm?.ids?.length ?? 0)}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirm(null)}>{__("Cancel", "domain-for-sale")}</Button>
            <Button variant="destructive" disabled={busy} onClick={() => runAction(confirm.action, confirm.ids)}>
              <Trash2 />
              {busy ? __("Deleting…", "domain-for-sale") : __("Delete permanently", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Add new domain */}
      <AddDomainDialog open={addOpen} onOpenChange={setAddOpen} routeBase={routeBase} />

      {/* Import / Export modal */}
      <ImportExportModal
        open={ieOpen}
        onOpenChange={setIeOpen}
        type={isListings ? "listing" : isTemplates ? "template" : "domain"}
        action={ieAction}
        // Reload in place — the imported rows appear without a page refresh.
        // The extension filter comes along too: an import is the one thing that
        // can introduce a TLD the list has never offered before.
        onImportSuccess={() => { setIeOpen(false); load(); loadExtensions(); }}
      />

      {/* Add dummy domain confirm */}
      <Dialog open={dummyOpen} onOpenChange={setDummyOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>
              {isListings
                ? __("Import Sample Listing", "domain-for-sale")
                : isTemplates
                  ? __("Add Dummy Templates", "domain-for-sale")
                  : __("Add Dummy Domains", "domain-for-sale")}
            </DialogTitle>
            {!dummyBusy && (
              <DialogDescription>
                {isListings
                  ? __("This adds a set of example listings to your site so you can see how the listing layouts look and work. You can edit or delete them anytime. Continue?", "domain-for-sale")
                  : isTemplates
                    ? __("This adds a set of example templates, plus the domains they render, so you can see how each layout looks. You can edit or delete them anytime. Continue?", "domain-for-sale")
                    : __("This adds a set of example domains to your site so you can see how the domain list looks and works. You can edit or delete them anytime. Continue?", "domain-for-sale")}
              </DialogDescription>
            )}
          </DialogHeader>

          {dummyBusy ? (
            (() => {
              const { current, total } = dummyProgress;
              const pct = total ? Math.round((current / total) * 100) : 0;
              return (
                <div className="py-1">
                  <p className="m-0 text-sm font-medium text-foreground">
                    {sprintf(
                      isListings
                        ? __("Inserting %1$d of %2$d listings", "domain-for-sale")
                        : isTemplates
                          // The templates seed inserts domains first, so the
                          // progress counter spans both passes.
                          ? __("Inserting %1$d of %2$d records", "domain-for-sale")
                          : __("Inserting %1$d of %2$d domains", "domain-for-sale"),
                      current,
                      total
                    )}
                  </p>
                  <div className="mt-1 flex items-center justify-between gap-3">
                    <p className="m-0 text-xs text-muted-foreground">
                      {__("You can close this window — the import will continue.", "domain-for-sale")}
                    </p>
                    <span className="shrink-0 text-xs font-medium text-primary">
                      {sprintf(__("Importing… %d%%", "domain-for-sale"), pct)}
                    </span>
                  </div>
                  <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-muted">
                    <div
                      className="h-full rounded-full bg-primary transition-[width] duration-300 ease-out"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                </div>
              );
            })()
          ) : (
            <DialogFooter>
              <Button variant="outline" onClick={() => setDummyOpen(false)}>
                {__("Cancel", "domain-for-sale")}
              </Button>
              <Button onClick={importSample}>
                <Plus />
                {isListings
                  ? __("Add Listing", "domain-for-sale")
                  : isTemplates
                    ? __("Add Templates", "domain-for-sale")
                    : __("Add Domains", "domain-for-sale")}
              </Button>
            </DialogFooter>
          )}
        </DialogContent>
      </Dialog>

      <BulkEditDialog
        open={bulkEditing}
        onOpenChange={setBulkEditing}
        type={type}
        ids={selected}
        onDone={() => {
          // Re-read rather than patch the rows in place: a bulk edit can change
          // what a row *says* (its sale method, its status badge) and what the
          // current filter should even include it in.
          setSelected([]);
          setBulkAction("");
          load();
        }}
      />
    </div>
  );
}
