/**
 * Pro gating UI primitives for the Free admin.
 *
 * `ProTag` is a small, non-interactive "PRO" pill (grey, uppercase) matching the
 * legacy Free design — used both as the per-option marker and, via `ProGate`,
 * as the whole-field marker pinned to the control's top-left. `ProGate` wraps a
 * control: when locked it dims it, blocks interaction, and shows the tag. There
 * is intentionally no link/navigation — this is a pure visual lock.
 */

import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";

export function ProTag({ className = "" }) {
  return (
    <span
      className={cn(
        "ml-1.5 inline-flex items-center rounded-[3px] bg-slate-200 px-1.5 align-middle text-[10px] font-semibold uppercase leading-[16px] tracking-wide text-slate-600 dark:bg-slate-700 dark:text-slate-300",
        className,
      )}
    >
      {__("Pro", "domain-for-sale")}
    </span>
  );
}

export function ProGate({ locked, children }) {
  if (!locked) return children;
  return (
    <div className="relative">
      <div className="pointer-events-none select-none opacity-50">{children}</div>
      {/* Whole-field PRO marker pinned to the control's top-left (matches the
          legacy Free version). Non-interactive — purely a visual lock. */}
      <ProTag className="pointer-events-none absolute left-0 top-0 z-10 ml-0" />
    </div>
  );
}
