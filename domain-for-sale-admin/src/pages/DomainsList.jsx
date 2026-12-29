import PostList from "@/components/PostList";

/**
 * The Templates screen (dfs_template) — the designs that render a domain.
 *
 * Keeps the historical /domains route so existing links, WordPress menu items
 * and bookmarks still resolve. Domain tooling (Add Domain, CSV import/export,
 * sample import, extension filter) moved to the Domains screen in 3.7.0; see
 * DomainRecordsList.
 *
 * `showInfo` stays on — the row meta line reports how a template is applied
 * and which layout it uses.
 */
export default function DomainsList() {
  return <PostList type="domain" routeBase="domains" showInfo />;
}
