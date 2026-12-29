import { memo, useEffect } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { pathToSlug, pageSlugFromHref, slugToPath } from "../routes";

/**
 * Layout component that syncs the WordPress sidebar menu active state
 * with the current React Router location.
 *
 * Intercepts clicks on WordPress menu items and routes them through the SPA
 * (preventing full page reloads), and keeps the menu highlighting in sync
 * with the current route.
 */
function LayoutComponent({ children }) {
  const location = useLocation();
  const navigate = useNavigate();

  // Intercept clicks on the WordPress sidebar menu and route them through the
  // SPA instead of triggering a full page reload. Modified clicks (new tab,
  // middle-click, etc.) are left untouched so default browser behaviour works.
  useEffect(() => {
    const onClick = (e) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
        return;
      }
      const menu = document.getElementById("toplevel_page_domain-for-sale");
      if (!menu) return;

      const link = e.target.closest("a");
      if (!link || !menu.contains(link)) return;

      const href = link.getAttribute("href") || "";

      // Intercept all Domain For Sale menu items and handle them through React
      // Check if this is a Domain For Sale page by looking for the page slug
      const slug = pageSlugFromHref(href);
      if (!slug) return;

      // Only handle routes that are in our ROUTES configuration
      // This includes: domain-for-sale, edit.php?post_type=dfs_template, etc.
      const path = slugToPath(slug);
      if (!path) return;

      e.preventDefault();
      navigate(path);
    };

    document.addEventListener("click", onClick);
    return () => document.removeEventListener("click", onClick);
  }, [navigate]);

  // Keep the WordPress sidebar active-state in sync with the current route.
  useEffect(() => {
    const currentSlug = pathToSlug(location.pathname);
    const menu = document.getElementById("toplevel_page_domain-for-sale");
    if (!menu || !currentSlug) return;

    // Remove "current" class from all submenu items
    menu.querySelectorAll(".wp-submenu li").forEach((li) => {
      li.classList.remove("current");
    });

    // Add "current" class to the matching menu item based on the current route
    menu.querySelectorAll(".wp-submenu li").forEach((li) => {
      const a = li.querySelector("a");
      if (!a) return;

      const href = a.getAttribute("href") || "";
      const menuSlug = pageSlugFromHref(href);
      if (!menuSlug) return;

      // Direct comparison: the menu item's slug matches the current slug
      if (menuSlug === currentSlug) {
        li.classList.add("current");
        return;
      }

      // Editing an existing domain/listing (e.g. /domains/123) has no dedicated
      // submenu item, so fall back to highlighting the list ("All Domains" /
      // "Domain Listing").
      //
      // Domains have a dedicated "Add New Domain" menu item, so exclude
      // /domains/new here — otherwise it would also light up "All Domains".
      // Listings have NO "Add New Listing" item, so /listings/new must keep
      // falling back to highlighting "Domain Listing".
      const path = location.pathname;
      const isDomainSub = path.startsWith("/domains/") && path !== "/domains/new";
      const isListingSub = path.startsWith("/listings/");
      // Domain records have no "Add New" submenu item of their own —
      // WordPress only registers the "all items" entry for a post type nested
      // under another menu — so /domain-records/new falls back here too, the
      // same way listings do.
      const isDomainRecordSub = path.startsWith("/domain-records/");
      if (isDomainSub && menuSlug === "edit.php?post_type=dfs_template") {
        li.classList.add("current");
      } else if (isListingSub && menuSlug === "edit.php?post_type=domain_listing") {
        li.classList.add("current");
      } else if (isDomainRecordSub && menuSlug === "edit.php?post_type=domains") {
        li.classList.add("current");
      }
    });

    // The plugin menu is always the active top-level menu while the SPA is open.
    menu.classList.add("wp-has-current-submenu", "wp-menu-open");
    menu.classList.remove("wp-not-current-submenu");
  }, [location.pathname]);

  // The nested "Categories" entry belongs to Domains, so it only appears while
  // the admin is somewhere under Domains. PHP sets this class for the
  // server-rendered screens (the Categories screen itself, anything scoped to
  // the domain post type); the SPA's own routes live in the URL hash, which
  // never reaches PHP, so React keeps it in step here.
  useEffect(() => {
    const inDomains =
      location.pathname.startsWith("/domain-records") ||
      location.pathname.startsWith("/domain-categories");
    document.body.classList.toggle("dfs-domains-context", inDomains);
  }, [location.pathname]);

  return <>{children}</>;
}

export default memo(LayoutComponent);
