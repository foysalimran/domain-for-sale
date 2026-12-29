import { useEffect, useState } from "react";
import { UploadCloud, X, FileText, CheckCircle2, Columns3, AlertTriangle } from "lucide-react";
import { useDropzone } from "react-dropzone";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { cn, safeJson } from "@/lib/utils";
import { useToast } from "@/hooks/use-toast";
import { __, sprintf } from "@/lib/i18n";

// ── Shared presentational helpers ───────────────────────────────────────────
// These MUST live at module scope. Defining them inside the Import component
// gives them a new identity on every render, which makes React unmount and
// remount the subtree each time — detaching react-dropzone's hidden <input>
// ref so file selection silently stops firing onChange. (That was the bug that
// made the Domain/Listing dropzones, which use <Dropzone>, fail while the
// inline Settings dropzone kept working.)
const FORMATS = ["CSV", "XML", "JSON"];

const Dropzone = ({ rootProps, inputProps, active, formats = FORMATS, hint, dfsStrings }) => (
  <div
    {...rootProps}
    className={cn(
      "group relative cursor-pointer overflow-hidden rounded-xl border-2 border-dashed p-10 text-center transition-all",
      active
        ? "scale-[1.01] border-primary bg-primary/5"
        : "border-input hover:border-primary/60 hover:bg-muted/40"
    )}
  >
    <input {...inputProps} />
    <span
      className={cn(
        "mx-auto mb-4 flex size-14 items-center justify-center rounded-full transition-colors",
        active
          ? "bg-primary text-primary-foreground"
          : "bg-primary/10 text-primary group-hover:bg-primary group-hover:text-primary-foreground"
      )}
    >
      <UploadCloud className="size-6" />
    </span>
    <p className="m-0 text-sm font-medium text-foreground">
      {active ? `${dfsStrings.drop_the_file_here}` : `${dfsStrings.drag_drop}`}
    </p>
    <p className="m-0 mt-1 text-xs text-muted-foreground">
      {hint || dfsStrings.supports_csv_xml}
    </p>
    <div className="mt-3 flex items-center justify-center gap-1.5">
      {formats.map((f) => (
        <span
          key={f}
          className="rounded-md border bg-card px-2 py-0.5 text-[10px] font-semibold tracking-wide text-muted-foreground"
        >
          {f}
        </span>
      ))}
    </div>
  </div>
);

const FilePill = ({ name, onRemove, dfsStrings }) => (
  <div className="flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
    <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
      <FileText className="size-5" />
    </span>
    <div className="min-w-0 flex-1">
      <p className="m-0 truncate text-sm font-medium text-foreground">{name}</p>
      <p className="m-0 flex items-center gap-1 text-xs text-green-600">
        <CheckCircle2 className="size-3.5" />
        {dfsStrings.ready_to_import || "Ready to import"}
      </p>
    </div>
    <button
      type="button"
      onClick={onRemove}
      title={dfsStrings.remove || "Remove"}
      className="flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition hover:bg-destructive hover:text-destructive-foreground"
    >
      <X className="size-4" />
    </button>
  </div>
);

const Uploading = ({ dfsStrings }) => (
  <div className="flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
    <Skeleton className="size-4 rounded-full" />
    <Skeleton className="h-3 w-28" />
    <span className="sr-only">{dfsStrings.uploading}</span>
  </div>
);

const ConflictBox = ({ action, setAction, name, message, dfsStrings }) => (
  <div className="mt-4 mb-4 max-w-225 rounded-md border-l-4 border-destructive bg-muted p-3">
    <p className="mb-2 text-xs">{message}</p>
    <div className="flex flex-wrap gap-4 text-sm">
      {[
        { value: "ignore", label: dfsStrings.ignore },
        { value: "keepboth", label: dfsStrings.keep_both },
        { value: "replace", label: dfsStrings.replace },
      ].map((opt) => (
        <label key={opt.value} className="flex items-center gap-1.5">
          <input
            type="radio"
            name={name}
            value={opt.value}
            checked={action === opt.value}
            onChange={(e) => setAction(e.target.value)}
            className="accent-primary"
          />
          {opt.label}
        </label>
      ))}
    </div>
  </div>
);

/** Sentinel for "don't import this column" (Radix Select needs a non-empty value). */
const SKIP = "__skip";

