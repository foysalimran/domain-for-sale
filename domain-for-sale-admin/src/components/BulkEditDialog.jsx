import { useEffect, useMemo, useState } from "react";
import { Loader2, Plus, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import FieldRenderer from "@/components/fields/FieldRenderer";
import SearchSelect from "@/components/fields/SearchSelect";
import ProUpgradeOverlay from "@/components/ProUpgradeOverlay";
import { isPro } from "@/lib/pro";
import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { __, sprintf } from "@/lib/i18n";

/**
 * "Edit selected" — one value written to many records.
 *
 * The controls are not written here. The seller picks a field, and this renders
 * that field's own control out of the type's schema, through the same
 * FieldRenderer the single-record editor uses — so a price gets the price input
 * with its currency prefix, a sale method gets its cards, and the labels, help
 * text and validation cannot drift from the editor they were copied from.
 *
 * Pro-only in this build. The dialog is still built and still fetches its
 * fields, then renders behind the upgrade card: the blurred body is the pitch —
 * it shows that a bulk edit reaches prices, sale status, categories and the
 * landing page, which is what makes the offer specific. The write is refused
 * server-side too (PostsRest::bulk_edit_posts), so the gate does not depend on
 * the interface.
 *
 * Which fields are offered is the server's call (PostsRest::BULK_EDITABLE); the
 * schema request answers with the rest. Anything the server would refuse is
 * therefore never shown, rather than shown and rejected on apply.
 */
export default function BulkEditDialog({ open, onOpenChange, type, ids, onDone }) {
  const { toast } = useToast();
  const dfs = window.domainForSaleOffers || {};
  const base = dfs.restUrl || "";
  const nonce = dfs.nonce || "";

  const [schema, setSchema] = useState(null);
  const [rows, setRows] = useState([{ id: "", value: undefined }]);
  const [taxonomyMode, setTaxonomyMode] = useState("replace");
  const [busy, setBusy] = useState(false);

  // Reset each time it opens: a dialog that remembers the last bulk edit is one
  // click away from applying it again to a different selection.
  useEffect(() => {
    if (open) {
      setRows([{ id: "", value: undefined }]);
      setTaxonomyMode("replace");
    }
  }, [open]);

  useEffect(() => {
    if (!open || schema) return;
    fetch(apiUrl(base, `/posts/${type}/bulk-edit-fields`), {
      headers: { "X-WP-Nonce": nonce },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => setSchema(d?.fields || []))
      .catch(() => setSchema([]));
  }, [open, schema, base, nonce, type]);

  const byId = useMemo(() => {
    const map = {};
    (schema || []).forEach((f) => {
      map[f.id] = f;
    });
    return map;
  }, [schema]);

  // A field already being edited is not offered again: two rows setting the
  // same key would make the outcome depend on their order on screen.
  const taken = rows.map((r) => r.id).filter(Boolean);

  const setRow = (index, patch) =>
    setRows((rs) => rs.map((r, i) => (i === index ? { ...r, ...patch } : r)));

  const editingCategories = taken.includes("domain_categories");

  const locked = !isPro();

  const apply = async () => {
    const fields = {};
    rows.forEach((r) => {
      if (r.id && r.value !== undefined) fields[r.id] = r.value;
    });

    if (!Object.keys(fields).length) {
      toast({
        title: __("Nothing to change", "domain-for-sale"),
        description: __("Pick a field and give it a value.", "domain-for-sale"),
      });
      return;
    }

    setBusy(true);
    try {
      const res = await fetch(apiUrl(base, `/posts/${type}/bulk-edit`), {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce },
        body: JSON.stringify({ ids, fields, taxonomy_mode: taxonomyMode }),
      });
      const data = await res.json();

      if (!res.ok) {
        throw new Error(data?.message || __("Could not apply.", "domain-for-sale"));
      }

      toast({
        title: __("Domains updated", "domain-for-sale"),
        description: sprintf(
          /* translators: 1: records changed, 2: records selected. */
          __("%1$d of %2$d updated.", "domain-for-sale"),
          data.updated,
          data.total
        ),
      });

      onOpenChange(false);
      onDone?.();
    } catch (e) {
      toast({
        title: __("Nothing was changed", "domain-for-sale"),
        description: e.message,
        variant: "destructive",
      });
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(o) => !busy && onOpenChange(o)}>
      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>
            {sprintf(
              /* translators: %d: number of selected domains. */
              __("Edit %d domains", "domain-for-sale"),
              ids.length
            )}
          </DialogTitle>
          <DialogDescription>
            {__(
              "Only the fields you add here are changed. Everything else on each domain is left exactly as it is.",
              "domain-for-sale"
            )}
          </DialogDescription>
        </DialogHeader>

        <Body locked={locked}>
        <div className="flex flex-col gap-5">
          {schema === null ? (
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
              <Loader2 className="size-4 animate-spin" />
              {__("Loading fields…", "domain-for-sale")}
            </div>
          ) : (
            rows.map((row, index) => {
              const field = row.id ? byId[row.id] : null;

              return (
                // Picker above, control below, each on its own full-width line.
                // Side by side is what the earlier versions tried, and every
                // one of them let some control overlap the picker: the widths
                // come from the schema — a 576px text measure, a three-card
                // radio set — and no column narrow enough to sit beside a
                // picker is wide enough to hold them. Stacking costs one line
                // per field and cannot collide.
                <div
                  key={index}
                  className="rounded-md border border-border/70 bg-muted/20 p-4"
                >
                  <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="grid min-w-0 flex-1 gap-1.5 sm:max-w-xs">
                      <Label>{__("Field", "domain-for-sale")}</Label>
                      {/* Searchable: the bulk-editable list is long enough
                          that finding "Landing page" meant scrolling a list
                          whose order is the schema's, not anything the seller
                          could predict. Typing beats hunting. */}
                      <SearchSelect
                        searchable
                        value={row.id}
                        onChange={(v) => setRow(index, { id: v, value: undefined })}
                        placeholder={__("Choose a field", "domain-for-sale")}
                        options={(schema || [])
                          .filter((f) => f.id === row.id || !taken.includes(f.id))
                          .map((f) => ({ value: f.id, label: f.title || f.id }))}
                      />
                    </div>

                    {rows.length > 1 && (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        onClick={() => setRows((rs) => rs.filter((_, i) => i !== index))}
                        aria-label={__("Remove this field", "domain-for-sale")}
                      >
                        <X className="size-4" />
                      </Button>
                    )}
                  </div>

                  {field && (
                    <div className="mt-4 min-w-0 border-t pt-4">
                      <FieldRenderer
                        fields={[
                          { ...field, title: __("New value", "domain-for-sale") },
                        ]}
                        values={{ [field.id]: row.value }}
                        onChange={(id, v) => setRow(index, { value: v })}
                        variant="stacked"
                      />
                    </div>
                  )}
                </div>
              );
            })
          )}

          {/* Categories are a set, so "set them to this" is only one of three
              things the seller can mean — and the destructive one. */}
          {editingCategories && (
            <div className="grid gap-1.5">
              <Label>{__("Categories", "domain-for-sale")}</Label>
              <Select value={taxonomyMode} onValueChange={setTaxonomyMode}>
                <SelectTrigger className="w-full sm:max-w-xs">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="add">
                    {__("Add to existing categories", "domain-for-sale")}
                  </SelectItem>
                  <SelectItem value="remove">
                    {__("Remove from categories", "domain-for-sale")}
                  </SelectItem>
                  <SelectItem value="replace">
                    {__("Replace all categories", "domain-for-sale")}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
          )}

          <div>
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={!schema || taken.length >= (schema || []).length}
              onClick={() => setRows((rs) => [...rs, { id: "", value: undefined }])}
            >
              <Plus />
              {__("Add another field", "domain-for-sale")}
            </Button>
          </div>
        </div>

        </Body>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={busy}
          >
            {locked ? __("Close", "domain-for-sale") : __("Cancel", "domain-for-sale")}
          </Button>
          {/* No Apply while locked: a button that only ever refuses is worse
              than no button, and the upgrade card over the fields already says
              what to do next. */}
          {!locked && (
          <Button type="button" onClick={apply} disabled={busy}>
            {busy ? <Loader2 className="animate-spin" /> : null}
            {sprintf(
              /* translators: %d: number of selected domains. */
              __("Apply to %d domains", "domain-for-sale"),
              ids.length
            )}
          </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/**
 * The dialog's fields, blurred behind the upgrade card when this build cannot
 * write them.
 *
 * A component rather than a conditional wrapper inline, so the fields are one
 * subtree either way — wrapping them conditionally in JSX remounts every
 * control the moment `locked` resolves, and the schema fetch starts again.
 */
function Body({ locked, children }) {
  if (! locked) return children;

  return (
    <ProUpgradeOverlay
      compact
      title={__("Bulk editing", "domain-for-sale")}
      // Not proUnlockDescription(): that sentence promises control over "how
      // your domains are bought and paid for", which is the Escrow pitch. What
      // this gate withholds is writing one value across a whole selection.
      description={__(
        "Set a price, a sale status, a category or a landing page on every selected domain at once with Domain For Sale Pro.",
        "domain-for-sale",
      )}
    >
      {/* A floor under the blurred fields: with one empty row behind it the
          card is taller than what it covers, and the dialog would size itself
          to the fields and clip the card. */}
      <div className="min-h-64">{children}</div>
    </ProUpgradeOverlay>
  );
}
