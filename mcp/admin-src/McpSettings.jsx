/**
 * Settings → AI & MCP: lets AI apps (Claude, ChatGPT, Cursor…) work with
 * Domain For Sale through MCP. Shows what MCP support needs (WordPress's
 * Abilities API, the MCP Adapter plugin, Application Passwords) and what is
 * missing, the on/off switch, the buyer-contact sharing switch, the server
 * address and ready-to-paste settings for AI apps.
 *
 * The Application Password typed here only fills in the snippets on this
 * page: it is never sent to the server or stored.
 *
 * Shared by Free's and Pro's Settings pages (mcp/admin-src, copied
 * byte-identical by tools/sync-mcp.sh and imported as @mcp); the UI kit comes
 * from the app that imports it.
 */
import { useCallback, useEffect, useState } from "react";
import { AlertTriangle, Check, CheckCircle2, Copy, ExternalLink, XCircle } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { useToast } from "@/hooks/use-toast";
import { apiUrl } from "@/lib/api";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

/** The admin app's runtime config (REST address and nonce), as its other screens read it. */
const dfs = window.domainForSaleOffers || {};

/**
 * The MCP routes' REST base. They live under domain-for-sale/v1 in both
 * editions (mcp/src/Admin_Rest.php), but Pro's app is given its own base
 * (domain-for-sale-pro/v1), so the namespace is swapped here. Works with plain
 * permalinks too (…?rest_route=/domain-for-sale-pro/v1).
 */
const MCP_BASE = String(dfs.restUrl || "").replace(/domain-for-sale(?:-pro)?\/v1\/?$/, "domain-for-sale/v1");

/** fetch() against the MCP routes; rejects with the server's message. */
function api(path, { method = "GET", body } = {}) {
  return fetch(apiUrl(MCP_BASE, path), {
    method,
    headers: { "Content-Type": "application/json", "X-WP-Nonce": dfs.nonce },
    body: body === undefined ? undefined : JSON.stringify(body),
  }).then((r) =>
    r.json().then(
      (data) => {
        if (!r.ok) throw new Error((data && data.message) || __("Something went wrong. Please try again.", "domain-for-sale"));
        return data;
      },
      () => {
        throw new Error(__("Something went wrong. Please try again.", "domain-for-sale"));
      },
    ),
  );
}

/** Base64 of a UTF-8 string (the Basic auth header). */
function base64(text) {
  const bytes = new TextEncoder().encode(text);
  let bin = "";
  bytes.forEach((b) => {
    bin += String.fromCharCode(b);
  });
  return window.btoa(bin);
}

/** A titled card. */
function Section({ title, action, children }) {
  return (
    <Card className="gap-0 p-0 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-3">
        <h3 className="m-0 text-sm font-semibold text-foreground">{title}</h3>
        {action}
      </div>
      <div className="flex flex-col gap-4 p-5">{children}</div>
    </Card>
  );
}

/** A labelled switch with help text beside it. */
function Toggle({ id, checked, onChange, label, help, disabled }) {
  return (
    <div className="flex items-start gap-3">
      <button
        id={id}
        type="button"
        role="switch"
        aria-checked={checked}
        aria-describedby={help ? `${id}-help` : undefined}
        disabled={disabled}
        onClick={() => onChange(!checked)}
        className={cn(
          "relative mt-0.5 inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full transition-colors disabled:cursor-wait disabled:opacity-60",
          checked ? "bg-primary" : "bg-muted-foreground/30",
        )}
      >
        <span className="sr-only">{label}</span>
        <span
          aria-hidden="true"
          className={cn("inline-block size-5 rounded-full bg-white shadow transition-transform", checked ? "translate-x-5" : "translate-x-0.5")}
        />
      </button>
      <div className="min-w-0">
        <label htmlFor={id} className="m-0 block cursor-pointer text-sm font-medium text-foreground">
          {label}
        </label>
        {help && (
          <p id={`${id}-help`} className="m-0 mt-0.5 text-sm text-muted-foreground">
            {help}
          </p>
        )}
      </div>
    </div>
  );
}

