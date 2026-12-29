/**
 * Full-section "Upgrade to Pro" teaser — shown for Pro-gated pages and settings
 * panels in the Free build. Matches the centered crown + CTA design.
 */

import { Crown } from "lucide-react";

import { Button } from "@/components/ui/button";
import { getUpgradeUrl } from "@/lib/pro";
import { __ } from "@/lib/i18n";

export default function ProUpgrade({ title, description }) {
  const upgradeUrl = getUpgradeUrl();

  return (
    <div className="flex flex-col items-center justify-center px-6 py-16 text-center">
        <Crown
          className="size-16 text-orange-500 dark:text-orange-400"
          style={{ fill: "currentColor", stroke: "none" }}
          aria-hidden="true"
        />

      <h2 className="m-0 mb-3 text-2xl font-bold text-foreground">
        {title || __("Upgrade to Pro", "domain-for-sale")}
      </h2>

      <p className="m-0 mb-5 max-w-md text-sm leading-relaxed text-muted-foreground">
        {description ||
          __(
            "Unlock advanced features and take your domain selling experience to the next level with Domain For Sale Pro.",
            "domain-for-sale",
          )}
      </p>

      <Button asChild size="lg" className="gap-2">
        <a href={upgradeUrl} target="_blank" rel="noreferrer">
          <Crown className="size-4" aria-hidden="true" />
          {__("Upgrade to Pro", "domain-for-sale")}
        </a>
      </Button>
    </div>
  );
}
