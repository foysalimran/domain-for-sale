import PostEditor from "@/components/PostEditor";

/**
 * The Domain record editor — sale terms, sale copy and the domain logo.
 *
 * Presentation (layout preset, colours, typography) stays on the template
 * editor; a domain describes what is for sale, not how it is drawn.
 */
export default function DomainRecordEditor() {
  // No preview: a domain has no front end of its own — it is rendered by
  // whichever template selects it, and that template is where you preview.
  return (
    <PostEditor type="domains" typeRoute="domain-records" label="Domain" preview={false} />
  );
}
