import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { __, sprintf } from "@/lib/i18n";

/**
 * "Domains answering for themselves", on the Assign Template screen.
 *
 * A domain that names its own design outranks every rule, which is what an
 * override is for — but it also makes the rules above it silently untrue for
 * that domain, and nothing on this screen would otherwise say so. On a site
 * upgraded from per-domain templates that is *every* domain: the 3.9.0 snapshot
 * wrote each one's existing design onto it so no page changed, which preserved
 * the site exactly and left the new rules with nothing to govern.
 *
 * So the count is stated here, next to the rules it qualifies, with one action
 * to hand those domains back. Renders nothing when there are none — which is
 * the normal state for a site that never had per-domain templates.
 */
export default function TemplateOverridesField({ field }) {
  const { toast } = useToast();
  const dfs = window.domainForSaleOffers || {};
  const base = dfs.restUrl || "";
  const nonce = dfs.nonce || "";

  const [total, setTotal] = useState(null);
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let alive = true;
    fetch(apiUrl(base, "/template-overrides"), {
      headers: { "X-WP-Nonce": nonce },
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((d) => {
        if (alive && d && typeof d.total === "number") setTotal(d.total);
      })
      .catch(() => {});
    return () => {
      alive = false;
    };
  }, [base, nonce]);

  const clear = async () => {
    setBusy(true);
    try {
      const res = await fetch(apiUrl(base, "/template-overrides"), {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce },
      });
      const data = await res.json();

      if (!res.ok) {
        throw new Error(data?.message || __("Could not clear.", "domain-for-sale"));
      }

      setTotal(0);
      toast({
        title: __("Overrides cleared", "domain-for-sale"),
        description: sprintf(
          /* translators: %d: number of domains handed back to the rules. */
          __("%d domains now follow the rules above.", "domain-for-sale"),
          data.cleared
        ),
      });
    } catch (e) {
      toast({
        title: __("Nothing was changed", "domain-for-sale"),
        description: e.message,
        variant: "destructive",
      });
    } finally {
      setBusy(false);
      setConfirming(false);
    }
  };

  if (total === null || total === 0) {
    return null;
  }

  return (
    <div className="grid gap-2 px-4 py-4 sm:grid-cols-[250px_1fr] sm:gap-6 lg:px-5 lg:py-5">
      <div>
        {field?.title && (
          <p className="m-0 text-sm font-medium text-foreground">{field.title}</p>
        )}
      </div>

      <div className="flex min-w-0 flex-col gap-3">
        <p className="m-0 text-sm text-muted-foreground">
          {sprintf(
            /* translators: %d: number of domains with their own template. */
            __(
              "%d domains have a Template of their own, set on the domain itself. The rules above do not apply to them. Clearing sets those domains back to Automatic; no template is deleted.",
              "domain-for-sale"
            ),
            total
          )}
        </p>

        <div>
          <Button
            type="button"
            variant="outline"
            disabled={busy}
            onClick={() => setConfirming(true)}
          >
            {sprintf(
              /* translators: %d: number of domains. */
              __("Clear %d overrides", "domain-for-sale"),
              total
            )}
          </Button>
        </div>
      </div>

      <Dialog open={confirming} onOpenChange={(o) => !o && setConfirming(false)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {sprintf(
                /* translators: %d: number of domains. */
                __("Hand %d domains back to the rules?", "domain-for-sale"),
                total
              )}
            </DialogTitle>
            <DialogDescription>
              {__(
                "Each of these domains has its own Template, which is why the rules skip it. Clearing sets them to Automatic, so the rules above decide instead — including the catch-all. Templates are not deleted, and any single domain can be given its own design again afterwards.",
                "domain-for-sale"
              )}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => setConfirming(false)}
              disabled={busy}
            >
              {__("Cancel", "domain-for-sale")}
            </Button>
            <Button type="button" onClick={clear} disabled={busy}>
              {busy ? <Loader2 className="animate-spin" /> : null}
              {__("Clear overrides", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