/** A row of tab buttons (one choice). */
function Tabs({ tabs, value, onChange, label }) {
  return (
    <div role="tablist" aria-label={label} className="inline-flex flex-wrap rounded-lg border border-border bg-muted/40 p-0.5">
      {tabs.map((tab) => (
        <button
          key={tab.key}
          type="button"
          role="tab"
          aria-selected={value === tab.key}
          onClick={() => onChange(tab.key)}
          className={cn(
            "cursor-pointer rounded-md px-3 py-1.5 text-sm font-medium transition-colors",
            value === tab.key ? "bg-card text-foreground shadow-sm" : "text-muted-foreground hover:text-foreground",
          )}
        >
          {tab.label}
        </button>
      ))}
    </div>
  );
}

/** A copy button for a piece of text. */
function CopyButton({ text, label }) {
  const [done, setDone] = useState(false);
  const { toast } = useToast();
  const copy = () => {
    const ok = () => {
      setDone(true);
      setTimeout(() => setDone(false), 1500);
    };
    const fallback = () => {
      const area = document.createElement("textarea");
      area.value = text;
      area.setAttribute("readonly", "");
      area.style.position = "fixed";
      area.style.opacity = "0";
      document.body.appendChild(area);
      area.select();
      let copied = false;
      try {
        copied = document.execCommand("copy");
      } catch {
        copied = false;
      }
      document.body.removeChild(area);
      if (copied) ok();
      else toast({ title: __("Could not copy. Select the text and copy it yourself.", "domain-for-sale"), variant: "destructive" });
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(ok, fallback);
    } else {
      fallback();
    }
  };
  return (
    <Button type="button" variant="outline" size="sm" onClick={copy} aria-label={label}>
      {done ? <Check /> : <Copy />}
      {done ? __("Copied", "domain-for-sale") : __("Copy", "domain-for-sale")}
    </Button>
  );
}

/** One requirement: a status icon, a title, what it means and an action. */
function Requirement({ ok, warn, title, children, action }) {
  const Icon = ok ? CheckCircle2 : warn ? AlertTriangle : XCircle;
  return (
    <li className="flex flex-wrap items-start gap-3 border-b border-border py-3 last:border-b-0">
      <Icon
        aria-hidden="true"
        className={cn("mt-0.5 size-5 shrink-0", ok ? "text-green-600 dark:text-green-400" : warn ? "text-amber-600 dark:text-amber-400" : "text-destructive")}
      />
      <div className="min-w-0 flex-1">
        <p className="m-0 text-sm font-medium text-foreground">
          {title}
          <span className="sr-only">{ok ? __("(done)", "domain-for-sale") : __("(needs attention)", "domain-for-sale")}</span>
        </p>
        <div className="m-0 mt-0.5 text-sm text-muted-foreground">{children}</div>
      </div>
      {action && <div className="shrink-0">{action}</div>}
    </li>
  );
}

/** The snippet for an AI app. */
function snippet(client, { url, name, user, password }) {
  const filled = user && password;
  const auth = filled ? base64(`${user}:${password}`) : "<base64 of username:application-password>";
  const u = user || "<username>";
  const p = password || "<application-password>";
  switch (client) {
    case "claude-desktop":
      return JSON.stringify(
        {
          mcpServers: {
            [name]: {
              command: "npx",
              args: ["-y", "@automattic/mcp-wordpress-remote@latest"],
              env: { WP_API_URL: url, WP_API_USERNAME: u, WP_API_PASSWORD: p, OAUTH_ENABLED: "false" },
            },
          },
        },
        null,
        2,
      );
    case "cursor":
      return JSON.stringify({ mcpServers: { [name]: { type: "http", url, headers: { Authorization: `Basic ${auth}` } } } }, null, 2);
    case "other":
      return [
        `URL:    ${url}`,
        `Header: Authorization: Basic ${auth}`,
        "",
        "# Test from a terminal: the answer names the Domain For Sale MCP Server",
        `curl -s -u '${u}:${p}' -X POST '${url}' \\`,
        `  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \\`,
        `  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"test","version":"1"}}}'`,
      ].join("\n");
    case "claude-code":
    default:
      return `claude mcp add --transport http ${name} ${url} \\\n  --header "Authorization: Basic ${auth}"`;
  }
}

