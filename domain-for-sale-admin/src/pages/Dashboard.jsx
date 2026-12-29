import {
  CategoryScale,
  Chart as ChartJS,
  Filler,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from "chart.js";
import { useCallback, useEffect, useState } from "react";
import { Line } from "react-chartjs-2";
import { __ } from "@/lib/i18n";
import { isPro, getUpgradeUrl } from "@/lib/pro";
import { apiUrl } from "@/lib/api";
import {
  Globe,
  ClipboardList,
  Eye,
  FolderOpen,
  FileText,
  LifeBuoy,
  Heart,
  ArrowRight,
  User,
} from "lucide-react";

import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";

import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Tooltip,
  Legend,
  Filler
);

const dfs = window.domainForSaleOffers || {};

function getGreeting() {
  const h = new Date().getHours();
  if (h < 12) return __("Good morning", "domain-for-sale");
  if (h < 18) return __("Good afternoon", "domain-for-sale");
  return __("Good evening", "domain-for-sale");
}

const PERIODS = [
  { value: "all_time", label: __("All Time", "domain-for-sale") },
  { value: "today", label: __("Today", "domain-for-sale") },
  { value: "yesterday", label: __("Yesterday", "domain-for-sale") },
  { value: "this_week", label: __("This Week", "domain-for-sale") },
  { value: "last_week", label: __("Last Week", "domain-for-sale") },
  { value: "this_month", label: __("This Month", "domain-for-sale") },
  { value: "this_year", label: __("This Year", "domain-for-sale") },
  { value: "last_year", label: __("Last Year", "domain-for-sale") },
];

const METRICS = [
  { value: "all", label: __("All", "domain-for-sale") },
  { value: "impressions", label: __("Impressions", "domain-for-sale") },
  { value: "offers", label: __("Offers", "domain-for-sale") },
];

// ─── Donut SVG ────────────────────────────────────────────────────────────────
/**
 * Two-segment doughnut showing Impressions (green) and Offers (blue) sized by
 * their totals, so both metrics are represented in the circle (matching the
 * legend). The centre shows the offer rate (offers ÷ impressions).
 */
function DonutChart({ impressions = 0, offers = 0 }) {
  const r = 60;
  const cx = 76;
  const cy = 76;
  const circ = 2 * Math.PI * r;
  const imp = Math.max(0, impressions);
  const off = Math.max(0, offers);
  const total = imp + off;
  const rate = imp > 0 ? Math.round((off / imp) * 100) : 0;
  const impLen = total > 0 ? (imp / total) * circ : 0;
  const offLen = total > 0 ? (off / total) * circ : 0;

  return (
    <svg width="152" height="152" viewBox="0 0 152 152">
      {/* Empty-state track (also shows through any rounding gap). */}
      <circle cx={cx} cy={cy} r={r} fill="none" stroke="#e2e8f0" strokeWidth="10" />
      {/* Impressions segment (green). */}
      {impLen > 0 && (
        <circle
          cx={cx}
          cy={cy}
          r={r}
          fill="none"
          stroke="#16a34a"
          strokeWidth="13"
          strokeDasharray={`${impLen} ${circ - impLen}`}
          transform={`rotate(-90 ${cx} ${cy})`}
        />
      )}
      {/* Offers segment (blue), starting where impressions end. */}
      {offLen > 0 && (
        <circle
          cx={cx}
          cy={cy}
          r={r}
          fill="none"
          stroke="#0061aa"
          strokeWidth="13"
          strokeDasharray={`${offLen} ${circ - offLen}`}
          strokeDashoffset={`${-impLen}`}
          transform={`rotate(-90 ${cx} ${cy})`}
        />
      )}
      <text
        x={cx}
        y={cy + 8}
        textAnchor="middle"
        fontSize="22"
        fontWeight="700"
        fill="#014477"
      >
        {rate}%
      </text>
    </svg>
  );
}

