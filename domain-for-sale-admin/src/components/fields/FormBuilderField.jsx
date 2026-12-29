import { useMemo, useRef, useState } from "react";
import {
  ArrowDown,
  ArrowUp,
  Crown,
  Ellipsis,
  Eye,
  EyeOff,
  GripVertical,
  Lock,
  Pencil,
  Plus,
  Trash2,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { Label } from "@/components/ui/label";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

/**
 * The sales form builder: Settings → Sales Forms → Form Builder → Form fields.
 *
 * Edits `sales_forms`, one layout per form — rows of up to four fields plus the
 * submit button's label. The server owns the rules (FormSchema::normalize runs
 * on every save): which fields are locked, which types a build may use, how
 * wide a row may be. This screen mirrors those rules so the seller is never
 * offered a change the save would quietly undo, and reads them from the field's
 * `settings` rather than restating them, so the two cannot drift.
 *
 * Built-in fields (name, email, phone, amount, proposal) are always on the form;
 * they are hidden rather than deleted. Custom fields come and go freely.
 */

const CHOICE_TYPES = ["select", "radio", "checkboxes"];

const newId = (prefix) =>
  `${prefix}_${Math.random().toString(36).slice(2, 8)}${Date.now().toString(36).slice(-3)}`;

const clone = (v) => JSON.parse(JSON.stringify(v ?? null));

/** "Company size" → company_size, the shape the server keeps keys in. */
function slugify(text) {
  const slug = String(text || "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "")
    .replace(/^[^a-z]+/, "");

  return (slug || "field").slice(0, 40);
}

function uniqueKey(base, taken, reserved) {
  let key = base;
  let n = 2;
  while (taken.has(key) || reserved.includes(key)) {
    key = `${base.slice(0, 36)}_${n++}`;
  }
  return key;
}

function allFields(layout) {
  return (layout?.rows || []).flatMap((row) => row.fields || []);
}

/** Drop rows a move or delete has emptied. */
function compact(rows) {
  return rows.filter((row) => row.fields && row.fields.length);
}

// ─── Small pieces ───────────────────────────────────────────────────────────

function Switch({ on, onChange, disabled, label, id }) {
  return (
    <button
      id={id}
      type="button"
      role="switch"
      aria-checked={!!on}
      aria-label={label}
      disabled={disabled}
      onClick={() => onChange(!on)}
      className={cn(
        "relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50",
        on ? "bg-primary" : "bg-muted-foreground/30",
      )}
    >
      <span
        className={cn(
          "inline-block size-5 rounded-full bg-white shadow transition-transform",
          on ? "translate-x-5" : "translate-x-0.5",
        )}
      />
    </button>
  );
}

function Pill({ tone = "muted", children }) {
  const tones = {
    muted: "bg-muted text-muted-foreground",
    required:
      "bg-destructive/10 text-destructive dark:bg-destructive/20",
    pro: "bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300",
    custom: "bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300",
  };

  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center rounded-md px-2 py-1 text-[10px] font-semibold uppercase leading-none tracking-wider",
        tones[tone],
      )}
    >
      {children}
    </span>
  );
}

/** A stand-in for the control a buyer will see, drawn inside the card. */
function ControlPreview({ field, compact: small = false }) {
  const box =
    "w-full truncate rounded-lg border border-border bg-card px-3 text-sm text-muted-foreground";
  const height = small ? "py-1.5" : "py-2.5";

  switch (field.type) {
    case "proposal":
    case "textarea":
      return <div className={cn(box, "h-20 py-2.5")}>{field.placeholder}</div>;

    case "select":
      return (
        <div className={cn(box, height, "flex items-center justify-between")}>
          <span className="truncate">
            {field.placeholder || (field.options || [])[0] || ""}
          </span>
          <span aria-hidden="true">▾</span>
        </div>
      );

    case "radio":
    case "checkboxes":
      return (
        <div className="flex flex-wrap gap-x-4 gap-y-1">
          {(field.options || []).slice(0, 4).map((option) => (
            <span
              key={option}
              className="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
            >
              <span
                className={cn(
                  "size-3.5 border border-muted-foreground/60",
                  field.type === "radio" ? "rounded-full" : "rounded-sm",
                )}
              />
              {option}
            </span>
          ))}
          {(field.options || []).length > 4 && (
            <span className="text-sm text-muted-foreground">…</span>
          )}
        </div>
      );

    case "consent":
      return (
        <span className="inline-flex items-center gap-2.5 text-sm text-muted-foreground">
          <span className="size-4 shrink-0 rounded border border-muted-foreground/50 bg-card" />
          <span className="truncate">
            {field.label}
            {field.link?.label ? (
              <span className="ml-1 text-foreground/80 underline underline-offset-4">{field.link.label}</span>
            ) : null}
          </span>
        </span>
      );

    default:
      return <div className={cn(box, height)}>{field.placeholder || " "}</div>;
  }
}

// ─── Field card ─────────────────────────────────────────────────────────────