/** Where each snippet goes. */
function instructions(client) {
  switch (client) {
    case "claude-desktop":
      return __(
        "Add this to Claude Desktop's settings file (Settings → Developer → Edit Config), then restart Claude Desktop. It needs Node.js, which runs the WordPress MCP proxy (@automattic/mcp-wordpress-remote).",
        "domain-for-sale",
      );
    case "cursor":
      return __("Add this to Cursor's MCP settings (Settings → MCP → Add new MCP server, or .cursor/mcp.json), then restart Cursor.", "domain-for-sale");
    case "other":
      return __(
        "Any AI app that supports MCP over HTTP (Streamable HTTP) can connect with this address and header. The curl command checks the connection: it should answer with the server's name.",
        "domain-for-sale",
      );
    default:
      return __("Run this in a terminal. Then start Claude Code and type /mcp: the Domain For Sale tools are listed under this server.", "domain-for-sale");
  }
}

const CLIENTS = [
  { key: "claude-code", label: "Claude Code" },
  { key: "claude-desktop", label: "Claude Desktop" },
  { key: "cursor", label: "Cursor" },
  { key: "other", label: __("Other apps", "domain-for-sale") },
];

/** A list of tools or prompts: label and the name AI apps show. */
function NameList({ heading, items }) {
  return (
    <div>
      <h4 className="m-0 mb-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">{heading}</h4>
      <ul className="m-0 list-none p-0">
        {items.map((t) => (
          <li key={t.name} className="flex items-baseline justify-between gap-2 py-1 text-sm">
            <span className="text-foreground">{t.label}</span>
            <code className="truncate bg-transparent p-0 text-xs text-muted-foreground">{t.name}</code>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** The section's content (inside the Settings shell). */
export default function McpPanel() {
  const { toast } = useToast();
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState("");
  const [client, setClient] = useState("claude-code");
  const [user, setUser] = useState(null);
  const [password, setPassword] = useState("");

  const load = useCallback(() => {
    setError(null);
    return api("/admin/mcp").then(setData, setError);
  }, []);
  useEffect(() => {
    load();
  }, [load]);

  if (error && !data) {
    return (
      <Card className="border-destructive/30 bg-destructive/5 p-5 text-sm text-destructive">
        {error.message || __("Could not load the MCP status. Please refresh.", "domain-for-sale")}
      </Card>
    );
  }
  if (!data) {
    return (
      <div className="flex flex-col gap-4" aria-busy="true">
        <Skeleton className="h-28 w-full rounded-lg" />
        <Skeleton className="h-48 w-full rounded-lg" />
      </div>
    );
  }

  const s = data;
  const login = user === null ? s.user : user;
  const run = (key, path, body, done) => {
    setBusy(key);
    api(path, { method: "POST", body })
      .then((next) => {
        setData(next);
        if (done) toast({ title: done(next) });
      })
      .catch((e) => toast({ title: e.message, variant: "destructive" }))
      .finally(() => setBusy(""));
  };
  const toggle = (on) =>
    run("toggle", "/admin/mcp", { enabled: on }, (next) =>
      next.enabled
        ? __("AI apps can connect to Domain For Sale.", "domain-for-sale")
        : __("MCP is off: AI apps can no longer use Domain For Sale's tools.", "domain-for-sale"),
    );
  const share = (on) =>
    run("share", "/admin/mcp", { share_contact: on }, (next) =>
      next.share_contact
        ? __("Buyer contact details are shared with administrators' AI apps.", "domain-for-sale")
        : __("Buyer contact details are masked for AI apps.", "domain-for-sale"),
    );
  const activate = () => run("adapter", "/admin/mcp/adapter", {}, () => __("MCP Adapter activated.", "domain-for-sale"));

  const wpOk = s.wordpress.abilities_api;
  const ad = s.adapter;
  const apOk = s.app_passwords.available && s.app_passwords.for_user;
  const status =
    !s.enabled || s.forced === "off"
      ? { label: __("Off", "domain-for-sale"), variant: "secondary" }
      : s.ready
        ? { label: __("Ready", "domain-for-sale"), variant: "success" }
        : { label: __("Needs setup", "domain-for-sale"), variant: "warning" };
  const reads = s.tools.filter((t) => !t.write);
  const writes = s.tools.filter((t) => t.write);
  const text = snippet(client, { url: s.server.url, name: s.server.name, user: login.trim(), password: password.trim() });

  return (
    <div className="flex flex-col gap-5">
      <Section title={__("Connect AI apps to Domain For Sale", "domain-for-sale")} action={<Badge variant={status.variant}>{status.label}</Badge>}>
        <p className="m-0 text-sm text-muted-foreground">
          {__(
            "AI apps such as Claude, ChatGPT and Cursor can read and manage your domains, categories and listings, and read your offers and stats, through MCP (Model Context Protocol). They sign in as a WordPress user and can do only what that user may do.",
            "domain-for-sale",
          )}
        </p>
        <Toggle
          id="dfs-mcp-enabled"
          checked={s.enabled}
          disabled={busy === "toggle"}
          onChange={toggle}
          label={__("Allow AI apps to use Domain For Sale (MCP)", "domain-for-sale")}
          help={__("Off by default. When off, Domain For Sale's MCP tools and server are not loaded at all.", "domain-for-sale")}
        />
        {s.forced && (
          <p className="m-0 flex items-start gap-2 text-sm text-amber-700 dark:text-amber-400">
            <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {s.forced === "off"
              ? __("Code on this site (the domain_for_sale_mcp_enabled filter) keeps MCP off, whatever this switch says.", "domain-for-sale")
              : __("Code on this site (the domain_for_sale_mcp_enabled filter) keeps MCP on, whatever this switch says.", "domain-for-sale")}
          </p>
        )}
      </Section>

      <Section title={__("Buyers' privacy", "domain-for-sale")}>
        <Toggle
          id="dfs-mcp-share-contact"
          checked={s.share_contact}
          disabled={busy === "share"}
          onChange={share}
          label={__("Share buyer contact details with AI apps", "domain-for-sale")}
          help={
            s.share_contact
              ? __(
                  "On: AI apps signed in as an administrator see each buyer's name, email, phone and the other fields of the offer form. Other users' AI apps still see them masked.",
                  "domain-for-sale",
                )
              : __(
                  "Off: AI apps see offers with the buyer's initials and a masked email (j***@e***.com), without phone numbers or other form fields. Turn on only if you want your AI app to help answer buyers.",
                  "domain-for-sale",
                )
          }
        />
        <p className="m-0 text-sm text-muted-foreground">
          {__(
            "Either way, IP addresses and locations are never shared (only the country), and AI apps cannot email buyers: replies are sent from the Offers screen.",
            "domain-for-sale",
          )}
        </p>
      </Section>

      <Section title={__("What MCP needs", "domain-for-sale")}>
        <ul className="m-0 -my-3 list-none p-0">
          <Requirement
            ok={wpOk}
            title={sprintf(__("WordPress %s or later", "domain-for-sale"), s.wordpress.needs)}
            action={
              !wpOk && s.wordpress.can_update ? (
                <Button asChild variant="outline" size="sm">
                  <a href={s.wordpress.update_url}>{__("Update WordPress", "domain-for-sale")}</a>
                </Button>
              ) : null
            }
          >
            {wpOk
              ? sprintf(__("WordPress %s has the Abilities API that MCP tools are built on.", "domain-for-sale"), s.wordpress.version)
              : sprintf(
                  __("This site runs WordPress %1$s. MCP tools need the Abilities API, added in WordPress %2$s.", "domain-for-sale"),
                  s.wordpress.version,
                  s.wordpress.needs,
                )}
          </Requirement>
          <Requirement
            ok={ad.state === "active"}
            title={__("MCP Adapter plugin", "domain-for-sale")}
            action={
              ad.state === "inactive" && ad.can_activate ? (
                <Button type="button" size="sm" onClick={activate} disabled={busy === "adapter"}>
                  {busy === "adapter" ? __("Activating…", "domain-for-sale") : __("Activate", "domain-for-sale")}
                </Button>
              ) : ad.state === "missing" && ad.install_url ? (
                <Button asChild size="sm">
                  <a href={ad.install_url}>{__("Install", "domain-for-sale")}</a>
                </Button>
              ) : null
            }
          >
            {ad.state === "active" &&
              (ad.bundled
                ? __("Active (loaded by another plugin).", "domain-for-sale")
                : sprintf(__("Version %s is active. It runs the MCP server that AI apps connect to.", "domain-for-sale"), ad.version))}
            {ad.state === "inactive" &&
              (ad.can_activate
                ? __("Installed, but not active. Activate it to turn on the MCP server.", "domain-for-sale")
                : __("Installed, but not active. Ask an administrator who can activate plugins.", "domain-for-sale"))}
            {ad.state === "missing" && (
              <>
                {ad.install_url
                  ? __("Not installed. It is the WordPress team's free plugin on wordpress.org; Install opens WordPress's own install screen.", "domain-for-sale")
                  : __("Not installed. Ask an administrator who can install plugins to add it from wordpress.org.", "domain-for-sale")}{" "}
                <a href={ad.page_url} target="_blank" rel="noreferrer" className="text-primary underline">
                  {__("About the MCP Adapter", "domain-for-sale")}
                  <span className="sr-only">{__("(opens in a new tab)", "domain-for-sale")}</span>
                </a>
              </>
            )}
          </Requirement>
          <Requirement ok={apOk} warn={!apOk} title={__("Application Passwords", "domain-for-sale")}>
            {apOk
              ? __(
                  "AI apps sign in with an Application Password: a separate password for each app, which you can revoke at any time without changing your own.",
                  "domain-for-sale",
                )
              : !s.app_passwords.supported
                ? __("Application Passwords need HTTPS on a live site. Turn on HTTPS for this site first.", "domain-for-sale")
                : __(
                    "Application Passwords are turned off on this site or for your account (often by a security plugin). AI apps cannot sign in until they are allowed.",
                    "domain-for-sale",
                  )}
          </Requirement>
        </ul>
      </Section>

      <Section title={__("Connect an AI app", "domain-for-sale")}>
        {!s.ready && (
          <p className="m-0 flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
            <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {!s.enabled || s.forced === "off"
              ? __("MCP is off, so an AI app cannot connect yet. Turn it on above.", "domain-for-sale")
              : __("Finish the steps under “What MCP needs” first; until then an AI app cannot connect.", "domain-for-sale")}
          </p>
        )}
        <div className="flex flex-col gap-1.5">
          <span className="text-sm font-medium text-foreground">{__("Server address", "domain-for-sale")}</span>
          <div className="flex flex-wrap items-center gap-2">
            <code className="m-0 min-w-0 flex-1 truncate rounded-md border border-border bg-muted/40 px-3 py-2 text-sm">{s.server.url}</code>
            <CopyButton text={s.server.url} label={__("Copy the server address", "domain-for-sale")} />
          </div>
        </div>

        <ol className="m-0 flex list-none flex-col gap-4 p-0">
          <li className="flex flex-col gap-1.5">
            <span className="text-sm font-medium text-foreground">{__("1. Create an Application Password", "domain-for-sale")}</span>
            <span className="text-sm text-muted-foreground">
              {__(
                "In your profile, under Application Passwords, type a name (for example “Claude”), click Add, and copy the password WordPress shows once.",
                "domain-for-sale",
              )}
            </span>
            <div>
              <Button asChild variant="outline" size="sm">
                <a href={s.app_passwords.url} target="_blank" rel="noreferrer">
                  {__("Open my profile", "domain-for-sale")}
                  <ExternalLink aria-hidden="true" />
                  <span className="sr-only">{__("(opens in a new tab)", "domain-for-sale")}</span>
                </a>
              </Button>
            </div>
          </li>
          <li className="flex flex-col gap-1.5">
            <span className="text-sm font-medium text-foreground">{__("2. Fill in the settings for your AI app", "domain-for-sale")}</span>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="flex flex-col gap-1 text-sm text-foreground" htmlFor="dfs-mcp-user">
                {__("Username", "domain-for-sale")}
                <Input id="dfs-mcp-user" value={login} autoComplete="off" spellCheck={false} onChange={(e) => setUser(e.target.value)} />
              </label>
              <label className="flex flex-col gap-1 text-sm text-foreground" htmlFor="dfs-mcp-password">
                {__("Application Password", "domain-for-sale")}
                <Input
                  id="dfs-mcp-password"
                  type="password"
                  value={password}
                  autoComplete="off"
                  spellCheck={false}
                  placeholder="xxxx xxxx xxxx xxxx xxxx xxxx"
                  onChange={(e) => setPassword(e.target.value)}
                />
              </label>
            </div>
            <span className="text-xs text-muted-foreground">
              {__("Only used on this page to fill in the settings below. It is not sent anywhere or saved.", "domain-for-sale")}
            </span>
          </li>
          <li className="flex flex-col gap-2">
            <span className="text-sm font-medium text-foreground">{__("3. Copy the settings into your AI app", "domain-for-sale")}</span>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Tabs tabs={CLIENTS} value={client} onChange={setClient} label={__("AI app", "domain-for-sale")} />
              <CopyButton text={text} label={__("Copy the settings", "domain-for-sale")} />
            </div>
            {/* Wrapped, not scrolled: Copy takes the text itself, not the lines. */}
            <pre className="m-0 max-h-80 overflow-auto rounded-md border border-border bg-muted/40 p-3 text-xs leading-relaxed break-all whitespace-pre-wrap">
              <code className="bg-transparent p-0 text-xs">{text}</code>
            </pre>
            <span className="text-sm text-muted-foreground">{instructions(client)}</span>
            {password && (
              <span className="text-xs text-amber-700 dark:text-amber-400">
                {__("These settings contain your Application Password. Keep them private; if they leak, revoke the password in your profile.", "domain-for-sale")}
              </span>
            )}
          </li>
        </ol>
      </Section>

      <Section title={sprintf(__("Domain For Sale's tools (%d)", "domain-for-sale"), s.tools.length)}>
        <p className="m-0 text-sm text-muted-foreground">
          {__(
            "New domains are saved as drafts unless you ask for another status. Nothing is deleted for good: removing moves items to the trash. Imports, bulk changes and trashing show what would change first and wait for your yes. Settings, Escrow.com and emails to buyers cannot be changed through MCP.",
            "domain-for-sale",
          )}
        </p>
        <div className="grid gap-4 sm:grid-cols-2">
          <NameList heading={__("Read", "domain-for-sale")} items={reads} />
          <NameList heading={__("Create and change", "domain-for-sale")} items={writes} />
        </div>
        {s.prompts.length > 0 && (
          <>
            <p className="m-0 text-sm text-muted-foreground">
              {__("Ready-made tasks you can pick by name in your AI app (MCP prompts):", "domain-for-sale")}
            </p>
            <NameList heading={__("Prompts", "domain-for-sale")} items={s.prompts} />
          </>
        )}
        <div>
          <Button type="button" variant="ghost" size="sm" onClick={load}>
            {__("Check again", "domain-for-sale")}
          </Button>
        </div>
      </Section>
    </div>
  );
}
