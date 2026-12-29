import { useMemo, useRef, useState } from "react";
import { Braces, Search } from "lucide-react";

import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { Popover, PopoverAnchor, PopoverContent } from "@/components/ui/popover";
import { cn } from "@/lib/utils";
import { __, sprintf } from "@/lib/i18n";

/**
 * Scroll a textarea so the line holding `pos` is in view. Estimated from the
 * line count and line height — long lines that wrap put it a little off, but
 * always near enough to see the tag that was just added.
 */
function scrollToCaret(el, pos) {
  if (el.tagName !== "TEXTAREA") return;

  const style = window.getComputedStyle(el);
  const lineHeight = parseFloat(style.lineHeight) || parseFloat(style.fontSize) * 1.5 || 20;
  const line = el.value.slice(0, pos).split("\n").length - 1;
  const top = line * lineHeight;

  if (top < el.scrollTop || top > el.scrollTop + el.clientHeight - lineHeight * 2) {
    el.scrollTop = Math.max(0, top - el.clientHeight / 2);
  }
}

/**
 * A text or textarea setting that takes {tags} — the email subjects, bodies
 * and senders under Sales Forms → Notifications, the error messages.
 *
 * The tags it accepts come from the schema (`field.tags`, built by
 * MailTags::groups()): grouped, named, and read from the form layouts, so a
 * question added in the builder is offered here once the layout is saved.
 *
 * They stay out of the way until wanted. One small "Insert tag" control under
 * the field opens a searchable list; typing "{" in the field opens the same
 * list filtered by what follows, the way an editor completes a mention. Either
 * way the tag lands where the caret was.
 */
