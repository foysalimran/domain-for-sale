import { useEffect, useMemo, useRef, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import {
  ArrowLeft,
  Eye,
  EyeOff,
  Copy,
  Check,
  ExternalLink,
  Monitor,
  Tablet,
  Smartphone,
  RefreshCw,
  X,
  Plus,
  ChevronsUpDown,
  Info,
  Braces,
} from "lucide-react";
import { useToast } from "@/hooks/use-toast";

import { Card } from "@/components/ui/card";
import { SectionCard } from "@/components/ui/section-card";
import {
  SummaryList,
  SummaryItem,
  SummaryHint,
  SummaryLabel,
  SummaryValue,
} from "@/components/ui/summary-list";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import { ButtonGroup, ButtonGroupItem } from "@/components/ui/button-group";
import { usePersistentTab } from "@/hooks/usePersistentTab";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import PortalTooltip from "@/components/PortalTooltip";
import { useResolvedTheme } from "@/components/theme-provider";
import { Separator } from "@/components/ui/separator";
import { cn } from "@/lib/utils";
import FieldRenderer from "@/components/fields/FieldRenderer";
import { sectionTabIcon } from "@/lib/sectionTabIcon";
import OffersPanel from "@/components/OffersPanel";
import AddDomainDialog from "@/components/AddDomainDialog";
import { __, sprintf } from "@/lib/i18n";
import { recordLabel, updatedMessage } from "@/lib/recordLabels";
import { isPro, getUpgradeUrl } from "@/lib/pro";

const dfs = window.domainForSaleOffers || {};

/**
 * Fields a domain edits beside the publish actions rather than in the main
 * form.
 *
 * These are the properties of the record rather than of the page it describes:
 * what it looks like in a listing, whether it is still for sale, how it is
 * filed. Keeping them out of the main column leaves that column to the domain
 * itself — its name, its copy, its price.
 *
 * Split by how much room the control needs. `summary` holds one-line controls
 * that fit a label/value row; `cards` holds the ones that do not — `sale_status`
 * is a segmented chooser with its own description and a conditional Sold date,
 * so it keeps a card and the layout it already had.
 */
const PUBLISH_CARD_FIELDS = {
  domains: { summary: ["featured", "sale_status"], cards: [] },
};

/**
 * Help text for each sidebar field.
 *
 * Where it lands depends on the row: a summary row has one line — label left,
 * control right — so its guidance goes behind the ⓘ, while a field that keeps
 * a full-width card prints the same sentence under its label as before.
 */
const SIDEBAR_HELP = {
  domain_logo: __(
    "Shown above the domain name on the landing page and on listing cards.",
    "domain-for-sale",
  ),
  sale_status: __(
    "Reserved and Sold keep the page online but close every form and checkout button.",
    "domain-for-sale",
  ),
  featured: __(
    "Pins the domain to the top of listings and adds a Featured badge.",
    "domain-for-sale",
  ),
  domain_categories: __(
    "Groups domains so listings can filter by category. Type a name and press Enter to create one.",
    "domain-for-sale",
  ),
};

/**
 * Recast a schema field for a full-width sidebar card: no tooltip, explanation
 * under the label.
 *
 * These are settings people change while deciding what to publish, and a
 * tooltip hides the one sentence that makes the choice obvious. Nested fields
 * are walked too, so a follow-up like Sold date does not keep an info icon its
 * parent has dropped.
 */
const forSidebar = (field) => {
  const next = {
    ...field,
    // A field marked `hint_only` opts out and keeps its tooltip: its
    // explanation is long enough that printing it turns a two-button choice
    // into a paragraph, and it sits beside Status — which has always explained
    // itself behind the ⓘ.
    title_help: field.hint_only ? field.title_help : undefined,
  };

  if (Array.isArray(field.nested_fields)) {
    next.nested_fields = field.nested_fields.map(forSidebar);
  }

  // A switch needs no width, so it sits on the label's line rather than taking
  // a row of its own below the helper text.
  if (field.type === "switcher") {
    next.inline_control = true;
  }

  const help = SIDEBAR_HELP[field.id];
  if (help) {
    next.subtitle = help;
    // The same sentence already sits under the label; leaving `desc` in place
    // would print it twice, once above the control and once below it.
    next.desc = undefined;
  }

  return next;
};

/**
 * Recast a schema field for a one-line summary row.
 *
 * Everything that would push the row onto a second line is stripped — the
 * inline description, the state label beside a switch — and the guidance moves
 * into the ⓘ tooltip instead.
 */
/**
 * Fields that trade a segmented control for a plain select on a summary row.
 *
 * A three-way button set wants ~300px; a summary row gives it 160, so it wraps
 * onto a second line and stops looking like the rows above it. A select spends
 * one line whatever the options are — which is what Status does directly above.
 *
 * Only the sidebar rendering changes. The schema still declares a button_set,
 * so the same field keeps its segmented form in the main column.
 */
const SUMMARY_AS_SELECT = new Set(["sale_status"]);

const forSummary = (field) => {
  const next = {
    ...field,
    // The one-line copy above beats the schema's longer prose in a 360px column.
    title_help: SIDEBAR_HELP[field.id] || field.title_help,
    subtitle: undefined,
    desc: undefined,
    text_on: undefined,
    text_off: undefined,
  };

  if (SUMMARY_AS_SELECT.has(field.id)) {
    next.type = "select";
  }

  if (Array.isArray(field.nested_fields)) {
    next.nested_fields = field.nested_fields.map(forSummary);
  }

  return next;
};

/**
 * Sidebar cards built from schema fields, one card per group.
 *
 * `taxonomies` marks the card as a taxonomy organiser: each field gets its own
 * sub-heading inside the one card, so a second taxonomy added later joins the
 * existing card rather than opening another one beside it.
 */
const SIDEBAR_CARDS = {
  domains: [
    {
      title: __("Landing page", "domain-for-sale"),
      ids: ["single_page_display", "landing_template", "landing_template_missing"],
      // Which page a domain gets is the same kind of decision the template's
      // Placement card holds — where the record is shown — so it reads with
      // Status rather than as the first of three cards under it. The Media and
      // Domain Organizer cards stay where they are: those are content, and
      // folding a media picker and a taxonomy box in would make the one card
      // that is meant to stay pinned taller than the screen it sticks to.
      inPublish: true,
    },
    // Media and Domain Organizer in one card. Both were a single control
    // under a card header that only restated the control's own label, so the
    // sidebar spent two panels and two headers on two fields. `taxonomyIds`
    // names the ones a term box draws, since those title themselves.
    {
      title: __("Media & organization", "domain-for-sale"),
      ids: ["domain_logo", "domain_categories"],
      taxonomyIds: ["domain_categories"],
      // In Publishing as well, leaving a domain with one card instead of a
      // stack of them. The card can now outgrow the screen it is pinned to, so
      // `.dfs-editor-sticky` gives it its own scroll region — see index.css.
      inPublish: true,
    },
  ],
  // Templates. Where a design is placed is a publishing decision — it belongs
  // beside Status and the shortcode that goes with it, not buried under the
  // content fields it has nothing to do with. `hint_only` on the schema side
  // keeps the explanation behind the ⓘ; printed under the label it is three
  // lines in a 360px column.
  domain: [
    {
      title: __("Placement", "domain-for-sale"),
      // The two page pickers come along: each only appears for one choice of
      // the first, and leaving them in the main column would put a control in
      // one place and the thing that reveals it in another.
      ids: ["dfs_apply_on", "single_page", "multi_page"],
      // The shortcode renders at the foot of this card — see the sidebar
      // cards below. It is the placement the control's first option names.
      shortcode: true,
      // Rendered inside the Publishing card rather than as a card of its own.
      // Where a design is placed, whether it is published, and the shortcode
      // that places it are one decision read top to bottom; as two stacked
      // cards they were two panels saying half of it each.
      inPublish: true,
    },
  ],
};

const STATUSES = [
  { value: "publish", label: __("Published", "domain-for-sale") },
  { value: "draft", label: __("Draft", "domain-for-sale") },
  { value: "pending", label: __("Pending", "domain-for-sale") },
  { value: "private", label: __("Private", "domain-for-sale") },
];

const STATUS_BADGE = {
  publish: "success",
  draft: "secondary",
  pending: "warning",
  private: "outline",
};

/**
 * Types whose post title is not something you write — it is a field you have
 * already filled in.
 *
 * A domain's title *is* its domain name. Asking for both produced two inputs
 * that had to be kept in sync by hand, and a domain whose heading disagreed
 * with the name it advertises. The value maps `type` → the option id that
 * stands in for the title; the editor hides its Title card and writes that
 * field's value as `post_title` on every save.
 */
const TITLE_FROM_FIELD = {
  domains: "domain_name",
};

/**
 * The control on the right of a summary row.
 *
 * Deliberately not an input: these read far more often than they are changed,
 * and four bordered form controls stacked down a 360px column turn a summary
 * you scan into a form you have to parse. It stays a quiet piece of text until
 * hovered, then behaves like the button it is.
 */
const summaryTriggerClass =
  "h-auto min-h-7 w-full justify-end gap-1 px-2 py-1 text-[13px] font-medium whitespace-normal";

/**
 * The ⓘ beside a summary label. Matches the one FieldLabel renders for
 * schema fields, so hand-written rows and generated ones explain themselves
 * alike.
 */
/**
 * Write text to the clipboard, falling back to the legacy path.
 *
 * `navigator.clipboard` is unavailable outside a secure context, and plenty of
 * WordPress installs are served over plain HTTP — so the copy button has to
 * keep working there rather than silently doing nothing.
 *
 * @returns {Promise<boolean>} whether the text was copied.
 */
async function writeToClipboard(text) {
  if (!text) return false;

  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      return true;
    }

    const textarea = document.createElement("textarea");
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand("copy");
    document.body.removeChild(textarea);
    return true;
  } catch {
    return false;
  }
}

