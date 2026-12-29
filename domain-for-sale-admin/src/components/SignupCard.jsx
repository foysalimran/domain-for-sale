import { useState } from "react";
import { Mail, X } from "lucide-react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { apiUrl } from "@/lib/api";
import { __ } from "@/lib/i18n";

const cfg = (typeof window !== "undefined" && window.dfsSignup) || {};

/**
 * One optional card that offers setup tips by email.
 *
 * Shown to administrators until they answer once: signing up or closing it is
 * remembered for the site (Admin\Rest\SignupRest), and it never comes back.
 * Nothing leaves the site unless the button is clicked with an address in the
 * field. The field starts with the user's own address, visible and editable.
 */
export default function SignupCard() {
  const [state, setState] = useState(cfg.show ? "open" : "closed");
  const [email, setEmail] = useState(cfg.email || "");
  const [error, setError] = useState("");

  if (state === "closed") return null;

  const post = (path, body) =>
    fetch(apiUrl(cfg.restUrl, path), {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": cfg.nonce },
      body: JSON.stringify(body || {}),
    });

  const dismiss = () => {
    const answered = state === "done";
    setState("closed");
    if (!answered) post("/signup/dismiss").catch(() => {});
  };

  const submit = async (e) => {
    e.preventDefault();
    setError("");
    setState("sending");
    try {
      const res = await post("/signup", { email, consent: true });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.success) {
        setState("done");
        return;
      }
      setError(data.message || __("We could not sign you up just now. Please try again later.", "domain-for-sale"));
    } catch {
      setError(__("We could not sign you up just now. Please try again later.", "domain-for-sale"));
    }
    setState("open");
  };

  return (
    <section
      aria-labelledby="dfs-signup-title"
      className="relative m-4 rounded-xl border border-border bg-card p-4 pr-12 text-card-foreground sm:p-5 sm:pr-14"
    >
      <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between lg:gap-8">
        <div className="flex min-w-0 items-start gap-3">
          <Mail className="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
          <div className="min-w-0">
            <h2 id="dfs-signup-title" className="!m-0 !p-0 text-sm font-semibold text-foreground">
              {__("Get Domain For Sale setup tips by email", "domain-for-sale")}
            </h2>
            <p className="!mb-0 !mt-1 max-w-160 text-[13px] leading-relaxed text-muted-foreground">
              {__(
                "A few short emails over two weeks with the settings that matter most, then Domain For Sale news and offers now and then. Unsubscribe any time.",
                "domain-for-sale",
              )}
            </p>
          </div>
        </div>

        <div role="status" className={state === "done" ? "text-sm font-medium text-foreground" : "sr-only"}>
          {state === "done" ? __("You are on the list. The first email is on its way.", "domain-for-sale") : ""}
        </div>

        {state !== "done" && (
          <form onSubmit={submit} className="w-full shrink-0 lg:w-105">
            <div className="flex flex-col gap-2 sm:flex-row">
              <label htmlFor="dfs-signup-email" className="sr-only">
                {__("Email address", "domain-for-sale")}
              </label>
              <Input
                id="dfs-signup-email"
                type="email"
                required
                autoComplete="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? "dfs-signup-error dfs-signup-note" : "dfs-signup-note"}
              />
              <Button type="submit" disabled={state === "sending"}>
                {state === "sending" ? __("Sending…", "domain-for-sale") : __("Send me the tips", "domain-for-sale")}
              </Button>
            </div>
            {error && (
              <p id="dfs-signup-error" role="alert" className="!mb-0 !mt-2 text-[13px] text-destructive">
                {error}
              </p>
            )}
            <p id="dfs-signup-note" className="!mb-0 !mt-2 text-xs text-muted-foreground">
              {__("Only this email address is sent, to wpdomainforsale.com.", "domain-for-sale")}{" "}
              <a className="!text-inherit underline" href="https://themeatelier.net/privacy-policy/" target="_blank" rel="noreferrer">
                {__("Privacy policy", "domain-for-sale")}
                <span className="sr-only"> {__("(opens in a new tab)", "domain-for-sale")}</span>
              </a>
            </p>
          </form>
        )}
      </div>

      <button
        type="button"
        onClick={dismiss}
        aria-label={state === "done" ? __("Close", "domain-for-sale") : __("No thanks, don't show this again", "domain-for-sale")}
        className="absolute right-3 top-3 inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
      >
        <X className="size-4" aria-hidden="true" />
      </button>
    </section>
  );
}
