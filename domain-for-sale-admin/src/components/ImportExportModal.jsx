import { useState, useEffect } from "react";
import { Download, Upload } from "lucide-react";

import Import from "@/components/Import";
import Export from "@/components/Export";
import {
  Dialog, DialogContent, DialogHeader, DialogTitle,
} from "@/components/ui/dialog";

export default function ImportExportModal({ open, onOpenChange, type, action = "import", onImportSuccess }) {
  const dfsStrings = window.domainForSaleString || {};
  const { restUrl, nonce } = window.domainForSaleImportExport || {};

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [domains, setDomains] = useState([]);
  const [listing, setListing] = useState([]);
  const [templates, setTemplates] = useState([]);

  useEffect(() => {
    if (!open || !restUrl) return;
    let active = true;
    const get = (path) =>
      fetch(`${restUrl}/tools/${path}`, { headers: { "X-WP-Nonce": nonce } })
        .then((r) => (r.ok ? r.json() : []))
        .catch(() => []);

    Promise.all([get("domains"), get("listings"), get("templates")]).then(([d, l, t]) => {
      if (!active) return;
      if (Array.isArray(d)) setDomains(d);
      if (Array.isArray(l)) setListing(l);
      if (Array.isArray(t)) setTemplates(t);
    });
    return () => { active = false; };
  }, [open, restUrl, nonce]);

  const isImport = action === "import";

  // One label pair per entity, so a screen's modal is never titled after
  // another screen's content.
  const titles = {
    listing:  { import: dfsStrings.import_listing  || "Import Listing",   export: dfsStrings.export_listing  || "Export Listing" },
    template: { import: dfsStrings.import_template || "Import Templates", export: dfsStrings.export_template || "Export Templates" },
    domain:   { import: dfsStrings.import_domain   || "Import Domains",   export: dfsStrings.export_domain   || "Export Domains" },
  };

  const title = (titles[type] || titles.domain)[isImport ? "import" : "export"];

  const Icon = isImport ? Download : Upload;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-3xl max-h-[85vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <span className="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary">
              <Icon className="size-4" />
            </span>
            {title}
          </DialogTitle>
        </DialogHeader>

        {isImport ? (
          <Import
            dfsStrings={dfsStrings}
            setListing={setListing}
            setDomains={setDomains}
            setTemplates={setTemplates}
            isSubmitting={isSubmitting}
            setIsSubmitting={setIsSubmitting}
            filterType={type}
            onSuccess={onImportSuccess}
          />
        ) : (
          <Export
            dfsStrings={dfsStrings}
            listing={listing}
            domains={domains}
            templates={templates}
            isSubmitting={isSubmitting}
            filterType={type}
            onSuccess={onImportSuccess}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}
