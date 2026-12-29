import { useRef, useState } from "react";
import { ChevronDown, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Select as UiSelect,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Badge } from "@/components/ui/badge";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { cn } from "@/lib/utils";
import { useToast } from "@/hooks/use-toast";
import { __, sprintf } from "@/lib/i18n";

const FILE_TYPES = [
  { value: "csv", label: ".CSV" },
  { value: "xml", label: ".XML" },
  { value: "json", label: ".JSON" },
];

function ExportMultiSelect({ options, value, onChange, placeholder, allLabel, searchPlaceholder }) {
  const isAll = value.includes("all");
  const cleanIds = value.filter((v) => v && v !== "all").map(String);
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");

  const selectedOpts = options.filter((o) => cleanIds.includes(String(o.value)));

  const toggleAll = () => onChange(isAll ? [] : ["all"]);
  const toggleItem = (id) => {
    const sid = String(id);
    if (isAll) return onChange([sid]);
    return onChange(
      cleanIds.includes(sid) ? cleanIds.filter((x) => x !== sid) : [...cleanIds, sid]
    );
  };

  const q = query.trim().toLowerCase();
  const filtered = q
    ? options.filter((o) => o.label.toLowerCase().includes(q))
    : options;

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
            "border-input flex min-h-9 w-full items-center justify-between gap-2 !rounded-lg border bg-transparent px-3.5 py-1.5 text-sm shadow-xs transition-[color,box-shadow] outline-none cursor-pointer",
            "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
          )}
        >
          <span className="flex flex-1 flex-wrap items-center gap-1">
            {isAll ? (
              <Badge variant="secondary">{allLabel}</Badge>
            ) : selectedOpts.length === 0 ? (
              <span className="text-muted-foreground">{placeholder}</span>
            ) : (
              selectedOpts.map((o) => (
                <Badge key={o.value} variant="secondary" className="gap-1 pr-1">
                  {o.label}
                  <span
                    role="button"
                    tabIndex={-1}
                    onClick={(e) => {
                      e.stopPropagation();
                      toggleItem(o.value);
                    }}
                    className="flex size-3.5 items-center justify-center rounded-sm hover:bg-background/60"
                  >
                    <X className="size-3" />
                  </span>
                </Badge>
              ))
            )}
          </span>
          <ChevronDown className="size-4 shrink-0 opacity-50" />
        </button>
      </PopoverTrigger>
      <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
        {options.length > 8 && (
          <div className="border-b p-2">
            <Input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder={searchPlaceholder}
              className="h-8"
            />
          </div>
        )}
        <div className="max-h-60 overflow-y-auto p-1">
          {!q && (
            <label className="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground">
              <Checkbox checked={isAll} onCheckedChange={toggleAll} />
              <span className="flex-1 font-medium">{allLabel}</span>
            </label>
          )}
          {filtered.map((o) => (
            <label
              key={o.value}
              className="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground"
            >
              <Checkbox
                checked={!isAll && cleanIds.includes(String(o.value))}
                onCheckedChange={() => toggleItem(o.value)}
              />
              <span className="flex-1 truncate">{o.label}</span>
            </label>
          ))}
        </div>
      </PopoverContent>
    </Popover>
  );
}

