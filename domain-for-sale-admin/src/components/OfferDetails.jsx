import { useEffect, useState } from "react";

// 🔹 Metadata fields to show
const metaFields = [
  { label: "Date", key: "date" },
  { label: "IP", key: "ip" },
  { label: "Device", key: "device" },
  { label: "Browser", key: "browser" },
  { label: "Platform", key: "platform" },
  { label: "Screen", key: "screen" },
  { label: "Language", key: "language" },
  { label: "Vendor", key: "vendor" },
  { label: "URL", key: "url" },
  { label: "Referrer", key: "referrer" },
  { label: "Country_Code", key: "country_code" },
  { label: "Country", key: "country", flag: "country_flag" },
  { label: "City", key: "city" },
  { label: "Region", key: "region" },
  { label: "Timezone", key: "timezone" },
  { label: "Currency", key: "currency" },
  { label: "Latitude", key: "latitude" },
  { label: "Longitude", key: "longitude" },
  { label: "ISP", key: "isp" },
  { label: "Organization", key: "org" },
  { label: "User_ID", key: "wp_user_id" },
  { label: "User_First_Name", key: "wp_first_name" },
  { label: "User_Last_Name", key: "wp_last_name" },
  { label: "User_Email", key: "wp_email" },
];

const OfferDetail = ({
  showAllMeta,
  setShowAllMeta,
  showDetails,
  metaInfo,
  fields,
  dfsStrings,
  formatLabel,
  displayTime,
  offer,
  price_currency,
}) => {
  const metaInfoData = {
    date: displayTime,
    ...metaInfo,
  };
  const { ajaxurl, escrow_api_key, enable_escrow_payment, settings_url } =
    window.domainForSaleOffers || {};
  const metaToShow = showAllMeta ? metaFields : metaFields.slice(0, 7);
  const [dimensions, setDimensions] = useState({ width: 0, height: 0 });
  const [copiedForm, setCopiedForm] = useState("");
  const [copiedOthers, setCopiedOthers] = useState("");

  // ✅ Copy functions
  const copyToClipboard = (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    } else {
      const textArea = document.createElement("textarea");
      textArea.value = text;
      textArea.style.position = "fixed";
      textArea.style.left = "-9999px";
      document.body.appendChild(textArea);
      textArea.focus();
      textArea.select();
      return new Promise((resolve, reject) => {
        try {
          document.execCommand("copy");
          resolve();
        } catch (err) {
          reject(err);
        } finally {
          document.body.removeChild(textArea);
        }
      });
    }
  };

  const copyFormData = () => {
    if (!fields) return;
    const text = fields
      .map(([key, value]) => `${formatLabel(key)}: ${value}`)
      .join("\n");
    copyToClipboard(text).then(() => {
      setCopiedForm(`✅ ${dfsStrings.copied}`);
      setTimeout(() => setCopiedForm(""), 1000);
    });
  };

  const copyMetaData = () => {
    const text = metaFields
      .filter((item) => metaInfoData[item.key]) // only keep non-empty values
      .map((item) => `${item.label}: ${metaInfoData[item.key]}`)
      .join("\n");

    copyToClipboard(text).then(() => {
      setCopiedOthers(`✅ ${dfsStrings.copied}`);
      setTimeout(() => setCopiedOthers(""), 1000);
    });
  };

  // ✅ Resize detection
  useEffect(() => {
    const element = document.getElementById("offer_data_table");
    if (element) {
      const updateSize = () => {
        const rect = element.getBoundingClientRect();
        setDimensions({ width: rect.width, height: rect.height });
      };
      updateSize();
      window.addEventListener("resize", updateSize);
      return () => window.removeEventListener("resize", updateSize);
    }
  }, []);

  // ✅ Congrats Email Cooldown
  const congratsEmailKey = `offer-congrats-${offer.id}`;
  const getInitialCongratsState = () => {
    const saved = localStorage.getItem(congratsEmailKey);
    if (saved) {
      try {
        const { time, active, updatedAt } = JSON.parse(saved);
        const elapsed = Math.floor((Date.now() - updatedAt) / 1000);
        const remaining = Math.max(time - elapsed, 0);
        return {
          time: remaining,
          active: remaining === 0 ? true : active,
        };
      } catch {
        return { time: 0, active: true };
      }
    }
    return { time: 0, active: true };
  };

  const initial = getInitialCongratsState();
  const [congratsActive, setCongratsActive] = useState(initial.active);
  const [congratsTime, setCongratsTime] = useState(initial.time);
  // const adminUrl = window.location.href;

  const handleSendCongrats = () => {
    fetch(`${ajaxurl}`, {
      method: "POST",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: new URLSearchParams({
        action: "send_congrats_email",
        offer_id: offer.id,
        // The endpoint requires this, so a cross-site page cannot make an
        // admin's browser mail an offer submitter on their behalf.
        _wpnonce: window.domainForSaleOffers?.nonce || "",
      }),
    })
      .then((res) => (res.ok ? res.json() : Promise.reject("Failed")))
      .then((response) => {
        if (response.success) {
          setCongratsActive(false);
          setCongratsTime(600);
          localStorage.setItem(
            congratsEmailKey,
            JSON.stringify({
              time: 600,
              active: false,
              updatedAt: Date.now(),
            }),
          );
        } else {
          console.error("Error from server:", response.data);
        }
      })
      .catch((err) => console.error("AJAX error:", err));
  };

  useEffect(() => {
    let timer;
    if (!congratsActive && congratsTime > 0) {
      timer = setInterval(() => {
        setCongratsTime((prev) => {
          const next = prev - 1;
          localStorage.setItem(
            congratsEmailKey,
            JSON.stringify({
              time: next,
              active: next === 0 ? true : false,
              updatedAt: Date.now(),
            }),
          );
          if (next === 0) {
            setCongratsActive(true);
            localStorage.removeItem(congratsEmailKey);
            clearInterval(timer);
          }
          return next;
        });
      }, 1000);
    }
    return () => clearInterval(timer);
  }, [congratsActive, congratsTime]);

  return (
    <>
      {showDetails && (
        <tr className="transition-all duration-500 ease-in-out">
          <td colSpan="9" className="p-0">
            <div style={{ width: Math.round(dimensions.width - 20) }}>
              <div className="mb-6 overflow-x-auto">
                <table className="table w-full text-left border-separate border-spacing-x-12 is-hoverable text-xs-plus">
                  <thead>
                    <tr>
                      <th className="py-4 text-xl">
                        {dfsStrings.form_submitted_data}
                      </th>
                      <th className="py-4 text-xl">
                        {dfsStrings.others_information}
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr>
                      <td className="bg-muted py-5 px-6 h-full rounded-md border border-border relative align-top min-w-[400px] max-w-[450px]">
                        <span
                          onClick={copyFormData}
                          className="absolute flex items-center gap-2 transition cursor-pointer right-4 top-4 text-muted-foreground hover:text-foreground"
                        >
                          <svg
                            className="text-xl"
                            stroke="currentColor"
                            fill="currentColor"
                            strokeWidth="0"
                            viewBox="0 0 24 24"
                            height="1em"
                            width="1em"
                            xmlns="http://www.w3.org/2000/svg"
                          >
                            <path fill="none" d="M0 0h24v24H0z"></path>
                            <path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"></path>
                          </svg>
                          {copiedForm && (
                            <div className="absolute px-2 py-1 rounded-md shadow-lg z-[999] transition right-7 -top-1 w-[84px] text-green-600">
                              {copiedForm}
                            </div>
                          )}
                        </span>

                        {fields
                          // Not answers: the currency is shown on the amount,
                          // and the other two are script plumbing that offers
                          // saved before 3.8 still carry.
                          .filter(
                            ([key]) =>
                              ![
                                "price_currency",
                                "domain_content",
                                "enable_escrow_payment",
                              ].includes(key),
                          )
                          .map(([key, value]) => {
                            let displayValue = value;
                            if (
                              key === "offer" &&
                              price_currency &&
                              value !== "-"
                            ) {
                              displayValue = `${price_currency}${value}`;
                            }

                            return (
                              <div
                                key={key}
                                className="flex gap-4 w-full items-start mb-2 last:mb-0 text-[14px] font-normal text-muted-foreground break-words"
                              >
                                <span className="w-32 text-right capitalize whitespace-nowrap">
                                  {formatLabel(key)}
                                </span>
                                :
                                <span className="w-full text-foreground [&>a]:text-[#0061AA] [&>a]:ring-0 [&>a]:hover:text-[#0061AA] [&>a]:hover:underline [&>a]:transition-all [&>a]:cursor-pointer">
                                  <span>{displayValue}</span>
                                </span>
                              </div>
                            );
                          })}
                        {dfsStrings.enable_escrow_payment !== "0" && (
                          <>
                            {/* 🎉 Send Congrats Button */}
                            <div className="mt-6 text-right">
                              {congratsActive ? (
                                enable_escrow_payment && escrow_api_key ? (
                                  <button
                                    onClick={handleSendCongrats}
                                    className="bg-[#0061AA] text-white px-4 py-2 rounded-md hover:bg-[#0061AA] transition cursor-pointer"
                                  >
                                    {dfsStrings.send_purchase_link}
                                  </button>
                                ) : (
                                  <a
                                    target="_blank"
                                    className="bg-[#0061AA] text-white hover:text-white focus:text-white px-4 py-2 rounded-md hover:bg-[#0061AA] transition cursor-pointer"
                                    href={settings_url}
                                  >
                                    {dfsStrings.payment_settings}
                                  </a>
                                )
                              ) : (
                                <div className="text-sm text-muted-foreground">
                                  ⏳ {dfsStrings.you_can_resend_again_within}:{" "}
                                  {String(
                                    Math.floor(congratsTime / 60),
                                  ).padStart(2, "0")}
                                  :{String(congratsTime % 60).padStart(2, "0")}
                                </div>
                              )}
                            </div>
                          </>
                        )}
                      </td>
                      <td className="relative w-3/6 h-full p-6 align-top border rounded-md bg-muted border-border">
                        <span
                          onClick={copyMetaData}
                          className="absolute flex items-center gap-2 transition cursor-pointer right-4 top-4 text-muted-foreground hover:text-foreground"
                        >
                          <svg
                            className="text-xl"
                            stroke="currentColor"
                            fill="currentColor"
                            strokeWidth="0"
                            viewBox="0 0 24 24"
                            height="1em"
                            width="1em"
                            xmlns="http://www.w3.org/2000/svg"
                          >
                            <path fill="none" d="M0 0h24v24H0z"></path>
                            <path d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"></path>
                          </svg>
                          {copiedOthers && (
                            <div className="absolute px-2 py-1 rounded-md shadow-lg z-[999] transition right-7 -top-1 w-[84px] text-green-600">
                              {copiedOthers}
                            </div>
                          )}
                        </span>
                        {metaToShow.map(
                          (item) =>
                            metaInfoData[item.key] && (
                              <div
                                key={item.key}
                                className="flex gap-4 w-full items-start mb-2 last:mb-0 text-[14px] font-normal text-muted-foreground"
                              >
                                <span className="w-32 text-right capitalize whitespace-nowrap">
                                  {item.label}
                                </span>
                                :
                                <span className="w-full text-foreground tracking-wide flex items-center gap-3 flex-wrap [&>img]:w-auto [&>img]:h-5 [&>img]:rounded-md">
                                  {item.label === "IP" ? (
                                    <a
                                      href={`https://ipinfo.io/${metaInfoData[item.key]}`}
                                      target="_blank"
                                      rel="noopener noreferrer"
                                      className="text-blue-500 hover:underline"
                                    >
                                      {metaInfoData[item.key]}
                                    </a>
                                  ) : (
                                    metaInfoData[item.key]
                                  )}

                                  {item.label === "Country" &&
                                    metaInfoData[item.flag] && (
                                      <img
                                        src={metaInfoData[item.flag]}
                                        alt={metaInfoData[item.key]}
                                      />
                                    )}
                                </span>
                              </div>
                            ),
                        )}
                        <div className="pl-10 mt-6 text-sm">
                          <button
                            className="text-[#0061AA] hover:text-[#0061AA] transition cursor-pointer"
                            onClick={() => setShowAllMeta((prev) => !prev)}
                          >
                            {showAllMeta
                              ? `- ${dfsStrings.show_less}`
                              : `+ ${dfsStrings.show_more}`}
                          </button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </td>
        </tr>
      )}
    </>
  );
};

export default OfferDetail;
