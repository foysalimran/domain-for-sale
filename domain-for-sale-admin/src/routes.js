import Dashboard from "./pages/Dashboard";
import Offers from "./pages/Offers";
import Settings from "./pages/Settings";
import DomainsList from "./pages/DomainsList";
import ListingsList from "./pages/ListingsList";
import DomainEditor from "./pages/DomainEditor";
import ListingEditor from "./pages/ListingEditor";
import Help from "./pages/Help";
import DomainRecordsList from "./pages/DomainRecordsList";
import DomainRecordEditor from "./pages/DomainRecordEditor";
import CategoriesList from "./pages/CategoriesList";

/**
 * Central route table for the admin SPA.
 *
 * Each entry ties together the identifiers the app needs to translate
 * between React Router and WordPress:
 *   - path:   the React Router (hash) path
 *   - slug:   the WordPress `?page=` slug (maps WP menu links ↔ routes)
 *   - Component: the React component to render
 *
 * The slug is extracted from WordPress menu item hrefs by pageSlugFromHref(),
 * so it must match what WordPress puts in the page= query parameter.
 */
export const ROUTES = [
  { path: "/", slug: "domain-for-sale", Component: Dashboard },
  { path: "/domains", slug: "edit.php?post_type=dfs_template", Component: DomainsList },
  { path: "/domains/new", slug: "post-new.php?post_type=dfs_template", Component: DomainEditor },
  { path: "/domains/:id", slug: "post.php?post_type=dfs_template", Component: DomainEditor },
  // Domain records (domains). The /domains routes above still edit
  // templates under their historical slug, so existing links keep working and
  // an old /domains/123 bookmark can never resolve to a different record.
  { path: "/domain-records", slug: "edit.php?post_type=domains", Component: DomainRecordsList },
  { path: "/domain-records/new", slug: "post-new.php?post_type=domains", Component: DomainRecordEditor },
  { path: "/domain-records/:id", slug: "post.php?post_type=domains", Component: DomainRecordEditor },
  // The taxonomy screen. Its slug matches the WordPress menu item's href so
  // pageSlugFromHref() can pair the two and keep it highlighted.
  {
    path: "/domain-categories",
    slug: "edit-tags.php?taxonomy=domain_category&post_type=domains",
    Component: CategoriesList,
  },
  { path: "/listings", slug: "edit.php?post_type=domain_listing", Component: ListingsList },
  { path: "/listings/new", slug: "post-new.php?post_type=domain_listing", Component: ListingEditor },
  { path: "/listings/:id", slug: "post.php?post_type=domain_listing", Component: ListingEditor },
  { path: "/offers", slug: "domain-for-sale#/offers", Component: Offers },
  { path: "/settings", slug: "domain-for-sale-settings", Component: Settings },
  { path: "/help", slug: "domain-for-sale#/help", Component: Help },
];

/** Map a WordPress `?page=` slug to its route path (null if not one of ours). */
export function slugToPath(slug) {
  const match = ROUTES.find((r) => r.slug === slug);
  return match ? match.path : null;
}

/** Map a route path to its WordPress `?page=` slug. */
export function pathToSlug(path) {
  // Try exact match first
  let match = ROUTES.find((r) => r.path === path);
  if (match) return match.slug;

  // For parameterized routes (e.g., /domains/:id), match by prefix
  // Sort by path length (descending) to match more specific routes first
  const sorted = [...ROUTES].sort((a, b) => b.path.length - a.path.length);
  for (const route of sorted) {
    // Skip the root path and paths without parameters
    if (route.path === "/" || !route.path.includes(":")) continue;
    // Check if the path starts with the route path (without the parameter part)
    const basePath = route.path.split("/:")[0];
    if (path.startsWith(basePath)) {
      return route.slug;
    }
  }

  return "domain-for-sale";
}

/** Extract the relevant slug/identifier from a WordPress admin href. */
export function pageSlugFromHref(href) {
  try {
    const url = new URL(href, window.location.origin);

    // Extract hash if present (for SPA routes like domain-for-sale#/offers)
    const hash = url.hash;

    // First, check for the ?page= parameter (most common for our routes)
    const pageParam = url.searchParams.get("page");
    if (pageParam) {
      // Include hash if present (e.g., "domain-for-sale#/offers")
      return hash ? `${pageParam}${hash}` : pageParam;
    }

    // For direct admin page references (edit.php, post-new.php, post.php),
    // construct a slug from pathname and post_type parameter
    const pathname = url.pathname;
    const postType = url.searchParams.get("post_type");

    if (pathname.includes("edit.php") && postType) {
      return `edit.php?post_type=${postType}`;
    }
    if (pathname.includes("post-new.php") && postType) {
      return `post-new.php?post_type=${postType}`;
    }
    if (pathname.includes("post.php") && postType) {
      return `post.php?post_type=${postType}`;
    }

    // Taxonomy screens (Domains → Categories). Keyed on the taxonomy plus its
    // post type, matching the slug the route table declares.
    const taxonomy = url.searchParams.get("taxonomy");
    if (pathname.includes("edit-tags.php") && taxonomy) {
      return postType
        ? `edit-tags.php?taxonomy=${taxonomy}&post_type=${postType}`
        : `edit-tags.php?taxonomy=${taxonomy}`;
    }

    return null;
  } catch {
    return null;
  }
}
