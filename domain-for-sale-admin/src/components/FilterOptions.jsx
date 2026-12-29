import { Search, CalendarIcon } from "lucide-react";
import { format } from "date-fns";

import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Calendar } from "@/components/ui/calendar";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { cn, parseDateStr, formatDateStr } from "@/lib/utils";
import { __ } from "@/lib/i18n";

const FilterOptions = ({
  emailFilter,
  dateFrom,
  dateTo,
  searchQuery,
  setDateFrom,
  setEmailFilter,
  setDateTo,
  setSearchQuery,
  dfsStrings,
  domainFilter,
  setDomainFilter,
  uniqueDomains,
  extensionFilter,
  setExtensionFilter,
  uniqueExtensions,
  // When scoped to a single domain (the domain editor's Offers tab) the Domain
  // and Extension filters are redundant, so they're hidden.
  scopedToDomain = false,
}) => {
  const { email_verification } = window.domainForSaleOffers || {};

  // Whether anything is actually narrowing the table. The Domain and Extension
  // selects are excluded when they are hidden (the domain editor's Offers tab),
  // so Reset never appears for a filter that is not on screen to have been set.
  const isFiltered =
    emailFilter !== "all-email" ||
    (!scopedToDomain && domainFilter !== "all-domain") ||
    (!scopedToDomain && extensionFilter !== "all-extension") ||
    !!dateFrom ||
    !!dateTo ||
    !!searchQuery;

  /** Put every filter back to the value it holds on a freshly opened table. */
  const resetFilters = () => {
    setEmailFilter("all-email");
    setDomainFilter("all-domain");
    setExtensionFilter("all-extension");
    setDateFrom("");
    setDateTo("");
    setSearchQuery("");
  };

  return (
    // One wrapping row of equal-width controls rather than two groups pushed
    // to opposite ends. Each control is `flex-1` over a floor of 180px, so the
    // row is filled at any width — a wide card no longer leaves half of itself
    // empty beside a huddle of fixed-width selects — and controls drop to the
    // next line, then to one per line, as the space runs out.
    <div className="flex flex-wrap items-center gap-3">
      {email_verification == "1" && (
        <Select value={emailFilter} onValueChange={setEmailFilter}>
          <SelectTrigger className="min-w-[180px] flex-1">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all-email">{dfsStrings.all_email}</SelectItem>
            <SelectItem value="verified">{dfsStrings.verified}</SelectItem>
            <SelectItem value="pending">
              {dfsStrings.pending_verification}
            </SelectItem>
          </SelectContent>
        </Select>
      )}

      {!scopedToDomain && (
        <Select value={domainFilter} onValueChange={setDomainFilter}>
          <SelectTrigger className="min-w-[180px] flex-1">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all-domain">{dfsStrings.all_domain}</SelectItem>
            {uniqueDomains.map((d) => (
              <SelectItem key={d} value={d}>
                {d}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      {!scopedToDomain && (
        <Select value={extensionFilter} onValueChange={setExtensionFilter}>
          <SelectTrigger className="min-w-[180px] flex-1">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all-extension">
              {dfsStrings.all_extension}
            </SelectItem>
            {uniqueExtensions.map((ext) => (
              <SelectItem key={ext} value={ext}>
                {ext}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      <Popover>
        <PopoverTrigger asChild>
          <Button
            variant="outline"
            className={cn(
              "min-w-[180px] flex-1 justify-start text-left font-normal",
              !dateFrom && !dateTo && "text-muted-foreground"
            )}
          >
            <CalendarIcon className="mr-2 h-4 w-4" />
            {dateFrom && dateTo
              ? `${format(parseDateStr(dateFrom), "LLL d, y")} - ${format(parseDateStr(dateTo), "LLL d, y")}`
              : dateFrom
              ? format(parseDateStr(dateFrom), "LLL d, y")
              : dfsStrings.pick_a_date_range || "Pick a date range"}
          </Button>
        </PopoverTrigger>
        <PopoverContent className="w-auto p-0" align="start">
          <Calendar
            mode="range"
            selected={{ from: parseDateStr(dateFrom), to: parseDateStr(dateTo) }}
            onSelect={(range) => {
              setDateFrom(range?.from ? formatDateStr(range.from) : "");
              setDateTo(range?.to ? formatDateStr(range.to) : "");
            }}
            numberOfMonths={2}
            defaultMonth={parseDateStr(dateFrom)}
          />
          {(dateFrom || dateTo) && (
            <div className="flex justify-end border-t p-2">
              <Button
                variant="ghost"
                size="sm"
                onClick={() => {
                  setDateFrom("");
                  setDateTo("");
                }}
              >
                {dfsStrings.clear || "Clear"}
              </Button>
            </div>
          )}
        </PopoverContent>
      </Popover>

      {/* Search takes what the selects leave — it is the one control whose
          content has no fixed length. */}
      <div className="relative min-w-[180px] flex-[2]">
        <Search className="pointer-events-none absolute left-2 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          type="search"
          className="w-full appearance-none !pl-9 [&::-webkit-search-cancel-button]:appearance-none [&::-webkit-search-decoration]:appearance-none"
          placeholder={dfsStrings.search}
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />
      </div>

      {/* Clears every applied filter in one click, exactly as the Domains
          list does it: a ghost button at the end of the filter row, shown only
          while something is actually narrowing the table. On an unfiltered
          table it would do nothing, and a control that never does anything is
          one more thing to read past. Sized to its label rather than sharing
          the row evenly — it is an action, not a filter. */}
      {isFiltered && (
        <Button variant="ghost" className="shrink-0" onClick={resetFilters}>
          {__("Reset", "domain-for-sale")}
        </Button>
      )}
    </div>
  );
};

export default FilterOptions;
