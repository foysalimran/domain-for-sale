import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import {
  Search,
  Pencil,
  Trash2,
  Eye,
  ArrowLeft,
  ArrowRight,
  Plus,
  Tag,
  ArrowUpDown,
  ArrowUp,
  ArrowDown,
  AlertTriangle,
  RefreshCw,
} from "lucide-react";

import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { cn, safeJson } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

import { Card } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

const dfs = window.domainForSaleOffers || {};

const EMPTY = { name: "", slug: "", description: "", parent: 0 };

/**
 * Column widths, shared by the table and its skeleton.
 *
 * Auto layout spread the six columns evenly and left wide gaps between the
 * short ones — slug, count and the actions all floated far from their headers.
 * Sizing them the way PostList does keeps each column to what it holds and
 * hands the slack to Description, the only one with free text in it.
 */
function CategoriesColgroup() {
  return (
    <colgroup>
      <col className="w-12" />
      <col className="w-72" />
      <col />
      <col className="w-40" />
      <col className="w-28" />
      <col className="w-52" />
    </colgroup>
  );
}

/**
 * Table skeleton — mirrors the row layout so the page keeps its shape.
 *
 * No Card of its own: it renders inside the one the toolbar opens, the way
 * PostList's does.
 */
function CategoriesSkeleton({ rows = 6 }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-180 border-collapse text-sm">
        <CategoriesColgroup />
        <thead>
          <tr className="border-b bg-muted/40">
            <th className="px-5 py-3.5 text-left"><Skeleton className="size-4" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-16" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-20" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-14" /></th>
            <th className="px-5 py-3.5 text-left"><Skeleton className="h-3 w-16" /></th>
            <th className="px-5 py-3.5"><Skeleton className="ml-auto h-3 w-12" /></th>
          </tr>
        </thead>
        <tbody>
          {Array.from({ length: rows }).map((_, i) => (
            <tr key={i} className="border-b last:border-0">
              <td className="px-5 py-4"><Skeleton className="size-4" /></td>
              <td className="px-5 py-4">
                <div className="flex items-center gap-3">
                  <Skeleton className="size-9 rounded-md" />
                  <Skeleton className="h-4 w-40" />
                </div>
              </td>
              <td className="px-5 py-4"><Skeleton className="h-3 w-48" /></td>
              <td className="px-5 py-4"><Skeleton className="h-3 w-20" /></td>
              <td className="px-5 py-4"><Skeleton className="h-3 w-6" /></td>
              <td className="px-5 py-4"><Skeleton className="ml-auto h-8 w-40 rounded-md" /></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/**
 * Domain Categories.
 *
 * Replaces WordPress's edit-tags.php screen so category management lives in
 * the same application as everything else. Same shape as the domain and
 * template lists — toolbar, table, bulk actions, pagination — with create and
 * edit in a dialog rather than the classic two-column form.
 *
 * The Count column reports **domains**, not raw term counts: the taxonomy is
 * shared with templates, so a term left behind by a deleted template would
 * otherwise show a number nothing backs.
 */
export default function CategoriesList() {
  const { toast } = useToast();

  const [items, setItems] = useState([]);
  const [total, setTotal] = useState(0);
  const [pages, setPages] = useState(1);
  const [loading, setLoading] = useState(true);
  // A request that failed is not a listing with nothing in it. Kept apart so
  // the page can say so instead of inviting the user to create the categories
  // they already have.
  const [failed, setFailed] = useState(false);

  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [sortBy, setSortBy] = useState("name");
  const [sortOrder, setSortOrder] = useState("asc");

  const [selected, setSelected] = useState([]);
  const [editing, setEditing] = useState(null); // null | {} (new) | term (edit)
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [confirm, setConfirm] = useState(null); // ids pending deletion
  // Every category, unpaginated — the parent select must offer categories that
  // are not on the current page.
  const [allTerms, setAllTerms] = useState([]);

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search), 350);
    return () => clearTimeout(t);
  }, [search]);

  useEffect(() => setPage(1), [debounced, perPage, sortBy, sortOrder]);

  // Only the newest request may write to state. Without this, clearing the
  // search box while the search request is still in flight lets the older,
  // narrower response land last and paint a list that no longer matches the
  // controls — including an empty one.
  const requestRef = useRef(0);

  // Sorting or paging a list already on screen should not tear it down to a
  // skeleton — the other list screens dim the table in place instead, and
  // swapping in bones on every keystroke made this one flicker by comparison.
  const hasLoaded = useRef(false);

  const load = () => {
    const ticket = ++requestRef.current;

    setLoading(true);
    setFailed(false);

    const params = new URLSearchParams({
      page: String(page),
      per_page: String(perPage),
      orderby: sortBy,
      order: sortOrder,
    });
    if (debounced) params.set("search", debounced);

    fetch(apiUrl(dfs.restUrl, `/categories?${params.toString()}`), {
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then(async (r) => {
        // safeJson, not r.json(): a stray notice printed ahead of the payload
        // by any other plugin makes the body unparseable, and rendering that
        // as an empty list is indistinguishable from having no categories.
        const d = await safeJson(r);
        if (!r.ok || !d || !Array.isArray(d.items)) {
          throw new Error("categories request failed");
        }
        if (ticket !== requestRef.current) return;
        hasLoaded.current = true;
        setItems(d.items);
        setTotal(d.total || 0);
        setPages(d.pages || 1);
      })
      .catch(() => {
        if (ticket !== requestRef.current) return;
        // Deliberately not clearing `items`: whatever was on screen is still
        // truer than a blank table, and `failed` explains the rest.
        setFailed(true);
        toast({
          title: __("Error", "domain-for-sale"),
          description: __("Failed to load categories.", "domain-for-sale"),
          variant: "destructive",
        });
      })
      .finally(() => {
        if (ticket === requestRef.current) setLoading(false);
      });
  };

  useEffect(load, [page, perPage, debounced, sortBy, sortOrder]);

  const loadAll = () => {
    fetch(apiUrl(dfs.restUrl, "/categories?per_page=100&orderby=name&order=asc"), {
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then(async (r) => {
        const d = await safeJson(r);
        if (!r.ok || !d || !Array.isArray(d.items)) throw new Error();
        return d.items;
      })
      // The parent select degrades to "None" only — losing the tree is not
      // worth a second error banner on top of the one the table already shows.
      .then(setAllTerms)
      .catch(() => setAllTerms([]));
  };

  useEffect(loadAll, []);

  const openNew = () => {
    setForm(EMPTY);
    setErrors({});
    setEditing({});
  };

  const openEdit = (term) => {
    setForm({
      name: term.name || "",
      slug: term.slug || "",
      description: term.description || "",
      parent: term.parent || 0,
    });
    setErrors({});
    setEditing(term);
  };

  const save = async () => {
    if (!form.name.trim()) {
      setErrors({ name: __("Category name is required.", "domain-for-sale") });
      return;
    }
    setSaving(true);
    const isEdit = !!editing?.id;
    try {
      const res = await fetch(
        apiUrl(dfs.restUrl, isEdit ? `/categories/${editing.id}` : "/categories"),
        {
          method: isEdit ? "PUT" : "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
          body: JSON.stringify(form),
        },
      );
      const data = await safeJson(res);

      if (!res.ok) {
        // A name clash is the one failure the user can act on, so it lands on
        // the field instead of a toast that leaves the dialog unchanged.
        if (data?.field === "name") {
          setErrors({ name: data.message });
          return;
        }
        throw new Error(data?.message || "save failed");
      }

      toast({
        title: __("Success", "domain-for-sale"),
        description: isEdit
          ? __("Category has been updated.", "domain-for-sale")
          : __("Category has been created.", "domain-for-sale"),
      });
      setEditing(null);
      load();
      loadAll();
    } catch (e) {
      toast({
        title: __("Error", "domain-for-sale"),
        description: e.message || __("Could not save the category.", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setSaving(false);
    }
  };

  const remove = async (ids) => {
    try {
      const res =
        ids.length === 1
          ? await fetch(apiUrl(dfs.restUrl, `/categories/${ids[0]}`), {
              method: "DELETE",
              headers: { "X-WP-Nonce": dfs.nonce },
            })
          : await fetch(apiUrl(dfs.restUrl, "/categories/bulk"), {
              method: "POST",
              headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
              body: JSON.stringify({ action: "delete", ids }),
            });

      if (!res.ok) throw new Error("delete failed");

      toast({
        title: __("Success", "domain-for-sale"),
        description: sprintf(
          __("%d category(ies) deleted.", "domain-for-sale"),
          ids.length,
        ),
      });
      setSelected((s) => s.filter((id) => !ids.includes(id)));
      setConfirm(null);
      load();
      loadAll();
    } catch {
      toast({
        title: __("Error", "domain-for-sale"),
        description: __("Could not delete the category.", "domain-for-sale"),
        variant: "destructive",
      });
    }
  };

  const toggleSort = (col) => {
    if (sortBy === col) {
      setSortOrder((o) => (o === "asc" ? "desc" : "asc"));
    } else {
      setSortBy(col);
      setSortOrder("asc");
    }
  };

  const SortIcon = ({ col }) => {
    if (sortBy !== col) return <ArrowUpDown className="size-3.5 opacity-40" />;
    return sortOrder === "asc" ? (
      <ArrowUp className="size-3.5" />
    ) : (
      <ArrowDown className="size-3.5" />
    );
  };

  // A category may not be its own parent, nor sit beneath one of its own
  // descendants — that would detach the branch from the tree. The server
  // refuses both; excluding them here means the option is never offered.
  const descendantsOf = (id) => {
    const out = [];
    const walk = (parentId) => {
      allTerms
        .filter((t) => t.parent === parentId)
        .forEach((t) => {
          out.push(t.id);
          walk(t.id);
        });
    };
    walk(id);
    return out;
  };

  const parentChoices = editing?.id
    ? allTerms.filter(
        (t) => t.id !== editing.id && !descendantsOf(editing.id).includes(t.id),
      )
    : allTerms;

  const allChecked = items.length > 0 && selected.length === items.length;
  const fromN = total === 0 ? 0 : (page - 1) * perPage + 1;
  const toN = (page - 1) * perPage + items.length;

  // How many domains the categories about to be deleted are attached to —
  // deleting a term detaches it, so this is what the confirm needs to say.
  const affected = (confirm || [])
    .map((id) => items.find((i) => i.id === id)?.domains || 0)
    .reduce((a, b) => a + b, 0);

  return (
    <div className="mx-auto w-full max-w-[1350px] px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1600px]">
      {/* Page header */}
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="m-0 text-xl font-semibold text-foreground">
            {__("Categories", "domain-for-sale")}
          </h1>
          <p className="mt-1 mb-0 text-sm text-muted-foreground">
            {__(
              "Group your domains so listings and related-domain sections can be filtered by category.",
              "domain-for-sale",
            )}
          </p>
        </div>
        <Button onClick={openNew}>
          <Plus /> {__("Add Category", "domain-for-sale")}
        </Button>
      </div>

      {/* Toolbar, bulk actions and the list share one Card — as they do on the
          domain and template screens. Splitting them left a strip of page
          background between the search row and the table header. */}
      <Card className="gap-0 overflow-hidden rounded-lg p-0 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
          <div className="text-sm text-muted-foreground">
            {sprintf(__("%d category(ies)", "domain-for-sale"), total)}
          </div>
          <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={__("Search categories", "domain-for-sale")}
              className="w-full min-w-64 pl-9"
            />
          </div>
        </div>

        {/* Bulk actions — animated open/close, as on the other list screens */}
        <div
          className={cn(
            "grid transition-[grid-template-rows,opacity] duration-250 ease-in-out",
            selected.length > 0
              ? "grid-rows-[1fr] opacity-100"
              : "grid-rows-[0fr] opacity-0",
          )}
        >
          <div className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-t bg-muted/30 px-4 py-2.5 text-sm">
              <span className="text-muted-foreground">
                {sprintf(__("%d selected", "domain-for-sale"), selected.length)}
              </span>
              <Button
                size="sm"
                variant="outline"
                className="text-destructive"
                onClick={() => setConfirm(selected)}
              >
                <Trash2 /> {__("Delete", "domain-for-sale")}
              </Button>
            </div>
          </div>
        </div>

        {/* A refresh that failed with rows still on screen: they are last-known
            good, not current, and saying so beats silently showing stale data. */}
        {failed && items.length > 0 && (
          <div className="flex flex-wrap items-center gap-3 border-t border-b border-destructive/30 bg-destructive/5 px-4 py-2.5 text-sm text-destructive">
            <AlertTriangle className="size-4 shrink-0" />
            <span>
              {__(
                "Could not refresh categories — showing the last loaded list.",
                "domain-for-sale",
              )}
            </span>
            <Button size="sm" variant="outline" onClick={load}>
              <RefreshCw /> {__("Retry", "domain-for-sale")}
            </Button>
          </div>
        )}

        {loading && (!hasLoaded.current || items.length === 0) ? (
          <CategoriesSkeleton rows={Math.min(perPage, 6)} />
        ) : failed && items.length === 0 ? (
          <div className="flex flex-col items-center gap-3 p-12 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-destructive/10 text-destructive">
              <AlertTriangle className="size-5" />
            </div>
            <div>
              <p className="m-0 font-medium text-foreground">
                {__("Could not load categories.", "domain-for-sale")}
              </p>
              <p className="mt-1 mb-0 text-sm text-muted-foreground">
                {__(
                  "Your categories are still saved — this page just could not reach them. Try again.",
                  "domain-for-sale",
                )}
              </p>
            </div>
            <Button variant="outline" onClick={load}>
              <RefreshCw /> {__("Retry", "domain-for-sale")}
            </Button>
          </div>
        ) : items.length === 0 && !loading ? (
          <div className="flex flex-col items-center gap-3 p-12 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-accent text-primary">
              <Tag className="size-5" />
            </div>
            <div>
              <p className="m-0 font-medium text-foreground">
                {debounced
                  ? __("No categories match your search.", "domain-for-sale")
                  : __("No categories yet.", "domain-for-sale")}
              </p>
              <p className="mt-1 mb-0 text-sm text-muted-foreground">
                {__(
                  "Create one here, then assign it to a domain from the domain editor.",
                  "domain-for-sale",
                )}
              </p>
            </div>
            {!debounced && (
              <Button onClick={openNew}>
                <Plus /> {__("Add Category", "domain-for-sale")}
              </Button>
            )}
          </div>
        ) : (
          <div
            className={cn(
              "overflow-x-auto transition-opacity",
              loading && "pointer-events-none opacity-50",
            )}
          >
            <table className="w-full min-w-180 border-collapse text-sm">
              <CategoriesColgroup />
              <thead>
                <tr className="border-b bg-muted/40 text-muted-foreground">
                  <th className="px-5 py-3.5 text-left font-medium">
                    <Checkbox
                      checked={allChecked}
                      onCheckedChange={(c) =>
                        setSelected(c ? items.map((i) => i.id) : [])
                      }
                      aria-label={__("Select all", "domain-for-sale")}
                    />
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button
                      type="button"
                      onClick={() => toggleSort("name")}
                      className="inline-flex cursor-pointer items-center gap-1 bg-transparent p-0 font-medium text-inherit transition-colors hover:text-foreground"
                    >
                      {__("Name", "domain-for-sale")}
                      <SortIcon col="name" />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    {__("Description", "domain-for-sale")}
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button
                      type="button"
                      onClick={() => toggleSort("slug")}
                      className="inline-flex cursor-pointer items-center gap-1 bg-transparent p-0 font-medium text-inherit transition-colors hover:text-foreground"
                    >
                      {__("Slug", "domain-for-sale")}
                      <SortIcon col="slug" />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-left font-medium">
                    <button
                      type="button"
                      onClick={() => toggleSort("count")}
                      className="inline-flex cursor-pointer items-center gap-1 bg-transparent p-0 font-medium text-inherit transition-colors hover:text-foreground"
                    >
                      {__("Domains", "domain-for-sale")}
                      <SortIcon col="count" />
                    </button>
                  </th>
                  <th className="px-5 py-3.5 text-right font-medium">
                    {__("Action", "domain-for-sale")}
                  </th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr
                    key={item.id}
                    className="group border-b transition-colors last:border-0 hover:bg-muted/30"
                  >
                    <td className="px-5 py-4 align-middle">
                      <Checkbox
                        checked={selected.includes(item.id)}
                        onCheckedChange={(c) =>
                          setSelected((s) =>
                            c ? [...s, item.id] : s.filter((x) => x !== item.id),
                          )
                        }
                        aria-label={sprintf(
                          __("Select %s", "domain-for-sale"),
                          item.name,
                        )}
                      />
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <div
                        className="flex items-center gap-3"
                        style={{ paddingLeft: `${(item.depth || 0) * 24}px` }}
                      >
                        {item.depth > 0 && (
                          <span
                            className="-mr-1 select-none text-muted-foreground/50"
                            aria-hidden="true"
                          >
                            &#8735;
                          </span>
                        )}
                        <div className="flex size-9 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                          <Tag className="size-4" />
                        </div>
                        <button
                          type="button"
                          onClick={() => openEdit(item)}
                          className="cursor-pointer bg-transparent p-0 text-left font-medium text-foreground hover:text-primary"
                        >
                          {item.name}
                        </button>
                        {/* The category's public archive — the same hover-
                            revealed View the domain list carries. Absent when
                            archives are switched off site-wide. */}
                        {item.view_url && (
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
                    </td>
                    <td className="px-5 py-4 align-middle text-muted-foreground">
                      <span className="line-clamp-2">{item.description || "—"}</span>
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">
                        {item.slug}
                      </code>
                    </td>
                    <td className="px-5 py-4 align-middle">
                      {item.domains > 0 ? (
                        <Link
                          to="/domain-records"
                          className="font-medium text-primary no-underline hover:underline"
                        >
                          {item.domains}
                        </Link>
                      ) : (
                        <span
                          className="text-amber-600 dark:text-amber-500"
                          title={__(
                            "No domains use this category yet",
                            "domain-for-sale",
                          )}
                        >
                          0
                        </span>
                      )}
                    </td>
                    <td className="px-5 py-4 align-middle">
                      <div className="flex items-center justify-end gap-2">
                        <Button size="sm" variant="outline" onClick={() => openEdit(item)}>
                          <Pencil /> {__("Edit", "domain-for-sale")}
                        </Button>
                        <Button
                          size="sm"
                          variant="outline"
                          className="text-destructive hover:text-destructive"
                          onClick={() => setConfirm([item.id])}
                        >
                          <Trash2 /> {__("Delete", "domain-for-sale")}
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {/* Footer — deliberately unstyled, matching the other lists. */}
      {items.length > 0 && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          <div className="flex items-center gap-2">
            <span>{__("Rows per page:", "domain-for-sale")}</span>
            <Select value={String(perPage)} onValueChange={(v) => setPerPage(Number(v))}>
              <SelectTrigger className="min-w-37.5 bg-background">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {[10, 20, 50, 100].map((n) => (
                  <SelectItem key={n} value={String(n)}>
                    {n}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="flex items-center gap-3">
            <span>
              {sprintf(
                __("%1$s-%2$s of %3$s", "domain-for-sale"),
                fromN,
                toN,
                total,
              )}
            </span>
            <Button
              variant="outline"
              disabled={page <= 1}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
            >
              <ArrowLeft /> {__("Previous", "domain-for-sale")}
            </Button>
            <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10 font-medium text-primary">
              {page}
            </span>
            <Button
              variant="outline"
              disabled={page >= pages}
              onClick={() => setPage((p) => Math.min(pages, p + 1))}
            >
              {__("Next", "domain-for-sale")} <ArrowRight />
            </Button>
          </div>
        </div>
      )}

      {/* Create / edit */}
      <Dialog open={!!editing} onOpenChange={(o) => !o && setEditing(null)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>
              {editing?.id
                ? __("Edit Category", "domain-for-sale")
                : __("Add New Category", "domain-for-sale")}
            </DialogTitle>
            <DialogDescription>
              {__(
                "Categories group domains together. Assign them to a domain from the domain editor.",
                "domain-for-sale",
              )}
            </DialogDescription>
          </DialogHeader>

          <div className="grid gap-4 py-2">
            <div className="grid gap-1.5">
              <Label htmlFor="dfs-cat-name">{__("Name", "domain-for-sale")}</Label>
              <Input
                id="dfs-cat-name"
                value={form.name}
                autoFocus
                onChange={(e) => {
                  setForm((f) => ({ ...f, name: e.target.value }));
                  setErrors({});
                }}
                onKeyDown={(e) => e.key === "Enter" && save()}
                className={cn(errors.name && "border-destructive")}
              />
              {errors.name ? (
                <p className="m-0 text-xs text-destructive">{errors.name}</p>
              ) : (
                <p className="m-0 text-xs text-muted-foreground">
                  {__("The name is how it appears on your site.", "domain-for-sale")}
                </p>
              )}
            </div>

            <div className="grid gap-1.5">
              <Label htmlFor="dfs-cat-slug">{__("Slug", "domain-for-sale")}</Label>
              <Input
                id="dfs-cat-slug"
                value={form.slug}
                onChange={(e) => setForm((f) => ({ ...f, slug: e.target.value }))}
                onKeyDown={(e) => e.key === "Enter" && save()}
                placeholder={__("Generated from the name", "domain-for-sale")}
              />
              <p className="m-0 text-xs text-muted-foreground">
                {__(
                  "The URL-friendly version of the name. Lowercase letters, numbers and hyphens.",
                  "domain-for-sale",
                )}
              </p>
            </div>

            <div className="grid gap-1.5">
              <Label htmlFor="dfs-cat-parent">
                {__("Parent Category", "domain-for-sale")}
              </Label>
              <Select
                value={String(form.parent || 0)}
                onValueChange={(v) => setForm((f) => ({ ...f, parent: Number(v) }))}
              >
                <SelectTrigger id="dfs-cat-parent" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="0">{__("None", "domain-for-sale")}</SelectItem>
                  {parentChoices.map((t) => (
                    <SelectItem key={t.id} value={String(t.id)}>
                      {`${"\u00A0\u00A0".repeat(t.depth || 0)}${t.depth ? "\u221F " : ""}${t.name}`}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.parent ? (
                <p className="m-0 text-xs text-destructive">{errors.parent}</p>
              ) : (
                <p className="m-0 text-xs text-muted-foreground">
                  {__(
                    "Assign a parent to nest this category beneath it. Domains in a child category also count towards its parent.",
                    "domain-for-sale",
                  )}
                </p>
              )}
            </div>

            <div className="grid gap-1.5">
              <Label htmlFor="dfs-cat-desc">
                {__("Description", "domain-for-sale")}
              </Label>
              <Textarea
                id="dfs-cat-desc"
                rows={3}
                value={form.description}
                onChange={(e) =>
                  setForm((f) => ({ ...f, description: e.target.value }))
                }
              />
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setEditing(null)}>
              {__("Cancel", "domain-for-sale")}
            </Button>
            <Button onClick={save} disabled={saving}>
              {saving
                ? __("Saving…", "domain-for-sale")
                : editing?.id
                  ? __("Update Category", "domain-for-sale")
                  : __("Add Category", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Delete confirm */}
      <Dialog open={!!confirm} onOpenChange={(o) => !o && setConfirm(null)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{__("Delete category?", "domain-for-sale")}</DialogTitle>
            <DialogDescription>
              {affected > 0
                ? sprintf(
                    __(
                      "This will delete %1$d category(ies) and remove it from %2$d domain(s). The domains themselves are not deleted.",
                      "domain-for-sale",
                    ),
                    confirm?.length ?? 0,
                    affected,
                  )
                : sprintf(
                    __(
                      "This will delete %d category(ies). This action cannot be undone.",
                      "domain-for-sale",
                    ),
                    confirm?.length ?? 0,
                  )}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirm(null)}>
              {__("Cancel", "domain-for-sale")}
            </Button>
            <Button variant="destructive" onClick={() => remove(confirm)}>
              {__("Delete", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
