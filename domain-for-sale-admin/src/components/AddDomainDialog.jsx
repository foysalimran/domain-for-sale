import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { Plus } from "lucide-react";
import { parse } from "tldts";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/** A domain is valid only if it resolves to a registrable name under a real
 *  (ICANN-listed) TLD — e.g. "example.com" passes, "example" / "example.local"
 *  do not. Accepts values with or without a protocol. */
function isValidDomain(value) {
  const info = parse((value || "").trim());
  return Boolean(info.domain && info.publicSuffix && info.isIcann);
}

/**
 * "Add Domain" popup. Collects the domain name, then opens the new-domain
 * editor with it carried over via router state (PostEditor reads
 * `location.state.prefill`). Shared by the list page and the editor's own
 * "Add New Domain" button.
 *
 * Name only: a domain is titled by its own name, so a separate title field
 * would ask for the same thing twice and let the two disagree from the moment
 * the record is created.
 *
 * @param {boolean}  open         Controlled open state.
 * @param {Function} onOpenChange Setter for the open state.
 * @param {string}   routeBase    SPA route base (defaults to "domains").
 */
export default function AddDomainDialog({ open, onOpenChange, routeBase = "domains" }) {
  const navigate = useNavigate();
  const empty = { domain_name: "" };
  const [form, setForm] = useState(empty);
  const [errors, setErrors] = useState({});

  // Re-validating as the user fixes a field clears its error immediately.
  const setField = (key, value) => {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors((e) => (e[key] ? { ...e, [key]: undefined } : e));
  };

  const validate = () => {
    const next = {};
    if (!form.domain_name.trim()) {
      next.domain_name = __("Domain name is required.", "domain-for-sale");
    } else if (!isValidDomain(form.domain_name)) {
      next.domain_name = __(
        "Enter a valid domain with a real extension (e.g. example.com).",
        "domain-for-sale"
      );
    }
    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const close = (next) => {
    onOpenChange(next);
    if (!next) {
      // Reset for the next open once the close animation has played.
      setTimeout(() => {
        setForm(empty);
        setErrors({});
      }, 200);
    }
  };

  const submit = () => {
    if (!validate()) return;
    const prefill = { domain_name: form.domain_name.trim() };
    close(false);
    // Defer navigation until the close animation has played; navigating
    // immediately unmounts the dialog's host page and the popup would vanish
    // abruptly instead of fading out. 200ms matches DialogContent's duration.
    setTimeout(() => {
      navigate(`/${routeBase}/new`, { state: { prefill } });
    }, 200);
  };

  return (
    <Dialog open={open} onOpenChange={close}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{__("Add Domain", "domain-for-sale")}</DialogTitle>
          <DialogDescription>
            {__(
              "Enter the domain name to prefill the new domain form.",
              "domain-for-sale",
            )}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-4">
          <div className="grid gap-1.5">
            <label htmlFor="dfs-add-name" className="text-sm font-medium text-foreground">
              {__("Domain Name", "domain-for-sale")}
            </label>
            <Input
              id="dfs-add-name"
              autoFocus
              value={form.domain_name}
              onChange={(e) => setField("domain_name", e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter") {
                  e.preventDefault();
                  submit();
                }
              }}
              placeholder="example.com"
              aria-invalid={!!errors.domain_name}
              className={cn(errors.domain_name && "border-destructive")}
            />
            {errors.domain_name && (
              <p className="m-0 text-xs text-destructive">{errors.domain_name}</p>
            )}
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => close(false)}>
            {__("Cancel", "domain-for-sale")}
          </Button>
          <Button onClick={submit}>
            <Plus /> {__("Add Domain", "domain-for-sale")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
