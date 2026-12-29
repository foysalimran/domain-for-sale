/**
 * Domain For Sale – lightweight analytics.
 *
 * Collects events in memory and sends them in ONE request per page view, when
 * the page is hidden or unloaded (visibilitychange → hidden, or pagehide).
 * Both can fire for the same unload, so a `sent` flag makes the flush happen
 * once. A page restored from the back/forward cache counts as a new page view
 * and may send again. No dependencies, nothing blocks rendering, and every
 * failure is ignored.
 *
 * Config (printed by Tracker::print_config):
 *   window.dfsTrackConfig = { u: endpoint, d: [[domainId, viewType, domainKey], …] }
 */
(function (w, d) {
  "use strict";

  var cfg = w.dfsTrackConfig;
  if (!cfg || !cfg.u || !cfg.d || !cfg.d.length || w.__dfsTrack) {
    return;
  }
  w.__dfsTrack = true;

  var nav = w.navigator || {};
  var BOT = /bot|crawl|spider|slurp|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|preview/i;
  // Automation and crawlers: the server checks again; this saves the request.
  if (nav.webdriver || BOT.test(nav.userAgent || "")) {
    return;
  }

  var TYPES = { 1: "landing_view", 2: "domain_view" };
  var MAX = 20;
  var DEDUPE_MS = 30 * 60 * 1000;
  var byKey = {};
  var primary = cfg.d[0][0];
  var queue = [];
  var once = {};
  var sent = false;
  var loadedAt = Date.now();

  cfg.d.forEach(function (row) {
    if (row[2]) {
      byKey[row[2]] = row[0];
    }
  });

  function store() {
    try {
      return w.sessionStorage;
    } catch (e) {
      return null;
    }
  }

  // A tab-scoped random id. sessionStorage, not a cookie, so the page stays
  // cacheable and nothing persists after the tab closes.
  function sessionId() {
    var s = store();
    var id = null;
    try {
      id = s && s.getItem("dfs_sid");
      if (!id) {
        id = (Math.random().toString(36).slice(2) + Date.now().toString(36)).slice(0, 24);
        if (s) {
          s.setItem("dfs_sid", id);
        }
      }
    } catch (e) {}
    return id || "";
  }

  // One view per domain per tab session per 30 minutes, the same unit the
  // plugin's earlier cookie used.
  function seenRecently(id) {
    var s = store();
    if (!s) {
      return false;
    }
    try {
      var map = JSON.parse(s.getItem("dfs_seen") || "{}");
      var now = Date.now();
      if (map[id] && now - map[id] < DEDUPE_MS) {
        return true;
      }
      map[id] = now;
      s.setItem("dfs_seen", JSON.stringify(map));
    } catch (e) {}
    return false;
  }

  function push(type, id, onceKey) {
    if (sent || !id || queue.length >= MAX) {
      return;
    }
    if (onceKey) {
      if (once[onceKey]) {
        return;
      }
      once[onceKey] = 1;
    }
    queue.push([type, +id, Date.now()]);
  }

  // The domain an element belongs to: the nearest data-template blob names
  // it (layout 02's recommendations carry their own), the page's otherwise.
  function domainFor(el) {
    var node = el && el.closest ? el.closest("[data-template]") : null;
    if (node) {
      try {
        var t = JSON.parse(node.getAttribute("data-template")) || {};
        var key = String(t.domain_name || "")
          .toLowerCase()
          .replace(/^https?:\/\//, "")
          .replace(/^www\./, "")
          .replace(/\/.*$/, "");
        if (byKey[key]) {
          return byKey[key];
        }
      } catch (e) {}
    }
    return primary;
  }

  function flush() {
    if (sent || !queue.length) {
      return;
    }
    sent = true;
    var now = Date.now();
    var body = JSON.stringify({
      v: 1,
      s: sessionId(),
      r: d.referrer || "",
      e: queue.map(function (e) {
        return [e[0], e[1], Math.max(0, now - e[2])];
      }),
    });
    queue = [];

    try {
      // text/plain keeps it a "simple" request: no CORS preflight, even when
      // a mapped hostname posts to the primary domain.
      if (nav.sendBeacon && nav.sendBeacon(cfg.u, new Blob([body], { type: "text/plain" }))) {
        return;
      }
    } catch (e) {}

    try {
      if (w.fetch) {
        w.fetch(cfg.u, { method: "POST", body: body, keepalive: true, credentials: "same-origin", headers: { "Content-Type": "text/plain" } })["catch"](function () {});
        return;
      }
    } catch (e) {}

    try {
      var x = new XMLHttpRequest();
      x.open("POST", cfg.u, true);
      x.setRequestHeader("Content-Type", "text/plain");
      x.send(body);
    } catch (e) {}
  }

  // ── Page views ──────────────────────────────────────────────────────────
  cfg.d.forEach(function (row) {
    if (TYPES[row[1]] && !seenRecently(row[0])) {
      push(TYPES[row[1]], row[0]);
    }
  });

  // ── Interactions ────────────────────────────────────────────────────────
  var CHECKOUT = ".dfs_buy_now, .buy_now, .dfs-card__buynow, .dfs-embed-purchase, [data-dfs-checkout]";

  d.addEventListener(
    "click",
    function (e) {
      var t = e.target;
      if (!t || !t.closest) {
        return;
      }
      if (t.closest(".dfs__form__btn, [data-dfs-panel-open]")) {
        var id = domainFor(t);
        push("form_open", id, "open:" + id);
      }
      var buy = t.closest(CHECKOUT);
      if (buy && t.closest("a, button, input[type=submit], [role=button]")) {
        var bid = domainFor(buy);
        push("checkout_click", bid, "buy:" + bid);
      }
      // "Also available on" buttons: one click per marketplace per page view.
      // The link opens in a new tab, which hides this page and sends the queue.
      var market = t.closest("a[data-dfs-marketplace]");
      if (market) {
        var mid = domainFor(market);
        push("marketplace_click", mid, "mkt:" + mid + ":" + market.getAttribute("data-dfs-marketplace"));
      }
    },
    true
  );

  // Typing into an inline (non-popup) offer form counts as opening it.
  d.addEventListener(
    "focusin",
    function (e) {
      var form = e.target && e.target.closest ? e.target.closest(".dfs_form") : null;
      if (form && !form.closest(".dfs__form_popup")) {
        var id = domainFor(form);
        push("form_open", id, "open:" + id);
      }
    },
    true
  );

  // The Escrow.com payment form is a checkout.
  d.addEventListener(
    "submit",
    function (e) {
      var f = e.target;
      if (f && f.classList && f.classList.contains("dfs_form_type_2")) {
        var id = domainFor(f);
        push("checkout_click", id, "buy:" + id);
      }
    },
    true
  );

  // A click inside a payment provider's iframe never reaches this document;
  // the window losing focus to that iframe is the only signal there is.
  w.addEventListener("blur", function () {
    var a = d.activeElement;
    if (a && a.tagName === "IFRAME" && a.closest && a.closest(".dfs-embed-purchase")) {
      var id = domainFor(a);
      push("checkout_click", id, "buy:" + id);
    }
  });

  // Fired by the plugin's form script when an offer or bid is accepted.
  d.addEventListener("dfs:submitted", function (e) {
    var key = e && e.detail && e.detail.domain ? String(e.detail.domain).toLowerCase() : "";
    var id = (key && byKey[key.replace(/^https?:\/\//, "").replace(/^www\./, "").replace(/\/.*$/, "")]) || primary;
    push("offer_submit", id, "sub:" + id + ":" + (e.detail && e.detail.form ? e.detail.form : ""));
  });

  // ── Lifecycle ───────────────────────────────────────────────────────────
  d.addEventListener("visibilitychange", function () {
    if (d.visibilityState === "hidden") {
      flush();
    }
  });
  w.addEventListener("pagehide", flush);

  // Back/forward cache restore: the visitor is looking at the page again.
  w.addEventListener("pageshow", function (e) {
    if (e.persisted) {
      sent = false;
      once = {};
      cfg.d.forEach(function (row) {
        if (TYPES[row[1]] && !seenRecently(row[0])) {
          push(TYPES[row[1]], row[0]);
        }
      });
    }
  });

  // Exposed for themes and integrations: dfsTrack.push('checkout_click', id)
  w.dfsTrack = {
    push: function (type, id) {
      push(String(type), id || primary);
    },
    flush: flush,
    _loadedAt: loadedAt,
  };
})(window, document);
