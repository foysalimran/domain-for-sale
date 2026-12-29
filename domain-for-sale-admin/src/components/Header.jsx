import { ArrowDownUp } from "lucide-react";

import { TableHead, TableHeader, TableRow } from "@/components/ui/table";

const Header = ({
  paginatedOffers,
  selectedOffers,
  setSelectedOffers,
  setSortConfig,
  sortConfig,
  headers,
  dfsStrings,
  formatLabel,
}) => {
  const toggleSelectAll = () => {
    if (selectedOffers.length === paginatedOffers.length) {
      setSelectedOffers([]);
    } else {
      setSelectedOffers(paginatedOffers.map((offer) => offer.id));
    }
  };

  const handleSort = (key) => {
    let direction = "desc";
    if (sortConfig.key === key && sortConfig.direction === "desc") {
      direction = "asc";
    }
    setSortConfig({ key, direction });
  };

  const SortIcon = ({ active, dir }) => (
    <ArrowDownUp
      className={`size-3.5 text-muted-foreground transition ${
        active && dir === "asc" ? "rotate-180" : ""
      }`}
    />
  );

  return (
    <TableHeader className="bg-accent">
      <TableRow className="hover:bg-transparent">
        <TableHead className="w-12">
          <input
            className="size-4 align-middle accent-[var(--primary)]"
            type="checkbox"
            checked={
              paginatedOffers.length > 0 &&
              selectedOffers.length === paginatedOffers.length
            }
            onChange={toggleSelectAll}
          />
        </TableHead>

        {headers.slice(0, 6).map((header) => (
          <TableHead
            key={header}
            className="cursor-pointer select-none"
            onClick={() => handleSort(`field.${header}`)}
          >
            <div className="flex items-center gap-2">
              {formatLabel(header)}
              <SortIcon
                active={sortConfig.key === `field.${header}`}
                dir={sortConfig.direction}
              />
            </div>
          </TableHead>
        ))}

        <TableHead
          className="cursor-pointer select-none"
          onClick={() => handleSort("created_at")}
        >
          <div className="flex items-center gap-2">
            {dfsStrings.date}
            <SortIcon
              active={sortConfig.key === "created_at"}
              dir={sortConfig.direction}
            />
          </div>
        </TableHead>

        <TableHead className="sticky right-0 bg-accent text-center">
          {dfsStrings.action}
        </TableHead>
      </TableRow>
    </TableHeader>
  );
};

export default Header;
