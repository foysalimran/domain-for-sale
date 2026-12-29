import { useEffect, useState } from "react";

/**
 * The verification marker that sits beside a submitted email address:
 * "Verified", or "Pending Verification" with a Resend link and the five-minute
 * cooldown that follows it.
 *
 * Shared by the offers table and the bids table rather than written twice. The
 * two show the same states because they resend through the same admin-ajax
 * action, which routes on the id it is given — a bare number is an offer, a
 * `bid-<id>` is a bid. Passing that same id straight through is also what keeps
 * one cooldown per record across both screens: the countdown is keyed on it, so
 * a bid resent from the Bids tab is still cooling down when the same bid is
 * looked at in the merged offers table.
 *
 * Renders nothing when email verification is switched off, or when the record
 * is in neither state — the caller does not have to gate it.
 *
 * @param {string|number} recordId     Offer id, or a bid's namespaced `bid-<id>`.
 * @param {string}        verifyStatus "verified" / "pending".
 * @param {object}        dfsStrings   Localized offers strings.
 */
export default function VerificationStatus({
  recordId,
  verifyStatus,
  dfsStrings = {},
}) {
  const resendKey = `offer-resend-${recordId}`;
  const { email_verification, ajaxurl } = window.domainForSaleOffers || {};

  /**
   * Load initial resend timer state from localStorage.
   * Ensures that countdown continues even after page reload.
   */
  const getInitialResendState = () => {
    const saved = localStorage.getItem(resendKey);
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

  const initial = getInitialResendState();
  const [time, setTime] = useState(initial.time);
  const [resendActive, setResendActive] = useState(initial.resendActive);

  // Resending is a POST through handleResend, which carries the nonce the
  // endpoint requires. This stays a real <a> for keyboard and focus behaviour,
  // but it deliberately has no destination: the URL that used to sit here
  // pointed at the current admin screen with `action=resend_verification`
  // appended, which advertised a GET route for a state-changing action that
  // has never existed at that address.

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
            resendKey,
            JSON.stringify({
              time: next,
              resendActive: next === 0 ? true : false,
              updatedAt: Date.now(),
            })
          );
          if (next === 0) {
            setResendActive(true);
            localStorage.removeItem(resendKey);
            setTime(0);
            clearInterval(timer);
          }
          return next;
        });
      }, 1000);
    }
    return () => clearInterval(timer);
  }, [resendActive, time, resendKey]);

  /**
   * useEffect: Sync resend state across browser tabs.
   * If one tab finishes the countdown, others update too.
   */
  useEffect(() => {
    const handleStorageChange = (e) => {
      if (e.key === resendKey && e.newValue === null) {
        // ✅ The key was removed (e.g. after delete)
        setResendActive(true);
        setTime(0);
      }
    };

    window.addEventListener("storage", handleStorageChange);
    return () => window.removeEventListener("storage", handleStorageChange);
  }, [resendKey]);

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
        offer_id: recordId,
        // See OfferDetails: the endpoint requires this, so a cross-site page
        // cannot make an admin's browser re-mail every pending bidder.
        _wpnonce: window.domainForSaleOffers?.nonce || "",
      }),
    })
      .then((res) => (res.ok ? res.json() : Promise.reject("Failed")))
      .then((response) => {
        if (response.success) {
          setResendActive(false);
          setTime(300);
          localStorage.setItem(
            resendKey,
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

  if (email_verification != "1") return null;

  if (verifyStatus === "verified") {
    return <span className="text-xs text-green-600"> {dfsStrings.verified}</span>;
  }

  if (verifyStatus !== "pending") return null;

  return (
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
          {`${String(Math.floor(time / 60)).padStart(2, "0")}`}:
          {`${String(time % 60).padStart(2, "0")}`}
        </>
      )}
    </span>
  );
}