const ExportProgressBar = ({ pct, label }) => (
  <div className="py-1">
    <p className="m-0 text-sm font-medium text-foreground">{label}</p>
    <div className="mt-1 flex items-center justify-between gap-3">
      <p className="m-0 text-xs text-muted-foreground">
        {__("Preparing your file for download…", "domain-for-sale")}
      </p>
      <span className="shrink-0 text-xs font-medium text-primary">
        {sprintf(__("Exporting… %d%%", "domain-for-sale"), pct)}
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

const startExportAnimation = (setProgress, cancelRef) => {
  const steps = [
    [0,    5],
    [400,  25],
    [1200, 55],
    [2500, 82],
  ];
  const timers = steps.map(([delay, pct]) =>
    setTimeout(() => setProgress(pct), delay)
  );
  cancelRef.current = () => timers.forEach(clearTimeout);
};

const Export = ({ listing, domains, templates = [], isSubmitting, dfsStrings, filterType, onSuccess }) => {
  const [exportTab, setExportTab] = useState(filterType || "domain");
  const { restUrl, nonce } = window.domainForSaleImportExport || {};
  const { toast } = useToast();

  const [selectedDomains, setSelectedDomains] = useState([""]);
  const [fileType, setFileType] = useState("csv");
  const [selectedListing, setSelectedListing] = useState([""]);
  const [listingFileType, setListingFileType] = useState("csv");

  const [isExporting, setIsExporting] = useState(false);
  const [exportPct, setExportPct] = useState(0);
  const [isListingExporting, setIsListingExporting] = useState(false);
  const [listingExportPct, setListingExportPct] = useState(0);

  const cancelExport = useRef(null);
  const cancelListingExport = useRef(null);

  const isTemplateTab = exportTab === "template";

  const selectLabel = isTemplateTab
    ? dfsStrings.select_template || __("Select Template", "domain-for-sale")
    : dfsStrings.select_domain;
  const allIncludedLabel = isTemplateTab
    ? dfsStrings.all_template_included || __("All templates will be included in the export file.", "domain-for-sale")
    : dfsStrings.all_domain_included;
  const someIncludedLabel = isTemplateTab
    ? dfsStrings.selected_template_included || __("Only the selected templates will be included in the export file.", "domain-for-sale")
    : dfsStrings.selected_domain_included;
  const emptyLabel = isTemplateTab
    ? dfsStrings.no_template_found || __("No templates found.", "domain-for-sale")
    : dfsStrings.no_domain_found;
  const exportButtonLabel = isTemplateTab
    ? dfsStrings.export_template || __("Export Templates", "domain-for-sale")
    : dfsStrings.export_domain;

  const today = new Date();
  const day = String(today.getDate()).padStart(2, "0");
  const month = String(today.getMonth() + 1).padStart(2, "0");
  const year = today.getFullYear();
  const formattedDate = `${day}-${month}-${year}`;

  // Domains and templates export identically — same endpoint shape, same
  // selection param, same file handling — so they share one handler rather than
  // a second copy that can drift.
  const entity = exportTab === "template"
    ? { key: "templates", items: templates, label: __("Exporting templates…", "domain-for-sale") }
    : { key: "domains", items: domains, label: __("Exporting domains…", "domain-for-sale") };

  const handleDomainExport = async () => {
    setIsExporting(true);
    setExportPct(5);
    startExportAnimation(setExportPct, cancelExport);

    let succeeded = false;
    try {
      const formData = new FormData();
      formData.append("file_type", fileType);
      formData.append(entity.key, JSON.stringify(selectedDomains));
      const response = await fetch(`${restUrl}/tools/export/${entity.key}`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });

      cancelExport.current?.();

      if (!response.ok) throw new Error("Export failed");

      const blob = await response.blob();
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `${entity.key}-${formattedDate}.${fileType}`;
      a.click();
      window.URL.revokeObjectURL(url);

      succeeded = true;
      setExportPct(100);

      setTimeout(() => {
        setIsExporting(false);
        setExportPct(0);
        onSuccess?.();
      }, 600);
    } catch (err) {
      cancelExport.current?.();
      setExportPct(0);
      console.error(err);
      toast({ title: __("Error", "domain-for-sale"), description: __("Export failed. Please try again.", "domain-for-sale"), variant: "destructive" });
    } finally {
      if (!succeeded) setIsExporting(false);
    }
  };

  const handleListingExport = async () => {
    setIsListingExporting(true);
    setListingExportPct(5);
    startExportAnimation(setListingExportPct, cancelListingExport);

    let succeeded = false;
    try {
      const formData = new FormData();
      formData.append("file_type", listingFileType);
      formData.append("listings", JSON.stringify(selectedListing));
      const res = await fetch(`${restUrl}/tools/export/listings`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });

      cancelListingExport.current?.();

      if (!res.ok) throw new Error("Export failed");

      const blob = await res.blob();
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `listings-${formattedDate}.${listingFileType}`;
      a.click();
      window.URL.revokeObjectURL(url);

      succeeded = true;
      setListingExportPct(100);

      setTimeout(() => {
        setIsListingExporting(false);
        setListingExportPct(0);
        onSuccess?.();
      }, 600);
    } catch (err) {
      cancelListingExport.current?.();
      setListingExportPct(0);
      console.error(err);
      toast({ title: __("Error", "domain-for-sale"), description: __("Export failed. Please try again.", "domain-for-sale"), variant: "destructive" });
    } finally {
      if (!succeeded) setIsListingExporting(false);
    }
  };

  return (
    <Tabs value={exportTab} onValueChange={setExportTab}>
      {!filterType && (
        <TabsList className="mb-6">
          <TabsTrigger value="domain">{dfsStrings.export} Domain</TabsTrigger>
          <TabsTrigger value="listing">{dfsStrings.export} Listing</TabsTrigger>
        </TabsList>
      )}

      {/* ── Domain ─────────────────────────────────────────── */}
      <TabsContent value={exportTab === "template" ? "template" : "domain"} className="space-y-4">
        {isExporting ? (
          <ExportProgressBar pct={exportPct} label={entity.label} />
        ) : (
          <>
            {entity.items.length > 0 ? (
              <div className="max-w-225">
                <h3 className="m-0 mb-2 font-semibold">{selectLabel}</h3>
                <ExportMultiSelect
                  options={entity.items.map((d) => ({ value: d.id, label: d.label }))}
                  value={selectedDomains}
                  onChange={setSelectedDomains}
                  placeholder={selectLabel}
                  allLabel={dfsStrings.all}
                  searchPlaceholder={dfsStrings.search}
                />
                <p className="m-0 mt-2 text-sm text-muted-foreground">
                  {selectedDomains.includes("all") ? allIncludedLabel : someIncludedLabel}
                </p>
              </div>
            ) : (
              <p className="m-0 text-sm text-muted-foreground mb-4">
                {emptyLabel}
              </p>
            )}

            <div className="max-w-225">
              <h3 className="m-0 mb-2 font-semibold">{dfsStrings.select_file_type}</h3>
              <UiSelect value={fileType} onValueChange={setFileType}>
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {FILE_TYPES.map((t) => (
                    <SelectItem key={t.value} value={t.value}>
                      {t.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </UiSelect>
            </div>
            <Button
              onClick={handleDomainExport}
              disabled={isSubmitting || isExporting || entity.items.length === 0}
            >
              {exportButtonLabel}
            </Button>
          </>
        )}
      </TabsContent>

      {/* ── Listing ────────────────────────────────────────── */}
      <TabsContent value="listing" className="space-y-4">
        {isListingExporting ? (
          <ExportProgressBar
            pct={listingExportPct}
            label={__("Exporting listings…", "domain-for-sale")}
          />
        ) : (
          <>
            {listing.length > 0 ? (
              <div className="max-w-225">
                <h3 className="m-0 mb-2 font-semibold">{dfsStrings.select_listing}</h3>
                <ExportMultiSelect
                  options={listing.map((d) => ({ value: d.id, label: d.label }))}
                  value={selectedListing}
                  onChange={setSelectedListing}
                  placeholder={dfsStrings.select_listing}
                  allLabel={dfsStrings.all}
                  searchPlaceholder={dfsStrings.search}
                />
                {selectedListing.includes("all") ? (
                  <p className="m-0 mt-2 text-sm text-muted-foreground">
                    {dfsStrings.all_listing_included}
                  </p>
                ) : (
                  <p className="m-0 mt-2 text-sm text-muted-foreground">
                    {dfsStrings.selected_listing_included}
                  </p>
                )}
              </div>
            ) : (
              <p className="m-0 text-sm text-muted-foreground mb-4">
                {dfsStrings.no_listing_found}
              </p>
            )}
            <div className="max-w-225">
              <h3 className="m-0 mb-2 font-semibold">{dfsStrings.select_file_type}</h3>
              <UiSelect value={listingFileType} onValueChange={setListingFileType}>
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {FILE_TYPES.map((t) => (
                    <SelectItem key={t.value} value={t.value}>
                      {t.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </UiSelect>
            </div>
            <Button
              onClick={handleListingExport}
              disabled={isSubmitting || isListingExporting || listing.length === 0}
            >
              {dfsStrings.export_listing}
            </Button>
          </>
        )}
      </TabsContent>

    </Tabs>
  );
};

export default Export;
