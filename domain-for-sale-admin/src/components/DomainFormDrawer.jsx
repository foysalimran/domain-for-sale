import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";

import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { safeJson } from "@/lib/utils";
import { __ } from "@/lib/i18n";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import FieldRenderer from "@/components/fields/FieldRenderer";

const dfs = window.domainForSaleOffers || {};

/**
 * Create or edit a domain without leaving the template editor.
 *
 * The form is not a second copy of the domain editor — it renders the same
 * `domains` schema through the same FieldRenderer and posts to the same
 * REST routes, so a field added to the domain post type appears here with no
 * further work and the two screens cannot drift.
 *
 * @param {boolean}       open         Whether the drawer is showing.
 * @param {Function}      onOpenChange Visibility setter.
 * @param {number|null}   domainId     Domain to edit; null creates a new one.
 * @param {Function}      onSaved      Called with {id, name} after a save.
 */
export default function DomainFormDrawer({ open, onOpenChange, domainId = null, onSaved }) {
  const { toast } = useToast();
  const isEdit = !!domainId;

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [fieldError, setFieldError] = useState("");
  // Which control the message belongs to, so it can be marked in the form.
  const [invalidField, setInvalidField] = useState("");

  const [schema, setSchema] = useState(null);
  const [title, setTitle] = useState("");
  // Not exposed. Creating always publishes; editing keeps whatever status the
  // domain already had, so opening an existing draft to fix a typo does not
  // silently publish it.
  const [status, setStatus] = useState("publish");
  const [options, setOptions] = useState({});
  const [layouts, setLayouts] = useState({});

  // Reload every time the drawer opens so it never shows the previous domain's
  // values for a moment before the real ones arrive.
  useEffect(() => {
    if (!open) return;

    setLoading(true);
    setError("");
    setFieldError("");
    setInvalidField("");

    const headers = { "X-WP-Nonce": dfs.nonce };
    const url = isEdit
      ? apiUrl(dfs.restUrl, `/posts/domains/${domainId}`)
      : apiUrl(dfs.restUrl, "/schema/domains");

    fetch(url, { headers })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        if (isEdit) {
          setSchema(d.schema);
          setTitle(d.post?.title || "");
          setStatus(d.post?.status === "trash" ? "draft" : d.post?.status || "publish");
          // (kept internally, never shown)
          setOptions(d.values?.options || {});
          setLayouts(d.values?.layouts || {});
        } else {
          setSchema(d);
          setTitle("");
          setStatus("publish");
          setOptions(d.options?.defaults || {});
          setLayouts(d.layouts?.defaults || {});
        }
      })
      .catch(() =>
        setError(__("Could not load the domain form. Please try again.", "domain-for-sale")),
      )
      .finally(() => setLoading(false));
  }, [open, domainId, isEdit]);

  const setOptionField = (id, val) => {
    setOptions((p) => ({ ...p, [id]: val }));
    if (id === invalidField) setInvalidField("");
    setFieldError("");
  };

  const save = async () => {
    setSaving(true);
    setError("");
    setFieldError("");
    setInvalidField("");

    // The title is no longer a field of its own, so it follows Domain name —
    // otherwise renaming a domain would leave the old name behind in the
    // domains list and on the dashboard, with nowhere in the UI left to
    // correct it. Falls back to the title already saved if the name is
    // somehow empty, so a save can never blank a title (the server rejects an
    // empty name before it gets this far).
    const nextTitle = String(options.domain_name || "").trim() || title;

    try {
      const res = await fetch(
        isEdit
          ? apiUrl(dfs.restUrl, `/posts/domains/${domainId}`)
          : apiUrl(dfs.restUrl, "/posts/domains"),
        {
          method: isEdit ? "PUT" : "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
          body: JSON.stringify({ title: nextTitle, status, layouts, options }),
        },
      );

      const data = await safeJson(res);

      if (!res.ok) {
        // A missing or duplicate domain name is the failure the user can fix
        // right here, so it is shown against the field rather than as a toast
        // that disappears.
        if (data?.field) {
          setFieldError(data.message || __("Please check this field.", "domain-for-sale"));
          setInvalidField(data.field);
          return;
        }
        throw new Error(data?.message || "save failed");
      }

      const id = isEdit ? domainId : data?.id;
      const name = String(options.domain_name || title || "").trim();

      toast({
        title: __("Success", "domain-for-sale"),
        description: isEdit
          ? __("Domain has been updated.", "domain-for-sale")
          : __(
              "Domain has been created and selected.",
              "domain-for-sale",
            ),
      });

      onOpenChange(false);
      if (typeof onSaved === "function") {
        onSaved({ id: Number(id), name: name || __("(untitled)", "domain-for-sale") });
      }
    } catch (e) {
      setError(e.message || __("Could not save the domain.", "domain-for-sale"));
    } finally {
      setSaving(false);
    }
  };

  // The domain schema is a single section; flattened so the drawer never
  // renders a tab strip for one tab.
  const fields = (schema?.options?.schema || []).flatMap((section) => section.fields || []);

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="right"
        className="flex w-full flex-col gap-0 p-0 sm:max-w-2xl"
      >
        <SheetHeader className="border-b px-4 py-4 lg:px-5 pt-12 border-border">
          <SheetTitle>
            {isEdit
              ? __("Edit Domain", "domain-for-sale")
              : __("Create Domain", "domain-for-sale")}
          </SheetTitle>
          <SheetDescription>
            {isEdit
              ? __("Changes are saved to the domain and picked up by every template that renders it.", "domain-for-sale")
              : __("The new domain is selected for this template as soon as you save.", "domain-for-sale")}
          </SheetDescription>
        </SheetHeader>

        {/* No horizontal padding: `variant="row-stacked"` fields bring their own
            px-4/lg:px-5 and the section headings are full-bleed bands, exactly
            as they render inside the main editor's card. Padding here would
            inset the bands and leave their borders floating.

            row-stacked, not row: the drawer is far narrower than the editor, so
            a 250px label column would squeeze every input and wrap the labels.
            Labels sit above their controls, which also lets each control use the
            full width — hence no max-w-md on the inputs here. */}
        <div className="flex-1 overflow-y-auto">
          {loading ? (
            <div className="flex flex-col divide-y divide-border">
              {Array.from({ length: 6 }).map((_, i) => (
                <div key={i} className="grid gap-2 px-4 py-4 lg:px-5 lg:py-5">
                  <Skeleton className="h-3 w-32" />
                  <Skeleton className="h-9 w-full" />
                </div>
              ))}
            </div>
          ) : error && !schema ? (
            <p className="px-4 py-5 text-sm text-destructive lg:px-5">{error}</p>
          ) : (
            <div className="flex flex-col divide-y divide-border">
              {/* The post title is not edited here — it follows Domain name.
                  Two fields that were nearly always the same string only
                  invited them to disagree, and the title is a WordPress
                  detail rather than something a seller sets. See save(). */}
              <FieldRenderer
                fields={fields}
                values={{ ...layouts, ...options }}
                onChange={setOptionField}
                variant="row-stacked"
                errors={invalidField ? { [invalidField]: fieldError } : {}}
              />

              {/* Only errors with no field to sit beside; a field error is
                  already rendered against its own control. */}
              {((fieldError && !invalidField) || (error && schema)) && (
                <div className="px-4 py-4 lg:px-5">
                  <p className="m-0 rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2.5 text-sm text-destructive">
                    {(!invalidField && fieldError) || error}
                  </p>
                </div>
              )}
            </div>
          )}
        </div>

        <SheetFooter className="flex-row justify-end gap-2 border-t px-4 py-4 lg:px-5 border-border">
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={saving}>
            {__("Cancel", "domain-for-sale")}
          </Button>
          <Button onClick={save} disabled={loading || saving}>
            {saving && <Loader2 className="animate-spin" />}
            {isEdit
              ? __("Update Domain", "domain-for-sale")
              : __("Publish Domain", "domain-for-sale")}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
