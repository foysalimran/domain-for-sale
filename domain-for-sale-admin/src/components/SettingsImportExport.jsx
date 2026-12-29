import { useState } from "react";
import { Download, Upload, UploadCloud, FileText, CheckCircle2, X } from "lucide-react";
import { useDropzone } from "react-dropzone";
import { Button } from "@/components/ui/button";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { ButtonGroup, ButtonGroupItem } from "@/components/ui/button-group";
import { usePersistentTab } from "@/hooks/usePersistentTab";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

/*
 * What an export can be scoped to. These are the `sections` the export route
 * understands; "all" is its own value there rather than a client-side shorthand,
 * so the server decides what "everything" means and stays the one place that
 * knows.
 *
 * Export only. Import declares nothing: the file already states what it holds,
 * and the server reads that — the two directions are independent, and asking
 * the same question twice only invites a mismatch between the answer and the
 * file. The labels are still needed on the import side to name what landed.
 */
const SECTIONS = [
  {
    key: "all",
    label: __("All", "domain-for-sale"),
    description: __(
      "Export domains, templates, domain listings and settings together in one file.",
      "domain-for-sale"
    ),
  },
  {
    key: "domains",
    label: __("Domains", "domain-for-sale"),
    description: __("Export every domain in one file.", "domain-for-sale"),
  },
  {
    key: "templates",
    label: __("Templates", "domain-for-sale"),
    description: __("Export every template in one file.", "domain-for-sale"),
  },
  {
    key: "listings",
    label: __("Domain Listing", "domain-for-sale"),
    description: __("Export every domain listing in one file.", "domain-for-sale"),
  },
  {
    key: "settings",
    label: __("Settings", "domain-for-sale"),
    description: __("Export all plugin settings in one file.", "domain-for-sale"),
  },
];

const FORMATS = ["csv", "xml", "json"];

// The two tabs, in display order. Module scope so the identity is stable —
// usePersistentTab resolves the remembered tab against this list on every
// render.
const TAB_KEYS = ["export", "import"];

/** Today as dd-mm-yyyy, the suffix the server puts on the file it streams. */
function stamp() {
  const d = new Date();
  return [
    String(d.getDate()).padStart(2, "0"),
    String(d.getMonth() + 1).padStart(2, "0"),
    d.getFullYear(),
  ].join("-");
}

/**
 * @param {function} onImported Called after a successful import with the list
 *   of sections that landed, so the screen around this panel can pull the new
 *   data in rather than leaving the seller looking at what was there before.
 */
