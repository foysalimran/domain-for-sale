import moment from "moment";
import { useEffect, useState } from "react";
import { Eye, EyeOff, Mail, Trash2 } from "lucide-react";

import { TableCell, TableRow } from "@/components/ui/table";
import { cn, currencySymbol } from "@/lib/utils";
import OfferDetails from "./OfferDetails";
import { __, sprintf } from "@/lib/i18n";

const Offer = ({
  headers,
  offer,
  setShowModal,
  selected,
  toggleSelectOffer,
  dfsStrings,
  formatLabel,
  widthClasses,
}) => {
  const fields = offer?.field ? Object.entries(offer.field) : [];
  var price_currency = offer.field.price_currency
    ? offer.field.price_currency
    : "";
  const metaInfo = offer?.meta;
  const offer_resend_key = `offer-resend-${offer.id}`;
  const { email_verification } = window.domainForSaleOffers || {};
  const { ajaxurl } = window.domainForSaleOffers || {};

  // The same symbol as the front end (lib/utils currencySymbol, from the server's list).
  price_currency = currencySymbol(price_currency);

  /**
   * Load initial resend timer state from localStorage.
   * Ensures that countdown continues even after page reload.
   */
  const getInitialResendState = () => {
    const saved = localStorage.getItem(offer_resend_key);
    if (saved) {
      try {
        const { time, resendActive, updatedAt } = JSON.parse(saved);
        const elapsed = Math.floor((Date.now() - updatedAt) / 1000);
        const remaining = Math.max(time - elapsed, 0);
        return {
          time: remaining,
          resendActive: remaining === 0 ? true : resendActive,
        };
      } catch {
        return { time: 0, resendActive: true };
      }
    }
    return { time: 0, resendActive: true };
  };

  // ✅ Initialize resend timer and state
  const initial = getInitialResendState();
  const [time, setTime] = useState(initial.time);
  const [resendActive, setResendActive] = useState(initial.resendActive);
  const [showDetails, setShowDetails] = useState(false);
  const [showAllMeta, setShowAllMeta] = useState(false);

  // Resending goes through handleResend() below, which POSTs with the nonce
  // the endpoint now requires. The plain admin-ajax GET link that used to sit
  // here is gone with it: onClick already swallowed the navigation, so its only
  // remaining effect was to send a nonce-less request when the link was opened
  // in a new tab, which the endpoint refuses.

  /**
   * A mailto: link answering the buyer, with the domain and amount in the
   * subject and their message quoted, so the seller replies in one click from
   * their own mail program. Kept short: some mail programs cut long mailto
   * links off.
   */
  const replyHref = (() => {
    const f = offer?.field || {};
    const email = String(f.email || "").trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return "";
    const domain = String(f.domain || "").trim();
    const amount =
      f.offer !== undefined && f.offer !== "" && f.offer !== "-"
        ? `${price_currency}${f.offer}`
        : "";
    const subject = amount
      ? sprintf(__("Re: Your offer of %1$s for %2$s", "domain-for-sale"), amount, domain)
      : sprintf(__("Re: Your inquiry about %s", "domain-for-sale"), domain);
    const name = String(f.name || "").trim();
    let body = name
      ? sprintf(__("Hi %s,", "domain-for-sale"), name)
      : __("Hi,", "domain-for-sale");
    body += "\n\n\n\n";
    const message = String(f.proposal || "").trim();
    if (message) {
      const quoted = message.length > 500 ? `${message.slice(0, 500)}…` : message;
      body += quoted
        .split(/\r?\n/)
        .map((line) => `> ${line}`)
        .join("\n");
    }
    return `mailto:${encodeURIComponent(email).replace(/%40/g, "@")}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
  })();

  const displayTime = moment(offer.created_at).calendar(null, {
    sameDay: "[Today at] h:mm A",
    lastDay: "[Yesterday at] h:mm A",
    lastWeek: "dddd [at] h:mm A",
    sameElse: "MMM D, YYYY [at] h:mm A",
  });

  /**
   * useEffect: Countdown timer for resend email link.
   * Updates localStorage so that timer persists across tabs.
   */
  useEffect(() => {
    let timer;
    if (!resendActive && time > 0) {
      timer = setInterval(() => {
        setTime((prev) => {
          const next = prev - 1;
          localStorage.setItem(
            offer_resend_key,
            JSON.stringify({
              time: next,
              resendActive: next === 0 ? true : false,
              updatedAt: Date.now(),
            })
          );
          if (next === 0) {
            setResendActive(true);
            localStorage.removeItem(offer_resend_key);
            setTime(0);
            clearInterval(timer);
          }
          return next;
        });
      }, 1000);
    }
    return () => clearInterval(timer);
  }, [resendActive, time]);

  /**
   * useEffect: Sync resend state across browser tabs.
   * If one tab finishes the countdown, others update too.
   */
  useEffect(() => {
    const handleStorageChange = (e) => {
      if (e.key === offer_resend_key && e.newValue === null) {
        // ✅ The key was removed (e.g. after delete)
        setResendActive(true);
        setTime(0);
      }
    };

    window.addEventListener("storage", handleStorageChange);
    return () => window.removeEventListener("storage", handleStorageChange);
  }, [offer_resend_key]);

  /**
   * Resend verification email handler.
   * Starts a new 5-minute countdown if successful.
   */
  const handleResend = (e) => {
    e.stopPropagation();
    e.preventDefault();

    fetch(`${ajaxurl}`, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: new URLSearchParams({
        action: "resend_verification",
        offer_id: offer.id,
        // See OfferDetails: the endpoint requires this, so a cross-site page
        // cannot make an admin's browser re-mail every pending offer.
        _wpnonce: window.domainForSaleOffers?.nonce || "",
      }),
    })
      .then((res) => (res.ok ? res.json() : Promise.reject("Failed")))
      .then((response) => {
        if (response.success) {
          setResendActive(false);
          setTime(300);
          localStorage.setItem(
            offer_resend_key,
            JSON.stringify({
              time: 300,
              resendActive: false,
              updatedAt: Date.now(),
            })
          );
        } else {
          console.error("Error from server:", response.data);
        }
      })
      .catch((err) => console.error("AJAX error:", err));
  };

  return (
    <>
      <TableRow
        className={cn(
          "data_table_row cursor-pointer break-words",
          showDetails && "bg-accent"
        )}
        onClick={(e) => {
          if (e.target.type !== "checkbox") {
            setShowDetails((prev) => !prev);
          }
        }}
      >
        <TableCell>
          <input
            className="size-4 align-middle accent-[var(--primary)]"
            type="checkbox"
            checked={selected}
            onChange={(e) => {
              e.stopPropagation();
              toggleSelectOffer(offer.id);
            }}
          />
        </TableCell>

        {headers.slice(0, 6).map((header) => {
          let content = offer.field[header] || "-";
          // ✅ If proposal, limit to 8 words
          if (header === "proposal" && typeof content === "string") {
            const words = content.split(" ");
            content = words.slice(0, 10).join(" ");
            if (words.length > 10) {
              content += "...";
            }
          }

          // ✅ If offer, prepend price_currency
          if (header === "offer" && price_currency && content !== "-") {
            content = `${price_currency}${content}`;
          }

          return (
            <TableCell key={header} className="max-w-[300px] whitespace-normal">
              <div className={cn("text-sm font-normal text-foreground", widthClasses[header])}>
                {content}

                {email_verification == "1" && header === "email" && (
                  <>
                    {offer.verify_status === "verified" ? (
                      <span className="text-xs text-green-600"> {dfsStrings.verified}</span>
                    ) : offer.verify_status === "pending" ? (
                      <span className="text-xs text-amber-600">
                        {" "}
                        {dfsStrings.pending_verification} -{" "}
                        {resendActive ? (
                          <a
                            href="#"
                            className="text-primary hover:underline"
                            onClick={(e) => {
                              e.preventDefault();
                              handleResend(e);
                            }}
                          >
                            {dfsStrings.resend}
                          </a>
                        ) : (
                          <>
                            {dfsStrings.you_can_resend_again_within} -{" "}
                            {`${String(Math.floor(time / 60)).padStart(2, "0")}`}
                            :{`${String(time % 60).padStart(2, "0")}`}
                          </>
                        )}
                      </span>
                    ) : null}
                  </>
                )}
              </div>
            </TableCell>
          );
        })}
        <TableCell>
          <div className="max-w-[150px] text-xs text-muted-foreground">
            {displayTime}
          </div>
        </TableCell>

        <TableCell
          className={cn(
            "action_cell sticky right-0 transition",
            showDetails && "!bg-accent"
          )}
        >
          <div className="flex max-w-[150px] items-center justify-end gap-2">
            <button
              type="button"
              className={cn(
                "flex size-8 items-center justify-center rounded-md transition",
                showDetails
                  ? "bg-primary text-primary-foreground"
                  : "bg-accent text-primary hover:bg-primary hover:text-primary-foreground"
              )}
            >
              {showDetails ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
            </button>
            {replyHref && (
              <a
                href={replyHref}
                onClick={(e) => e.stopPropagation()}
                title={__("Reply by email", "domain-for-sale")}
                aria-label={__("Reply by email", "domain-for-sale")}
                className="flex size-8 items-center justify-center rounded-md bg-accent text-primary transition hover:bg-primary hover:text-primary-foreground focus:text-primary"
              >
                <Mail className="size-4" />
              </a>
            )}
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                setShowModal(offer.id);
              }}
              className="flex size-8 items-center justify-center rounded-md bg-red-100 text-red-600 transition hover:bg-red-500 hover:text-white"
            >
              <Trash2 className="size-4" />
            </button>
          </div>
        </TableCell>
      </TableRow>
      <OfferDetails
        showAllMeta={showAllMeta}
        setShowAllMeta={setShowAllMeta}
        showDetails={showDetails}
        metaInfo={metaInfo}
        fields={fields}
        dfsStrings={dfsStrings}
        formatLabel={formatLabel}
        displayTime={offer.created_at}
        offer={offer}
        price_currency={price_currency}
      />
    </>
  );
};

export default Offer;