export default function TaggedText({ field, value, onChange, multiline = false }) {
  const ref = useRef(null);
  const searchRef = useRef(null);
  const selection = useRef({ start: null, end: null });

  const [open, setOpen] = useState(false);
  // "menu": opened from the button, with its own search box.
  // "brace": opened by typing "{", filtered by the text after it.
  const [mode, setMode] = useState("menu");
  const [query, setQuery] = useState("");
  const [braceAt, setBraceAt] = useState(null);
  const [active, setActive] = useState(0);

  const current = String(value ?? "");
  const groups = field.tags || [];

  const matches = useMemo(() => {
    const q = query.trim().toLowerCase();
    const bare = q.replace(/[{}]/g, "");

    return groups
      .map((group) => ({
        label: group.label,
        items: (group.items || []).filter(
          (item) =>
            !q ||
            item.label.toLowerCase().includes(bare) ||
            item.tag.toLowerCase().includes(q) ||
            item.tag.toLowerCase().includes(bare),
        ),
      }))
      .filter((group) => group.items.length);
  }, [groups, query]);

  const flat = useMemo(() => matches.flatMap((g) => g.items), [matches]);

  const remember = () => {
    const el = ref.current;
    if (el && typeof el.selectionStart === "number") {
      selection.current = { start: el.selectionStart, end: el.selectionEnd };
    }
  };

  const close = () => {
    setOpen(false);
    setQuery("");
    setBraceAt(null);
    setActive(0);
  };

  const openMenu = () => {
    remember();
    setMode("menu");
    setQuery("");
    setActive(0);
    setOpen(true);
  };

  const insert = (tag) => {
    const el = ref.current;
    // Positions come from the control, so the text they index must too. A
    // saved value with Windows line endings ("\r\n") is shown with each break
    // as one "\n"; slicing the saved string at the control's caret put the
    // tag one character early per line above it — mid-word, out of sight.
    const base = el ? el.value : current;
    let start;
    let end;

    if (mode === "brace" && braceAt !== null) {
      // Replace the "{" and whatever was typed after it.
      start = braceAt;
      end = el && typeof el.selectionStart === "number" ? el.selectionStart : braceAt + 1 + query.length;
    } else {
      start = selection.current.start ?? base.length;
      end = selection.current.end ?? start;
    }

    onChange(base.slice(0, start) + tag + base.slice(end));
    close();

    // Back into the field, caret after the tag, so writing carries on — and
    // the tag scrolled into view. With no caret placed yet it goes at the
    // end, which in a long template is below the visible part of the box;
    // left there, the insert looked like it had done nothing.
    requestAnimationFrame(() => {
      if (!el) return;
      el.focus();
      const pos = start + tag.length;
      el.setSelectionRange(pos, pos);
      selection.current = { start: pos, end: pos };
      scrollToCaret(el, pos);
    });
  };

  const onFieldChange = (e) => {
    const next = e.target.value;
    const caret = e.target.selectionStart ?? next.length;
    onChange(next);

    if (open && mode === "brace") {
      const typed = next.slice(braceAt + 1, caret);
      // Backspaced past the brace, or moved on to a word that is not a tag.
      if (caret <= braceAt || next[braceAt] !== "{" || /[\s}]/.test(typed)) {
        close();
      } else {
        setQuery(typed);
        setActive(0);
      }
      return;
    }

    if (groups.length && e.nativeEvent?.data === "{" && next[caret - 1] === "{") {
      setMode("brace");
      setBraceAt(caret - 1);
      setQuery("");
      setActive(0);
      setOpen(true);
    }
  };

  const onKeyDown = (e) => {
    if (!open) return;

    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      const step = e.key === "ArrowDown" ? 1 : -1;
      setActive((i) => (flat.length ? (i + step + flat.length) % flat.length : 0));
    } else if ((e.key === "Enter" || e.key === "Tab") && flat[active]) {
      e.preventDefault();
      insert(flat[active].tag);
    } else if (e.key === "Escape") {
      e.preventDefault();
      e.stopPropagation();
      close();
    }
  };

  const Control = multiline ? Textarea : Input;
  let index = -1;

  return (
    <Popover open={open} onOpenChange={(next) => !next && close()}>
      <div className={cn("grid gap-1.5", !multiline && "max-w-xl")}>
        <PopoverAnchor asChild>
          <div>
            <Control
              ref={ref}
              value={current}
              placeholder={field.placeholder || ""}
              onChange={onFieldChange}
              onKeyDown={onKeyDown}
              onSelect={remember}
              onBlur={remember}
              rows={multiline ? 8 : undefined}
              className="max-w-full"
            />
          </div>
        </PopoverAnchor>

        {groups.length > 0 && (
          <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
            <button
              type="button"
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => (open ? close() : openMenu())}
              aria-expanded={open}
              aria-haspopup="listbox"
              className="inline-flex h-7 items-center gap-1.5 rounded-md border border-border bg-background px-2 font-medium text-foreground transition-colors hover:bg-accent"
            >
              <Braces className="size-3.5" />
              {__("Insert tag", "domain-for-sale")}
            </button>
            <span>
              {sprintf(
                /* translators: %s: the opening-brace character. */
                __("or type %s in the field", "domain-for-sale"),
                "{",
              )}
            </span>
          </div>
        )}
      </div>

      <PopoverContent
        align="start"
        className="w-80 p-0"
        // Typing a brace keeps the caret in the field; the menu follows along.
        // Opened from the button, the search box takes focus instead.
        onOpenAutoFocus={(e) => {
          e.preventDefault();
          if (mode === "menu") requestAnimationFrame(() => searchRef.current?.focus());
        }}
        onCloseAutoFocus={(e) => e.preventDefault()}
        onInteractOutside={(e) => {
          // Clicks in the field itself (moving the caret) keep a brace menu open.
          if (mode === "brace" && ref.current?.contains(e.target)) e.preventDefault();
        }}
      >
        {mode === "menu" && (
          <div className="flex items-center gap-2 border-b border-border px-3">
            <Search className="size-4 shrink-0 text-muted-foreground" />
            <input
              ref={searchRef}
              value={query}
              onChange={(e) => {
                setQuery(e.target.value);
                setActive(0);
              }}
              onKeyDown={onKeyDown}
              placeholder={__("Search tags", "domain-for-sale")}
              className="h-10 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
              aria-label={__("Search tags", "domain-for-sale")}
            />
          </div>
        )}

        <div role="listbox" className="max-h-72 overflow-y-auto p-1">
          {matches.length === 0 && (
            <p className="m-0 px-2 py-6 text-center text-sm text-muted-foreground">
              {__("No tag matches.", "domain-for-sale")}
            </p>
          )}

          {matches.map((group) => (
            <div key={group.label} className="py-1">
              <p className="m-0 px-2 pb-1 pt-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                {group.label}
              </p>
              {group.items.map((item) => {
                index += 1;
                const i = index;
                const on = i === active;

                return (
                  <button
                    key={item.tag}
                    type="button"
                    role="option"
                    aria-selected={on}
                    onMouseDown={(e) => e.preventDefault()}
                    onMouseEnter={() => setActive(i)}
                    onClick={() => insert(item.tag)}
                    ref={(node) => on && node?.scrollIntoView({ block: "nearest" })}
                    className={cn(
                      "flex w-full items-center justify-between gap-3 rounded-sm px-2 py-1.5 text-left text-sm",
                      on ? "bg-accent text-accent-foreground" : "text-foreground",
                    )}
                  >
                    <span className="truncate">{item.label}</span>
                    <code className="shrink-0 font-mono text-xs text-muted-foreground">{item.tag}</code>
                  </button>
                );
              })}
            </div>
          ))}
        </div>

        <div className="border-t border-border px-3 py-2 text-[11px] text-muted-foreground">
          {__("↑ ↓ to move · Enter to insert · Esc to close", "domain-for-sale")}
        </div>
      </PopoverContent>
    </Popover>
  );
}