// ─── Stats card ───────────────────────────────────────────────────────────────
function StatsCard({ title, value, icon: Icon, color }) {
  return (
    <Card className="gap-0 py-0">
      <CardContent className="flex items-center justify-between px-6 py-5">
        <div>
          <p className="m-0 mb-1.5 text-[13px] font-medium text-muted-foreground">
            {title}
          </p>
          <p className="m-0 text-3xl font-bold text-foreground">{value}</p>
        </div>
        <span
          className="flex size-12 items-center justify-center rounded-md"
          style={{ backgroundColor: `${color}1a`, color }}
        >
          <Icon className="size-6" />
        </span>
      </CardContent>
    </Card>
  );
}

// ─── Legend dot ───────────────────────────────────────────────────────────────
function LegendDot({ color, label }) {
  return (
    <div className="flex items-center gap-1.5">
      <span
        className="inline-block size-2.5 rounded-full"
        style={{ background: color }}
      />
      <span className="text-xs text-muted-foreground">{label}</span>
    </div>
  );
}

// ─── Skeleton loader ───────────────────────────────────────────────────────────
// so there is no layout shift when data arrives.
function DashboardSkeleton() {
  return (
    <div className="mx-auto w-full max-w-[1350px] px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1600px] space-y-6">
      {/* Welcome */}
      <div className="flex items-center gap-3">
        <Skeleton className="size-12 rounded-full" />
        <div className="space-y-2">
          <Skeleton className="h-4 w-48" />
          <Skeleton className="h-3 w-32" />
        </div>
      </div>

      {/* Stats cards */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {Array.from({ length: 4 }).map((_, i) => (
          <Card key={i} className="gap-0 py-0">
            <CardContent className="flex items-center justify-between px-6 py-5">
              <div className="space-y-2.5">
                <Skeleton className="h-3 w-24" />
                <Skeleton className="h-7 w-16" />
              </div>
              <Skeleton className="size-12 rounded-md" />
            </CardContent>
          </Card>
        ))}
      </div>

      {/* Analytics promo placeholder */}
      <Skeleton className="mx-auto h-[420px] w-4/5 rounded-lg" />

      {/* Resource cards */}
      <div className="grid gap-5 md:grid-cols-3">
        {Array.from({ length: 3 }).map((_, i) => (
          <Card key={i} className="h-full">
            <CardContent className="flex items-start gap-3">
              <Skeleton className="size-12 shrink-0 rounded-full" />
              <div className="flex-1 space-y-2">
                <Skeleton className="h-4 w-32" />
                <Skeleton className="h-3 w-full" />
                <Skeleton className="h-3 w-3/4" />
              </div>
            </CardContent>
          </Card>
        ))}
      </div>
    </div>
  );
}

// ─── Pro analytics upsell card ──────────────────────────────────────────────────
/**
 * "Unlock Full Analytics" card centered over the promotional preview image in
 * the Free build. Drives the upgrade; styled to match the design and the
 * existing ProUpgrade upsell.
 */
function AnalyticsUpsellCard() {
  const upgradeUrl = getUpgradeUrl();
  return (
    <div className="absolute inset-0 z-20 flex items-center justify-center p-4 w-3/5 mx-auto">
      <div className="w-full max-w-sm rounded-xl border bg-card p-8 text-center shadow-xl">
        <div className="mb-4 text-4xl leading-none" aria-hidden="true">
          🔒
        </div>
        <h3 className="m-0 mb-2 text-lg font-bold text-foreground">
          {__("Unlock Full Analytics", "domain-for-sale")}
        </h3>
        <p className="m-0 mb-5 text-sm text-muted-foreground">
          {__(
            "Get domain performance trendlines, offer analytics, and per-domain reports with daily and monthly visits, traffic sources and referrers.",
            "domain-for-sale",
          )}
        </p>
        <Button asChild>
          <a href={upgradeUrl} target="_blank" rel="noreferrer">
            {__("Upgrade to Pro", "domain-for-sale")}
            <ArrowRight className="size-4" />
          </a>
        </Button>
      </div>
    </div>
  );
}

// ─── Main component ────────────────────────────────────────────────────────────
export default function Dashboard() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [chartLoading, setChartLoading] = useState(false);
  const [error, setError] = useState(false);
  const [period, setPeriod] = useState("this_year");
  const [metric, setMetric] = useState("all");

  const fetchAll = useCallback((p, isInit = false) => {
    if (isInit) setLoading(true);
    else setChartLoading(true);
    fetch(apiUrl(dfs.restUrl, `/dashboard?period=${p}`), {
      headers: { "X-WP-Nonce": dfs.nonce },
    })
      .then((r) => {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .then((d) => {
        setData(d);
        setLoading(false);
        setChartLoading(false);
      })
      .catch(() => {
        setError(true);
        setLoading(false);
        setChartLoading(false);
      });
  }, []);

  useEffect(() => {
    fetchAll(period, true);
  }, [period, fetchAll]);

  useEffect(() => {
    if (!loading) fetchAll(period);
  }, [period, loading, fetchAll]);

  if (loading) return <DashboardSkeleton />;
  if (error || !data) {
    return (
      <div className="px-4 pt-4 pb-14 sm:px-6 sm:pt-6">
        <Card className="border-destructive/30 bg-destructive/5">
          <CardContent className="text-sm text-destructive">
            Failed to load dashboard data. Please refresh.
          </CardContent>
        </Card>
      </div>
    );
  }

  const { stats, chart, domain_performance, user_name, avatar_url } = data;

  // Trendline, offer donut and the detailed performance table are Pro-only; the
  // Free build shows them read-only behind an upgrade overlay (see below).
  const proLocked = !isPro();

  const totalImp = chart.impressions.reduce((s, v) => s + v, 0);
  const totalOffers = chart.offers.reduce((s, v) => s + v, 0);

  const adminBase = dfs.ajaxurl.replace("admin-ajax.php", "");

  const datasets = [];
  if (metric === "all" || metric === "impressions") {
    datasets.push({
      label: __("Impressions", "domain-for-sale"),
      data: chart.impressions,
      borderColor: "#16a34a",
      backgroundColor: "rgba(22,163,74,0.07)",
      pointBackgroundColor: "#16a34a",
      pointRadius: 4,
      pointHoverRadius: 6,
      fill: true,
      tension: 0.35,
    });
  }
  if (metric === "all" || metric === "offers") {
    datasets.push({
      label: __("Offers", "domain-for-sale"),
      data: chart.offers,
      borderColor: "#0061aa",
      backgroundColor: "rgba(0,97,170,0.07)",
      pointBackgroundColor: "#0061aa",
      pointRadius: 4,
      pointHoverRadius: 6,
      fill: true,
      tension: 0.35,
    });
  }

  const chartData = { labels: chart.labels, datasets };

  const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: "#1e293b",
        titleColor: "#f1f5f9",
        bodyColor: "#cbd5e1",
        padding: 10,
        cornerRadius: 8,
      },
    },
    scales: {
      x: {
        grid: { color: "rgba(0,0,0,.05)" },
        ticks: { color: "#9ca3af", font: { size: 11 } },
      },
      y: {
        grid: { color: "rgba(0,0,0,.05)" },
        ticks: { color: "#9ca3af", font: { size: 11 } },
        beginAtZero: true,
      },
    },
  };

  return (
    <div className="mx-auto w-full max-w-[1350px] px-4 pt-4 pb-14 sm:px-6 sm:pt-6 min-[1920px]:max-w-[1600px] space-y-6">
      {/* ── Welcome ──────────────────────────────────────────── */}
      <div className="flex items-center gap-3">
        <Avatar className="size-12 border border-border">
          <AvatarImage src={avatar_url} alt={user_name} />
          <AvatarFallback className="bg-muted text-muted-foreground">
            <User className="size-6" />
          </AvatarFallback>
        </Avatar>
        <div className="min-w-0">
          <h2 className="m-0 flex items-center gap-1.5 text-lg font-semibold text-foreground capitalize">
            {getGreeting()}, {user_name} <span aria-hidden="true">👋</span>
          </h2>
          <p className="m-0 text-sm text-muted-foreground">
            {__("Welcome to Domain For Sale", "domain-for-sale")}
          </p>
        </div>
      </div>

      {/* ── Stats cards ──────────────────────────────────────── */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatsCard
          title={__("Total Domains", "domain-for-sale")}
          value={stats.total_domains}
          icon={Globe}
          color="#3b82f6"
        />
        <StatsCard
          title={__("Total Offers", "domain-for-sale")}
          value={stats.total_offers}
          icon={ClipboardList}
          color="#22c55e"
        />
        <StatsCard
          title={__("Total Impressions", "domain-for-sale")}
          value={stats.total_impressions}
          icon={Eye}
          color="#06b6d4"
        />
        <StatsCard
          title={__("Domain Listings", "domain-for-sale")}
          value={stats.total_listings}
          icon={FolderOpen}
          color="#a855f7"
        />
      </div>

      {/* ── Pro analytics block: trendline, offer donut & performance table.
          The Free build replaces the whole block with a static promotional
          preview image (the charts/upsell are baked into the image). ── */}
      {proLocked ? (
        <div className="relative">
          <img
            src={`${dfs.dirUrl || ""}src/Admin/assets/images/domain-for-sale-dashboard.webp`}
            alt={__("Unlock full analytics with Domain For Sale Pro", "domain-for-sale")}
            className="block h-auto w-4/5 mx-auto rounded-lg border border-border shadow-sm opacity-60"
            loading="lazy"
            decoding="async"
          />
          <AnalyticsUpsellCard />
        </div>
      ) : (
        <div className="space-y-6">
      {/* ── Analytics row ────────────────────────────────────── */}
      <div className="grid gap-5 lg:grid-cols-[1fr_320px]">
        {/* Trendline panel */}
        <Card>
          <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2.5">
            <CardTitle className="text-[15px]">
              {__("Domain Performance Trendline", "domain-for-sale")}
            </CardTitle>
            <Select value={period} onValueChange={setPeriod}>
              <SelectTrigger size="sm" className="w-[140px]">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {PERIODS.map((p) => (
                  <SelectItem key={p.value} value={p.value}>
                    {p.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </CardHeader>
          <CardContent>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
              <Tabs value={metric} onValueChange={setMetric}>
                <TabsList>
                  {METRICS.map((m) => (
                    <TabsTrigger key={m.value} value={m.value}>
                      {m.label}
                    </TabsTrigger>
                  ))}
                </TabsList>
              </Tabs>
              <div className="flex gap-4">
                {(metric === "all" || metric === "impressions") && (
                  <LegendDot color="#16a34a" label={__("Impressions", "domain-for-sale")} />
                )}
                {(metric === "all" || metric === "offers") && (
                  <LegendDot color="#0061aa" label={__("Offers", "domain-for-sale")} />
                )}
              </div>
            </div>

            <div className="relative h-[220px]">
              {chartLoading ? (
                <Skeleton className="h-full w-full" />
              ) : (
                <Line data={chartData} options={chartOptions} />
              )}
            </div>
          </CardContent>
        </Card>

        {/* Average Offers panel */}
        <Card>
          <CardHeader>
            <CardTitle className="text-[15px]">Average Offers</CardTitle>
          </CardHeader>
          <CardContent className="flex flex-col">
            <div className="mb-5 flex gap-5">
              <LegendDot color="#16a34a" label={__("Impressions", "domain-for-sale")} />
              <LegendDot color="#0061aa" label={__("Offers", "domain-for-sale")} />
            </div>
            <div className="mb-5 flex justify-center">
              <DonutChart impressions={totalImp} offers={totalOffers} />
            </div>
            <div className="mb-3">
              <p className="m-0 mb-0.5 text-xs font-medium text-muted-foreground">
                Total Impressions
              </p>
              <p className="m-0 text-2xl font-bold text-green-600">
                {totalImp.toLocaleString()}
              </p>
            </div>
            <div>
              <p className="m-0 mb-0.5 text-xs font-medium text-muted-foreground">
                Total Offers
              </p>
              <p className="m-0 text-2xl font-bold text-primary">
                {totalOffers.toLocaleString()}
              </p>
            </div>
          </CardContent>
        </Card>
      </div>

      {/* ── Domain Performance Table ──────────────────────────── */}
      <Card className="gap-0 py-0 overflow-hidden">
        <CardHeader className="flex flex-row items-center justify-between border-b py-4">
          <CardTitle className="text-[15px]">{__("Domain Performance List", "domain-for-sale")}</CardTitle>
          <a
            href="?page=domain-for-sale#/offers"
            className="inline-flex items-center gap-1 text-[13px] font-medium text-primary no-underline hover:underline"
          >
            View All Offers <ArrowRight className="size-3.5" />
          </a>
        </CardHeader>
        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="w-12">#</TableHead>
                <TableHead>{__("Domain", "domain-for-sale")}</TableHead>
                <TableHead>{__("Impressions", "domain-for-sale")}</TableHead>
                <TableHead>{__("Offers", "domain-for-sale")}</TableHead>
                <TableHead>{__("Status", "domain-for-sale")}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {domain_performance.length === 0 ? (
                <TableRow>
                  <TableCell
                    colSpan={5}
                    className="py-10 text-center text-muted-foreground"
                  >
                    {__("No domains found.", "domain-for-sale")}{" "}
                    <a
                      href={`${adminBase}post-new.php?post_type=dfs_template`}
                      className="text-primary hover:underline"
                    >
                      {__("Add your first domain", "domain-for-sale")}
                    </a>
                  </TableCell>
                </TableRow>
              ) : (
                domain_performance.map((d, idx) => (
                  <TableRow key={d.id}>
                    <TableCell className="text-muted-foreground">
                      {idx + 1}
                    </TableCell>
                    <TableCell>
                      <a
                        href={d.url}
                        className="block font-medium leading-tight text-primary no-underline hover:underline"
                      >
                        {d.domain}
                      </a>
                      {d.domain_name && (
                        <span className="text-xs text-muted-foreground">
                          {d.domain_name}
                        </span>
                      )}
                    </TableCell>
                    <TableCell className="font-semibold text-green-600">
                      {d.impressions.toLocaleString()}
                    </TableCell>
                    <TableCell className="font-semibold text-primary">
                      {d.offers.toLocaleString()}
                    </TableCell>
                    <TableCell>
                      <Badge variant={d.status === "publish" ? "success" : "secondary"}>
                        {d.status}
                      </Badge>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
        </div>
      )}

      {/* ── Resource cards ────────────────────────────────────── */}
      <div className="grid gap-5 md:grid-cols-3">
        {[
          {
            href: "https://wpdomainforsale.com/docs/?ref=1",
            icon: FileText,
            title: __("Documentation", "domain-for-sale"),
            desc: __("Explore plugin capabilities in our enriched documentation.", "domain-for-sale"),
          },
          {
            href: "https://themeatelier.net/create-support-ticket/",
            icon: LifeBuoy,
            title: __("Technical Support", "domain-for-sale"),
            desc: __("For personalized assistance, reach out to our skilled support team for prompt help.", "domain-for-sale"),
          },
          {
            href: "https://wordpress.org/support/plugin/domain-for-sale/reviews/#new-post",
            icon: Heart,
            title: __("Show Your Love", "domain-for-sale"),
            desc: __("We love having you in the Domain For Sale family. Take 2 minutes to review the plugin and spread the love.", "domain-for-sale"),
          },
        ].map((c) => (
          <a key={c.title} href={c.href} target="_blank" className="no-underline">
            <Card className="h-full transition-colors hover:border-primary py-5">
              <CardContent className="flex items-start gap-3">
                <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary text-white">
                  <c.icon className="size-5" />
                </div>
                <div>
                  <h3 className="m-0 mb-1.5 text-base font-bold text-foreground">
                    {c.title}
                  </h3>
                  <p className="m-0 text-sm text-muted-foreground">{c.desc}</p>
                </div>
              </CardContent>
            </Card>
          </a>
        ))}
      </div>
    </div>
  );
}
