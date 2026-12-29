/**
 * A Pro-gated settings panel: its own fields, shown but unreadable, behind a
 * centered upgrade card.
 *
 * Why show the fields at all rather than an empty screen — the blurred layer is
 * the pitch. A seller looking at Escrow Settings can see that the panel holds
 * account credentials, transaction terms and the buy-now form's copy, which is
 * what makes "Upgrade to Pro" mean something specific instead of being an
 * unexplained wall. It is `aria-hidden` and `inert`, so nothing under it is
 * readable to a screen reader, focusable by keyboard, or clickable — only the
 * card's own button is reachable.
 *
 * This is the section-level gate. It sits alongside two others that work at
 * finer grain: `ProGate`/`ProTag` lock a single field or a single option inside
 * an otherwise-free panel, and `SettingsRest::save_settings()` strips every
 * Pro-only id server-side, so none of these is load-bearing for security — this
 * one is purely what the seller sees.
 */

import { Crown } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { getUpgradeUrl } from "@/lib/pro";
import { __ } from "@/lib/i18n";

/**
 * @param {boolean} compact Size the card for a dialog rather than a settings
 *   panel. The full-size card is a fifth of a settings screen tall and offset
 *   from the top so it clears the fold; dropped into a dialog it is taller than
 *   the body it sits in, and everything below the heading is clipped.
 */
export default function ProUpgradeOverlay({ title, description, compact = false, children }) {
  const upgradeUrl = getUpgradeUrl();

  return (
    <div className="relative">
      {/*
       * The real panel, blurred out. `pointer-events-none` stops it being
       * clicked; `inert` takes its ~20 inputs out of the tab order and the
       * accessibility tree, so the card below is the only thing here anyone can
       * reach. It must be `inert={true}` and not `inert=""` — React 19 treats
       * the empty string as falsy and drops the attribute entirely, which left
       * every blurred field still reachable by keyboard.
       */}
      <div
        className="pointer-events-none select-none opacity-60 blur-[3px]"
        aria-hidden="true"
        inert={true}
      >
        {children}
      </div>

      {/*
       * Pinned over the fields rather than placed after them, so the card lands
       * in the same spot whatever the panel's length. `items-start` with a top
       * pad instead of `items-center`: on a long panel a vertically centred card
       * sits below the fold, and the seller scrolls past blurred fields looking
       * for the thing that explains them.
       */}
      <div
        className={cn(
          "absolute inset-0 flex justify-center px-4",
          // Centred in a dialog, which is short enough that the card cannot
          // fall below the fold; top-anchored in a panel, which is not.
          compact ? "items-center" : "items-start pt-16 sm:pt-24",
        )}
      >
        <div
          className={cn(
            "w-full rounded-xl border border-border bg-card text-center shadow-lg",
            compact ? "max-w-sm px-6 py-6" : "max-w-md px-8 py-10",
          )}
        >
          <Crown
            className={cn(
              "mx-auto text-orange-500 dark:text-orange-400",
              compact ? "size-8" : "size-11",
            )}
            style={{ fill: "currentColor", stroke: "none" }}
            aria-hidden="true"
          />

          <h2
            className={cn(
              "m-0 font-bold text-foreground",
              compact ? "mt-3 mb-1.5 text-lg" : "mt-4 mb-2.5 text-xl",
            )}
          >
            {title || __("Upgrade to Pro", "domain-for-sale")}
          </h2>

          <p
            className={cn(
              "m-0 text-sm leading-relaxed text-muted-foreground",
              compact ? "mb-4" : "mb-6",
            )}
          >
            {description ||
              __(
                "Unlock advanced features and take your domain selling experience to the next level with Domain For Sale Pro.",
                "domain-for-sale",
              )}
          </p>

          <Button asChild size={compact ? "default" : "lg"} className="gap-2">
            <a href={upgradeUrl} target="_blank" rel="noreferrer">
              <Crown className="size-4" aria-hidden="true" />
              {__("Upgrade to Pro", "domain-for-sale")}
            </a>
          </Button>
        </div>
      </div>
    </div>
  );
}
