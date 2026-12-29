import { ArrowLeft, ArrowRight } from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";

// 🔹 Pagination Component - handles page navigation & items-per-page selection
const Pagination = ({
  perPage,
  offers,
  currentPage,
  paginatedOffers,
  setCurrentPage,
  setPerPage,
  totalPages,
  dfsStrings,
}) => {
  return (
    <div className="flex flex-col-reverse items-center justify-between gap-3 sm:flex-row">
      {/* 🔹 Left side: Items count + Per page selector */}
      <div className="flex items-center gap-2 text-sm text-muted-foreground">
        {dfsStrings.showing}{" "}
        <b className="text-foreground">
          {perPage === "all"
            ? offers.length
            : paginatedOffers.length + (currentPage - 1) * perPage}
        </b>{" "}
        / {offers.length}
        <span className="px-2 text-border">|</span>
        {dfsStrings.per_page}:
        <Select
          value={String(perPage)}
          onValueChange={(value) => {
            setPerPage(value === "all" ? "all" : Number(value));
            setCurrentPage(1);
          }}
        >
          <SelectTrigger size="sm" className="ml-1 min-w-[150px]">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="20">20</SelectItem>
            <SelectItem value="50">50</SelectItem>
            <SelectItem value="100">100</SelectItem>
            <SelectItem value="200">200</SelectItem>
            <SelectItem value="all">{dfsStrings.all}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      {/* Prev/Next */}
      <div className="flex items-center gap-2 text-sm">
        <Button
          variant="outline"
          size="icon"
          disabled={currentPage === 1}
          onClick={() => setCurrentPage((p) => Math.max(p - 1, 1))}
        >
          <ArrowLeft />
        </Button>
        <span className="text-muted-foreground">
          {dfsStrings.page} {currentPage} {dfsStrings.of} {totalPages}
        </span>
        <Button
          variant="outline"
          size="icon"
          disabled={currentPage === totalPages || totalPages === 1}
          onClick={() => setCurrentPage((p) => Math.min(p + 1, totalPages))}
        >
          <ArrowRight />
        </Button>
      </div>
    </div>
  );
};

export default Pagination;
