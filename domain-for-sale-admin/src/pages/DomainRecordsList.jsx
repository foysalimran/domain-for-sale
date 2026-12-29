import PostList from "@/components/PostList";

/**
 * The Domain records screen.
 *
 * `domains` is the domain itself, split out of `dfs_template` in 3.7.0. The
 * older screens under /domains still edit templates — they keep that route so
 * no existing bookmark or menu link changes meaning.
 */
export default function DomainRecordsList() {
  return <PostList type="domains" routeBase="domain-records" showInfo />;
}
