/**
 * Buyer-facing listing controls: search, sorting and paging.
 *
 * Pro adds the facet panel (sale status, sale type, extension, category,
 * featured, price band, character length) and the grid/list toggle. Neither is
 * rendered by this build, and neither is handled here.
 *
 * Every card the listing contains is already in the DOM — the server printed
 * the seller's whole set — so filtering is a visibility pass over that set
 * rather than a request. That keeps the interaction instant and leaves the
 * listing fully readable when this script never runs.
 */
(function () {
  "use strict";

  /** Format a count with the visitor's locale separators. */
  function formatCount(n) {
    try {
      return n.toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  /** Fill %1$s / %2$s placeholders in a translated string. */
  function sprintf(template, args) {
    return template.replace(/%(\d+)\$s/g, function (_, i) {
      return args[Number(i) - 1];
    });
  }

  function Listing(root) {
    // A listing is wired exactly once. The block editor re-runs the wiring
    // every time it swaps fresh markup in, and a root bound twice would run
    // two independent filter states over the same cards.
    if (root.getAttribute("data-dfs-listing-ready") === "1") return;
    root.setAttribute("data-dfs-listing-ready", "1");

    // Nodes are created in whichever document the listing itself lives in.
    // In the block editor that is the canvas iframe, not the document this
    // script was loaded into.
    var doc = root.ownerDocument || document;

    var config;
    try {
      config = JSON.parse(root.getAttribute("data-dfs-listing") || "{}");
    } catch (e) {
      return;
    }

    var results = root.querySelector("[data-dfs-results]");
    if (!results) return;

    var cards = Array.prototype.slice.call(
      results.querySelectorAll(".dfs_domain")
    );
    if (!cards.length) return;

    var searchInput = root.querySelector("[data-dfs-search]");
    var sortSelect = root.querySelector("[data-dfs-sort]");
    // No panel, toggle or active-filter badge is looked up: the filter panel
    // and its controls ship with Pro, so this build renders none of them.
    var countEl = root.querySelector("[data-dfs-count]");
    var emptyEl = root.querySelector("[data-dfs-empty]");
    var pagination = root.querySelector("[data-dfs-pagination]");

    var query = "";
    var page = 1;
    var perPage = config.perPage > 0 ? config.perPage : 0;

    // ── Reading a card ──────────────────────────────────────────────────────

    /**
     * Only what search and sorting need.
     *
     * Pro also reads extension, sale status, sale type, escrow and category off
     * the card, for the facet groups it renders. Those are not read here — the
     * attributes remain on the card, because the server writes one description
     * of a card for both builds, but nothing in this script consumes them.
     *
     * `sold` and `featured` survive despite belonging to no Free facet: the
     * sort order puts sold domains last and featured ones first, whichever
     * comparator the visitor picked.
     */
    function facts(card) {
      return {
        text: card.getAttribute("data-text") || "",
        name: card.getAttribute("data-name") || "",
        length: parseInt(card.getAttribute("data-length"), 10) || 0,
        sold: card.getAttribute("data-status") === "sold",
        price: parseFloat(card.getAttribute("data-price")) || 0,
        featured: card.getAttribute("data-featured") === "1",
        date: parseInt(card.getAttribute("data-date"), 10) || 0,
        index: parseInt(card.getAttribute("data-index"), 10) || 0,
      };
    }

    // Read once — the facts never change, and re-parsing 18 cards on every
    // keystroke is the one thing that would make this feel slow.
    var entries = cards.map(function (card) {
      return { el: card, data: facts(card) };
    });

    // ── Filtering ───────────────────────────────────────────────────────────

    /**
     * Search only.
     *
     * Pro also narrows by sale status, sale type, extension, category,
     * featured, price band and character length here. Those seven make up the
     * filter panel, which ships with Pro: the server never renders their
     * controls in this build, so `selected` has nothing to hold and the tests
     * could only ever pass. Removing them rather than leaving them to
     * short-circuit means the panel cannot be driven from the console either.
     */
    function matches(data) {
      if (query && data.text.indexOf(query) === -1) return false;

      return true;
    }

    // ── Sorting ─────────────────────────────────────────────────────────────

    var comparators = {
      newest: function (a, b) {
        return b.date - a.date;
      },
      oldest: function (a, b) {
        return a.date - b.date;
      },
      "price-asc": function (a, b) {
        return a.price - b.price;
      },
      "price-desc": function (a, b) {
        return b.price - a.price;
      },
      "name-asc": function (a, b) {
        return a.name.localeCompare(b.name);
      },
      "name-desc": function (a, b) {
        return b.name.localeCompare(a.name);
      },
      "length-asc": function (a, b) {
        return a.length - b.length;
      },
    };

    function sortEntries(list) {
      var compare = comparators[config.sort];
      if (!compare) return list;

      return list.slice().sort(function (x, y) {
        // Sold names sink to the end under every sort, ahead of the featured
        // pin — they are social proof, not stock. Mirrors the server's order
        // so switching sort never floats one back up.
        if (x.data.sold !== y.data.sold) {
          return x.data.sold ? 1 : -1;
        }
        // Featured names stay pinned to the top of what remains — that is
        // what the seller marked them for.
        if (x.data.featured !== y.data.featured) {
          return x.data.featured ? -1 : 1;
        }
        var result = compare(x.data, y.data);
        // Ties fall back to the server's order so the grid never reshuffles
        // between two runs with the same inputs.
        return result !== 0 ? result : x.data.index - y.data.index;
      });
    }

    // ── Rendering ───────────────────────────────────────────────────────────

    function renderPagination(pages) {
      if (!pagination) return;
      pagination.innerHTML = "";
      if (pages < 2) return;

      var button = function (label, target, current, disabled) {
        var el = doc.createElement(disabled ? "span" : "a");
        // The current page and a dead-end arrow are both non-links, but they
        // are not the same thing — style them apart.
        el.className =
          "page-numbers" +
          (current ? " current" : "") +
          (disabled && !current ? " is-disabled" : "");
        el.textContent = label;
        if (disabled && !current) el.setAttribute("aria-disabled", "true");
        if (!disabled) {
          el.href = "#";
          el.addEventListener("click", function (e) {
            e.preventDefault();
            page = target;
            render();
            results.scrollIntoView({ behavior: "smooth", block: "start" });
          });
        }
        return el;
      };

      pagination.appendChild(button("«", page - 1, false, page === 1));
      for (var i = 1; i <= pages; i++) {
        pagination.appendChild(button(String(i), i, i === page, i === page));
      }
      pagination.appendChild(button("»", page + 1, false, page === pages));
    }

    function render() {
      var visible = sortEntries(
        entries.filter(function (entry) {
          return matches(entry.data);
        })
      );

      var pages = perPage > 0 ? Math.ceil(visible.length / perPage) : 1;
      if (page > pages) page = pages || 1;

      var start = perPage > 0 ? (page - 1) * perPage : 0;
      var end = perPage > 0 ? start + perPage : visible.length;
      var onPage = visible.slice(start, end);

      // Hide everything, then re-append the page in sort order. Re-appending an
      // existing node moves it, so this reorders without rebuilding any markup.
      entries.forEach(function (entry) {
        entry.el.hidden = true;
      });
      onPage.forEach(function (entry) {
        entry.el.hidden = false;
        results.appendChild(entry.el);
      });

      if (countEl && config.showCount) {
        countEl.textContent = sprintf(config.i18n.count, [
          formatCount(visible.length),
          formatCount(config.total),
        ]);
      }
      // The list view is a framed table; with no rows left it would render as
      // an empty box above the "no matches" line, so the frame goes too.
      results.hidden = visible.length === 0;
      if (emptyEl) emptyEl.hidden = visible.length > 0;

      renderPagination(pages);
    }

    // ── Wiring ──────────────────────────────────────────────────────────────

    if (searchInput) {
      var debounce;
      searchInput.addEventListener("input", function () {
        clearTimeout(debounce);
        debounce = setTimeout(function () {
          query = searchInput.value.trim().toLowerCase();
          page = 1;
          render();
        }, 120);
      });
    }

    if (sortSelect) {
      sortSelect.addEventListener("change", function () {
        config.sort = sortSelect.value;
        page = 1;
        render();
      });
    }

    // No grid/list toggle is bound. Layout *switching* ships with Pro, so
    // filter-bar.php renders no such buttons here; the listing opens in the
    // seller's Default layout — a Free setting — and stays in it.

    render();
  }

  /**
   * Wire every listing inside `scope` (the whole page by default).
   *
   * Exposed on `window` because the front end is not the only place a listing
   * appears: the block editor prints one through ServerSideRender long after
   * this file has run, and again on every attribute change, so it needs a way
   * to ask for the fresh markup to be wired. Roots already wired are skipped,
   * which makes calling this repeatedly safe.
   */
  function init(scope) {
    var root = scope || document;

    if (root.nodeType === 1 && root.hasAttribute("data-dfs-listing")) {
      Listing(root);
    }

    Array.prototype.forEach.call(
      root.querySelectorAll("[data-dfs-listing]"),
      function (el) {
        Listing(el);
      }
    );
  }

  window.dfsListingInit = init;

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () {
      init();
    });
  } else {
    init();
  }
})();