function FieldCard({
  field,
  meta,
  locked,
  marker,
  rowFull,
  canMoveLeft,
  canMoveRight,
  dropBefore,
  dropAfter,
  onEdit,
  onToggleVisible,
  onAddBeside,
  onMove,
  onDuplicate,
  onDelete,
  dragProps,
  proHint,
  note,
}) {
  const core = !!meta?.core;
  const title = field.label || field.placeholder || meta?.label || field.key;
  const iconBtn =
    "inline-flex size-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground";

  return (
    <div
      {...dragProps}
      className={cn(
        "group/field relative flex min-w-0 flex-col gap-3 p-4 sm:p-5",
        !field.visible &&
          "bg-[repeating-linear-gradient(135deg,transparent_0_7px,var(--color-muted)_7px_8px)]",
      )}
    >
      {dropBefore && (
        <span className="pointer-events-none absolute inset-y-2 left-0 w-0.5 rounded bg-primary" />
      )}
      {dropAfter && (
        <span className="pointer-events-none absolute inset-y-2 right-0 w-0.5 rounded bg-primary" />
      )}

      <div className="flex min-w-0 items-center gap-2.5">
        <GripVertical
          className={cn(
            "size-4 shrink-0 cursor-grab text-muted-foreground/60 active:cursor-grabbing",
            !field.visible && "opacity-60",
          )}
          aria-hidden="true"
        />
        <button
          type="button"
          onClick={onEdit}
          className={cn(
            "min-w-0 truncate text-left text-[15px] font-medium hover:underline hover:underline-offset-4",
            !field.visible && "text-muted-foreground",
          )}
          title={__("Edit field", "domain-for-sale")}
        >
          {title}
          {/* A hidden field asks nothing, so it carries no marker. */}
          {marker && field.required && field.visible && !/\*\s*$/.test(title) && (
            <span className="ml-0.5 text-destructive" aria-hidden="true">
              *
            </span>
          )}
        </button>

        <div className="ml-auto flex shrink-0 items-center gap-1.5">
          {/* A locked field is always shown and required, and its lock says
              so; a pill repeating it would only add noise. */}
          {!field.visible ? (
            <Pill>{__("Hidden", "domain-for-sale")}</Pill>
          ) : locked ? null : !core ? (
            <Pill tone="custom">{__("Custom", "domain-for-sale")}</Pill>
          ) : field.required ? (
            <Pill tone="required">{__("Required", "domain-for-sale")}</Pill>
          ) : (
            <Pill>{__("Optional", "domain-for-sale")}</Pill>
          )}

          {locked ? (
            <span
              className="inline-flex size-8 items-center justify-center text-muted-foreground"
              title={__(
                "Always shown and required: the sale depends on this field.",
                "domain-for-sale",
              )}
            >
              <Lock className="size-4" />
              <span className="sr-only">{__("Locked", "domain-for-sale")}</span>
            </span>
          ) : (
            <button
              type="button"
              onClick={onToggleVisible}
              className={iconBtn}
              title={
                field.visible
                  ? __("Hide from the form", "domain-for-sale")
                  : __("Show on the form", "domain-for-sale")
              }
            >
              {field.visible ? <Eye className="size-4" /> : <EyeOff className="size-4" />}
            </button>
          )}

          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <button
                type="button"
                className={iconBtn}
                aria-label={sprintf(__("Actions for %s", "domain-for-sale"), title)}
              >
                <Ellipsis className="size-4" />
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-52 p-1.5">
              <DropdownMenuItem className="py-2" disabled={rowFull} onSelect={() => onAddBeside("before")}>
                {__("Add field to the left", "domain-for-sale")}
              </DropdownMenuItem>
              <DropdownMenuItem className="py-2" disabled={rowFull} onSelect={() => onAddBeside("after")}>
                {__("Add field to the right", "domain-for-sale")}
              </DropdownMenuItem>
              {rowFull && proHint && (
                <p className="m-0 px-2 pb-1 text-xs text-muted-foreground">{proHint}</p>
              )}
              <DropdownMenuItem className="py-2" onSelect={onEdit}>
                {__("Edit", "domain-for-sale")}
              </DropdownMenuItem>
              {/* The keyboard's way to do what dragging does, offered only when
                  the row has somewhere to move to. */}
              {canMoveLeft && (
                <DropdownMenuItem className="py-2" onSelect={() => onMove("left")}>
                  {__("Move left", "domain-for-sale")}
                </DropdownMenuItem>
              )}
              {canMoveRight && (
                <DropdownMenuItem className="py-2" onSelect={() => onMove("right")}>
                  {__("Move right", "domain-for-sale")}
                </DropdownMenuItem>
              )}
              {!core && (
                <>
                  <DropdownMenuItem className="py-2" onSelect={onDuplicate}>
                    {__("Duplicate", "domain-for-sale")}
                  </DropdownMenuItem>
                  <DropdownMenuSeparator />
                  <DropdownMenuItem className="py-2" variant="destructive" onSelect={onDelete}>
                    {__("Delete", "domain-for-sale")}
                  </DropdownMenuItem>
                </>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>

      <div className={cn(!field.visible && "opacity-50")}>
        <ControlPreview field={field} />
      </div>
      {note && <p className="m-0 text-xs text-muted-foreground">{note}</p>}
    </div>
  );
}

// ─── Dialogs ────────────────────────────────────────────────────────────────

function FieldDialog({ state, types, form, reserved, takenKeys, frozenKeys, onSave, onClose }) {
  const [draft, setDraft] = useState(() => clone(state?.field));
  const [optionsText, setOptionsText] = useState(() =>
    (state?.field?.options || []).join("\n"),
  );

  if (!state || !draft) return null;

  const meta = types[draft.type] || {};
  const core = !!meta.core;
  const locked = (meta.locked || []).includes(form);
  const choice = CHOICE_TYPES.includes(draft.type);
  const frozen = !core && frozenKeys.has(state.field.key);
  const set = (patch) => setDraft((d) => ({ ...d, ...patch }));

  const keyTaken =
    !core &&
    draft.key !== state.field.key &&
    (takenKeys.has(draft.key) || reserved.includes(draft.key));

  const save = () => {
    const next = { ...draft };
    if (choice) {
      next.options = optionsText
        .split("\n")
        .map((o) => o.trim())
        .filter((o, i, all) => o && all.indexOf(o) === i);
    }
    if (!core) next.key = slugify(next.key || next.label);
    onSave(next);
  };

  const invalidChoice =
    choice &&
    !optionsText
      .split("\n")
      .map((o) => o.trim())
      .filter(Boolean).length;

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>
            {state.isNew
              ? sprintf(__("Add %s field", "domain-for-sale"), meta.label || draft.type)
              : __("Field details", "domain-for-sale")}
          </DialogTitle>
          <DialogDescription>
            {locked
              ? __(
                  "This field is always shown and required on this form. You can still reword it.",
                  "domain-for-sale",
                )
              : core
                ? __("A built-in field. Hide it instead of deleting it.", "domain-for-sale")
                : __("A question of your own. Answers appear in the offer and in {all_fields}.", "domain-for-sale")}
          </DialogDescription>
        </DialogHeader>

        <div className="grid gap-4">
          <div className="grid gap-1.5">
            <Label htmlFor="dfs-fb-label">
              {draft.type === "consent"
                ? __("Statement", "domain-for-sale")
                : __("Label", "domain-for-sale")}
            </Label>
            <Input
              id="dfs-fb-label"
              value={draft.label || ""}
              onChange={(e) => {
                const label = e.target.value;
                // A new custom field's key follows its label until the seller
                // types one of their own.
                if (!core && !frozen && state.isNew && !draft.keyTouched) {
                  set({ label, key: uniqueKey(slugify(label), takenKeys, reserved) });
                } else {
                  set({ label });
                }
              }}
            />
            {["offer_amount", "bid_amount"].includes(draft.type) && (
              <p className="m-0 text-xs text-muted-foreground">
                {__("Use {{minimum}} for the domain's minimum amount.", "domain-for-sale")}
              </p>
            )}
          </div>

          {!["radio", "checkboxes", "consent"].includes(draft.type) && (
            <div className="grid gap-1.5">
              <Label htmlFor="dfs-fb-placeholder">
                {draft.type === "select"
                  ? __("Empty choice text", "domain-for-sale")
                  : __("Placeholder", "domain-for-sale")}
              </Label>
              <Input
                id="dfs-fb-placeholder"
                value={draft.placeholder || ""}
                onChange={(e) => set({ placeholder: e.target.value })}
              />
            </div>
          )}

          {choice && (
            <div className="grid gap-1.5">
              <Label htmlFor="dfs-fb-options">{__("Choices", "domain-for-sale")}</Label>
              <Textarea
                id="dfs-fb-options"
                rows={4}
                value={optionsText}
                onChange={(e) => setOptionsText(e.target.value)}
                aria-invalid={invalidChoice || undefined}
              />
              <p className="m-0 text-xs text-muted-foreground">
                {__("One per line.", "domain-for-sale")}
              </p>
            </div>
          )}

          {draft.type === "number" && (
            <div className="grid grid-cols-2 gap-3">
              <div className="grid gap-1.5">
                <Label htmlFor="dfs-fb-min">{__("Minimum", "domain-for-sale")}</Label>
                <Input
                  id="dfs-fb-min"
                  type="number"
                  value={draft.min ?? ""}
                  onChange={(e) => set({ min: e.target.value })}
                />
              </div>
              <div className="grid gap-1.5">
                <Label htmlFor="dfs-fb-max">{__("Maximum", "domain-for-sale")}</Label>
                <Input
                  id="dfs-fb-max"
                  type="number"
                  value={draft.max ?? ""}
                  onChange={(e) => set({ max: e.target.value })}
                />
              </div>
            </div>
          )}

          {["text", "textarea"].includes(draft.type) && (
            <div className="grid gap-1.5">
              <Label htmlFor="dfs-fb-maxlength">
                {__("Maximum length", "domain-for-sale")}
              </Label>
              <Input
                id="dfs-fb-maxlength"
                type="number"
                min={1}
                className="w-40"
                value={draft.maxlength ?? ""}
                onChange={(e) => set({ maxlength: e.target.value })}
              />
            </div>
          )}

          {draft.type === "consent" && (
            <div className="grid grid-cols-2 gap-3">
              <div className="grid gap-1.5">
                <Label htmlFor="dfs-fb-link-label">{__("Link text", "domain-for-sale")}</Label>
                <Input
                  id="dfs-fb-link-label"
                  placeholder={__("e.g. terms of sale", "domain-for-sale")}
                  value={draft.link?.label || ""}
                  onChange={(e) => set({ link: { ...(draft.link || {}), label: e.target.value } })}
                />
              </div>
              <div className="grid gap-1.5">
                <Label htmlFor="dfs-fb-link-url">{__("Link URL", "domain-for-sale")}</Label>
                <Input
                  id="dfs-fb-link-url"
                  type="url"
                  placeholder="https://"
                  value={draft.link?.url || ""}
                  onChange={(e) => set({ link: { ...(draft.link || {}), url: e.target.value } })}
                />
              </div>
            </div>
          )}

          <div className="grid gap-1.5">
            <Label htmlFor="dfs-fb-help">{__("Help text", "domain-for-sale")}</Label>
            <Input
              id="dfs-fb-help"
              value={draft.help || ""}
              onChange={(e) => set({ help: e.target.value })}
            />
            <p className="m-0 text-xs text-muted-foreground">
              {__("Optional. A short line under the field.", "domain-for-sale")}
            </p>
          </div>

          <div className="grid gap-1.5">
            <Label htmlFor="dfs-fb-error">{__("Error message", "domain-for-sale")}</Label>
            <Input
              id="dfs-fb-error"
              placeholder={__("Use the site-wide messages", "domain-for-sale")}
              value={draft.error || ""}
              onChange={(e) => set({ error: e.target.value })}
            />
            <p className="m-0 text-xs text-muted-foreground">
              {__(
                "Optional. Shown when this field is left out or filled in wrongly, instead of the messages under Messages & Errors. {field} is the field's label.",
                "domain-for-sale",
              )}
            </p>
          </div>

          {!core && (
            <div className="grid gap-1.5">
              <Label htmlFor="dfs-fb-key">{__("Field key", "domain-for-sale")}</Label>
              <Input
                id="dfs-fb-key"
                value={draft.key || ""}
                disabled={frozen}
                aria-invalid={keyTaken || undefined}
                onChange={(e) =>
                  set({ key: e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, "_"), keyTouched: true })
                }
              />
              <p className="m-0 text-xs text-muted-foreground">
                {frozen
                  ? __(
                      "Saved offers and email tags refer to this key, so it can no longer change.",
                      "domain-for-sale",
                    )
                  : keyTaken
                    ? __("Another field already uses this key.", "domain-for-sale")
                    : sprintf(
                        __("Use it in emails as %s.", "domain-for-sale"),
                        `{field:${slugify(draft.key || draft.label)}}`,
                      )}
              </p>
            </div>
          )}

          <div className="grid gap-3 rounded-md border border-border p-3">
            <div className="flex items-center justify-between gap-4">
              <Label htmlFor="dfs-fb-required" className="font-normal">
                {__("Required", "domain-for-sale")}
              </Label>
              <Switch
                id="dfs-fb-required"
                on={draft.required}
                disabled={locked}
                onChange={(required) => set({ required })}
                label={__("Required", "domain-for-sale")}
              />
            </div>
            <div className="flex items-center justify-between gap-4">
              <Label htmlFor="dfs-fb-visible" className="font-normal">
                {__("Show on the form", "domain-for-sale")}
              </Label>
              <Switch
                id="dfs-fb-visible"
                on={draft.visible}
                disabled={locked}
                onChange={(visible) => set({ visible })}
                label={__("Show on the form", "domain-for-sale")}
              />
            </div>
          </div>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose}>
            {__("Cancel", "domain-for-sale")}
          </Button>
          <Button type="button" onClick={save} disabled={keyTaken || invalidChoice}>
            {state.isNew ? __("Add field", "domain-for-sale") : __("Update field", "domain-for-sale")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function PickerDialog({ open, types, form, pro, onPick, onClose }) {
  const custom = Object.entries(types).filter(
    ([, meta]) => !meta.core && (meta.forms || []).includes(form),
  );
  const core = Object.entries(types).filter(
    ([, meta]) => meta.core && (meta.forms || []).includes(form),
  );

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{__("Add a field", "domain-for-sale")}</DialogTitle>
          <DialogDescription>
            {__(
              "Built-in fields are always part of the form. Hide the ones you do not need from their card.",
              "domain-for-sale",
            )}
          </DialogDescription>
        </DialogHeader>

        <div className="grid gap-4">
          <div className="grid gap-2">
            <p className="m-0 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
              {__("Built-in", "domain-for-sale")}
            </p>
            <div className="flex flex-wrap gap-2">
              {core.map(([type, meta]) => (
                <span
                  key={type}
                  className="inline-flex items-center gap-1.5 rounded-md border border-dashed border-border px-3 py-2 text-sm text-muted-foreground"
                >
                  {meta.label}
                  <span className="text-xs">· {__("on the form", "domain-for-sale")}</span>
                </span>
              ))}
            </div>
          </div>

          {custom.length > 0 && (
            <div className="grid gap-2">
              <p className="m-0 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                {__("Your own questions", "domain-for-sale")}
              </p>
              <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {custom.map(([type, meta]) => {
                  const locked = meta.pro && !pro;
                  return (
                    <button
                      key={type}
                      type="button"
                      disabled={locked}
                      onClick={() => onPick(type)}
                      className="relative flex items-center justify-between gap-2 rounded-md border border-border bg-background px-3 py-2.5 text-left text-sm font-medium hover:border-primary hover:bg-accent disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:border-border disabled:hover:bg-background"
                    >
                      {meta.label}
                      {locked && <Pill tone="pro">Pro</Pill>}
                    </button>
                  );
                })}
              </div>
              {!pro && (
                <p className="m-0 text-xs text-muted-foreground">
                  <a
                    href={window.dfsPro?.upgradeUrl || "https://wpdomainforsale.com/pricing"}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="font-medium text-primary underline underline-offset-4"
                  >
                    {__("Upgrade to Pro", "domain-for-sale")}
                  </a>{" "}
                  {__("to ask your own questions: company, budget, a terms checkbox and more.", "domain-for-sale")}
                </p>
              )}
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function SubmitDialog({ open, form, label, onSave, onClose }) {
  const [draft, setDraft] = useState(label || "");
  const tokens = {
    offer: "{{price}}, {{startingPrice}}, {{highestPrice}}",
    fixed: "{{price}}, {{startingPrice}}, {{highestPrice}}",
    escrow: "{{price}}",
  }[form];

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{__("Submit button", "domain-for-sale")}</DialogTitle>
          <DialogDescription>
            {__("Always the last thing on the form.", "domain-for-sale")}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-1.5">
          <Label htmlFor="dfs-fb-submit">{__("Button label", "domain-for-sale")}</Label>
          <Input id="dfs-fb-submit" value={draft} onChange={(e) => setDraft(e.target.value)} />
          {tokens && (
            <p className="m-0 text-xs text-muted-foreground">
              {__("Placeholders:", "domain-for-sale")} {tokens}
            </p>
          )}
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose}>
            {__("Cancel", "domain-for-sale")}
          </Button>
          <Button type="button" onClick={() => onSave(draft)}>
            {__("Update button", "domain-for-sale")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ─── Preview ────────────────────────────────────────────────────────────────

function FormPreview({ layout }) {
  return (
    <div className="mx-auto grid w-full max-w-2xl gap-3 rounded-lg border border-border bg-background p-5">
      {(layout.rows || []).map((row) => {
        const fields = (row.fields || []).filter((f) => f.visible);
        if (!fields.length) return null;
        return (
          <div
            key={row.id}
            className="grid gap-3 sm:grid-cols-[repeat(var(--cols),minmax(0,1fr))]"
            style={{ "--cols": fields.length }}
          >
            {fields.map((field) => (
              <div key={field.id} className="grid min-w-0 gap-1.5">
                {field.type !== "consent" && field.label && (
                  <span className="text-sm font-medium">
                    {field.label}
                    {layout.required_marker && field.required && !/\*\s*$/.test(field.label) && (
                      <span className="ml-0.5 text-destructive">*</span>
                    )}
                  </span>
                )}
                <ControlPreview field={field} />
                {field.help && (
                  <span className="text-xs text-muted-foreground">{field.help}</span>
                )}
              </div>
            ))}
          </div>
        );
      })}
      <div className="rounded-md bg-primary py-2.5 text-center text-sm font-semibold text-primary-foreground">
        {layout.submit?.label}
      </div>
    </div>
  );
}

// ─── The builder ────────────────────────────────────────────────────────────

export default function FormBuilderField({ field, value, onChange }) {
  const cfg = field.settings || {};
  const types = cfg.types || {};
  const formsMeta = cfg.forms || {};
  const formKeys = Object.keys(formsMeta);
  const pro = !!cfg.pro;
  const maxPerRow = cfg.max_per_row || 2;
  const reserved = cfg.reserved || [];

  const [chosen, setActive] = useState(formKeys[0] || "offer");
  // Both builders edit the same option under the same field id, so moving
  // between Form Builder and Escrow Settings without a reload hands this
  // component the other builder's forms while keeping its state. A tab the
  // new builder does not offer falls back to its first form.
  const active = formKeys.includes(chosen) ? chosen : formKeys[0] || "offer";
  const [preview, setPreview] = useState(false);
  const [editing, setEditing] = useState(null); // { r, c, field, isNew, insert }
  const [picking, setPicking] = useState(null); // { r, c } | { newRow: true }
  const [submitOpen, setSubmitOpen] = useState(false);
  const [confirmReset, setConfirmReset] = useState(false);
  const [drag, setDrag] = useState(null); // { kind: 'field', r, c } | { kind: 'row', r }
  const [hover, setHover] = useState(null); // { type: 'cell', r, c } | { type: 'gap', at }

  const all = value && typeof value === "object" && value.forms ? value : { version: 1, forms: {} };
  const meta = formsMeta[active] || {};
  const available = meta.available !== false;
  const layout = all.forms?.[active] || meta.factory || { rows: [], submit: { label: "" } };
  const rows = layout.rows || [];

  // Keys that were saved before this visit: stored offers and email tags may
  // already use them, so the dialog no longer lets them change.
  const frozenKeys = useRef(null);
  if (frozenKeys.current === null) {
    frozenKeys.current = new Set(
      Object.values(all.forms || {})
        .flatMap((l) => allFields(l))
        .filter((f) => !types[f.type]?.core)
        .map((f) => f.key),
    );
  }

  const takenKeys = useMemo(() => new Set(allFields(layout).map((f) => f.key)), [layout]);

  const commit = (nextLayout) =>
    onChange({ ...all, version: 1, forms: { ...(all.forms || {}), [active]: nextLayout } });

  const setRows = (nextRows) => commit({ ...layout, rows: compact(nextRows) });

  const isLocked = (f) => (types[f.type]?.locked || []).includes(active);

  // A form that takes no questions of its own — the Escrow.com one stores
  // nothing to put the answers in — has nothing to add, only to reword.
  const canAdd = Object.values(types).some(
    (m) => !m.core && (m.forms || []).includes(active),
  );

  const proHint = !pro
    ? sprintf(__("Pro puts up to %d fields side by side.", "domain-for-sale"), cfg.max_row_pro || 4)
    : "";

  // ── Mutations ──

  const updateField = (r, c, next) => {
    const copy = clone(rows);
    const { keyTouched, ...clean } = next; // eslint-disable-line no-unused-vars
    copy[r].fields[c] = clean;
    setRows(copy);
  };

  const insertField = (target, fieldObj) => {
    const copy = clone(rows);
    if (target.newRow || target.r === undefined) {
      copy.push({ id: newId("r"), fields: [fieldObj] });
    } else if (copy[target.r].fields.length >= maxPerRow) {
      copy.splice(target.r + 1, 0, { id: newId("r"), fields: [fieldObj] });
    } else {
      copy[target.r].fields.splice(target.c, 0, fieldObj);
    }
    setRows(copy);
  };

  const moveField = (from, to) => {
    const copy = clone(rows);
    const [moved] = copy[from.r].fields.splice(from.c, 1);
    if (to.gap !== undefined) {
      copy.splice(to.gap, 0, { id: newId("r"), fields: [moved] });
    } else {
      let c = to.c;
      if (from.r === to.r && from.c < c) c -= 1;
      copy[to.r].fields.splice(c, 0, moved);
    }
    setRows(copy);
  };

  const moveRow = (from, to) => {
    const copy = clone(rows);
    const [row] = copy.splice(from, 1);
    copy.splice(from < to ? to - 1 : to, 0, row);
    setRows(copy);
  };

  const deleteRow = (r) => setRows(rows.filter((_, i) => i !== r));

  const newCustomField = (type) => {
    const m = types[type] || {};
    const label = m.label || type;
    return {
      id: newId("f"),
      type,
      key: uniqueKey(slugify(label), takenKeys, reserved),
      label,
      placeholder: "",
      help: "",
      required: false,
      visible: true,
      ...(CHOICE_TYPES.includes(type)
        ? { options: [__("Option 1", "domain-for-sale"), __("Option 2", "domain-for-sale")] }
        : {}),
      ...(type === "consent"
        ? { label: __("I agree to the", "domain-for-sale"), link: { label: "", url: "" } }
        : {}),
    };
  };

  // ── Drag and drop ──

  const endDrag = () => {
    setDrag(null);
    setHover(null);
  };

  const cellDragProps = (r, c) => ({
    draggable: available,
    onDragStart: (e) => {
      e.dataTransfer.effectAllowed = "move";
      e.dataTransfer.setData("text/plain", "field");
      setDrag({ kind: "field", r, c });
    },
    onDragEnd: endDrag,
    onDragOver: (e) => {
      if (drag?.kind !== "field") return;
      const full = rows[r].fields.length >= maxPerRow && drag.r !== r;
      if (full) return;
      e.preventDefault();
      e.stopPropagation();
      const rect = e.currentTarget.getBoundingClientRect();
      const before = e.clientX < rect.left + rect.width / 2;
      const target = { type: "cell", r, c: before ? c : c + 1 };
      if (hover?.type !== "cell" || hover.r !== target.r || hover.c !== target.c) setHover(target);
    },
    onDrop: (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (drag?.kind === "field" && hover?.type === "cell") {
        moveField(drag, { r: hover.r, c: hover.c });
      }
      endDrag();
    },
  });

  const renderGap = (at) => {
    const activeGap = hover?.type === "gap" && hover.at === at;
    return (
      <div
        key={`gap-${at}`}
        onDragOver={(e) => {
          if (!drag) return;
          e.preventDefault();
          if (!activeGap) setHover({ type: "gap", at });
        }}
        onDrop={(e) => {
          e.preventDefault();
          if (drag?.kind === "field") moveField(drag, { gap: at });
          if (drag?.kind === "row") moveRow(drag.r, at);
          endDrag();
        }}
        // The space between rows. It is also where a dragged field lands to
        // start a row of its own, or a dragged row to move, so it keeps its
        // height rather than collapsing to a hairline.
        className="relative h-5 sm:h-6"
      >
        {drag && (
          <div
            className={cn(
              "absolute inset-x-0 top-1/2 h-0.5 -translate-y-1/2 rounded",
              activeGap ? "bg-primary" : "bg-transparent",
            )}
          />
        )}
      </div>
    );
  };

  // ── Render ──

  const factory = meta.factory;

  return (
    <div className="grid gap-4 rounded-xl border border-border bg-card p-4 shadow-xs lg:p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        {formKeys.length === 1 ? (
          // One form, named by the heading above the card: the description
          // takes the title's place rather than restating it.
          <div className="grid min-w-0 flex-1 gap-1 text-sm text-muted-foreground">
            {field.desc && <p className="m-0">{field.desc}</p>}
            {meta.description && <p className="m-0">{meta.description}</p>}
          </div>
        ) : (
        <div role="tablist" className="flex flex-wrap gap-1 rounded-lg bg-muted p-1">
          {formKeys.map((key) => {
            const on = key === active;
            return (
              <button
                key={key}
                type="button"
                role="tab"
                aria-selected={on}
                onClick={() => {
                  setActive(key);
                  endDrag();
                }}
                className={cn(
                  "inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors",
                  on
                    ? "bg-background text-foreground shadow-sm"
                    : "text-muted-foreground hover:text-foreground",
                )}
              >
                {formsMeta[key].label}
                {formsMeta[key].available === false && <Pill tone="pro">Pro</Pill>}
              </button>
            );
          })}
        </div>
        )}

        <div className="flex shrink-0 flex-wrap items-center gap-2">
          <Button
            type="button"
            variant={preview ? "default" : "outline"}
            size="sm"
            onClick={() => setPreview((p) => !p)}
            aria-pressed={preview}
          >
            {__("Preview", "domain-for-sale")}
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={!available || !factory}
            onClick={() => setConfirmReset(true)}
          >
            {__("Reset to default", "domain-for-sale")}
          </Button>
        </div>
      </div>

      {formKeys.length > 1 && (field.desc || meta.description) && (
        <div className="grid gap-1 text-sm text-muted-foreground">
          {field.desc && <p className="m-0">{field.desc}</p>}
          {meta.description && (
            <p className="m-0">
              {formKeys.length > 1 && (
                <span className="font-medium text-foreground">{meta.label}: </span>
              )}
              {meta.description}
            </p>
          )}
        </div>
      )}

      {!available ? (
        <div className="relative overflow-hidden rounded-lg border border-border">
          <div className="pointer-events-none select-none p-4 opacity-40" aria-hidden="true">
            <FormPreview layout={layout} />
          </div>
          <div className="absolute inset-0 flex items-center justify-center bg-background/60 p-4">
            <div className="grid max-w-sm justify-items-center gap-3 rounded-lg border border-border bg-card p-5 text-center shadow-md">
              <Crown className="size-6 text-amber-500" />
              <p className="m-0 text-sm">
                {sprintf(
                  __("The %s form ships with Domain for Sale Pro. Upgrade to choose its fields.", "domain-for-sale"),
                  meta.label,
                )}
              </p>
              <Button asChild size="sm">
                <a
                  href={window.dfsPro?.upgradeUrl || "https://wpdomainforsale.com/pricing"}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {__("Upgrade to Pro", "domain-for-sale")}
                </a>
              </Button>
            </div>
          </div>
        </div>
      ) : preview ? (
        <FormPreview layout={layout} />
      ) : (
        <>
        <div className="grid rounded-xl border border-border bg-muted/40 px-4 pb-5 sm:px-6 sm:pb-6">
          {renderGap(0)}
          {rows.map((row, r) => {
            const hasCore = row.fields.some((f) => types[f.type]?.core);
            const full = row.fields.length >= maxPerRow;

            return (
              <div key={row.id}>
                <div
                  className={cn(
                    "group/row relative rounded-xl border border-border bg-card shadow-xs transition-shadow hover:shadow-sm",
                    drag?.kind === "row" && drag.r === r && "opacity-40",
                  )}
                >
                  {/* The row's own controls — move, reorder, delete — kept off
                      the card until it is pointed at or tabbed into, so the
                      fields read as the form they make. */}
                  <div className="absolute -top-3.5 right-4 z-10 flex items-center gap-0.5 rounded-lg border border-border bg-card p-0.5 opacity-0 shadow-sm transition-opacity focus-within:opacity-100 group-hover/row:opacity-100">
                    <button
                      type="button"
                      draggable
                      onDragStart={(e) => {
                        e.dataTransfer.effectAllowed = "move";
                        e.dataTransfer.setData("text/plain", "row");
                        setDrag({ kind: "row", r });
                      }}
                      onDragEnd={endDrag}
                      className="inline-flex size-7 cursor-grab items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground active:cursor-grabbing"
                      title={__("Drag to move this row", "domain-for-sale")}
                    >
                      <GripVertical className="size-3.5" />
                    </button>
                    <button
                      type="button"
                      disabled={r === 0}
                      onClick={() => moveRow(r, r - 1)}
                      className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-30"
                      title={__("Move row up", "domain-for-sale")}
                    >
                      <ArrowUp className="size-3.5" />
                    </button>
                    <button
                      type="button"
                      disabled={r === rows.length - 1}
                      onClick={() => moveRow(r, r + 2)}
                      className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-30"
                      title={__("Move row down", "domain-for-sale")}
                    >
                      <ArrowDown className="size-3.5" />
                    </button>
                    <button
                      type="button"
                      disabled={hasCore}
                      onClick={() => deleteRow(r)}
                      className="inline-flex size-7 items-center justify-center rounded-md text-destructive hover:bg-destructive/10 disabled:text-muted-foreground disabled:opacity-30"
                      title={
                        hasCore
                          ? __("Rows with built-in fields cannot be deleted. Hide the fields instead.", "domain-for-sale")
                          : __("Delete row", "domain-for-sale")
                      }
                    >
                      <Trash2 className="size-3.5" />
                    </button>
                  </div>

                  <div
                    className="grid min-w-0 divide-y divide-border overflow-hidden rounded-xl md:grid-cols-[repeat(var(--cols),minmax(0,1fr))] md:divide-x md:divide-y-0"
                    style={{ "--cols": row.fields.length }}
                  >
                    {row.fields.map((f, c) => (
                      <FieldCard
                        key={f.id}
                        field={f}
                        meta={types[f.type]}
                        locked={isLocked(f)}
                        marker={!!layout.required_marker}
                        rowFull={full || !canAdd}
                        proHint={full && !pro && row.fields.length < (cfg.max_row_pro || 4) ? proHint : ""}
                        canMoveLeft={c > 0}
                        canMoveRight={c < row.fields.length - 1}
                        dropBefore={hover?.type === "cell" && hover.r === r && hover.c === c}
                        dropAfter={
                          hover?.type === "cell" &&
                          hover.r === r &&
                          hover.c === row.fields.length &&
                          c === row.fields.length - 1
                        }
                        dragProps={cellDragProps(r, c)}
                        note={
                          active === "fixed" && f.type === "offer_amount"
                            ? __(
                                "Only on domains that also accept offers below the asking price.",
                                "domain-for-sale",
                              )
                            : ""
                        }
                        onEdit={() => setEditing({ r, c, field: f })}
                        onToggleVisible={() => updateField(r, c, { ...f, visible: !f.visible })}
                        onAddBeside={(side) => setPicking({ r, c: side === "before" ? c : c + 1 })}
                        onMove={(dir) => {
                          if (dir === "left") moveField({ r, c }, { r, c: c - 1 });
                          if (dir === "right") moveField({ r, c }, { r, c: c + 2 });
                        }}
                        onDuplicate={() =>
                          insertField(
                            { r, c: c + 1 },
                            { ...clone(f), id: newId("f"), key: uniqueKey(f.key, takenKeys, reserved) },
                          )
                        }
                        onDelete={() => {
                          const copy = clone(rows);
                          copy[r].fields.splice(c, 1);
                          setRows(copy);
                        }}
                      />
                    ))}
                  </div>
                </div>
                {renderGap(r + 1)}
              </div>
            );
          })}

          {/* The button, as the buyer will see it. A click rewords it. */}
          <div className="relative grid gap-3 rounded-xl border border-dashed border-border bg-card/60 p-4 sm:p-5">
            <div className="flex items-center justify-between gap-3">
              <span className="text-[15px] font-medium">{__("Submit button", "domain-for-sale")}</span>
              <button
                type="button"
                onClick={() => setSubmitOpen(true)}
                className="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                title={__("Edit button", "domain-for-sale")}
              >
                <Pencil className="size-4" />
                <span className="sr-only">{__("Edit button", "domain-for-sale")}</span>
              </button>
            </div>
            <button
              type="button"
              onClick={() => setSubmitOpen(true)}
              className="w-full truncate rounded-lg bg-primary px-4 py-3 text-center text-[15px] font-semibold text-primary-foreground transition-opacity hover:opacity-90"
              title={__("Edit button", "domain-for-sale")}
            >
              {layout.submit?.label}
            </button>
          </div>

          {canAdd && (
            <div className="flex justify-center pt-5 sm:pt-6">
              <button
                type="button"
                onClick={() => setPicking({ newRow: true })}
                className="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-muted-foreground/40 bg-card/60 px-5 py-2.5 text-sm font-medium text-foreground transition-colors hover:border-primary hover:bg-card"
              >
                <Plus className="size-4" /> {__("Add row", "domain-for-sale")}
              </button>
            </div>
          )}
        </div>

        <div className="flex justify-end">
          <label className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            <Switch
              on={!!layout.required_marker}
              onChange={(on) => commit({ ...layout, required_marker: on })}
              label={__("Mark required fields with *", "domain-for-sale")}
            />
            {__("Mark required fields with *", "domain-for-sale")}
          </label>
        </div>
        </>
      )}

      {picking && (
        <PickerDialog
          open
          types={types}
          form={active}
          pro={pro}
          onClose={() => setPicking(null)}
          onPick={(type) => {
            const target = picking;
            setPicking(null);
            setEditing({ field: newCustomField(type), isNew: true, insert: target });
          }}
        />
      )}

      {editing && (
        <FieldDialog
          key={editing.field.id}
          state={editing}
          types={types}
          form={active}
          reserved={reserved}
          takenKeys={takenKeys}
          frozenKeys={frozenKeys.current}
          onClose={() => setEditing(null)}
          onSave={(next) => {
            const { keyTouched, ...clean } = next; // eslint-disable-line no-unused-vars
            if (editing.isNew) insertField(editing.insert || { newRow: true }, clean);
            else updateField(editing.r, editing.c, clean);
            setEditing(null);
          }}
        />
      )}

      {submitOpen && (
        <SubmitDialog
          open
          form={active}
          label={layout.submit?.label}
          onClose={() => setSubmitOpen(false)}
          onSave={(label) => {
            commit({ ...layout, submit: { ...(layout.submit || {}), label } });
            setSubmitOpen(false);
          }}
        />
      )}

      <Dialog open={confirmReset} onOpenChange={setConfirmReset}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{__("Reset this form?", "domain-for-sale")}</DialogTitle>
            <DialogDescription>
              {sprintf(
                __(
                  "The %s form goes back to the plugin's own fields and wording. Your own questions on it are removed. Nothing changes until you save.",
                  "domain-for-sale",
                ),
                meta.label,
              )}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setConfirmReset(false)}>
              {__("Cancel", "domain-for-sale")}
            </Button>
            <Button
              type="button"
              variant="destructive"
              onClick={() => {
                commit(clone(factory));
                setConfirmReset(false);
              }}
            >
              {__("Reset form", "domain-for-sale")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
