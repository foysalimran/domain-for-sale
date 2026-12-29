import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { __ } from "@/lib/i18n";
import {
  Play,
  FileText,
  LifeBuoy,
  Star,
  ExternalLink,
  Clapperboard,
  Check,
  X,
  Download,
  Clock,
  ArrowUpRight,
  Plus,
  ArrowRight,
  PanelLeft,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import SettingsRail from "@/components/layout/SettingsRail";
import { cn } from "@/lib/utils";

const helpCfg = () => window.domainForSaleHelp || {};
const offersCfg = () => window.domainForSaleOffers || {};
const img = (file) => {
  const cfg = window.domainForSaleHelp || {};
  const offers = window.domainForSaleOffers || {};
  return `${offers.dirUrl || cfg.dirUrl || ""}src/Admin/HelpPage/assets/images/${file}`;
};
const asset = (file) => {
  const offers = window.domainForSaleOffers || {};
  const cfg = window.domainForSaleHelp || {};
  return `${offers.dirUrl || cfg.dirUrl || ""}src/Admin/assets/images/${file}`;
};

const LIST = "PL_Vf9qsWW465o-v7DCJsF4973aUEvh_p9";
const CHANNEL_URL = "https://www.youtube.com/@themeatelier";

const VIDEOS = [
  {
    id: "uSvTpFGqTaY",
    title: __("Domain For Sale WordPress Plugin - Overview", "domain-for-sale"),
    duration: "6:39",
  },
  {
    id: "lKGM9NOyvRk",
    title: __("Import & Export Domains, Listings, and Settings", "domain-for-sale"),
    duration: "2:27",
  },
];

const PRO_FEATURES = [
  {
    text: __("Multiple Layout Variants for Landing Pages", "domain-for-sale"),
    hot: true,
  },
  {
    text: __("Receive Domain Offers via Contact Form", "domain-for-sale"),
    hot: true,
  },
  {
    text: __("Escrow.com Secure Payment Integration", "domain-for-sale"),
    hot: false,
  },
  {
    text: __("Analytics Dashboard & Performance Charts", "domain-for-sale"),
    hot: true,
  },
  {
    text: __("Custom Color Scheme & Advanced Styles", "domain-for-sale"),
    hot: false,
  },
  {
    text: __("Automatic Updates & Priority Support", "domain-for-sale"),
    hot: false,
  },
];

const LITE_VS_PRO = [
  { feature: __("All Free Version Features", "domain-for-sale"), free: true, pro: true },
  { feature: __("Layout Variants for landing pages and single pages", "domain-for-sale"), free: "1", pro: "3" },
  { feature: __("Unlimited domain listing to showcase multiple domains", "domain-for-sale"), free: true, pro: true },
  { feature: __("Bulk Domain Import (Upload Multiple Domains via CSV/XML/JSON)", "domain-for-sale"), free: true, pro: true },
  { feature: __("Apply Layout by Single/Multi Page Select", "domain-for-sale"), free: false, pro: true },
  { feature: __("Assign Template rules (which design draws which domains)", "domain-for-sale"), free: __("1 rule", "domain-for-sale"), pro: __("Unlimited", "domain-for-sale") },
  { feature: __("Rules by category or by named domains", "domain-for-sale"), free: false, pro: true },
  { feature: __("Choose which design a single domain renders (Template override)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Bulk edit many domains at once (price, status, category, landing page)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Dynamic placeholders in template copy ({domain}, {price}, {length}, {extension})", "domain-for-sale"), free: true, pro: true },
  { feature: __("Domain age placeholder ({age}, read from the domain registry)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Receive Domain Offers", "domain-for-sale"), free: false, pro: true },
  { feature: __("Escrow.com Integration (Secure Payment Form)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Buyer Invitation System (Send Escrow Links)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Dual Offer & Escrow Workflow", "domain-for-sale"), free: false, pro: true },
  { feature: __("Drag & Drop Contact Info", "domain-for-sale"), free: "2", pro: "Unlimited" },
  { feature: __("Recommended Domains (Layout 02)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Pre Defined Color Scheme", "domain-for-sale"), free: "4", pro: "4" },
  { feature: __("Custom Color Scheme", "domain-for-sale"), free: false, pro: true },
  { feature: __("Advanced Style Settings: Width, Gap, Background, Overlay, Typography", "domain-for-sale"), free: true, pro: true },
  { feature: __("List All Offers Inside Offers Menu", "domain-for-sale"), free: true, pro: true },
  { feature: __("Export Offers As CSV", "domain-for-sale"), free: false, pro: true },
  { feature: __("Advanced Filtering For Offers", "domain-for-sale"), free: true, pro: true },
  { feature: __("Analytics Dashboard", "domain-for-sale"), free: false, pro: true },
  { feature: __("Domain Performance Trendline Chart (Impressions & Offers)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Average Offers Analytics (Donut Chart)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Domain Performance List (Impressions, Offers & Status)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Currency (US Dollars (USD), Euros (EUR), Australian Dollars (AUD))", "domain-for-sale"), free: true, pro: true },
  { feature: __("Form Fields Label & Placeholder Changing Options", "domain-for-sale"), free: true, pro: true },
  { feature: __("Google reCAPTCHA (V3 & V2)", "domain-for-sale"), free: false, pro: true },
  { feature: __("Offer Notifications for Admin", "domain-for-sale"), free: true, pro: true },
  { feature: __("Bidder Confirmation Email", "domain-for-sale"), free: true, pro: true },
  { feature: __("Bidder Email Verification Feature", "domain-for-sale"), free: false, pro: true },
  { feature: __("Option to Change Form Messages & Errors", "domain-for-sale"), free: true, pro: true },
  { feature: __("Custom (CSS & JavaScript)", "domain-for-sale"), free: true, pro: true },
  { feature: __("Clean-up Data on Deletion", "domain-for-sale"), free: true, pro: true },
  { feature: __("CSV, XML, and JSON import/export support for Domains", "domain-for-sale"), free: true, pro: true },
  { feature: __("CSV, XML, and JSON import/export support for Listings", "domain-for-sale"), free: true, pro: true },
  { feature: __("Settings Import & Export (JSON)", "domain-for-sale"), free: true, pro: true },
];

const PRO_PLUGINS = [
  {
    name: __("Domain For Sale Plugin for WordPress", "domain-for-sale"),
    desc: __("The ultimate WordPress plugin for domain sales, appraisals, auctions, and marketplace management.", "domain-for-sale"),
    url: "https://wpdomainforsale.com/pricing/",
    icon: asset("domain-for-sale-icon.webp"),
  },
  {
    name: __("Eventful - Event Showcase Addon for The Events Calendar", "domain-for-sale"),
    desc: __("With Eventful, you can effortlessly create intelligent layouts for The Events Calendar plugin, effectively addressing and resolving compatibility issues that may arise.", "domain-for-sale"),
    url: "https://wpeventful.com/pricing/",
    icon: asset("eventful.webp"),
  },
  {
    name: __("Darkify - WordPress Dark Mode Plugin", "domain-for-sale"),
    desc: __("Darkify – is an extremely advanced dark mode plugin for any WordPress website. The plugin has the option to enable a dark mode switcher for the front end and also WordPress admin.", "domain-for-sale"),
    url: "https://darkifywp.com/pricing/",
    icon: asset("dark-sun.svg"),
  },
  {
    name: __("WhatsApp Chat Help - Chat Support Plugin for WordPress", "domain-for-sale"),
    desc: __("WhatsApp Chat Help allows website owners to easily add a WhatsApp chat support button to their WordPress site.", "domain-for-sale"),
    url: "http://wpchathelp.com/pricing/",
    icon: asset("chat-help.webp"),
  },
  {
    name: __("Better Chat Support - WordPress Chat Plugin", "domain-for-sale"),
    desc: __("Add a Facebook Messenger live chat button to your WordPress site and connect with visitors in real time to turn them into loyal customers.", "domain-for-sale"),
    url: "https://greetplayer.com/pricing/",
    icon: asset("messenger.webp"),
  },
  {
    name: __("GreetPlayer – Video Player, Video Bubble, Audio Player & Lead Capture", "domain-for-sale"),
    desc: __("Video and audio player, floating video bubble and playlists with call-to-action buttons and built-in analytics.", "domain-for-sale"),
    url: "https://greetplayer.com/",
    icon: asset("greet-logo.webp"),
  },
];

const TESTIMONIALS = [
  {
    name: "Techspecx",
    title: __("A Fantastic Plugin For Domain Name Selling", "domain-for-sale"),
    url: "https://wordpress.org/support/topic/a-fantastic-plugin-for-domain-name-selling/",
    text: __("This is a simple and easy plugin if you sell domain names. I am testing it now and it works great. Cheers to the developer. Thank you.", "domain-for-sale"),
    avatar: "user1.webp",
  },
  {
    name: "Zerobeat",
    title: __("A no-frills domain selling plugin with great support!", "domain-for-sale"),
    url: "https://wordpress.org/support/topic/a-no-frills-domain-selling-plugin-with-great-support/",
    text: "This is a very crisp no-frills plugin for selling a domain name. I modified the template to use it as a 'Available for Collaboration' template instead of the default 'For Sale' template. It has all the essential features in-built for such a page, like fill-in forms etc.",
    avatar: "user2.webp",
  },
  {
    name: "Crowandravener",
    title: __("Simple and Reliable Domain Selling Plugin", "domain-for-sale"),
    url: "https://wordpress.org/support/topic/simple-and-reliable-domain-selling-plugin/",
    text: __("Easy to set up and start selling domains right away. Works perfectly and the support team went above and beyond—highly recommended for anyone looking for a WordPress domain selling solution.", "domain-for-sale"),
    avatar: "user3.webp",
  },
];

const TABS = [
  { key: "get-start", label: __("Get Started", "domain-for-sale") },
  { key: "recommended", label: __("Recommended", "domain-for-sale") },
  { key: "lite-to-pro", label: __("Lite Vs Pro", "domain-for-sale") },
  { key: "pro-plugins", label: __("Pro Plugins", "domain-for-sale") },
];

// ── Pro Promo Card ───────────────────────────────────────────────────────────
function ProPromoCard({ demoUrl, onSeeComparison }) {
  return (
    <aside className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
      <div className="bg-gradient-to-b from-primary/5 to-card px-6 pb-6 pt-6">
        <h3 className="m-0 text-[15px] font-extrabold leading-snug text-foreground">
          {__("Go Pro & Unlock More!", "domain-for-sale")} 🚀
        </h3>
        <p className="mb-0 mt-2 text-sm leading-relaxed text-muted-foreground">
          {__("Unlock the full potential of Domain For Sale to maximize your domain sales.", "domain-for-sale")}
        </p>
        <ul className="m-0 mt-5 list-none space-y-3 p-0">
          {PRO_FEATURES.map((feat, i) => (
            <li key={i} className="flex items-start gap-2.5 text-sm font-medium text-foreground">
              <span className="mt-px shrink-0 text-base leading-none text-primary">✦</span>
              <span>{feat.text}{feat.hot ? " 🔥" : ""}</span>
            </li>
          ))}
        </ul>
        <div className="mt-6 flex flex-wrap items-center gap-4">
          <a
            href={`${demoUrl}pricing/?ref=1`}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground no-underline shadow-sm transition-opacity hover:text-primary-foreground hover:opacity-90"
          >
            👑 {__("Upgrade to Pro", "domain-for-sale")}
          </a>
          <button
            type="button"
            onClick={onSeeComparison}
            className="text-sm font-semibold text-muted-foreground underline decoration-border underline-offset-2 transition-colors hover:text-foreground"
          >
            {__("Lite vs Pro", "domain-for-sale")}
          </button>
        </div>
      </div>
    </aside>
  );
}

// ── Reviews Showcase ─────────────────────────────────────────────────────────
function ReviewCard({ review }) {
  return (
    <article className="relative flex h-full flex-col rounded-xl border border-border bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
      <span className="absolute right-4 top-4 text-[32px] leading-none text-border">❝</span>
      <div className="flex text-amber-400">
        {Array.from({ length: 5 }).map((_, i) => (
          <Star key={i} className="size-[13px]" fill="currentColor" />
        ))}
      </div>
      <a
        href={review.url}
        target="_blank"
        rel="noreferrer"
        className="relative z-10 mb-1.5 mt-3 block text-sm font-bold leading-snug text-foreground no-underline hover:text-primary"
      >
        {review.title}
      </a>
      <p className="relative z-10 m-0 line-clamp-4 text-sm leading-relaxed text-muted-foreground">{review.text}</p>
      <div className="mt-5 flex items-center gap-3 border-t border-border/50 pt-4">
        <img
          src={img(review.avatar)}
          alt={review.name}
          className="h-9 w-9 rounded-full bg-muted object-cover"
        />
        <div className="min-w-0">
          <div className="truncate text-sm font-semibold text-foreground">{review.name}</div>
          <a
            href="https://wordpress.org/support/plugin/domain-for-sale/reviews/"
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 text-[11px] font-medium text-primary no-underline hover:underline"
          >
            {__("Verified on WordPress.org", "domain-for-sale")} <ExternalLink size={10} />
          </a>
        </div>
      </div>
    </article>
  );
}

function ReviewsShowcase() {
  return (
    <div>
      <div className="text-center">
        <h2 className="mb-0 mt-1 text-2xl font-bold text-foreground">
          {__("What our users are saying", "domain-for-sale")}
        </h2>
        <div className="mt-2 flex items-center justify-center gap-2">
          <div className="flex text-amber-400">
            {Array.from({ length: 5 }).map((_, i) => (
              <Star key={i} className="size-4" fill="currentColor" />
            ))}
          </div>
          <span className="text-sm font-semibold text-foreground">5.0</span>
          <span className="text-sm text-muted-foreground">{__("from 5 reviews", "domain-for-sale")}</span>
        </div>
      </div>
      <div className="mt-6 grid gap-4 @xl:grid-cols-2 @3xl:grid-cols-3">
        {TESTIMONIALS.map((t) => (
          <ReviewCard key={t.name} review={t} />
        ))}
      </div>
      <div className="mt-5 text-center">
        <a
          href="https://wordpress.org/support/plugin/domain-for-sale/reviews/"
          target="_blank"
          rel="noreferrer"
          className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-4 py-2 text-xs font-semibold text-muted-foreground no-underline transition-colors hover:border-border hover:bg-muted/50"
        >
          {__("Read all reviews", "domain-for-sale")} <ArrowRight className="size-3.5" />
        </a>
      </div>
    </div>
  );
}

// ── Feature Cell (Lite vs Pro table) ─────────────────────────────────────────
function FeatureCell({ value }) {
  if (value === true) return <Check className="mx-auto size-5 text-green-600" />;
  if (value === false) return <X className="mx-auto size-5 text-red-400" />;
  return <span className="font-semibold">{value}</span>;
}

// ── Star Rating (plugin cards) ───────────────────────────────────────────────
function StarRating({ rating, count }) {
  const stars = Math.round((rating || 0) / 20);
  return (
    <span className="inline-flex items-center gap-1">
      <span className="inline-flex text-amber-500">
        {Array.from({ length: 5 }).map((_, i) => (
          <Star key={i} className="size-3.5" fill={i < stars ? "currentColor" : "none"} />
        ))}
      </span>
      {count != null && (
        <span className="text-xs text-muted-foreground">({count})</span>
      )}
    </span>
  );
}

function timeSince(ts) {
  const seconds = Math.floor(Date.now() / 1000 - ts);
  const intervals = [
    [31536000, "year"],
    [2592000, "month"],
    [604800, "week"],
    [86400, "day"],
  ];
  for (const [s, label] of intervals) {
    const count = Math.floor(seconds / s);
    if (count >= 1) return `${count} ${label}${count > 1 ? "s" : ""} ago`;
  }
  return "just now";
}

// ── Recommended Plugins ──────────────────────────────────────────────────────
function RecommendedPlugins() {
  const [plugins, setPlugins] = useState([]);
  const [loading, setLoading] = useState(true);
  const [actionStatus, setActionStatus] = useState({});
  const cfg = offersCfg();

  const fetchPlugins = useCallback(() => {
    if (!cfg.restUrl) { setLoading(false); return; }
    fetch(`${cfg.restUrl}/help/recommended-plugins`, {
      headers: { "X-WP-Nonce": cfg.nonce },
      credentials: "same-origin",
    })
      .then((r) => (r.ok ? r.json() : []))
      .then((data) => { setPlugins(data); setLoading(false); })
      .catch(() => setLoading(false));
  }, [cfg.restUrl, cfg.nonce]);

  useEffect(() => { fetchPlugins(); }, [fetchPlugins]);

  const installPlugin = useCallback(
    async (slug) => {
      setActionStatus((prev) => ({ ...prev, [slug]: "installing" }));
      try {
        const res = await fetch(`${cfg.restUrl}/help/install-plugin`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": cfg.nonce },
          body: JSON.stringify({ slug }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || "Install failed");
        setPlugins((prev) => prev.map((p) => (p.slug === slug ? { ...p, is_installed: true } : p)));
        setActionStatus((prev) => ({ ...prev, [slug]: null }));
      } catch {
        setActionStatus((prev) => ({ ...prev, [slug]: "error" }));
      }
    },
    [cfg.restUrl, cfg.nonce],
  );

  const activatePlugin = useCallback(
    async (slug) => {
      setActionStatus((prev) => ({ ...prev, [slug]: "activating" }));
      try {
        const res = await fetch(`${cfg.restUrl}/help/activate-plugin`, {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-WP-Nonce": cfg.nonce },
          body: JSON.stringify({ slug }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || "Activate failed");
        setPlugins((prev) => prev.map((p) => (p.slug === slug ? { ...p, is_active: true } : p)));
        setActionStatus((prev) => ({ ...prev, [slug]: null }));
      } catch {
        setActionStatus((prev) => ({ ...prev, [slug]: "error" }));
      }
    },
    [cfg.restUrl, cfg.nonce],
  );

  if (loading) {
    return (
      <div className="grid gap-4 @3xl:grid-cols-2">
        {Array.from({ length: 4 }).map((_, i) => (
          <div key={i} className="animate-pulse rounded-xl border border-border bg-card p-5">
            <div className="flex gap-4">
              <div className="h-16 w-16 shrink-0 rounded-lg bg-muted" />
              <div className="flex-1 space-y-2">
                <div className="h-4 w-2/3 rounded bg-muted" />
                <div className="h-3 w-full rounded bg-muted" />
                <div className="h-3 w-4/5 rounded bg-muted" />
              </div>
            </div>
          </div>
        ))}
      </div>
    );
  }

  if (!plugins.length) {
    return (
      <p className="text-center text-muted-foreground">
        {__("No recommended plugins found.", "domain-for-sale")}
      </p>
    );
  }

  return (
    <div className="grid gap-4 @3xl:grid-cols-2">
      {plugins.map((plugin) => (
        <div
          key={plugin.slug}
          className="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm transition-all hover:border-border/80 hover:shadow-md"
        >
          <div className="flex gap-4 p-5">
            {/* `object-contain`, not cover: these are square directory icons,
                and cover cropped the ones that are not exactly square. On a
                failed load swap in the bundled placeholder rather than hiding
                the image — display:none left a ragged hole where the icon was,
                and the flex row then reflowed around it. */}
            <img
              src={plugin.icon}
              alt={plugin.name}
              className="h-16 w-16 shrink-0 rounded-lg border border-border/50 bg-muted/50 object-contain"
              loading="lazy"
              onError={(e) => {
                const fallback = img("plugin-placeholder.svg");
                if (e.currentTarget.src !== fallback) e.currentTarget.src = fallback;
              }}
            />
            <div className="min-w-0 flex-1">
              <div className="flex items-start justify-between gap-3">
                <a
                  href={plugin.details_url}
                  className="thickbox open-plugin-details-modal text-sm font-bold leading-snug text-foreground no-underline hover:text-primary"
                >
                  {plugin.name}
                </a>
                <div className="shrink-0">
                  {plugin.is_active ? (
                    <span className="inline-flex items-center gap-1.5 rounded-md border border-green-200 bg-green-50 px-3 py-1.5 text-xs font-semibold text-green-700">
                      <Check size={13} /> {__("Active", "domain-for-sale")}
                    </span>
                  ) : plugin.is_installed ? (
                    <button
                      type="button"
                      disabled={actionStatus[plugin.slug] === "activating"}
                      onClick={() => activatePlugin(plugin.slug)}
                      className="inline-flex items-center gap-1.5 rounded-md bg-primary px-3.5 py-1.5 text-xs font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                    >
                      {actionStatus[plugin.slug] === "activating"
                        ? __("Activating…", "domain-for-sale")
                        : __("Activate", "domain-for-sale")}
                    </button>
                  ) : (
                    <button
                      type="button"
                      disabled={actionStatus[plugin.slug] === "installing"}
                      onClick={() => installPlugin(plugin.slug)}
                      className="inline-flex items-center gap-1.5 rounded-md border border-primary bg-card px-3.5 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 disabled:opacity-60"
                    >
                      <Download size={12} />
                      {actionStatus[plugin.slug] === "installing"
                        ? __("Installing…", "domain-for-sale")
                        : actionStatus[plugin.slug] === "error"
                          ? __("Retry", "domain-for-sale")
                          : __("Install Now", "domain-for-sale")}
                    </button>
                  )}
                </div>
              </div>
              <p className="mb-0 mt-1.5 line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                {plugin.short_description}
              </p>
              <p className="mb-0 mt-0.5 text-[11px] text-muted-foreground">
                {__("By", "domain-for-sale")}{" "}
                <a
                  href="https://themeatelier.net/"
                  target="_blank"
                  rel="noreferrer"
                  className="font-medium text-muted-foreground no-underline hover:underline"
                >
                  ThemeAtelier
                </a>
              </p>
            </div>
          </div>
          <div className="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border/50 bg-muted/40 px-5 py-3 text-[11px] text-muted-foreground">
            <StarRating rating={plugin.rating} count={plugin.num_ratings} />
            {plugin.active_installs > 0 && (
              <span className="inline-flex items-center gap-1">
                <Download size={11} />
                {Number(plugin.active_installs).toLocaleString()}+{" "}
                {__("active", "domain-for-sale")}
              </span>
            )}
            {plugin.version && <span>v{plugin.version}</span>}
            {plugin.last_updated && (
              <span className="inline-flex items-center gap-1">
                <Clock size={11} /> {timeSince(plugin.last_updated)}
              </span>
            )}
            <a
              href={plugin.details_url}
              className="thickbox open-plugin-details-modal ml-auto inline-flex items-center gap-0.5 font-medium text-primary no-underline hover:underline"
            >
              {__("More Details", "domain-for-sale")} <ArrowUpRight size={12} />
            </a>
          </div>
        </div>
      ))}
    </div>
  );
}

const SOCIAL_LINKS = [
  {
    href: "https://www.facebook.com/ThemeAtelier/",
    label: "Facebook",
    icon: (
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="16" height="16" aria-hidden="true">
        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
      </svg>
    ),
  },
  {
    href: "https://x.com/intent/follow?screen_name=themeatelier",
    label: "X (Twitter)",
    icon: (
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="15" height="15" aria-hidden="true">
        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.746l7.73-8.835L1.254 2.25H8.08l4.259 5.632L18.244 2.25zm-1.161 17.52h1.833L7.084 4.126H5.117L17.083 19.77z" />
      </svg>
    ),
  },
  {
    href: "https://profiles.wordpress.org/themeatelier/#content-plugins",
    label: "WordPress",
    icon: (
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor" width="16" height="16" aria-hidden="true"><path d="M256 8C119.3 8 8 119.2 8 256c0 136.7 111.3 248 248 248s248-111.3 248-248C504 119.2 392.7 8 256 8zM33 256c0-32.3 6.9-63 19.3-90.7l106.4 291.4C84.3 420.5 33 344.2 33 256zm223 223c-21.9 0-43-3.2-63-9.1l66.9-194.4 68.5 187.8c.5 1.1 1 2.1 1.6 3.1-23.1 8.1-48 12.6-74 12.6zm30.7-327.5c13.4-.7 25.5-2.1 25.5-2.1 12-1.4 10.6-19.1-1.4-18.4 0 0-36.1 2.8-59.4 2.8-21.9 0-58.7-2.8-58.7-2.8-12-.7-13.4 17.7-1.4 18.4 0 0 11.4 1.4 23.4 2.1l34.7 95.2L200.6 393l-81.2-241.5c13.4-.7 25.5-2.1 25.5-2.1 12-1.4 10.6-19.1-1.4-18.4 0 0-36.1 2.8-59.4 2.8-4.2 0-9.1-.1-14.4-.3C109.6 73 178.1 33 256 33c58 0 110.9 22.2 150.6 58.5-1-.1-1.9-.2-2.9-.2-21.9 0-37.4 19.1-37.4 39.6 0 18.4 10.6 33.9 21.9 52.3 8.5 14.8 18.4 33.9 18.4 61.5 0 19.1-7.3 41.2-17 72.1l-22.2 74.3-80.7-239.6zm81.4 297.2l68.1-196.9c12.7-31.8 17-57.2 17-79.9 0-8.2-.5-15.8-1.5-22.9 17.4 31.8 27.3 68.2 27.3 107 0 82.3-44.6 154.1-110.9 192.7z"></path></svg>
    ),
  },
  {
    href: "https://www.youtube.com/@themeatelier",
    label: "YouTube",
    icon: (
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="17" height="17" aria-hidden="true">
        <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z" />
      </svg>
    ),
  },
];

// ── Help Footer ──────────────────────────────────────────────────────────────
function HelpFooter() {
  return (
    <footer className="border-t border-border bg-card pb-6">
      <div className="mx-auto flex max-w-[90rem] flex-col items-center gap-3 px-6 py-7 text-center">
        <p className="m-0 text-sm text-muted-foreground">
          {__("Made With", "domain-for-sale")}{" "}
          <span className="text-red-500">❤</span>{" "}
          {__("By the Team", "domain-for-sale")}{" "}
          <a
            href="https://themeatelier.net/"
            target="_blank"
            rel="noopener noreferrer"
            className="font-semibold text-primary no-underline hover:underline"
          >
            ThemeAtelier
          </a>
        </p>
        <p className="m-0 text-xs text-muted-foreground">
          {__("Get connected with", "domain-for-sale")}
        </p>
        <ul className="m-0 flex list-none items-center gap-3 p-0">
          {SOCIAL_LINKS.map((s) => (
            <li key={s.label}>
              <a
                href={s.href}
                target="_blank"
                rel="noopener noreferrer"
                aria-label={s.label}
                className="flex h-9 w-9 items-center justify-center rounded-full bg-muted text-muted-foreground no-underline transition-all hover:bg-primary hover:text-primary-foreground"
              >
                {s.icon}
              </a>
            </li>
          ))}
        </ul>
      </div>
    </footer>
  );
}

// ── Main Help Component ──────────────────────────────────────────────────────
/**
 * Get Help, rendered INSIDE the same shell as the settings screens — the
 * section rail on the left, a header row on top — so navigation stays put
 * instead of the page swapping out to a bare full-screen layout. This is what
 * Pro already does, and what Free was missing: "Get Help" is one of the rows in
 * SettingsRail, so landing here without the rail stranded the user on a page
 * with no way back into the settings sections.
 *
 * The rail is the very same component Settings mounts, not a copy. It is
 * mounted without a `rail` prop on purpose — it fetches the schema itself, a
 * case it was already written for.
 */
export default function Help() {
  const navigate = useNavigate();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [activeTab, setActiveTab] = useState("get-start");
  const [activeId, setActiveId] = useState(VIDEOS[0].id);

  const cfg = helpCfg();
  const demoUrl = cfg.demoUrl || "https://wpdomainforsale.com/";
  const version = cfg.version || "";

  return (
    // `dfs-settings-shell` (index.css) pins this to the viewport height below
    // the admin chrome with `overflow: hidden`, so the PAGE never scrolls —
    // the rail and the header stay put and only the pane below them moves.
    <div className="dfs-settings-shell">
      <Card className="relative h-full overflow-clip rounded-none p-0">
        <div className="flex h-full items-stretch">
          <SettingsRail
            active="help"
            onSelect={(id) => {
              setMobileOpen(false);
              if (id) navigate(`/settings?section=${id}`);
            }}
            mobileOpen={mobileOpen}
            setMobileOpen={setMobileOpen}
          />

          <div className="@container flex h-full min-w-0 flex-1 flex-col bg-background">
            {/* Header row — the tabs and the upgrade CTA share the settings
                toolbar's height and divider rather than sitting in a second bar
                below it. Two stacked strips (a "Get Help" title, then the tabs)
                would push the content down for no added information, and the
                tabs are what this page is actually navigated by. */}
            <div className="flex min-h-15.25 shrink-0 items-center justify-between gap-3 border-b bg-card px-4 py-2">
              {/* `flex-1`: the tabs claim every pixel the CTA is not using, so
                  the nav only ever scrolls when the tabs genuinely do not fit —
                  not merely because something else wanted the room. */}
              <div className="flex min-w-0 flex-1 items-center gap-2">
                <button
                  type="button"
                  onClick={() => setMobileOpen((o) => !o)}
                  aria-expanded={mobileOpen}
                  aria-label={__("Open sections", "domain-for-sale")}
                  className="flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-card px-2.5 py-1.5 text-sm font-medium text-foreground transition-colors hover:bg-accent md:hidden"
                >
                  <PanelLeft className="size-4" />
                </button>

                {/* Underline tabs: the active one is marked by the rule under
                    it, so the row keeps the toolbar's flat surface instead of
                    reading as a second card edge.

                    These wrap rather than scroll. Scrolling them meant that at
                    any width where they did not fit, a tab was sliced down the
                    middle and the ones past it were simply gone — and with the
                    scrollbar hidden there was nothing to suggest they were
                    still there. Wrapping costs a second row in the rare case it
                    is needed and never hides a tab, at any width. */}
                <nav className="flex min-w-0 flex-wrap items-stretch gap-x-1">
                  {TABS.map((tab) => {
                    const active = activeTab === tab.key;
                    return (
                      <button
                        key={tab.key}
                        type="button"
                        onClick={() => setActiveTab(tab.key)}
                        aria-current={active ? "page" : undefined}
                        className={cn(
                          "relative inline-flex shrink-0 cursor-pointer items-center whitespace-nowrap border-b-2 px-2.5 py-2.5 text-sm font-semibold transition-colors sm:px-3",
                          active
                            ? "border-primary text-primary"
                            : "border-transparent text-muted-foreground hover:text-foreground",
                        )}
                      >
                        {tab.label}
                      </button>
                    );
                  })}
                </nav>
              </div>

              {/* Only once the tabs genuinely fit beside it. Below this the CTA
                  and the tabs were competing for the room left over by the
                  section rail, and the tabs lost — scrolling under a hidden
                  scrollbar, so "Lite Vs Pro" was sliced down the middle and
                  "Pro Plugins" was not there at all. The tabs are this page's
                  navigation and the CTA is not, so the CTA is what steps aside;
                  upgrading is still one tap away on the Lite Vs Pro tab, the Go
                  Pro card and the admin submenu.

                  1100px rather than a `lg`/`xl` stop because that is simply
                  where the measurement says the four tabs stop fitting beside
                  it — `lg` (1024) still wrapped them, `xl` (1280) would drop the
                  CTA for 200px of width where it is perfectly comfortable. */}
              <a
                href={`${demoUrl}pricing/?ref=1`}
                target="_blank"
                rel="noreferrer"
                className="hidden shrink-0 items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground no-underline shadow-sm transition-opacity hover:text-primary-foreground hover:opacity-90 @2xl:inline-flex"
              >
                🚀 {__("Upgrade To Pro!", "domain-for-sale")}
              </a>
            </div>

            {/* Only this pane scrolls — the rail and the header stay put. */}
            <div className="dfs-scroll-hidden min-h-0 flex-1 overflow-y-auto">
              {/* Main content */}
              <main className="@container mx-auto max-w-[90rem] px-4 py-8 @md:px-6">

        {/* ── Get Started ─────────────────────────────────────────────────── */}
        {activeTab === "get-start" && (
          <div className="grid items-start gap-6 @5xl:grid-cols-[minmax(0,1fr)_320px] @7xl:grid-cols-[minmax(0,1fr)_380px]">
            {/* Left column (2 cols wide) */}
            <div className="@container flex min-w-0 flex-col gap-6">
              {/* Welcome card */}
              <section className="rounded-xl border border-border bg-card p-7 shadow-sm">
                <div className="flex items-start justify-between gap-4">
                  <div className="min-w-0">
                    <h1 className="mb-0 mt-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-balance text-[26px] font-bold leading-tight text-foreground">
                      {__("Welcome to Domain For Sale!", "domain-for-sale")}
                      {version && (
                        <span className="rounded-md bg-muted px-2 py-0.5 text-xs font-bold text-muted-foreground">
                          {version}
                        </span>
                      )}
                    </h1>
                    <p className="mb-0 mt-3 text-sm leading-relaxed text-muted-foreground">
                      {__("Thank you for installing Domain For Sale! This playlist will help you get started. Enjoy!", "domain-for-sale")}
                    </p>
                  </div>
                  <a
                    href={CHANNEL_URL}
                    target="_blank"
                    rel="noreferrer"
                    className="hidden shrink-0 items-center gap-1.5 text-sm font-semibold text-muted-foreground no-underline hover:text-foreground @md:inline-flex"
                  >
                    <Clapperboard className="size-4" /> Themeatelier
                  </a>
                </div>
                <div className="mb-5 mt-5 border-b border-border pb-1" />
                <div className="grid gap-4 @3xl:grid-cols-[minmax(0,1fr)_220px] @5xl:grid-cols-[minmax(0,1fr)_280px]">
                  {/* iframe */}
                  <div className="relative bg-black rounded" style={{ paddingBottom: "56.25%", height: 0 }}>
                    <iframe
                      key={activeId}
                      className="absolute left-0 top-0 size-full border-0 rounded"
                      src={`https://www.youtube.com/embed/${activeId}?list=${LIST}`}
                      title={__("Domain For Sale Video", "domain-for-sale")}
                      allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                      referrerPolicy="strict-origin-when-cross-origin"
                      allowFullScreen
                    />
                  </div>

                  {/* Playlist */}
                  <div className="flex flex-col gap-1.5 bg-muted/20">
                    {VIDEOS.map((v) => {
                      const active = v.id === activeId;
                      return (
                        <button
                          key={v.id}
                          onClick={() => setActiveId(v.id)}
                          className={cn(
                            "flex w-full cursor-pointer items-start gap-3 rounded-lg p-2 text-left transition-all",
                            active
                              ? "bg-card shadow-sm ring-1 ring-primary/30"
                              : "hover:bg-card/70",
                          )}
                        >
                          <div className="relative h-[52px] w-[92px] shrink-0 overflow-hidden rounded-md bg-slate-800">
                            <img
                              src={`https://img.youtube.com/vi/${v.id}/mqdefault.jpg`}
                              alt={v.title}
                              className="block size-full object-cover"
                              onError={(e) => {
                                e.currentTarget.style.display = "none";
                              }}
                            />
                            <div
                              className={cn(
                                "absolute inset-0 flex items-center justify-center text-white transition-colors",
                                active ? "bg-primary/30" : "bg-black/40",
                              )}
                            >
                              <span className="flex size-6 items-center justify-center rounded-full bg-white/90 text-primary">
                                <Play className="size-3 fill-current" />
                              </span>
                            </div>
                            <span className="absolute bottom-1 right-1 rounded bg-black/75 px-1 text-[10px] font-medium text-white">
                              {v.duration}
                            </span>
                          </div>

                          <div className="min-w-0 flex-1 pt-0.5">
                            <p
                              className={cn(
                                "m-0 overflow-hidden text-xs font-semibold leading-snug",
                                active ? "text-primary" : "text-foreground",
                              )}
                              style={{
                                display: "-webkit-box",
                                WebkitLineClamp: 3,
                                WebkitBoxOrient: "vertical",
                              }}
                            >
                              {v.title}
                            </p>
                          </div>
                        </button>
                      );
                    })}
                  </div>
                </div>
              </section>

              {/* Reviews */}
              <ReviewsShowcase />
            </div>

            {/* Right sidebar */}
            <div className="flex min-w-0 flex-col gap-4">
              <ProPromoCard
                demoUrl={demoUrl}
                onSeeComparison={() => setActiveTab("lite-to-pro")}
              />

            <div className="grid gap-4 @xl:grid-cols-2 @5xl:grid-cols-1">
              {/* Documentation */}
              <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
                <div className="mb-3 flex items-center gap-2.5">
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <FileText size={20} />
                  </div>
                  <h3 className="m-0 text-[15px] font-bold text-foreground">
                    {__("Documentation", "domain-for-sale")}
                  </h3>
                </div>
                <p className="mb-4 mt-0 text-sm text-muted-foreground">
                  {__("Explore Domain For Sale plugin capabilities in our enriched documentation.", "domain-for-sale")}
                </p>
                <Button size="sm" variant="outline" asChild>
                  <a href={`${demoUrl}docs/?ref=1`} target="_blank" rel="noreferrer">
                    {__("Browse Now", "domain-for-sale")}
                  </a>
                </Button>
              </div>

              {/* Technical Support */}
              <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
                <div className="mb-3 flex items-center gap-2.5">
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-orange-500">
                    <LifeBuoy size={20} />
                  </div>
                  <h3 className="m-0 text-[15px] font-bold text-foreground">
                    {__("Technical Support", "domain-for-sale")}
                  </h3>
                </div>
                <p className="mb-4 mt-0 text-sm text-muted-foreground">
                  {__("For personalized assistance, reach out to our skilled support team for prompt help.", "domain-for-sale")}
                </p>
                <Button size="sm" variant="outline" asChild>
                  <a href="https://wordpress.org/support/plugin/domain-for-sale/" target="_blank" rel="noreferrer">
                    {__("Get Support", "domain-for-sale")}
                  </a>
                </Button>
              </div>
              </div>
            </div>
          </div>
        )}

        {/* ── Recommended ─────────────────────────────────────────────────── */}
        {activeTab === "recommended" && (
          <div className="space-y-6">
            <div>
              <h2 className="m-0 text-xl font-bold text-foreground">
                {__("Enhance your Website with our Free Robust Plugins", "domain-for-sale")}
              </h2>
              <p className="m-0 mt-1 text-sm text-muted-foreground">
                {__("Free, high-quality plugins by ThemeAtelier — install in one click.", "domain-for-sale")}
              </p>
            </div>
            <RecommendedPlugins />
          </div>
        )}

        {/* ── Lite vs Pro ─────────────────────────────────────────────────── */}
        {activeTab === "lite-to-pro" && (
          <div className="space-y-8">
            {/* Header */}
            <div>
              <h2 className="m-0 text-xl font-bold text-foreground">
                {__("Lite vs Pro Comparison", "domain-for-sale")}
              </h2>
              <p className="m-0 mt-1 text-sm text-muted-foreground">
                {__("Get Domain For Sale Pro today and unlock all the powerful features.", "domain-for-sale")}
              </p>
            </div>

            {/* Comparison table */}
            <div className="overflow-hidden rounded-xl border border-border shadow-sm">
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="bg-primary text-primary-foreground">
                      <th className="px-5 py-4 text-left text-xs font-semibold uppercase tracking-wide">
                        {__("Features", "domain-for-sale")}
                      </th>
                      <th className="w-32 px-4 py-4 text-center text-sm font-semibold">
                        {__("Lite", "domain-for-sale")}
                      </th>
                      <th className="w-32 px-4 py-4 text-center text-sm font-semibold">
                        🚀 {__("PRO", "domain-for-sale")}
                      </th>
                    </tr>
                  </thead>
                  <tbody className="bg-card">
                    {LITE_VS_PRO.map((row, i) => (
                      <tr
                        key={i}
                        className="border-b border-border last:border-0 even:bg-primary/5"
                      >
                        <td className="px-5 py-5 text-foreground">{row.feature}</td>
                        <td className="px-4 py-5 text-center border-l border-r border-border"><FeatureCell value={row.free} /></td>
                        <td className="px-4 py-5 text-center"><FeatureCell value={row.pro} /></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            {/* Upgrade CTA */}
            <div className="rounded-xl border border-border bg-card p-8 shadow-sm text-center">
              <h3 className="m-0 mb-2 text-xl font-bold text-foreground">
                {__("Upgrade To PRO & Enjoy Advanced Features!", "domain-for-sale")}
              </h3>
              <p className="m-0 mb-6 text-sm text-muted-foreground">
                {__("Already, 2000+ people are using Domain For Sale on their websites to list, showcase, and sell their domains effortlessly — why won't you?", "domain-for-sale")}
              </p>
              <div className="flex flex-wrap items-center justify-center gap-3">
                <a
                  href={`${demoUrl}pricing/?ref=1`}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-2 rounded-lg bg-primary px-6 py-3 text-sm font-bold text-primary-foreground no-underline shadow-sm transition-opacity hover:text-primary-foreground hover:opacity-90"
                >
                  {__("Upgrade to Pro Now!", "domain-for-sale")}
                </a>
                <Button variant="outline" asChild>
                  <a href={`${demoUrl}features?ref=1`} target="_blank" rel="noreferrer">
                    {__("See All Features", "domain-for-sale")}
                  </a>
                </Button>
                <Button variant="outline" asChild>
                  <a href={`${demoUrl}#demo`} target="_blank" rel="noreferrer">
                    {__("Pro Live Demo", "domain-for-sale")}
                  </a>
                </Button>
              </div>
              <p className="m-0 mt-3 text-xs text-muted-foreground">
                {__("14-Day No-Questions-Asked", "domain-for-sale")}{" "}
                <a
                  href="https://themeatelier.net/refund-policy/"
                  target="_blank"
                  rel="noreferrer"
                  className="text-primary no-underline hover:underline"
                >
                  {__("Refund Policy", "domain-for-sale")}
                </a>
              </p>
            </div>

            {/* Reviews */}
            <ReviewsShowcase />
          </div>
        )}

        {/* ── Pro Plugins ─────────────────────────────────────────────────── */}
        {activeTab === "pro-plugins" && (
          <div className="space-y-6">
            <h2 className="m-0 text-xl font-bold text-foreground mb-4">
              {__("Upgrade your Website with our High-quality Plugins!", "domain-for-sale")}
            </h2>
            <div className="grid gap-5 @lg:grid-cols-2 @4xl:grid-cols-3">
              {PRO_PLUGINS.map((plugin) => (
                <a
                  key={plugin.name}
                  href={plugin.url}
                  target="_blank"
                  rel="noreferrer"
                  className="group flex h-full flex-col overflow-hidden rounded-xl border border-border bg-card p-6 shadow-sm no-underline transition-all hover:border-primary hover:shadow-md"
                >
                  <img
                    src={plugin.icon}
                    alt={plugin.name}
                    className="mb-4 h-16 w-16"
                    loading="lazy"
                  />
                  <h4 className="m-0 mb-2 text-balance break-words text-[15px] font-bold leading-snug text-foreground group-hover:text-primary">
                    {plugin.name}
                  </h4>
                  <p className="m-0 line-clamp-3 text-sm text-muted-foreground">{plugin.desc}</p>
                  <div className="mt-auto pt-4">
                    <span className="inline-flex items-center gap-1 text-xs font-semibold text-primary">
                      {__("Learn More", "domain-for-sale")} <ArrowUpRight size={12} />
                    </span>
                  </div>
                </a>
              ))}
            </div>
          </div>
        )}
              </main>

              <HelpFooter />
            </div>
          </div>
        </div>
      </Card>
    </div>
  );
}