export default function SettingsImportExport({ onImported }) {
  const { toast } = useToast();
  const dfsStrings = window.domainForSaleString || {};
  const { restUrl, nonce } = window.domainForSaleImportExport || {};

  // Export/Import is remembered too: someone importing a file usually has
  // another to follow, and landing back on Export every time is a click they
  // did not ask for.
  const [tabIndex, setTabIndex] = usePersistentTab("dfs_import_export_tab", TAB_KEYS);
  const tab = TAB_KEYS[tabIndex];
  const [section, setSection] = useState("all");
  const [format, setFormat] = useState("json");
  const [file, setFile] = useState(null);
  const [busy, setBusy] = useState(false);

  const isExport = tab === "export";

  // Import takes whatever it is given: the server reads the format from the
  // file and works out which kinds of data are inside it, so there is nothing
  // here for a visitor to declare.
  const { getRootProps, getInputProps, isDragActive } = useDropzone({
    onDrop: (accepted) => accepted.length && setFile(accepted[0]),
    accept: {
      "text/csv": [".csv"],
      "text/xml": [".xml"],
      "application/xml": [".xml"],
      "application/json": [".json"],
    },
    multiple: false,
  });

  const runExport = async () => {
    setBusy(true);
    try {
      const body = new FormData();
      body.append("file_type", format);
      body.append("sections", JSON.stringify([section]));

      const res = await fetch(`${restUrl}/tools/export/bundle`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body,
      });
      if (!res.ok) throw new Error("export failed");

      const url = window.URL.createObjectURL(await res.blob());
      const a = document.createElement("a");
      a.href = url;
      a.download = `domain-for-sale-export-${stamp()}.${format}`;
      a.click();
      window.URL.revokeObjectURL(url);

      toast({
        title: __("Success", "domain-for-sale"),
        description: __("Your download has started.", "domain-for-sale"),
      });
    } catch {
      toast({
        title: __("Error", "domain-for-sale"),
        description: __("Export failed.", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setBusy(false);
    }
  };

  const runImport = async () => {
    if (!file) return;
    setBusy(true);
    try {
      const body = new FormData();
      body.append("file", file);
      // No `sections`: the file decides. Whatever it holds is imported, and
      // whatever it does not hold is left exactly as it is — a domains file
      // cannot reach the settings, because there are none in it to write.
      // The same default the per-list Import dialog opens on: a record that
      // already exists is left alone rather than overwritten by a file the
      // visitor may not have meant to be authoritative.
      body.append("conflict_action", "ignore");

      const res = await fetch(`${restUrl}/tools/import/bundle`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body,
      });
      const data = await res.json().catch(() => ({}));

      if (res.ok) {
        // Naming what actually landed is the whole point of not asking the
        // visitor what the file was: it is how they find out the detection was
        // right, and which parts of the plugin have just changed.
        const found = (data.sections || [])
          .map((key) => SECTIONS.find((s) => s.key === key)?.label || key)
          .join(", ");

        // One upload, one PHP request, so `media_notice` is the whole account
        // of what happened to the images — including any that could not be
        // fetched and are therefore still being served by the site the file
        // came from, which is not something to leave the seller to discover.
        const summary = found
          ? `${__("Imported:", "domain-for-sale")} ${found}`
          : dfsStrings.imported_successfully || __("Imported successfully.", "domain-for-sale");

        toast({
          title: __("Success", "domain-for-sale"),
          description: data.media_notice ? `${summary} ${data.media_notice}` : summary,
        });
        setFile(null);
        // Hand the sections up so the screen can reload them in place. Called
        // after the toast so the confirmation is on screen while it happens.
        onImported?.(data.sections || []);
      } else {
        toast({
          title: __("Error", "domain-for-sale"),
          description:
            data.message || dfsStrings.import_failed || __("Import failed.", "domain-for-sale"),
          variant: "destructive",
        });
      }
    } catch {
      toast({
        title: __("Error", "domain-for-sale"),
        description: __("Something went wrong", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setBusy(false);
    }
  };

  const tabs = [
    { key: "export", label: __("Export", "domain-for-sale"), Icon: Upload },
    { key: "import", label: __("Import", "domain-for-sale"), Icon: Download },
  ];

  return (
    // The bordered white card every other Settings section renders in (see
    // FieldRenderer's `sectioned` chunking) — this panel is hand-built rather
    // than schema fields, so without its own card it would sit directly on the
    // page's grey background.
    <div className="overflow-hidden rounded-xl border border-border bg-card">
      <div
        role="tablist"
        aria-label={__("Import and export", "domain-for-sale")}
        className="flex items-center gap-6 border-b px-4 lg:px-5"
      >
        {tabs.map((t, i) => {
          const active = tab === t.key;
          return (
            <button
              key={t.key}
              type="button"
              role="tab"
              aria-selected={active}
              onClick={() => {
                setTabIndex(i);
                setFile(null);
              }}
              className={cn(
                "-mb-px inline-flex cursor-pointer items-center gap-2 border-b-2 bg-transparent px-1 py-3 text-sm font-medium transition-colors",
                active
                  ? "border-primary text-primary"
                  : "border-transparent text-muted-foreground hover:text-foreground"
              )}
            >
              <t.Icon className="size-4" />
              {t.label}
            </button>
          );
        })}
      </div>

      <div className="px-4 py-5 lg:px-5">
        {isExport ? (
          <>
            {/* Export only. An import has a file, and the file already says
                what it holds — asking again would only create a way for the
                two answers to disagree. */}
            <RadioGroup value={section} onValueChange={setSection} className="gap-5">
              {SECTIONS.map((s) => (
                <div key={s.key} className="flex items-start gap-3">
                  <RadioGroupItem value={s.key} id={`dfs-ie-${s.key}`} className="mt-0.5" />
                  <label htmlFor={`dfs-ie-${s.key}`} className="cursor-pointer">
                    <span className="block text-sm font-semibold text-foreground">{s.label}</span>
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                      {s.description}
                    </span>
                  </label>
                </div>
              ))}
            </RadioGroup>

            <div className="mt-6">
              <p className="m-0 mb-2 text-sm font-semibold text-foreground">
                {__("File format", "domain-for-sale")}
              </p>
              {/* The same segmented control the listing and template editors
                  use for a button_set — this picks one of a short list of
                  values, so it is the same control and reads as one. */}
              <ButtonGroup role="radiogroup" aria-label={__("File format", "domain-for-sale")}>
                {FORMATS.map((f) => (
                  <ButtonGroupItem
                    key={f}
                    role="radio"
                    aria-checked={format === f}
                    selected={format === f}
                    onClick={() => setFormat(f)}
                    className="uppercase"
                  >
                    {f}
                  </ButtonGroupItem>
                ))}
              </ButtonGroup>
            </div>
          </>
        ) : (
          <div className="max-w-[560px]">
            {file ? (
              <div className="flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                  <FileText className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="m-0 truncate text-sm font-medium text-foreground">{file.name}</p>
                  <p className="m-0 flex items-center gap-1 text-xs text-green-600">
                    <CheckCircle2 className="size-3.5" />
                    {dfsStrings.ready_to_import || __("Ready to import", "domain-for-sale")}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setFile(null)}
                  className="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition hover:bg-destructive hover:text-destructive-foreground"
                >
                  <X className="size-4" />
                </button>
              </div>
            ) : (
              <div
                {...getRootProps()}
                className={cn(
                  "group relative cursor-pointer overflow-hidden rounded-xl border-2 border-dashed p-8 text-center transition-all",
                  isDragActive
                    ? "scale-[1.01] border-primary bg-primary/5"
                    : "border-input hover:border-primary/60 hover:bg-muted/40"
                )}
              >
                <input {...getInputProps()} />
                <span
                  className={cn(
                    "mx-auto mb-3 flex size-12 items-center justify-center rounded-full transition-colors",
                    isDragActive
                      ? "bg-primary text-primary-foreground"
                      : "bg-muted text-foreground group-hover:bg-primary group-hover:text-primary-foreground"
                  )}
                >
                  <UploadCloud className="size-5" />
                </span>
                <p className="m-0 text-sm font-semibold text-foreground">
                  {isDragActive
                    ? __("Drop the file here", "domain-for-sale")
                    : __("Drag & drop a file here, or click to select", "domain-for-sale")}
                </p>
                <p className="m-0 mt-1 text-xs text-muted-foreground">
                  {__("Supports CSV, XML, and JSON", "domain-for-sale")}
                </p>
                <div className="mt-3 flex items-center justify-center gap-2">
                  {FORMATS.map((f) => (
                    <span
                      key={f}
                      className="rounded-md border bg-card px-2 py-0.5 text-[10px] font-semibold tracking-wide uppercase text-muted-foreground"
                    >
                      {f}
                    </span>
                  ))}
                </div>
              </div>
            )}

            <p className="m-0 mt-3 text-xs text-muted-foreground">
              {__(
                "Upload any Domain For Sale export. The format and what it contains — domains, templates, domain listings, settings — are detected automatically, and anything the file does not contain is left untouched.",
                "domain-for-sale"
              )}
            </p>
          </div>
        )}

        <div className="mt-6">
          <Button
            onClick={isExport ? runExport : runImport}
            disabled={busy || (!isExport && !file)}
            className="px-6"
          >
            {isExport
              ? busy
                ? __("Exporting…", "domain-for-sale")
                : __("Export", "domain-for-sale")
              : busy
                ? dfsStrings.importing || __("Importing…", "domain-for-sale")
                : __("Import", "domain-for-sale")}
          </Button>
        </div>
      </div>
    </div>
  );
}
