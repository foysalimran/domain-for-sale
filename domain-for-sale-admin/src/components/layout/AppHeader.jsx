import { ChevronDown, Globe, Menu, Settings } from "lucide-react";
import { memo, useState } from "react";
import { Link, useLocation } from "react-router-dom";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { __ } from "@/lib/i18n";
import { cn } from "@/lib/utils";
import {
  NAV_LINKS,
  flatLinks,
  isItemActive,
  isPathActive,
  mobileItemClass,
  navItemClass,
} from "@/lib/navLinks";
import { ModeToggle } from "../mode-toggle";

const dfs = window.domainForSaleOffers || {};

/**
 * The product mark: icon badge, name and installed version.
 *
 * The icon and version used to sit in the settings sidebar's own header, which
 * put the plugin's identity on one screen out of several and left the top bar —
 * the one piece of chrome present everywhere — carrying nothing but a word.
 * They belong here; the sidebar now titles itself "Settings", which is what
 * that column actually is.
 */
function Brand() {
  return (
    <Link to="/" className="flex shrink-0 items-center gap-2.5 no-underline">
      <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
        <Globe className="size-4.5" aria-hidden="true" />
      </span>
      <span className="flex min-w-0 flex-col items-start text-left leading-tight">
        <span className="text-base font-semibold text-foreground">
          {__("Domain For Sale", "domain-for-sale")}
        </span>
        {dfs.version && (
          <span className="text-[11px] font-medium text-muted-foreground">
            v{dfs.version}
          </span>
        )}
      </span>
    </Link>
  );
}

/** Desktop nav bar (≥1024px). Hidden below that, where the sheet takes over.
 *  `flex-1 justify-center`: this grows to fill the space between the brand
 *  and the right-hand icons and centers its own links within it, the same
 *  way Darkify's header centers its nav — rather than sitting wherever
 *  `justify-between` happens to leave it, which drifts off-center whenever
 *  the brand and the icon cluster aren't the same width. */
function HeaderNav() {
  const { pathname } = useLocation();

  return (
    <nav className="hidden min-w-0 flex-1 items-center justify-center gap-1 lg:flex">
      {NAV_LINKS.map((item) => {
        const active = isItemActive(pathname, item);

        if (!item.children) {
          return (
            <Link
              key={item.to}
              to={item.to}
              aria-current={active ? "page" : undefined}
              className={navItemClass(active)}
            >
              {item.label}
            </Link>
          );
        }

        return (
          <DropdownMenu key={item.label}>
            <DropdownMenuTrigger asChild>
              <button type="button" className={navItemClass(active)}>
                {item.label}
                <ChevronDown className="size-3" />
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-44">
              {item.children.map((child) => (
                <DropdownMenuItem key={child.to} asChild>
                  <Link to={child.to}>{child.label}</Link>
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        );
      })}
    </nav>
  );
}

/** Mobile nav (<1024px). A hamburger that opens a slide-in sheet of links. */
function MobileNav() {
  const [open, setOpen] = useState(false);
  const { pathname } = useLocation();
  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger asChild>
        <Button
          variant="outline"
          size="icon"
          className="lg:hidden"
          aria-label={__("Open menu", "domain-for-sale")}
        >
          <Menu />
        </Button>
      </SheetTrigger>
      <SheetContent side="right" className="dfs-mobile-nav w-72 gap-0 p-0">
        <SheetHeader className="border-b px-4 py-3">
          <SheetTitle asChild>
            <Brand />
          </SheetTitle>
          <SheetDescription className="sr-only">
            {__("Main navigation", "domain-for-sale")}
          </SheetDescription>
        </SheetHeader>
        <nav className="flex flex-col gap-1 p-3">
          {/* Flattened: a slide-in menu has the height to list every
              destination, so nesting them behind a group would only add a tap. */}
          {[
            ...flatLinks(),
            { to: "/settings", label: __("Settings", "domain-for-sale") },
          ].map((link) => {
            const active = isPathActive(pathname, link.to, link.end);
            return (
              <SheetClose asChild key={link.to}>
                <Link
                  to={link.to}
                  aria-current={active ? "page" : undefined}
                  className={mobileItemClass(active)}
                >
                  {link.label}
                </Link>
              </SheetClose>
            );
          })}
        </nav>
      </SheetContent>
    </Sheet>
  );
}

const MemoNav = memo(HeaderNav);

// Reused by Settings.jsx, which folds this same global nav into its own
// toolbar instead of showing it under a second, separate header row.
// `MobileNav` covers the same `lg:hidden` range MemoNav is hidden for —
// including the ≥768px/<1024px band where Settings' own two-column sidebar
// already shows without needing its own hamburger, which used to leave that
// band with no way to reach the global nav at all.
export { MemoNav, MobileNav };

function AppHeaderContent() {
  const { pathname } = useLocation();
  const settingsActive = isPathActive(pathname, "/settings");

  return (
    <header className="dfs-app-header sticky z-30 flex h-14 shrink-0 items-center gap-3 border-b bg-card px-4 sm:gap-4 justify-between">
      <div className="flex min-w-0 shrink-0 items-center">
        <Brand />
      </div>
      <MemoNav />
      <div className="flex shrink-0 items-center gap-1">
        {/* Settings as an icon, not a nav item: it is a destination people look
            for in a fixed corner rather than scan a menu for. */}
        <Button
          asChild
          variant="ghost"
          size="icon"
          className={cn("hidden lg:inline-flex", settingsActive && "bg-accent")}
          title={__("Settings", "domain-for-sale")}
        >
          <Link to="/settings" aria-label={__("Settings", "domain-for-sale")}>
            <Settings />
          </Link>
        </Button>
        <ModeToggle />
        <MobileNav />
      </div>
    </header>
  );
}

export default memo(AppHeaderContent);