/**
 * A labelled URL with an open-in-new-tab link and a copy button.
 *
 * The URL is held to one line — an address long enough to wrap would otherwise
 * push the copy button off the row it belongs to — with the full value on the
 * title attribute for anyone who needs to read the whole thing.
 */
function UrlRow({ label, url, copyLabel }) {
  const [copied, setCopied] = useState(false);
  const { toast } = useToast();

  if (!url) return null;

  const copy = async () => {
    if (await writeToClipboard(url)) {
      setCopied(true);
      setTimeout(() => setCopied(false), 1200);
      toast({
        title: __("Success", "domain-for-sale"),
        description: __("URL copied to clipboard!", "domain-for-sale"),
      });
      return;
    }

    toast({
      title: __("Error", "domain-for-sale"),
      description: __("Failed to copy URL", "domain-for-sale"),
      variant: "destructive",
    });
  };

  return (
    <div className="mt-4">
      <p className="m-0 mb-1 text-xs font-medium text-foreground">{label}</p>
      <div className="flex items-center gap-1">
        <a
          href={url}
          target="_blank"
          rel="noreferrer external"
          title={url}
          className="min-w-0 flex-1 truncate text-xs text-primary hover:underline"
        >
          {url.replace(/^https?:\/\//, "")}
        </a>
        <button
          type="button"
          onClick={copy}
          title={copyLabel || __("Copy link", "domain-for-sale")}
          aria-label={copyLabel || __("Copy link", "domain-for-sale")}
          className="inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
        >
          {copied ? (
            <Check className="size-3.5 text-green-600" />
          ) : (
            <Copy className="size-3.5" />
          )}
        </button>
      </div>
    </div>
  );
}

/**
 * Sub-header tab link.
 *
 * The active marker is a short bar under the tab's own text, 2px clear of it —
 * not a rule across the container. A full-width rule reads as the top edge of
 * the panel below, which is exactly what this strip is not: it selects which
 * panel you get.
 */
const tabLinkClass =
  "relative m-0 cursor-pointer border-0 bg-transparent p-0 pb-0.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground after:absolute after:-bottom-0.5 after:right-0 after:h-[1.5px] after:w-full after:rounded-full after:bg-foreground after:opacity-0 after:transition-all";
const tabLinkActive = "text-foreground after:opacity-100";

// Responsive preview widths for the device toggle (matches the classic editor).
const PREVIEW_DEVICES = [
  { key: "desktop", label: __("Desktop", "domain-for-sale"), icon: Monitor, width: "100%" },
  { key: "tablet", label: __("Tablet", "domain-for-sale"), icon: Tablet, width: "768px" },
  { key: "mobile", label: __("Mobile", "domain-for-sale"), icon: Smartphone, width: "390px" },
];

/** What the sidebar upsell lists. Free build only. */
const PRO_FEATURE_LIST = [
  __("Advanced Template Options", "domain-for-sale"),
  __("Assign Templates by Category or Domain", "domain-for-sale"),
  __("Bulk Edit Many Domains at Once", "domain-for-sale"),
  __("Receive Domain Bids", "domain-for-sale"),
  __("Escrow.com Payment Processing", "domain-for-sale"),
  __("View Transactions in Admin", "domain-for-sale"),
  __("Send Purchase Invitations", "domain-for-sale"),
  __("Dual Offer & Escrow Workflow", "domain-for-sale"),
  __("Export Offers As CSV", "domain-for-sale"),
  __("Bidder Email Verification", "domain-for-sale"),
  __("Google reCAPTCHA (v3 & v2)", "domain-for-sale"),
  __("70+ Customizations & More", "domain-for-sale"),
];

/**
 * Sidebar upsell. Sits at the foot of the sidebar column, below the record's
 * own cards — it is about the plugin rather than about this record, so it never
 * comes before the things being edited.
 */
function ProFeaturesSidebarCard() {
  const upgradeUrl = getUpgradeUrl();
  return (
    <SectionCard>
      <h4 className="m-0 mb-3 text-sm font-semibold text-foreground">
        {__("Additional Features in", "domain-for-sale")}{" "}
        <span className="text-primary">{__("PRO", "domain-for-sale")}</span>
      </h4>
      <p className="m-0 mb-3 text-sm text-muted-foreground">
        {__("Here are some additional features available in Pro!", "domain-for-sale")}
      </p>
      <ul className="m-0 mb-4 list-none space-y-2 p-0">
        {PRO_FEATURE_LIST.map((feature) => (
          <li key={feature} className="flex items-center gap-2 text-sm text-foreground">
            <Check className="size-4 shrink-0 text-green-500" aria-hidden="true" />
            {feature}
          </li>
        ))}
      </ul>
      <Button asChild className="w-full">
        <a href={upgradeUrl} target="_blank" rel="noreferrer">
          {__("Upgrade to Pro Now", "domain-for-sale")} 🚀
        </a>
      </Button>
    </SectionCard>
  );
}

/**
 * Skeleton loading state for the editor (same shimmer system as the Dashboard).
 *
 * Traced from the real editor below rather than drawn to look busy: identity
 * block and actions on one row, the record's views as a tab strip under it,
 * then the form beside the 360px sidebar. It used to draw a 220px nav rail down
 * the left — a shape the editor stopped having when the tabs moved into the
 * sub-header and the sidebar moved to the right, so every field on the page
 * jumped sideways the moment the real thing painted.
 *
 * The measures are the same values, not approximations of them: same outer
 * padding, same max width, same `gap-[30px]` grid, same breakpoint. Anything
 * copied by eye drifts the next time one of them is tuned.
 *
 * @param {string} [type] Post type being loaded. Only decides whether the
 *   header is the two-line variant (a kicker over the title) or the compact
 *   single-line one, matching `useOriginalHeader` below.
 */
function EditorSkeleton({ type }) {
  const twoLineHeader = type === "listing" || type === "domain";

  return (
    <div className="px-4 pt-4 pb-14 sm:px-6 sm:pt-6">
      <div className="mx-auto w-full max-w-[1350px] min-[1920px]:max-w-[1600px]">
        {/* Sub-header: back, identity, tabs — actions opposite. */}
        <div className="mb-[30px] flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0 flex-1">
            <div className="flex min-w-0 items-center gap-3">
              <Skeleton className="size-9 shrink-0 rounded-md" />
              <div className="min-w-0 space-y-1.5">
                {twoLineHeader && <Skeleton className="h-3 w-24" />}
                <Skeleton className="h-6 w-56" />
              </div>
            </div>

            {/* The tab strip, at the size and spacing the real one uses. */}
            <ul className="m-0 mt-5 flex list-none flex-wrap items-center gap-3.5 p-0 max-md:border-b max-md:pb-2">
              {["w-28", "w-24", "w-20"].map((w, i) => (
                <li key={i} className="m-0 p-0">
                  <Skeleton className={cn("h-3", w)} />
                </li>
              ))}
            </ul>
          </div>

          <Skeleton className="h-8 w-36 shrink-0 rounded-md" />
        </div>

        {/* Form beside the sidebar, on the same grid and breakpoint. */}
        <div className="grid items-start gap-[30px] min-[1360px]:grid-cols-[minmax(0,1fr)_360px]">
          <div className="min-w-0 space-y-6">
            <Card className="gap-0 p-5 shadow-sm">
              <div className="grid gap-1.5">
                <Skeleton className="h-3 w-16" />
                <Skeleton className="h-9 w-full rounded-md" />
              </div>
            </Card>

            <Card className="gap-0 p-5 shadow-sm">
              <div className="flex flex-col gap-6">
                {Array.from({ length: 6 }).map((_, i) => (
                  <div key={i} className="grid gap-2 sm:grid-cols-[200px_1fr] sm:items-center">
                    <Skeleton className="h-3 w-32" />
                    <Skeleton className="h-9 w-full max-w-md rounded-md" />
                  </div>
                ))}
              </div>
            </Card>
          </div>

          {/* Sidebar. Below the breakpoint it flows into as many columns as
              fit, exactly as the real aside does — a fixed single stack here
              would be a second layout the editor never uses. */}
          <aside className="grid items-start gap-5 grid-cols-[repeat(auto-fit,minmax(300px,1fr))] min-[1360px]:block min-[1360px]:space-y-5">
            {/* Publishing, in the shape it now has: two full-width preview
                buttons, the Status row, then a ruled block per thing folded
                into it — placement, the shortcode, the placeholder button —
                and the actions across the foot. The old two generic cards of
                label/value rows described a sidebar the editor stopped
                having, so the page rearranged itself as it painted. */}
            <Card className="gap-0 p-0 shadow-sm">
              <div className="flex flex-col gap-4 p-5">
                <Skeleton className="h-9 w-full rounded-md" />
                <Skeleton className="h-9 w-full rounded-md" />

                <div className="flex items-center justify-between gap-3">
                  <Skeleton className="h-3 w-16" />
                  <Skeleton className="h-3 w-20" />
                </div>

                {/* Placement: a label over its select. */}
                <div className="flex flex-col gap-2 border-t pt-4">
                  <Skeleton className="h-3 w-36" />
                  <Skeleton className="h-9 w-full rounded-md" />
                </div>

                {/* Shortcode: the two-line caption, then the code box with its
                    copy button beside it. */}
                <div className="flex flex-col gap-2 border-t pt-4">
                  <Skeleton className="h-3 w-full" />
                  <Skeleton className="h-3 w-2/3" />
                  <div className="flex items-center gap-1.5">
                    <Skeleton className="h-8 flex-1 rounded-md" />
                    <Skeleton className="size-8 shrink-0 rounded-md" />
                  </div>
                </div>

                <div className="border-t pt-4">
                  <Skeleton className="h-9 w-full rounded-md" />
                </div>

                {/* A domain's logo and its categories, which live in this card
                    too — a thumbnail beside its button, then a term box under
                    its own heading. */}
                {type === "domains" && (
                  <>
                    <div className="flex flex-col gap-2 border-t pt-4">
                      <Skeleton className="h-3 w-24" />
                      <Skeleton className="h-3 w-full" />
                      <div className="flex items-center gap-3">
                        <Skeleton className="size-20 rounded-md" />
                        <Skeleton className="h-9 w-32 rounded-md" />
                      </div>
                    </div>
                    <div className="flex flex-col gap-3 border-t pt-4">
                      <Skeleton className="h-3 w-20" />
                      <Skeleton className="h-9 w-full rounded-md" />
                    </div>
                  </>
                )}
              </div>

              {/* Move to Trash opposite Reset and Update, below the rule the
                  real card draws with a Separator. */}
              <div className="border-t px-5 py-4">
                <div className="flex items-center justify-between gap-3">
                  <Skeleton className="h-3 w-24" />
                  <div className="flex items-center gap-2">
                    <Skeleton className="h-8 w-16 rounded-md" />
                    <Skeleton className="h-8 w-20 rounded-md" />
                  </div>
                </div>
              </div>
            </Card>

          </aside>
        </div>
      </div>
    </div>
  );
}

/**
 * @param {boolean} [preview=true] Whether this type has a front end worth
 *   previewing. A domain record has none of its own — it is rendered by
 *   whichever template selects it — so the preview pane, the floating toggle
 *   and the "Open preview in new tab" link are all suppressed for it.
 */
export default function PostEditor({ type, typeRoute, label, preview = true }) {
  const { id: idParam } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  // Values carried from the "Add Domain" dialog on the list page (new only).
  const prefill = location.state?.prefill;
  const { toast } = useToast();
  const isNew = !idParam || idParam === "new";

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  // Field the server refused this save over, e.g. { domain_name: "…required." }.
  const [fieldErrors, setFieldErrors] = useState({});
  const [error, setError] = useState(false);

  const [postId, setPostId] = useState(isNew ? null : Number(idParam));
  const [title, setTitle] = useState("");
  const [status, setStatus] = useState("publish");
  // The post_name. Only meaningful for types reachable at their own permalink;
  // a domain record is rendered by a template and has no URL to name.
  const [slug, setSlug] = useState("");
  const [schema, setSchema] = useState(null);
  const [layouts, setLayouts] = useState({});
  const [options, setOptions] = useState({});
  const [shortcode, setShortcode] = useState("");
  const [previewUrl, setPreviewUrl] = useState("");
  // The public page this post is reachable at. For a domain that is the
  // template rendering it, so it stays empty until one points here.
  const [pageUrl, setPageUrl] = useState("");
  const [statusOpen, setStatusOpen] = useState(false);
  const [showPreview, setShowPreview] = useState(false);
  const [previewDevice, setPreviewDevice] = useState("desktop");
  const [previewKey, setPreviewKey] = useState(0);
  const [copied, setCopied] = useState(false);
  const [dirty, setDirty] = useState(false);
  // The values Reset restores: whatever was last loaded from, or written to,
  // the server. Held in a ref because nothing renders from it directly — it is
  // only read when the user asks to discard their edits.
  const baseline = useRef({
    title: "",
    status: "publish",
    slug: "",
    layouts: {},
    options: {},
  });

  const rememberBaseline = (next) => {
    baseline.current = next;
  };

  // The option that doubles as this type's post title, if it has one (a domain
  // is titled by its domain name). When set, the Title card is suppressed and
  // this field's value is what gets saved as the title.
  const titleField = TITLE_FROM_FIELD[type];
  const effectiveTitle = titleField ? String(options[titleField] || "") : title;
  // What the sub-header shows. Falls back to the stored title so a domain
  // saved before its name was required still names itself.
  const pageTitle = effectiveTitle || title;

  // The domain's own address on the internet, as opposed to the page on this
  // site that advertises it. Always knowable — a domain record cannot be saved
  // without a name — so "View Domain" works even for a domain no template
  // renders yet, which is the case that previously offered no link at all.
  const domainUrl = (() => {
    const name = String(options.domain_name || "").trim();
    if (!name) return "";
    return /^https?:\/\//i.test(name) ? name : `https://${name}`;
  })();

  // Only domains are created through the dialog; it asks for the domain name,
  // which is the one field a domain cannot be saved without. Templates and
  // listings open a blank form directly.
  const usesAddDialog = type === "domains";
  const [addOpen, setAddOpen] = useState(false);

  // Which extra panel is open instead of the schema tabs: "offers", or null for
  // the form. Named rather than boolean so Pro's Bids view slots in beside it
  // without changing how the strip is driven.
  const [panel, setPanel] = useState(null);

  useEffect(() => {
    const headers = { "X-WP-Nonce": dfs.nonce };
    const url = isNew ? `${dfs.restUrl}/schema/${type}` : `${dfs.restUrl}/posts/${type}/${idParam}`;
    fetch(url, { headers })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        if (isNew) {
          setSchema(d);
          setLayouts(d.layouts.defaults || {});
          setOptions(d.options.defaults || {});
          rememberBaseline({
            title: "",
            status: "publish",
            slug: "",
            layouts: d.layouts.defaults || {},
            options: d.options.defaults || {},
          });
        } else {
          setSchema(d.schema);
          setPostId(d.post.id);
          setTitle(d.post.title || "");
          setStatus(d.post.status === "trash" ? "draft" : d.post.status || "draft");
          setSlug(d.post.slug || "");
          setLayouts(d.values.layouts || {});
          setOptions(d.values.options || {});
          setShortcode(d.shortcode || "");
          setPreviewUrl(d.preview_url || "");
          setPageUrl(d.page_url || "");
          rememberBaseline({
            title: d.post.title || "",
            status: d.post.status === "trash" ? "draft" : d.post.status || "draft",
            slug: d.post.slug || "",
            layouts: d.values.layouts || {},
            options: d.values.options || {},
          });
        }

        setLoading(false);
      })
      .catch(() => {
        setError(true);
        setLoading(false);
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [type, idParam]);

  // Seed / re-seed the new-domain form whenever we land on the "new" route —
  // including repeat clicks of "Add New" while already here, which don't
  // remount the component (so the fetch effect above won't re-run). Resets to a
  // clean draft and applies any values passed from the Add Domain dialog.
  useEffect(() => {
    if (!isNew || !schema) return;
    setPostId(null);
    setStatus("publish");
    setSlug("");
    setShortcode("");
    setPreviewUrl("");
    setPageUrl("");
    setShowPreview(false);
    const seededLayouts = schema.layouts.defaults || {};
    const seededOptions = {
      ...(schema.options.defaults || {}),
      ...(prefill?.domain_name ? { domain_name: prefill.domain_name } : {}),
      ...(prefill?.asking_price ? { asking_price: prefill.asking_price } : {}),
    };

    // Only types that write their own title seed one here. A domain's comes
    // from `domain_name` in the options above, which the dialog has already
    // prefilled — nothing to carry separately.
    const seededTitle = titleField ? "" : prefill?.title || "";

    setLayouts(seededLayouts);
    setTitle(seededTitle);
    setOptions(seededOptions);
    setDirty(!!prefill);

    // Reset on an unsaved post returns to the blank draft, prefill included —
    // that is the state this form started in.
    rememberBaseline({
      title: seededTitle,
      status: "publish",
      slug: "",
      layouts: seededLayouts,
      options: seededOptions,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [location.key, schema]);

  // Open the Offers tab directly when navigated here from the Domains table's
  // "N Offers" link (passes location.state.openOffers). Keyed to location.key
  // so it only triggers on a fresh navigation, not on later in-editor tab clicks.
  useEffect(() => {
    if (location.state?.openOffers && type === "domains" && !isNew) {
      setPanel("offers");
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [location.key]);

  const optionTabs = useMemo(() => (schema ? schema.options.schema || [] : []), [schema]);

  // Which options tab was last open, remembered per post type across visits.
  // Declared here rather than with the other state because it resolves against
  // the loaded schema's tab ids — which do not exist until the fetch lands.
  const optionTabIds = useMemo(
    () => optionTabs.map((tab, i) => String(tab.id ?? i)),
    [optionTabs],
  );
  const [activeTab, selectTab] = usePersistentTab(
    `dfs_active_tab_${type}`,
    optionTabIds,
    // A brand new record opens at the start: there is nothing to come back to,
    // and the first tab is where its required fields are.
    { restore: !isNew },
  );

  // Layout-chooser fields from the layouts schema, minus the decorative branding
  // banner. Present for listings ("Choose Layout" → listing_layout_preset); empty
  // for domains (their template chooser now lives in Content Options), so the
  // card below simply doesn't render there.
  const layoutChooser = useMemo(() => {
    if (!schema) return [];
    const out = [];
    (schema.layouts.schema || []).forEach((sec) => {
      (sec.fields || []).forEach((f) => {
        if (f.type !== "metabox_branding") out.push(f);
      });
    });
    return out;
  }, [schema]);

  // A remembered tab that no longer exists needs no cleanup here: the strip is
  // remembered by id, so one that has left the schema simply does not resolve
  // and the first tab opens.

  // Every field on every tab, flattened.
  //
  // Recursive on purpose: a tab's `fields` may hold section wrappers rather
  // than controls — the template schema nests Sale Content three levels down
  // inside Page Options → Content Options — so a single-level flatten finds
  // nothing there and anything keyed off this list silently renders empty.
  const allOptionFields = useMemo(() => {
    // The containers a field can hide inside. A tab's `fields` may hold a
    // `section_tab`, whose own `tabs` each carry the real controls — the
    // template schema nests Sale Content that way — so walking `fields` alone
    // finds nothing and anything keyed off this list renders empty.
    const CONTAINERS = ["fields", "nested_fields", "tabs", "subs"];

    const walk = (nodes) =>
      (nodes || []).flatMap((node) =>
        node && typeof node === "object"
          ? [node, ...CONTAINERS.flatMap((key) => walk(node[key]))]
          : [],
      );

    return walk(optionTabs.flatMap((tab) => tab.fields || []));
  }, [optionTabs]);

  const publishFields = PUBLISH_CARD_FIELDS[type] || { summary: [], cards: [] };
  const sidebarCards = SIDEBAR_CARDS[type] || [];
  // Cards folded into the Publishing card, and the ones that stay panels of
  // their own. `ids` from both are still collected below — where a card renders
  // does not change which fields it owns.
  const publishMergedCards = sidebarCards.filter((c) => c.inPublish);
  const standaloneCards = sidebarCards.filter((c) => !c.inPublish);

  const sidebarFieldIds = useMemo(
    () => [
      ...publishFields.summary,
      ...publishFields.cards,
      ...sidebarCards.flatMap((card) => card.ids),
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [type],
  );

  /**
   * The main column's fields, minus anything the sidebar has taken.
   *
   * Recursive, because a top-level filter only finds what a domain's schema
   * happens to put at the top level. A template's fields live inside a
   * `section_tab` — Content Options, Style Options, Typography — so a shallow
   * check never saw `dfs_apply_on` at all and the placement control rendered in
   * both columns at once.
   */
  const withoutSidebarFields = (fields = []) =>
    fields
      .filter((f) => !sidebarFieldIds.includes(f.id))
      .map((f) => {
        const next = { ...f };

        if (Array.isArray(f.fields)) next.fields = withoutSidebarFields(f.fields);
        if (Array.isArray(f.nested_fields)) {
          next.nested_fields = withoutSidebarFields(f.nested_fields);
        }
        if (Array.isArray(f.tabs)) {
          next.tabs = f.tabs.map((tab) => ({
            ...tab,
            fields: withoutSidebarFields(tab.fields || []),
          }));
        }

        return next;
      });

  /**
   * Schema entries for a list of ids, in the order given, skipping any absent.
   * `recast` decides which sidebar treatment they get.
   */
  const fieldsById = (ids, recast = forSidebar) =>
    ids
      .map((id) => allOptionFields.find((f) => f.id === id))
      .filter(Boolean)
      .map(recast);

  // Featured and Sale status — both fit a label/value row, in the order
  // PUBLISH_CARD_FIELDS lists them.
  const summaryRowFields = fieldsById(publishFields.summary, forSummary);
  // Cards for controls too big for a summary row. Empty for domains
  // today — Sale status moved up into the summary list.
  const publishSectionFields = fieldsById(publishFields.cards);

  // Reference list for the sidebar. Sourced from the field that declares the
  // tokens rather than a second hard-coded list, so the menu above the editor
  // and the reference here can never disagree.
  //
  // A field may opt out with `placeholder_reference: false`: its own menu still
  // offers the tokens, but it does not put a reference card in the sidebar.
  // That is how the domain editor keeps the picker on its Description without
  // the card — the tokens belong to the template that renders the domain, and
  // the full list only earns its space on the screen that writes that copy.
  const placeholderOwner = useMemo(
    () =>
      allOptionFields.find(
        (f) =>
          Array.isArray(f.placeholders) &&
          f.placeholders.length > 0 &&
          f.placeholder_reference !== false,
      ),
    [allOptionFields],
  );

  const placeholderList = placeholderOwner?.placeholders || [];
  // Which fields accept the tokens. Comes from the schema rather than a copy
  // kept here, so the sentence cannot outlive a change to the supported set.
  const placeholderFields = placeholderOwner?.placeholder_fields || [];

  const setOptionField = (id, val) => {
    setOptions((p) => ({ ...p, [id]: val }));
    setDirty(true);
    // Clear as soon as the user touches the field the save complained about;
    // leaving it up while they type reads as the fix not having worked.
    setFieldErrors((prev) => (prev[id] ? { ...prev, [id]: undefined } : prev));
  };
  // Layout fields persist to the layouts meta blob (separate from options).
  const setLayoutField = (id, val) => {
    setLayouts((p) => ({ ...p, [id]: val }));
    setDirty(true);
  };
  const onTitleChange = (val) => {
    setTitle(val);
    setDirty(true);
  };
  const onStatusChange = (val) => {
    setStatus(val);
    setDirty(true);
  };
  // Kept to the characters WordPress would keep anyway, so the field never
  // shows a slug the server is about to rewrite behind the user's back.
  const onSlugChange = (val) => {
    setSlug(
      String(val)
        .toLowerCase()
        .replace(/[^a-z0-9\-_]+/g, "-")
        .replace(/-{2,}/g, "-"),
    );
    setDirty(true);
  };

  const save = () => {
    setSaving(true);
    // `effectiveTitle`, not `title`: a domain has no title input — its name is
    // its title — so the value the server stores has to come from that field.
    const body = JSON.stringify({
      title: effectiveTitle,
      status,
      slug,
      layouts,
      options,
    });
    // Decide create-vs-update by whether a post already exists, not by the route:
    // previewing a brand-new domain creates a draft (see updatePreview) while the
    // URL is still ".../new", and that draft must be updated, not duplicated.
    const req = !postId
      ? fetch(`${dfs.restUrl}/posts/${type}`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
          body,
        })
      : fetch(`${dfs.restUrl}/posts/${type}/${postId}`, {
          method: "PUT",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
          body,
        });
    setFieldErrors({});
    req
      .then(async (r) => {
        if (!r.ok) {
          // The server explains rejections it can describe — a missing domain
          // name, a duplicate, an unselected domain. Showing "Failed to save."
          // over the top of that would hide the only thing that tells the user
          // what to change.
          const body = await r.json().catch(() => null);

          if (body?.field) {
            setFieldErrors({ [body.field]: body.message });

            // Jump to the tab that actually contains the field, otherwise the
            // message sits on a panel the user cannot see.
            const tabIndex = optionTabs.findIndex((tab) =>
              (tab.fields || []).some((f) => f.id === body.field),
            );
            if (tabIndex >= 0) selectTab(tabIndex);
          }

          throw new Error(body?.message || "");
        }
        return r.json();
      })
      .then((d) => {
        toast({
          title: __("Success", "domain-for-sale"),
          description: updatedMessage(recordLabel(type, label)),
        });
        // Persisted — clear the unsaved-changes flag and reload the live preview
        // so it reflects the just-saved data.
        setDirty(false);
        // WordPress dedupes slugs on write ("about" → "about-2"), and a post
        // saved without one is named after its title. Either way the server
        // decides, so the field shows what it decided rather than what was
        // asked for — and Reset returns to that too.
        const savedSlug = d.slug !== undefined ? d.slug : slug;
        setSlug(savedSlug);
        if (titleField) setTitle(effectiveTitle);
        // What Reset now returns to: these values are what the server holds.
        rememberBaseline({
          title: effectiveTitle,
          status,
          slug: savedSlug,
          layouts,
          options,
        });
        if (d.id) setPostId(d.id);
        if (d.page_url !== undefined) setPageUrl(d.page_url);
        setPreviewKey((k) => k + 1);
        // Reflect the saved post in the URL whenever we're still on the "new"
        // route (true for a first save, and for saving a preview-created draft).
        if (isNew && d.id) navigate(`/${typeRoute}/${d.id}`, { replace: true });
      })
      .catch((err) =>
        toast({
          title: __("Error", "domain-for-sale"),
          description: err?.message || __("Failed to save.", "domain-for-sale"),
          variant: "destructive",
        })
      )
      .finally(() => setSaving(false));
  };

  /**
   * Discard unsaved edits and return to the last saved state.
   *
   * Purely local — nothing is written, so a mis-click costs nothing on the
   * server. The preview pane is re-keyed so it stops showing values that no
   * longer exist in the form.
   */
  const reset = () => {
    const { title: t, status: st, slug: sl, layouts: l, options: o } = baseline.current;

    setTitle(t);
    setStatus(st);
    setSlug(sl);
    setLayouts(l);
    setOptions(o);
    setFieldErrors({});
    setDirty(false);
    setPreviewKey((k) => k + 1);

    toast({
      title: __("Reset", "domain-for-sale"),
      description: isNew
        ? __("The form has been cleared.", "domain-for-sale")
        : __("Unsaved changes discarded.", "domain-for-sale"),
    });
  };

  // The Page Options tab edits the layout_01/02/03 template, so the preview is
  // pinned to that view while it is open. Without this, a domain set to "Use
  // global single page" would preview the global page and appear to ignore
  // every field being edited. The server reads this as dfs_preview_view.
  const activeTabId = (optionTabs[activeTab] || {}).id || "";
  const previewView =
    !panel && /page[-_]?option/i.test(activeTabId) ? "template" : "";

  const resolvedTheme = useResolvedTheme();

  // Clean-frontend preview URL: dfs_preview=1 strips theme header/footer + admin bar.
  //
  // `dfs_theme` carries the admin's colour scheme into the iframe. The theme is
  // a `.dark` class on the admin document's <html>, and the preview is a
  // separate document, so the class cannot cascade in — the scheme has to
  // travel in the URL and be re-applied server-side (see Frontend::
  // preview_dark_theme). "system" is resolved here so the two documents cannot
  // disagree about what the OS said.
  const previewSrc = previewUrl
    ? `${previewUrl}${previewUrl.includes("?") ? "&" : "?"}dfs_preview=1` +
      (previewView ? `&dfs_preview_view=${previewView}` : "") +
      `&dfs_theme=${resolvedTheme}`
    : "";

  const [previewing, setPreviewing] = useState(false);

  // Smoothly scroll the editor back to the top so the preview pane is in view.
  const scrollToTop = () => {
    try {
      window.scrollTo({ top: 0, behavior: "smooth" });
      document.scrollingElement?.scrollTo?.({ top: 0, behavior: "smooth" });
    } catch {
      window.scrollTo(0, 0);
    }
  };

  // Floating preview button. Pushes the CURRENT (unsaved) editor state to a
  // non-persisting preview transient, then re-renders the iframe so the preview
  // reflects the latest edits. This never publishes — separate from save().
  const updatePreview = async () => {
    setPreviewing(true);
    setShowPreview(true);
    try {
      let id = postId;
      let url = previewUrl;

      // Brand-new domain that was never saved: create a DRAFT so it has an id +
      // previewable URL. Forced to "draft" — previewing must never publish. The
      // chosen status is only applied later when the user explicitly saves.
      if (!id) {
        const res = await fetch(`${dfs.restUrl}/posts/${type}`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
          // Flags this as the throwaway draft backing the preview pane, so the
          // server does not enforce required fields on a post the user has not
          // finished filling in yet.
          body: JSON.stringify({
            title: effectiveTitle,
            status: "draft",
            layouts,
            options,
            preview_draft: true,
          }),
        });
        if (!res.ok) throw new Error();
        const created = await res.json();
        id = created.id;
        url = created.preview_url || "";
        setPostId(id);
        setPreviewUrl(url);
        // The draft now exists and WordPress has named it; show that name
        // rather than leaving the URL Slug row blank on a post that has one.
        if (created.slug) setSlug(created.slug);
        if (created.shortcode) setShortcode(created.shortcode);
        setPageUrl(created.page_url || "");
      }

      // Stash the current (possibly unsaved) editor state for the iframe to render.
      const res = await fetch(`${dfs.restUrl}/posts/${type}/${id}/preview`, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
        body: JSON.stringify({ layouts, options }),
      });
      if (!res.ok) throw new Error();

      // Re-render the iframe with the just-stored state, then scroll up.
      setPreviewKey((k) => k + 1);
      setDirty(false);
      scrollToTop();
    } catch {
      setShowPreview(false);
      toast({ title: __("Error", "domain-for-sale"), description: __("Failed to update preview.", "domain-for-sale"), variant: "destructive" });
    } finally {
      setPreviewing(false);
    }
  };

  // Switching the selected domain changes everything the page renders — the
  // headline, price, sale copy, offers, related domains — so the preview is
  // re-pushed as soon as the choice is made rather than waiting for the user
  // to press "Update Preview" or save the template.
  //
  // Only while the pane is already open and the template has an id: pushing a
  // preview for an unsaved template would silently create a draft, which is
  // fine as a deliberate button press but not as a side effect of a dropdown.
  const previewedDomain = useRef(undefined);
  useEffect(() => {
    if (loading) return;

    const current = String(options?.selected_domain ?? "");

    // First settled value after load is the baseline, not a change.
    if (previewedDomain.current === undefined) {
      previewedDomain.current = current;
      return;
    }
    if (previewedDomain.current === current) return;

    previewedDomain.current = current;

    if (showPreview && postId) {
      updatePreview();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [loading, options?.selected_domain, showPreview, postId]);

  const handlePreviewClick = () => {
    if (showPreview && !dirty) {
      setShowPreview(false);
    } else {
      updatePreview();
    }
  };

  const copyShortcode = async () => {
    if (!shortcode) return;

    if (await writeToClipboard(shortcode)) {
      setCopied(true);
      setTimeout(() => setCopied(false), 1200);
      toast({ title: __("Success", "domain-for-sale"), description: __("Shortcode copied to clipboard!", "domain-for-sale") });
      return;
    }

    toast({ title: __("Error", "domain-for-sale"), description: __("Failed to copy shortcode", "domain-for-sale"), variant: "destructive" });
  };

  const trash = () => {
    if (!postId) return;
    fetch(`${dfs.restUrl}/posts/${type}/${postId}`, {
      method: "DELETE",
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then(() => {
        toast({
          title: __("Success", "domain-for-sale"),
          description: sprintf(
            /* translators: %s: the kind of record trashed, e.g. "Template". */
            __("%s moved to Trash.", "domain-for-sale"),
            recordLabel(type, label),
          ),
        });
        navigate(`/${typeRoute}`);
      })
      .catch(() =>
        toast({ title: __("Error", "domain-for-sale"), description: __("Failed to trash.", "domain-for-sale"), variant: "destructive" })
      );
  };

  if (loading) {
    return <EditorSkeleton type={type} />;
  }
  if (error || !schema) {
    return (
      <div className="mx-auto w-full max-w-[1350px] px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1600px]">
        <Card className="border-destructive/30 bg-destructive/5 p-6 text-sm text-destructive">
          {__("Failed to load. Please refresh.", "domain-for-sale")}
        </Card>
      </div>
    );
  }

  const activeOptTab = optionTabs[activeTab] || optionTabs[0];

  // Views of the record that live beside the schema tabs. Domain records only
  // (offers are keyed by domain name, so they belong to the domain rather than
  // to a template) and only once saved, since a domain that has not been saved
  // cannot have received anything yet.
  const extraPanels =
    type === "domains" && !isNew
      ? [{ key: "offers", label: __("Offers", "domain-for-sale") }]
      : [];

  // A tab strip with one tab in it is just a label.
  const showTabBar = optionTabs.length + extraPanels.length > 1;

  // Templates and Listing keep the editor's original identity block — a boxed
  // back button beside an "EDIT <TYPE>" kicker over the title. The compact
  // single-line variant came in with the Domain editor's redesign and stays
  // scoped to it.
  const useOriginalHeader = type === "listing" || type === "domain";

  // Types reached by a shortcode rather than by a URL of their own. Their
  // Publishing card shows the shortcode to paste where the URL Slug row would
  // otherwise sit, and the standalone shortcode card lower down is dropped —
  // one place to find it, not two.
  const shortcodeInPublish = type === "domain" || type === "listing";

  // Whether the Publishing card renders the shortcode itself. Everything that
  // has one shows it there now; the template is the exception, because its
  // Placement card — folded into Publishing above — already ends with it,
  // beside the choice that decides where the design is placed. Rendering it
  // again below would print the same shortcode twice in one card.
  const shortcodeInPublishBody = !publishMergedCards.some((c) => c.shortcode);

  return (
    // The editor is centred inside a fixed measure rather than filling the
    // window: past ~1350px the form column keeps growing while the fields in it
    // do not, and the label/control pairs drift apart until they stop reading as
    // pairs. Wide screens get a wider measure, not an unbounded one.
    <div className="px-4 pt-4 pb-14">
      <div className="mx-auto w-full max-w-[1350px] min-[1920px]:max-w-[1600px]">
      {/* Sub-header. Record identity on one line — back, name, id, status —
          with the views of that record as a tab strip underneath and the
          record-level actions opposite. Local to the editor: the list screens
          have no single record to name, so they keep their own headers. */}
      <div className="mb-[30px] flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 flex-1">
          {useOriginalHeader ? (
            <div className="flex min-w-0 items-center gap-3">
              <Button
                variant="outline"
                size="icon"
                className="shrink-0"
                onClick={() => navigate(`/${typeRoute}`)}
                title={__("Back", "domain-for-sale")}
                aria-label={__("Back", "domain-for-sale")}
              >
                <ArrowLeft />
              </Button>
              <div className="min-w-0">
                <p className="m-0 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  {isNew
                    ? sprintf(__("New %s", "domain-for-sale"), label)
                    : sprintf(__("Edit %s", "domain-for-sale"), label)}
                </p>
                <div className="flex items-center gap-2">
                  <h1 className="m-0 truncate text-lg font-semibold text-foreground">
                    {pageTitle || sprintf(__("Untitled %s", "domain-for-sale"), label)}
                  </h1>
                  {!isNew && (
                    <Badge
                      variant={STATUS_BADGE[status] || "secondary"}
                      className="shrink-0 capitalize"
                    >
                      {status}
                    </Badge>
                  )}
                </div>
              </div>
            </div>
          ) : (
          <div className="mb-1.5 flex min-w-0 items-center">
            <button
              type="button"
              onClick={() => navigate(`/${typeRoute}`)}
              title={__("Back", "domain-for-sale")}
              aria-label={__("Back", "domain-for-sale")}
              className="mr-1 inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-foreground transition-colors hover:bg-accent"
            >
              <ArrowLeft className="size-4" />
            </button>
            <h1 className="m-0 mr-3 max-w-[700px] truncate text-sm font-semibold text-foreground">
              {pageTitle || sprintf(__("Untitled %s", "domain-for-sale"), label)}
            </h1>
            {!isNew && postId && (
              <span className="mr-3 shrink-0 text-xs font-medium text-foreground">
                #{postId}
              </span>
            )}
            <Badge
              variant={STATUS_BADGE[status] || "secondary"}
              className="shrink-0 capitalize"
            >
              {isNew ? __("New", "domain-for-sale") : status}
            </Badge>
          </div>
          )}

          {/* Views of this record. Underline marks the active one — a filled
              pill here would compete with the nav above it. Hidden when there
              is only one view to offer.

              The strip carries no rule of its own on desktop: a line spanning
              the container would read as the top edge of the panel below.
              Below 768px, where the tabs wrap onto several rows, it takes one
              — there the rule is what tells you where the wrapped strip ends
              and the page begins. */}
          {/* Listing is absent here on purpose: its tabs render inside the
              options card instead (see below), the way Page Options →
              Content/Style/Typography does on the template editor. */}
          {showTabBar && type !== "listing" && (
            <ul className="m-0 flex list-none flex-wrap items-center gap-3.5 p-0 max-md:mt-5 max-md:border-b max-md:pb-2">
              {optionTabs.map((tab, i) => (
                <li key={tab.id || i} className="m-0 p-0">
                  <button
                    type="button"
                    onClick={() => {
                      setPanel(null);
                      selectTab(i);
                    }}
                    className={cn(tabLinkClass, !panel && i === activeTab && tabLinkActive)}
                  >
                    {tab.title}
                  </button>
                </li>
              ))}
              {extraPanels.map((p) => (
                <li key={p.key} className="m-0 p-0">
                  <button
                    type="button"
                    onClick={() => setPanel(p.key)}
                    className={cn(tabLinkClass, panel === p.key && tabLinkActive)}
                  >
                    {p.label}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        {/* One button, not a menu. Creating the next record is the only thing
            you reach for often enough from here to deserve the corner; the rest
            of what a menu would have held is already reachable in place —
            Preview from the floating button, the public URL from the slug row,
            and Move to Trash beside the save actions it belongs with. */}
        <div className="flex shrink-0 items-center gap-2">
          <Button
            size="sm"
            onClick={() => (usesAddDialog ? setAddOpen(true) : navigate(`/${typeRoute}/new`))}
          >
            <Plus />
            {sprintf(__("Add New %s", "domain-for-sale"), label)}
          </Button>
        </div>
      </div>

      {/* Live preview pane (top, device-framed) */}
      {preview && showPreview && previewUrl && (
        <Card className="mb-5 overflow-hidden p-0 shadow-sm animate-in fade-in-0 slide-in-from-top-2 duration-300">
          <div className="flex items-center gap-2 border-b bg-muted/40 px-3 py-2">
            <div className="flex items-center gap-1.5">
              <span className="size-3 rounded-full bg-red-400" />
              <span className="size-3 rounded-full bg-amber-400" />
              <span className="size-3 rounded-full bg-green-400" />
            </div>
            {/* Icon-sized, but the same segmented control as everywhere else:
                one choice out of a short list. */}
            <ButtonGroup role="radiogroup" aria-label={__("Preview width", "domain-for-sale")} className="mx-auto">
              {PREVIEW_DEVICES.map((d) => {
                const Icon = d.icon;
                const active = previewDevice === d.key;
                return (
                  <ButtonGroupItem
                    key={d.key}
                    size="icon"
                    role="radio"
                    aria-checked={active}
                    selected={active}
                    onClick={() => setPreviewDevice(d.key)}
                    title={d.label}
                  >
                    <Icon className="size-4" />
                  </ButtonGroupItem>
                );
              })}
            </ButtonGroup>
            <div className="flex items-center gap-1">
              <Button
                type="button"
                variant="ghost"
                size="icon"
                className="size-7"
                title={__("Refresh preview", "domain-for-sale")}
                onClick={updatePreview}
                disabled={previewing}
              >
                <RefreshCw className={cn("size-4", previewing && "animate-spin")} />
              </Button>
              <Button asChild variant="ghost" size="icon" className="size-7" title={__("Open in new tab", "domain-for-sale")}>
                <a href={previewSrc} target="_blank" rel="noreferrer">
                  <ExternalLink className="size-4" />
                </a>
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                className="size-7"
                title={__("Hide preview", "domain-for-sale")}
                onClick={() => setShowPreview(false)}
              >
                <X className="size-4" />
              </Button>
            </div>
          </div>
          {/* The mat the preview sits on. Where the preview is inset (listings,
              below) it has to be the same colour as the page it holds, or the
              12px reads as a frame drawn around the preview rather than as
              margin. `bg-background` is the exact value `html.dfs-preview-dark`
              paints the document with (oklch(0.145 0 0)), so the two meet with
              no seam; white does the same job in light mode. */}
          <div className="flex justify-center bg-[#F1F1F1] dark:bg-background">
            {/* The theme is part of the key: switching it changes the URL, and
                only a remount reloads the document with the new one.

                The iframe's own background is not just the ground behind a
                loading document: the preview dequeues the theme's stylesheet
                and the landing output paints no background of its own, so this
                shows through as the page background. It stays white to match a
                live page — only dark mode, where the document paints its own
                ground, may differ. */}
            <iframe
              key={`${previewKey}-${resolvedTheme}`}
              title="Preview"
              src={previewSrc}
              className={cn(
                "h-[70vh] border-0 bg-white transition-[width] duration-200 dark:bg-background",
                // A listing renders inside the page it is embedded in, so the
                // inset stands in for the theme's own gutter. A template is a
                // full landing page — it paints edge to edge, and the inset
                // only cropped it away from the frame it is meant to fill.
                type === "listing" && "p-3",
              )}
              style={{
                width: PREVIEW_DEVICES.find((d) => d.key === previewDevice)?.width || "100%",
                maxWidth: "100%",
              }}
            />
          </div>
        </Card>
      )}

      {/* Form beside a fixed-width sidebar. The two only sit side by side once
          there is room for both at their intended widths; below that the
          sidebar drops under the form and its cards flow into as many columns
          as fit, rather than becoming one very tall stack. */}
      <div className="grid items-start gap-[20px] xl:gap-[30px] min-lg:grid-cols-[minmax(0,1fr)_300px] min-xl:grid-cols-[minmax(0,1fr)_360px]">
        {/* Main column */}
        <div className="min-w-0 space-y-6">
          {/* Title. Suppressed for types that take their title from a field
              they already have — a domain is titled by its domain name, which
              it collects in the form below. */}
          {!titleField && (
            <Card className="gap-0 p-5 shadow-sm">
              <div className="grid gap-1.5">
                <Label htmlFor="dfs-post-title" className="text-sm font-medium">
                  {__("Title", "domain-for-sale")}
                </Label>
                <Input
                  id="dfs-post-title"
                  value={title}
                  onChange={(e) => onTitleChange(e.target.value)}
                  placeholder={sprintf(__("%s title", "domain-for-sale"), label)}
                />
              </div>
            </Card>
          )}

          {/* Layout chooser (e.g. listing "Choose Layout"). Hidden when the
              schema has no chooser fields, as with domains. */}
          {layoutChooser.length > 0 && (
            <Card className="gap-0 p-5 shadow-sm">
              <FieldRenderer
                fields={layoutChooser}
                values={{ ...options, ...layouts }}
                onChange={setLayoutField}
                variant="stacked"
              />
            </Card>
          )}

          {/* Options. The tab strip that used to sit on top of this card now
              lives in the sub-header: these are views of the whole record, not
              sections of one card, and the header is where the record's other
              identity and actions already are — so the plain-fields case below
              carries no title or card of its own; only Offers (an embedded
              panel, not field rows) still gets one.

              Listing is the one exception, kept on its previous shape (a
              titled card, two-column rows) rather than the newer full-width
              sectioned one the other types moved to — this editor wasn't part
              of that change and regressed when the shared code path was. */}
          {optionTabs.length > 0 &&
            (panel === "offers" ? (
              <SectionCard bodyClassName="p-0">
                <OffersPanel domain={options.domain_name || title} embedded />
              </SectionCard>
            ) : type === "listing" ? (
              activeOptTab && (
                // The tab strip sits INSIDE the card, above the fields it
                // switches between — the same shape SectionTabField gives
                // Page Options → Content/Style/Typography on the template
                // editor (same muted bar, same icon pills, same icon lookup),
                // rather than floating in the page header.
                <SectionCard bodyClassName="p-0">
                  {showTabBar && (
                    <div className="border-b bg-muted/30 p-3">
                      {/* Scrolls rather than wraps on narrow screens, so the
                          fields below never get pushed down by a two-line
                          strip on a tablet. */}
                      <div className="-mx-1 overflow-x-auto px-1">
                        <div className="inline-flex gap-1 rounded-md bg-muted p-1">
                          {optionTabs.map((tab, i) => {
                            const Icon = sectionTabIcon(tab.title);
                            const isActive = i === activeTab;
                            return (
                              <button
                                key={tab.id || i}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onClick={() => selectTab(i)}
                                className={cn(
                                  "inline-flex cursor-pointer items-center gap-2 whitespace-nowrap rounded-md px-3.5 py-1.5 text-sm font-medium transition-colors",
                                  isActive
                                    ? "bg-background text-foreground shadow-sm"
                                    : "text-muted-foreground hover:text-foreground",
                                )}
                              >
                                <Icon className="size-4 shrink-0" />
                                {tab.title}
                              </button>
                            );
                          })}
                        </div>
                      </div>
                    </div>
                  )}
                  <FieldRenderer
                    fields={withoutSidebarFields(activeOptTab.fields)}
                    values={{ ...layouts, ...options }}
                    onChange={setOptionField}
                    variant="row"
                    errors={fieldErrors}
                  />
                </SectionCard>
              )
            ) : (
              activeOptTab && (
                <FieldRenderer
                  fields={withoutSidebarFields(activeOptTab.fields)}
                  values={{ ...layouts, ...options }}
                  onChange={setOptionField}
                  variant="row-full"
                  errors={fieldErrors}
                  sectioned
                />
              )
            ))}

        </div>

        {/* Sidebar. Once it drops below the form it stops being a column and
            becomes a row of cards — the same widgets, laid out across the width
            that has just been freed instead of stacked down the page. */}
        {/* `self-stretch` from the width the sidebar becomes a column: the grid
            is `items-start`, which sizes this track to its own content, and a
            sticky card inside a box exactly as tall as itself has nowhere to
            travel — it never sticks. Stretched, the column spans the form's
            height and the card can ride down it. */}
        {/* `auto-fit`, not `auto-fill`: auto-fill keeps the tracks that fit
            whether or not there is a card for each, so once Placement and the
            placeholder list were folded into Publishing the one remaining card
            sat in a two-track grid at half the width with the other half empty.
            auto-fit collapses the tracks nothing occupies, so a lone card
            spans the row and two or more still share it. */}
        <aside className="grid items-start gap-5 grid-cols-[repeat(auto-fit,minmax(300px,1fr))] min-lg:self-stretch min-[1360px]:block min-[1360px]:space-y-5">
          {/* Publishing. Sticky from 1024px up, where the sidebar is a column
              of its own: Preview and Update are what you reach for from
              anywhere in a long form, and both live here — so the card follows
              the page down rather than being scrolled away from. Below that
              width the sidebar is a row of cards under the form, where there is
              nothing to stick to.

              Not for a domain here. This build shows the Pro features card
              under it — the only editor that still has a second card in the
              column — and pinning the one above it leaves the upsell as the
              thing that scrolls while the record being edited does not. Pro,
              with nothing under it, pins the domain editor too. */}
          <SectionCard
            title={__("Publishing", "domain-for-sale")}
            bodyClassName="p-0"
            className={cn(type !== "domains" && "dfs-editor-sticky")}
          >
            {/* The rows scroll, the actions below them do not — see
                `.dfs-editor-sticky-scroll` in index.css. */}
            <div className="dfs-editor-sticky-scroll flex flex-col gap-4 p-5">
              {/* The inline preview pane's toggle. It used to float over the
                  bottom-right corner of the screen, where it covered whatever
                  was under it and sat two cards away from the other preview
                  control. Both now read as one pair: open it here, or open the
                  same thing in a tab. For a brand-new record the first click
                  creates a draft so there is something to preview; the label
                  becomes "Update Preview" while there are unsaved edits. */}
              {preview && (
                <Button
                  type="button"
                  onClick={handlePreviewClick}
                  disabled={previewing}
                  className="w-full"
                >
                  {previewing ? (
                    <RefreshCw className="animate-spin" />
                  ) : dirty ? (
                    <RefreshCw />
                  ) : showPreview ? (
                    <EyeOff />
                  ) : (
                    <Eye />
                  )}
                  {dirty
                    ? __("Update Preview", "domain-for-sale")
                    : showPreview
                      ? __("Hide Preview", "domain-for-sale")
                      : __("Show Preview", "domain-for-sale")}
                </Button>
              )}

              {/* Opens `previewSrc`, not the plain permalink: the
                  `dfs_preview=1` it carries is what makes the page render the
                  plugin's own output without the theme's header and footer.
                  Reachable without opening the inline preview pane first —
                  the pane's own ↗ icon is only there once it is showing. */}
              {preview && previewUrl && (
                <Button asChild variant="outline" className="w-full">
                  <a href={previewSrc} target="_blank" rel="noreferrer">
                    <ExternalLink />
                    {__("Open preview in new tab", "domain-for-sale")}
                  </a>
                </Button>
              )}
              <SummaryList>
                <SummaryItem>
                  <SummaryLabel>
                    {__("Status", "domain-for-sale")}
                    <SummaryHint
                      content={__(
                        "Controls whether this record is visible on the public page. Only Published is live; Draft and Pending are private edits, and Private is visible to administrators only.",
                        "domain-for-sale",
                      )}
                    />
                  </SummaryLabel>
                  <SummaryValue>
                    <Popover open={statusOpen} onOpenChange={setStatusOpen}>
                      <PopoverTrigger asChild>
                        <Button variant="ghost" size="sm" className={summaryTriggerClass}>
                          <span className="truncate">
                            {STATUSES.find((s) => s.value === status)?.label || status}
                          </span>
                          <ChevronsUpDown className="size-3.5 shrink-0 opacity-50" />
                        </Button>
                      </PopoverTrigger>
                      {/* A radio list, not a menu: these are four mutually
                          exclusive states and the control should show which one
                          is currently set without being opened twice. */}
                      <PopoverContent align="end" className="w-[300px] p-5 text-left">
                        <RadioGroup
                          value={status}
                          onValueChange={(v) => {
                            onStatusChange(v);
                            setStatusOpen(false);
                          }}
                          className="gap-3"
                        >
                          {STATUSES.map((s) => (
                            <label
                              key={s.value}
                              className="flex cursor-pointer items-center gap-2.5 text-sm text-foreground"
                            >
                              <RadioGroupItem value={s.value} />
                              {s.label}
                            </label>
                          ))}
                        </RadioGroup>
                      </PopoverContent>
                    </Popover>
                  </SummaryValue>
                </SummaryItem>

                {/* A template is reached by shortcode, not by its own URL Slug
                    — that row is replaced by the shortcode to insert instead
                    (copy, right here, rather than scrolling to a separate
                    card for it). `stack`: the description is a paragraph, not
                    a control, so it drops under the label full-width instead
                    of squeezing beside it. */}
                {/* URL Slug. `post_name` is this record's stable handle: for a
                    template or listing it is the last segment of the public
                    URL, and for a domain — which is not publicly queryable —
                    it is what the CSV/JSON exporter writes and matches on, so
                    it is worth naming deliberately either way. Not shown for a
                    template or listing — both are placed by shortcode, so the
                    row above carries that instead. */}
                {!isNew && !shortcodeInPublish && (
                  <SummaryItem>
                    <SummaryLabel>
                      {__("URL Slug", "domain-for-sale")}
                      {/* Shortcut to whatever this record is reachable at.
                          Prefers the landing page, since that is what the slug
                          names; falls back to the domain itself so a domain no
                          template renders yet still has somewhere to go. */}
                      {(pageUrl || domainUrl) && (
                        <a
                          href={pageUrl || domainUrl}
                          target="_blank"
                          rel="noreferrer external"
                          title={
                            pageUrl
                              ? __("View landing page", "domain-for-sale")
                              : __("View domain", "domain-for-sale")
                          }
                          className="text-muted-foreground hover:text-foreground"
                        >
                          <ExternalLink className="size-3.5" />
                        </a>
                      )}
                    </SummaryLabel>
                    <SummaryValue>
                      <Popover>
                        <PopoverTrigger asChild>
                          <Button
                            variant="ghost"
                            size="sm"
                            className={summaryTriggerClass}
                            title={slug}
                          >
                            <span className="break-all">
                              {slug || __("Not set", "domain-for-sale")}
                            </span>
                            <ChevronsUpDown className="size-3.5 shrink-0 opacity-50" />
                          </Button>
                        </PopoverTrigger>
                        <PopoverContent align="end" className="w-72 text-left">
                          <h4 className="m-0 mb-2 text-[15px] font-medium text-foreground">
                            {__("URL", "domain-for-sale")}
                          </h4>
                          <div className="grid gap-1.5">
                            <Label
                              htmlFor="dfs-post-slug"
                              className="flex items-center gap-1.5 text-sm font-medium"
                            >
                              {__("Permalink", "domain-for-sale")}
                              <SummaryHint
                                content={
                                  usesAddDialog
                                    ? __(
                                        "Identifies this domain in exports and imports. It is not part of any public address.",
                                        "domain-for-sale",
                                      )
                                    : __(
                                        "The last part of this page's address. Changing it breaks links that already point at the old one.",
                                        "domain-for-sale",
                                      )
                                }
                              />
                            </Label>
                            <Input
                              id="dfs-post-slug"
                              value={slug}
                              onChange={(e) => onSlugChange(e.target.value)}
                              placeholder={__("Slug", "domain-for-sale")}
                            />
                          </div>

                          {/* The domain itself — where a buyer would land if
                              they typed the name in. Separate from the page
                              below, which is where this site advertises it. */}
                          <UrlRow
                            label={__("View Domain", "domain-for-sale")}
                            url={domainUrl}
                            copyLabel={__("Copy domain URL", "domain-for-sale")}
                          />

                          <UrlRow
                            label={
                              usesAddDialog
                                ? __("View Landing Page", "domain-for-sale")
                                : __("View Page", "domain-for-sale")
                            }
                            url={pageUrl}
                            copyLabel={__("Copy page URL", "domain-for-sale")}
                          />

                          {/* A domain with no template rendering it has no page
                              on this site. Saying so is what stops the missing
                              landing-page row reading as a bug. */}
                          {!pageUrl && usesAddDialog && (
                            <p className="m-0 mt-4 text-xs text-muted-foreground italic">
                              {__(
                                "This domain has no landing page yet because it isn't published. Publish it to get one, or create a template and select this domain for a bespoke design.",
                                "domain-for-sale",
                              )}
                            </p>
                          )}
                        </PopoverContent>
                      </Popover>
                    </SummaryValue>
                  </SummaryItem>
                )}

                {/* No "Single page" row. Where the record is reachable is
                    already on the URL Slug row above — the ⧉ beside its label
                    and the View page link inside its popover both open it — so
                    a second row spent on the same URL only made the card
                    longer. */}

                {/* Featured is a switch and Sale status is recast as a select
                    (see SUMMARY_AS_SELECT), so both fit a summary row and the
                    card reads as one list: Status, URL Slug, Featured, Sale
                    status. Sold date rides along as a nested row, appearing
                    only when Sold is chosen. */}
                {summaryRowFields.length > 0 && (
                  <FieldRenderer
                    fields={summaryRowFields}
                    values={{ ...layouts, ...options }}
                    onChange={setOptionField}
                    variant="summary"
                    errors={fieldErrors}
                  />
                )}
              </SummaryList>

              {/* Placement, folded in above the record-level actions: where the
                  design is placed, and the shortcode that places it, belong
                  with whether it is published rather than in a second card
                  repeating the subject. Ruled off from the summary list so the
                  two still read as separate thoughts. */}
              {publishMergedCards.map((card) => {
                const fields = fieldsById(card.ids);
                const withShortcode = card.shortcode && !isNew && shortcode;
                if (fields.length === 0 && !withShortcode) return null;

                // Same split the standalone cards make: a taxonomy box titles
                // itself with the taxonomy's name, everything else prints its
                // own label and description.
                const taxonomyIds = card.taxonomyIds || [];
                const plain = fields.filter((f) => !taxonomyIds.includes(f.id));
                const taxonomies = fields.filter((f) => taxonomyIds.includes(f.id));

                return (
                  <div
                    key={card.title}
                    className="flex flex-col gap-4 border-t pt-4"
                  >
                    {plain.length > 0 && (
                      <FieldRenderer
                        fields={plain}
                        values={{ ...layouts, ...options }}
                        onChange={setOptionField}
                        errors={fieldErrors}
                      />
                    )}

                    {taxonomies.map((f, i) => (
                      <div
                        key={f.id}
                        className={cn(
                          (i > 0 || plain.length > 0) && "border-t pt-4",
                        )}
                      >
                        <h4 className="m-0 mb-3 text-sm font-medium text-foreground">
                          {f.title}
                        </h4>
                        <FieldRenderer
                          fields={[{ ...f, title: undefined, subtitle: undefined }]}
                          values={{ ...layouts, ...options }}
                          onChange={setOptionField}
                          errors={fieldErrors}
                        />
                      </div>
                    ))}

                    {/* Shown for every placement, not only the shortcode one —
                        the shortcode keeps working whatever the design is
                        applied with, so hiding it would withdraw something
                        that still functions. */}
                    {withShortcode && (
                      <div className="flex flex-col gap-2 border-t pt-4">
                        <p className="m-0 text-xs text-muted-foreground">
                          {sprintf(
                            __("To display this %s anywhere, paste this into a post, page, widget or block editor.", "domain-for-sale"),
                            label.toLowerCase(),
                          )}
                        </p>
                        <div className="flex items-center gap-1.5">
                          <code className="flex-1 truncate rounded-md border bg-muted/50 px-2 py-1.5 font-mono text-xs text-foreground">
                            {shortcode}
                          </code>
                          <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="shrink-0"
                            onClick={copyShortcode}
                            title={__("Copy shortcode", "domain-for-sale")}
                          >
                            {copied ? <Check className="text-green-600" /> : <Copy />}
                          </Button>
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}

              {/* The placeholder reference, behind a button rather than in a
                  card of its own. It is a lookup — read once while writing the
                  copy, then not again — and as a panel it was the longest thing
                  in the sidebar, pushing everything that is actually edited
                  further down the page. A popover, not a hover tooltip: the
                  list is long enough to scroll and worth keeping open beside
                  the field being typed into, which a tooltip that dismisses on
                  mouse-out cannot do. */}
              {/* Shortcode, for the types whose Publishing card does not already
                  carry one (a listing; a template's arrives with Placement).
                  It replaces the URL Slug row above rather than being a card of
                  its own two panels down — how a record is placed is part of
                  publishing it. */}
              {shortcode && !isNew && shortcodeInPublishBody && (
                <div className="flex flex-col gap-2 border-t pt-4">
                  <p className="m-0 text-xs text-muted-foreground">
                    {sprintf(
                      __("To display this %s anywhere, paste this into a post, page, widget or block editor.", "domain-for-sale"),
                      label.toLowerCase(),
                    )}
                  </p>
                  <div className="flex items-center gap-1.5">
                    <code className="flex-1 truncate rounded-md border bg-muted/50 px-2 py-1.5 font-mono text-xs text-foreground">
                      {shortcode}
                    </code>
                    <Button
                      type="button"
                      variant="outline"
                      size="icon"
                      className="shrink-0"
                      onClick={copyShortcode}
                      title={__("Copy shortcode", "domain-for-sale")}
                    >
                      {copied ? <Check className="text-green-600" /> : <Copy />}
                    </Button>
                  </div>
                </div>
              )}

              {placeholderList.length > 0 && (
                <div className="border-t pt-4">
                <Popover>
                  <PopoverTrigger asChild>
                    <Button
                      type="button"
                      variant="outline"
                      className="w-full justify-start font-normal"
                    >
                      <Braces className="text-muted-foreground" />
                      {__("Dynamic placeholders", "domain-for-sale")}
                      <span className="ml-auto text-xs text-muted-foreground">
                        {placeholderList.length}
                      </span>
                    </Button>
                  </PopoverTrigger>
                  {/* Bounded by the space Radix measures between the trigger
                      and the viewport edge, not a flat 70vh: opened from the
                      foot of a tall sidebar there is less room above than 70vh
                      asks for, and the list ran off the top of the screen with
                      its opening lines unreachable.

                      The top padding is what the page has above it that a
                      viewport edge does not describe: the wp-admin bar (32px)
                      and the app header (56px, `.dfs-app-header`), plus 16 to
                      breathe. Both are fixed, so without it the popover is
                      measured against the top of the window and its opening
                      lines end up underneath them. */}
                  <PopoverContent
                    align="end"
                    side="left"
                    collisionPadding={{ top: 104, right: 16, bottom: 16, left: 16 }}
                    className="max-h-(--radix-popover-content-available-height) w-[320px] overflow-y-auto text-left"
                  >
                    <div className="flex flex-col gap-3">
                      <p className="m-0 text-sm text-muted-foreground">
                        {__(
                          "Type any of these into the fields below and they are replaced with the selected domain's own values when the page is shown. A value the domain has not filled in simply disappears.",
                          "domain-for-sale",
                        )}
                      </p>
                      {/* One line each: token, em dash, what it inserts. */}
                      <dl className="m-0 flex flex-col gap-1.5">
                        {placeholderList.map((p) => (
                          <div
                            key={p.token}
                            className="text-xs leading-relaxed break-words"
                          >
                            <dt className="inline font-mono text-foreground">
                              {p.token}
                            </dt>
                            <dd className="m-0 inline text-muted-foreground">
                              {" "}
                              — {p.label}
                            </dd>
                          </div>
                        ))}
                      </dl>
                      {placeholderFields.length > 0 && (
                        <p className="m-0 text-xs text-muted-foreground">
                          <strong className="font-medium text-foreground">
                            {__("Works in:", "domain-for-sale")}
                          </strong>{" "}
                          {placeholderFields.join(", ")}.
                        </p>
                      )}
                    </div>
                  </PopoverContent>
                </Popover>
                </div>
              )}
            </div>
            <Separator />
            <div className="flex flex-wrap items-center justify-between gap-3 p-5">
              {/* Deleting the record sits with the other things you do to the
                  record as a whole, at the opposite end of the row from the
                  actions that keep it. */}
              {!isNew ? (
                <button
                  type="button"
                  onClick={trash}
                  className="cursor-pointer bg-transparent p-0 text-sm font-medium text-destructive hover:underline"
                >
                  {__("Move to Trash", "domain-for-sale")}
                </button>
              ) : (
                <span />
              )}
              <div className="ml-auto flex items-center gap-2">
              {/* Disabled until something has actually changed, so it reads
                  as "there is nothing to discard" rather than as a button
                  that does nothing. */}
              <Button
                variant="outline"
                onClick={reset}
                disabled={saving || !dirty}
                size="sm"
                title={__("Discard unsaved changes", "domain-for-sale")}
              >
                {__("Reset", "domain-for-sale")}
              </Button>
              <Button onClick={save} disabled={saving} size="sm">
                {saving
                  ? __("Saving…", "domain-for-sale")
                  : isNew
                  ? __("Publish", "domain-for-sale")
                  : __("Update", "domain-for-sale")}
              </Button>
              </div>
            </div>
          </SectionCard>

          {/* A card per `cards` entry, for any control that cannot fit a
              summary row. Nothing qualifies for domains today, so this renders
              nothing; it stays because the next such control should land here.
              Formerly: Sale status, untouched: bold label, the
              segmented chooser and its conditional Sold date — the same
              `forSidebar` treatment and stacked layout it has always had. No
              card header, because the field prints its own title; adding one
              would say "Sale status" twice. */}
          {publishSectionFields.length > 0 && (
            <Card className="gap-0 p-5 shadow-sm">
              <FieldRenderer
                fields={publishSectionFields}
                values={{ ...layouts, ...options }}
                onChange={setOptionField}
                errors={fieldErrors}
              />
            </Card>
          )}

          {/* Media, Domain Organizer — one card per group, matching how the
              Publishing card above is built. */}
          {standaloneCards.map((card) => {
            const fields = fieldsById(card.ids);
            if (fields.length === 0) return null;

            // A taxonomy box titles itself with the taxonomy's name; every
            // other field prints its own label and description. The two are
            // laid out differently, so the card draws them in two passes.
            const taxonomyIds = card.taxonomyIds || [];
            const plainFields = fields.filter((f) => !taxonomyIds.includes(f.id));
            const taxonomyFields = fields.filter((f) => taxonomyIds.includes(f.id));

            return (
              <SectionCard key={card.title} title={card.title}>
                {/* Ordinary fields first — each prints its own label and
                    description — then a labelled block per taxonomy, ruled off
                    from what precedes it so a card holding both still reads as
                    two things rather than one long column of controls. */}
                {plainFields.length > 0 && (
                  <FieldRenderer
                    fields={plainFields}
                    values={{ ...layouts, ...options }}
                    onChange={setOptionField}
                    errors={fieldErrors}
                  />
                )}

                {taxonomyFields.map((f, i) => (
                  <div
                    key={f.id}
                    className={cn(
                      (i > 0 || plainFields.length > 0) && "mt-5 border-t pt-5",
                    )}
                  >
                    <h4 className="m-0 mb-3 text-sm font-medium text-foreground">
                      {f.title}
                    </h4>
                    <FieldRenderer
                      fields={[{ ...f, title: undefined, subtitle: undefined }]}
                      values={{ ...layouts, ...options }}
                      onChange={setOptionField}
                      errors={fieldErrors}
                    />
                  </div>
                ))}

                {/* The shortcode belongs to the placement choice above it: it
                    is what "Shortcode" means in practice, and it used to sit
                    three rows up in Publishing where the two could not be read
                    together. Shown for every placement, not only that one — the
                    shortcode keeps working whatever the template is applied
                    with, so hiding it would withdraw something that still
                    functions. */}
                {card.shortcode && !isNew && shortcode && (
                  <div className="mt-5 flex flex-col gap-2 border-t pt-5">
                    <p className="m-0 text-xs text-muted-foreground">
                      {sprintf(
                        __("To display this %s anywhere, paste this into a post, page, widget or block editor.", "domain-for-sale"),
                        label.toLowerCase(),
                      )}
                    </p>
                    <div className="flex items-center gap-1.5">
                      <code className="flex-1 truncate rounded-md border bg-muted/50 px-2 py-1.5 font-mono text-xs text-foreground">
                        {shortcode}
                      </code>
                      <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="shrink-0"
                        onClick={copyShortcode}
                        title={__("Copy shortcode", "domain-for-sale")}
                      >
                        {copied ? <Check className="text-green-600" /> : <Copy />}
                      </Button>
                    </div>
                  </div>
                )}
              </SectionCard>
            );
          })}

          {/* Pro upsell — Free version only, and only where the sidebar is a
              column that scrolls with the form. A template's and a listing's
              Publishing card is pinned; a second card under a pinned one either
              rides along in the gap it leaves or sits stranded below it, and
              either way the upsell is what stays on screen while the record
              being edited scrolls away. A domain's card is not pinned, so the
              upsell reads as what it is: the last thing in the column. */}
          {!isPro() && type === "domains" && <ProFeaturesSidebarCard />}
        </aside>
      </div>
      </div>

      {usesAddDialog && (
        <AddDomainDialog open={addOpen} onOpenChange={setAddOpen} routeBase={typeRoute} />
      )}

    </div>
  );
}