/**
 * True on the Free plugin, which discards auction fields on import, so the
 * mapper does not offer them. Pro sets no `window.dfsPro` at all.
 */
const proLocked = () => typeof window !== "undefined" && !!window.dfsPro && !window.dfsPro.isPro;

/**
 * The column-mapping step for a CSV that was not exported by this plugin
 * (a marketplace export such as Afternic or Sedo, or a hand-made sheet).
 *
 * The server reads the file and suggests a mapping under every preset
 * (POST /tools/import/domains/preview); this only lets the user pick a preset
 * and correct individual columns. Each target can hold one column: choosing a
 * target already in use moves it, rather than importing two columns into the
 * same field.
 *
 * Module scope for the same reason as the helpers above.
 */
const ColumnMapper = ({ preview, preset, map, onPreset, onMap }) => {
  const targets = preview.targets.filter((t) => !(t.pro && proLocked()));
  const current = preview.presets.find((p) => p.id === preset);
  const hasDomain = Object.values(map).includes("domain_name");

  const choose = (index, target) => {
    const next = { ...map };
    if (target === SKIP) {
      delete next[index];
    } else {
      for (const k of Object.keys(next)) if (next[k] === target) delete next[k];
      next[index] = target;
    }
    onMap(next);
  };

  return (
    <div className="max-w-225 overflow-hidden rounded-xl border">
      <div className="flex flex-wrap items-start justify-between gap-3 border-b bg-muted/30 px-4 py-3">
        <div className="flex min-w-0 items-start gap-2.5">
          <Columns3 className="mt-0.5 size-4 shrink-0 text-primary" />
          <div className="min-w-0">
            <p className="m-0 text-sm font-medium text-foreground">
              {__("Map your columns", "domain-for-sale")}
            </p>
            <p className="m-0 text-xs text-muted-foreground">
              {sprintf(
                __("%d rows found. Choose which field each column imports into.", "domain-for-sale"),
                preview.rows,
              )}
            </p>
          </div>
        </div>
        <label className="flex items-center gap-2 text-xs text-muted-foreground">
          {__("File from", "domain-for-sale")}
          <Select value={preset} onValueChange={onPreset}>
            <SelectTrigger size="sm" className="w-[190px]" aria-label={__("File from", "domain-for-sale")}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {preview.presets
                .filter((p) => p.id !== preview.native)
                .map((p) => (
                  <SelectItem key={p.id} value={p.id}>
                    {p.label}
                    {p.id === preview.detected ? ` (${__("detected", "domain-for-sale")})` : ""}
                  </SelectItem>
                ))}
            </SelectContent>
          </Select>
        </label>
      </div>

      {current?.note && <p className="m-0 border-b px-4 py-2.5 text-xs text-muted-foreground">{current.note}</p>}

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b text-left text-xs text-muted-foreground">
              <th className="px-4 py-2 font-medium">{__("Column in your file", "domain-for-sale")}</th>
              <th className="px-4 py-2 font-medium">{__("Example", "domain-for-sale")}</th>
              <th className="w-[260px] px-4 py-2 font-medium">{__("Import as", "domain-for-sale")}</th>
            </tr>
          </thead>
          <tbody>
            {preview.headers.map((header, i) => (
              <tr key={i} className="border-b last:border-b-0">
                <td className="px-4 py-2 font-medium text-foreground">{header || `#${i + 1}`}</td>
                <td className="max-w-[220px] truncate px-4 py-2 text-muted-foreground" title={(preview.samples[i] || []).join(" · ")}>
                  {(preview.samples[i] || []).join(" · ") || "—"}
                </td>
                <td className="px-4 py-1.5">
                  <Select value={map[i] ?? SKIP} onValueChange={(v) => choose(i, v)}>
                    <SelectTrigger size="sm" className="w-full" aria-label={sprintf(__("Import %s as", "domain-for-sale"), header)}>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={SKIP}>{__("Don't import", "domain-for-sale")}</SelectItem>
                      {targets.map((t) => (
                        <SelectItem key={t.key} value={t.key}>
                          {t.label}
                          {t.required ? " *" : ""}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {!hasDomain && (
        <p className="m-0 flex items-center gap-2 border-t bg-destructive/5 px-4 py-2.5 text-xs text-destructive">
          <AlertTriangle className="size-3.5 shrink-0" />
          {__("Choose which column holds the domain name.", "domain-for-sale")}
        </p>
      )}
      <p className="m-0 border-t px-4 py-2.5 text-xs text-muted-foreground">
        {__("Domains without a buy-now price are listed as Make an offer. Prices import as numbers in your site currency.", "domain-for-sale")}
      </p>
    </div>
  );
};

/**
 * Identical progress UI to the Add Dummy Domains dialog in PostList.jsx.
 */
const ProgressBar = ({ current, total, noun }) => {
  const pct = total ? Math.round((current / total) * 100) : 0;
  return (
    <div className="py-1">
      <p className="m-0 text-sm font-medium text-foreground">
        {sprintf(
          __("Inserting %1$d of %2$d " + noun, "domain-for-sale"),
          current,
          total,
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
};

/**
 * Split CSV text into whole records.
 *
 * A record is not a line: a quoted field may contain newlines, and the exporter
 * writes several that routinely do — Domain Description and Sale Content are
 * rich text, and every structured value (colour scheme, contact rows, category
 * lists) is a JSON blob. Splitting on /\r?\n/ tore one domain into several
 * fragments, each of which then imported as a broken row or failed outright, so
 * a file this plugin had just exported could not be imported back.
 *
 * Only the quoting rules matter here — the fields themselves are handed to PHP
 * untouched, which does the real parsing.
 */
const splitCsvRecords = (text) => {
  const records = [];
  let current = "";
  let inQuotes = false;

  for (let i = 0; i < text.length; i++) {
    const ch = text[i];

    if (ch === '"') {
      // A doubled quote inside a quoted field is an escaped quote, not the end
      // of the field.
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
      // Consume the \n of a \r\n pair so it does not open an empty record.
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

/** The record element and its wrapper for each kind of XML export. */
const XML_RECORDS = [
  { tag: "domain", wrap: "domains" },
  // Templates became their own export in 3.7.0 but were never added here, so
  // every XML template import reported "Import failed" without a request being
  // sent.
  { tag: "template", wrap: "templates" },
  { tag: "listing", wrap: "listings" },
];

/**
 * Parse a user-uploaded file into individual import "jobs" — each one becomes
 * a single request to /tools/import/{type}, exactly like Add Dummy Domains
 * sends one CSV row at a time.
 */
const parseFileIntoJobs = async (file) => {
  const ext = file.name.split(".").pop().toLowerCase();
  const text = await file.text();

  if (ext === "csv") {
    const [header, ...rows] = splitCsvRecords(text);
    if (!header || rows.length === 0) return { jobs: [], total: 0 };
    return {
      total: rows.length,
      jobs: rows.map((row) =>
        new File([`${header}\n${row}\n`], file.name, { type: "text/csv" }),
      ),
    };
  }

  if (ext === "json") {
    const data = JSON.parse(text);
    if (!Array.isArray(data) || data.length === 0) return { jobs: [], total: 0 };
    return {
      total: data.length,
      jobs: data.map((item) =>
        new File([JSON.stringify([item])], file.name, { type: "text/json" }),
      ),
    };
  }

  if (ext === "xml") {
    for (const { tag, wrap } of XML_RECORDS) {
      const matches = text.match(new RegExp(`<${tag}>[\\s\\S]*?</${tag}>`, "gi"));
      if (!matches || matches.length === 0) continue;
      return {
        total: matches.length,
        jobs: matches.map((chunk) =>
          new File(
            [`<?xml version="1.0" encoding="UTF-8"?><${wrap}>${chunk}</${wrap}>`],
            file.name,
            { type: "text/xml" },
          ),
        ),
      };
    }
    return { jobs: [], total: 0 };
  }

  return { jobs: [], total: 0 };
};

/**
 * Run the parsed jobs one at a time and add up what the server actually did.
 *
 * Counting successful requests instead of imported records was wrong in both
 * directions: a run where every row already existed returns 200 with
 * `imported: 0` for each request and was reported as "N domains imported
 * successfully", while a row the server refused simply went unmentioned. The
 * per-row totals come back in the response body, so they are what is summed.
 */
const runImportJobs = async ({ jobs, restUrl, nonce, endpoint, conflictAction, columnMap, onProgress }) => {
  let imported = 0;
  let skipped = 0;
  let failed = 0;
  let requestErrors = 0;
  let lastMessage = "";
  // What the import did to the Media Library. A big file is split into several
  // requests and each one downloads its own share, so these are summed across
  // the run exactly as the row counts are.
  const media = { downloaded: 0, reused: 0, failed: 0, skipped: 0 };

  for (let i = 0; i < jobs.length; i++) {
    const formData = new FormData();
    formData.append("file", jobs[i]);
    formData.append("conflict_action", conflictAction);
    // Sent with every row: each row is its own request (see parseFileIntoJobs).
    if (columnMap) formData.append("column_map", JSON.stringify(columnMap));

    let data = null;
    try {
      const res = await fetch(`${restUrl}/tools/import/${endpoint}`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });
      data = await safeJson(res);
      if (!res.ok) {
        // A refused row comes back as a 4xx that already reports it in
        // `failed`; counting the request as well reported every bad row twice.
        if (!(Number(data?.failed) > 0)) requestErrors++;
        if (data?.message) lastMessage = data.message;
      }
    } catch {
      requestErrors++;
    }

    if (data) {
      imported += Number(data.imported) || 0;
      skipped += Number(data.skipped) || 0;
      failed += Number(data.failed) || 0;

      if (data.media) {
        for (const key of Object.keys(media)) {
          media[key] += Number(data.media[key]) || 0;
        }
      }
    }

    onProgress(i + 1);
  }

  return { imported, skipped, failed, requestErrors, lastMessage, media };
};

/**
 * The images half of the summary, or "" when the file referenced none.
 *
 * Worth its own sentence rather than a silent success: an import that pulls
 * forty pictures into the Media Library has changed more than the row count
 * suggests, and one that could not fetch an image has left that image being
 * served by the site the file came from — which is the single thing about an
 * import a seller most needs to be told.
 */
const mediaSummary = (media) => {
  if (!media) return "";

  const parts = [];

  if (media.downloaded > 0) {
    parts.push(
      sprintf(__("%d image(s) added to the Media Library", "domain-for-sale"), media.downloaded),
    );
  }
  if (media.reused > 0) {
    parts.push(sprintf(__("%d already in the library", "domain-for-sale"), media.reused));
  }
  if (media.failed > 0) {
    parts.push(
      sprintf(
        __("%d could not be downloaded and still point at the source site", "domain-for-sale"),
        media.failed,
      ),
    );
  }
  if (media.skipped > 0) {
    parts.push(
      sprintf(__("%d left for a later run (download limit)", "domain-for-sale"), media.skipped),
    );
  }

  return parts.length ? `${parts.join(", ")}.` : "";
};

/**
 * What actually happened, in one sentence.
 *
 * Rows that were skipped or refused are named rather than left out: an import
 * that silently did less than the file asked for is the case the seller most
 * needs to hear about, and the old message could not express it at all.
 */
const importSummary = (result, noun) => {
  const plural = (n) => (n === 1 ? noun : `${noun}s`);
  const parts = [
    sprintf(__("%1$d %2$s imported", "domain-for-sale"), result.imported, plural(result.imported)),
  ];

  if (result.skipped > 0) {
    parts.push(
      sprintf(__("%d already existed and was skipped", "domain-for-sale"), result.skipped),
    );
  }

  const refused = result.failed + result.requestErrors;
  if (refused > 0) {
    parts.push(sprintf(__("%d could not be imported", "domain-for-sale"), refused));
  }

  const media = mediaSummary(result.media);

  return `${parts.join(", ")}.${media ? ` ${media}` : ""}`;
};

const Import = ({
  setDomains,
  setListing,
  setTemplates,
  isSubmitting,
  setIsSubmitting,
  dfsStrings,
  filterType,
  onSuccess,
}) => {
  const { toast } = useToast();
  const [importTab, setImportTab] = useState(filterType || "domain");
  const [file, setFile] = useState(null);
  const [isUploading, setIsUploading] = useState(false);
  const [listingFile, setListingFile] = useState(null);
  const [isListingUploading, setIsListingUploading] = useState(false);
  const [isListingSubmitting, setIsListingSubmitting] = useState(false);
  const [conflicts, setConflicts] = useState([]);
  const [conflictAction, setConflictAction] = useState("ignore");
  // Column mapping for a CSV not exported by this plugin: { preview, preset, map }.
  const [columnMapping, setColumnMapping] = useState(null);
  const [listingConflicts, setListingConflicts] = useState([]);
  const [listingConflictAction, setListingConflictAction] = useState("ignore");

  // Real progress — same { current, total } shape as Add Dummy in PostList
  const [importProgress, setImportProgress] = useState({ current: 0, total: 0 });
  const [listingProgress, setListingProgress] = useState({ current: 0, total: 0 });

  // sampleUrl is resolved server-side from the file actually on disk: the name
  // built here by hand differed from the shipped one in capitalisation, which
  // only shows up as a 404 on a case-sensitive filesystem.
  const { sampleUrl, restUrl, nonce } = window.domainForSaleImportExport || {};

  const isTemplateTab = importTab === "template";
  const entityKey = isTemplateTab ? "templates" : "domains";
  const entityLabel = isTemplateTab
    ? __("%d template(s) imported successfully", "domain-for-sale")
    : __("%d domain(s) imported successfully", "domain-for-sale");
  const importHeading = isTemplateTab
    ? dfsStrings.import_template || __("Import Templates", "domain-for-sale")
    : dfsStrings.import_domain;
  const importNoun = isTemplateTab ? "template" : "domain";
  const conflictNotice = isTemplateTab
    ? dfsStrings.some_templates_exist_notice
      || __("Some templates in this file already exist. Choose what to do with them.", "domain-for-sale")
    : dfsStrings.some_domains_exist_notice;
  const importHint = isTemplateTab
    ? dfsStrings.import_your_templates
      || __("Import your templates from a CSV, XML or JSON file.", "domain-for-sale")
    : dfsStrings.import_your_domains;

  useEffect(() => {
    fetch(`${restUrl}/tools/domains`, { headers: { "X-WP-Nonce": nonce } })
      .then((res) => safeJson(res))
      .then((res) => {
        if (Array.isArray(res)) setDomains(res);
      });
  }, []);
  useEffect(() => {
    fetch(`${restUrl}/tools/listings`, { headers: { "X-WP-Nonce": nonce } })
      .then((res) => safeJson(res))
      .then((res) => {
        if (Array.isArray(res)) setListing(res);
      });
  }, []);
  useEffect(() => {
    if (typeof setTemplates !== "function") return;
    fetch(`${restUrl}/tools/templates`, { headers: { "X-WP-Nonce": nonce } })
      .then((res) => safeJson(res))
      .then((res) => {
        if (Array.isArray(res)) setTemplates(res);
      });
  }, []);

  const handleRemoveFile = () => {
    setFile(null);
    setColumnMapping(null);
    setTimeout(() => {
      setConflicts([]);
    }, 300);
  };
  const handleListingRemoveFile = () => {
    setListingFile(null);
    setTimeout(() => {
      setListingConflicts([]);
    }, 300);
  };

  // ── Domain import — row-by-row, same as Add Dummy ───────────────────
  const mapHasDomain = !columnMapping || Object.values(columnMapping.map).includes("domain_name");

  const handleImportDomain = async () => {
    if (!file || !mapHasDomain) return;

    setIsSubmitting(true);
    setImportProgress({ current: 0, total: 0 });

    try {
      const { jobs, total } = await parseFileIntoJobs(file);
      if (total === 0) throw new Error("empty");

      setImportProgress({ current: 0, total });

      const result = await runImportJobs({
        jobs,
        restUrl,
        nonce,
        endpoint: entityKey,
        conflictAction,
        columnMap: columnMapping ? columnMapping.map : null,
        onProgress: (current) => setImportProgress({ current, total }),
      });

      // Nothing landed and nothing was deliberately left alone — that is a
      // failure, however many requests came back 200.
      if (result.imported === 0 && result.skipped === 0) throw new Error("import");

      toast({
        title: __("Success", "domain-for-sale"),
        description: importSummary(result, importNoun),
      });
      setFile(null);
      setConflicts([]);
      setColumnMapping(null);
      onSuccess?.();
    } catch (error) {
      console.error(error);
      toast({
        title: __("Error", "domain-for-sale"),
        description: dfsStrings.import_failed || __("Import failed", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setIsSubmitting(false);
      setImportProgress({ current: 0, total: 0 });
    }
  };

  // Which rows already exist. A mapped file is checked through the same
  // mapping the import will use, or none of its domains would be recognised.
  const checkConflicts = async (uploadedFile, map) => {
    try {
      const formData = new FormData();
      formData.append("file", uploadedFile);
      if (map) formData.append("column_map", JSON.stringify(map));

      const res = await fetch(`${restUrl}/tools/conflicts/${entityKey}`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });

      const data = res.ok ? await safeJson(res) : null;
      setConflicts(data?.conflicts || []);
    } catch (err) {
      console.error(err);
    }
  };

  // A domain CSV that this plugin did not export gets the mapping step.
  const previewColumns = async (uploadedFile) => {
    if (isTemplateTab || !uploadedFile.name.toLowerCase().endsWith(".csv")) return null;
    try {
      const formData = new FormData();
      formData.append("file", uploadedFile);
      const res = await fetch(`${restUrl}/tools/import/domains/preview`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });
      const preview = res.ok ? await safeJson(res) : null;
      if (!preview || preview.detected === preview.native) return null;
      const preset = preview.detected;
      const map = { ...(preview.presets.find((p) => p.id === preset)?.mapping || {}) };
      return { preview, preset, map };
    } catch (err) {
      console.error(err);
      return null;
    }
  };

  const onDrop = async (acceptedFiles) => {
    if (!acceptedFiles.length) return;

    const uploadedFile = acceptedFiles[0];

    setIsUploading(true);
    setFile(uploadedFile);
    setColumnMapping(null);

    try {
      const mapping = await previewColumns(uploadedFile);
      setColumnMapping(mapping);
      await checkConflicts(uploadedFile, mapping ? mapping.map : null);
    } finally {
      setIsUploading(false);
    }
  };

  // Re-check duplicates when the mapping changes: a different domain column
  // means different rows collide.
  useEffect(() => {
    if (!file || !columnMapping) return undefined;
    const t = setTimeout(() => {
      checkConflicts(file, mapHasDomain ? columnMapping.map : null);
    }, 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [columnMapping?.map]);

  const { getRootProps, getInputProps, isDragActive } = useDropzone({
    onDrop,
    accept: {
      "text/csv": [".csv"],
      "text/xml": [".xml"],
      "text/json": [".json"],
    },
    multiple: false,
  });

  const onListingDrop = async (acceptedFiles) => {
    if (!acceptedFiles.length) return;

    const uploadedFile = acceptedFiles[0];

    setIsListingUploading(true);
    setListingFile(uploadedFile);

    try {
      const formData = new FormData();
      formData.append("file", uploadedFile);

      const res = await fetch(`${restUrl}/tools/conflicts/listings`, {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        body: formData,
      });

      const data = res.ok ? await safeJson(res) : null;

      if (data) {
        setListingConflicts(data.conflicts || []);
      }
    } catch (err) {
      console.error(err);
    } finally {
      setIsListingUploading(false);
    }
  };

  const {
    getRootProps: getListingRootProps,
    getInputProps: getListingInputProps,
    isDragActive: isListingDragActive,
  } = useDropzone({
    onDrop: onListingDrop,
    accept: {
      "text/csv": [".csv"],
      "text/xml": [".xml"],
      "text/json": [".json"],
    },
    multiple: false,
  });

  // ── Listing import — row-by-row, same as Add Dummy ──────────────────
  const handleListingImport = async () => {
    if (!listingFile) return;

    setIsListingSubmitting(true);
    setListingProgress({ current: 0, total: 0 });

    try {
      const { jobs, total } = await parseFileIntoJobs(listingFile);
      if (total === 0) throw new Error("empty");

      setListingProgress({ current: 0, total });

      const result = await runImportJobs({
        jobs,
        restUrl,
        nonce,
        endpoint: "listings",
        conflictAction: listingConflictAction,
        onProgress: (current) => setListingProgress({ current, total }),
      });

      if (result.imported === 0 && result.skipped === 0) throw new Error("import");

      toast({
        title: __("Success", "domain-for-sale"),
        description: importSummary(result, "listing"),
      });
      setListingFile(null);
      setListingConflicts([]);
      onSuccess?.();
    } catch (err) {
      console.error(err);
      toast({
        title: __("Error", "domain-for-sale"),
        description: dfsStrings.import_failed || __("Import failed", "domain-for-sale"),
        variant: "destructive",
      });
    } finally {
      setIsListingSubmitting(false);
      setListingProgress({ current: 0, total: 0 });
    }
  };

  return (
    <Tabs value={importTab} onValueChange={setImportTab}>
      {!filterType && (
        <TabsList className="mb-6">
          <TabsTrigger value="domain">{dfsStrings.import} Domain</TabsTrigger>
          <TabsTrigger value="listing">{dfsStrings.import} Listing</TabsTrigger>
        </TabsList>
      )}

      {/* ── Domain ─────────────────────────────────────────── */}
      <TabsContent value={isTemplateTab ? "template" : "domain"} className="space-y-4">
        <h3 className="m-0 font-semibold mb-3">{importHeading}</h3>
        {isSubmitting ? (
          <ProgressBar
            current={importProgress.current}
            total={importProgress.total}
            noun={importProgress.total === 1 ? importNoun : `${importNoun}s`}
          />
        ) : (
          <>
            <div className="max-w-225">
              {isUploading ? (
                <Uploading dfsStrings={dfsStrings} />
              ) : file ? (
                <FilePill name={file.name} onRemove={handleRemoveFile} dfsStrings={dfsStrings} />
              ) : (
                <Dropzone
                  rootProps={getRootProps()}
                  inputProps={getInputProps()}
                  active={isDragActive}
                  dfsStrings={dfsStrings}
                />
              )}
            </div>
            {file && !isUploading && columnMapping && (
              <ColumnMapper
                preview={columnMapping.preview}
                preset={columnMapping.preset}
                map={columnMapping.map}
                onPreset={(id) =>
                  setColumnMapping((m) => ({
                    ...m,
                    preset: id,
                    map: { ...(m.preview.presets.find((p) => p.id === id)?.mapping || {}) },
                  }))
                }
                onMap={(map) => setColumnMapping((m) => ({ ...m, map }))}
              />
            )}
            {conflicts.length > 0 && (
              <ConflictBox
                action={conflictAction}
                setAction={setConflictAction}
                name="conflict_action"
                message={conflictNotice}
                dfsStrings={dfsStrings}
              />
            )}
            <p className="m-0 text-sm text-muted-foreground">
              {importHint}
              {!isTemplateTab && sampleUrl && (
                <>
                  {" "}
                  <a
                    href={sampleUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-primary hover:underline"
                  >
                    {dfsStrings.download_sample_csv}
                  </a>
                </>
              )}
            </p>
            {file && (
              <Button onClick={handleImportDomain} disabled={isSubmitting || isUploading || !mapHasDomain}>
                {isSubmitting ? dfsStrings.importing : importHeading}
              </Button>
            )}
          </>
        )}
      </TabsContent>

      {/* ── Listing ────────────────────────────────────────── */}
      <TabsContent value="listing" className="space-y-4">
        <h3 className="m-0 font-semibold mb-3">{dfsStrings.import_listing}</h3>
        {isListingSubmitting ? (
          <ProgressBar
            current={listingProgress.current}
            total={listingProgress.total}
            noun={listingProgress.total === 1 ? "listing" : "listings"}
          />
        ) : (
          <>
            <div className="max-w-225">
              {isListingUploading ? (
                <Uploading dfsStrings={dfsStrings} />
              ) : listingFile ? (
                <FilePill name={listingFile.name} onRemove={handleListingRemoveFile} dfsStrings={dfsStrings} />
              ) : (
                <Dropzone
                  rootProps={getListingRootProps()}
                  inputProps={getListingInputProps()}
                  active={isListingDragActive}
                  dfsStrings={dfsStrings}
                />
              )}
            </div>
            {listingConflicts.length > 0 && (
              <ConflictBox
                action={listingConflictAction}
                setAction={setListingConflictAction}
                name="listing_conflict_action"
                message={dfsStrings.some_listings_exist_notice}
                dfsStrings={dfsStrings}
              />
            )}
            <p className="m-0 text-sm text-muted-foreground">
              {dfsStrings.import_listings_info}
            </p>
            {listingFile && (
              <Button onClick={handleListingImport}>
                {isListingSubmitting ? dfsStrings.importing : dfsStrings.import_listing}
              </Button>
            )}
          </>
        )}
      </TabsContent>

    </Tabs>
  );
};

export default Import;
