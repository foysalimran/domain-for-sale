(function ($) {
  "use strict";

  // Wrap entire code inside foreach for each .dfs class element
  $(".dfs").each(function () {
    var $dfs = $(this);

    // .validate() only binds the first element of a set, so initialise each
    // form individually — a page can carry a purchase form and an offer form.
    $dfs.find(".dfs_form").each(function () {
      $(this).validate();
      // Honeypot: off-screen and skipped by keyboard and screen readers, so
      // only a bot fills it in. Checked server-side (OfferGuard).
      if (!$(this).find('input[name="dfs_hp"]').length) {
        $(this).append(
          '<input type="text" name="dfs_hp" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;opacity:0" />',
        );
      }
    });

    var rawTemplate = $dfs.attr("data-template");
    var templateData = {};
    try {
      templateData = JSON.parse(rawTemplate);
    } catch (e) {
      console.error("Invalid JSON in data-template", e);
    }

    // Which domain a form is for. The page publishes its own on `.dfs`, but a
    // form may be for a different one — layout 02's recommendations each carry
    // their own payload — so the nearest data-template wins and the page's is
    // only the fallback. Reading the page's unconditionally recorded every
    // offer against whatever domain the visitor was looking at.
    function templateFor($el) {
      var $source = $el.closest("[data-template]");

      if (!$source.length) {
        return templateData;
      }

      try {
        return JSON.parse($source.attr("data-template")) || templateData;
      } catch (e) {
        console.error("Invalid JSON in data-template", e);
        return templateData;
      }
    }

    $dfs.find(".dfs_form").on("submit", function (e) {
      e.preventDefault();
      const $form = $(this);
      if (!$form.valid()) {
        return;
      }

      // One endpoint. Pro routes `.dfs_form_type_2` to the Escrow.com
      // checkout and `.dfs_bid_form` to the auction; both ship with Pro and
      // neither handler is registered here, so posting to them would only ever
      // return admin-ajax's "0".
      const actionName = "dfs_form_submit";

      function getBrowserName() {
        const userAgent = navigator.userAgent;

        if (userAgent.indexOf("Firefox") > -1) {
          return "Firefox";
        } else if (userAgent.indexOf("SamsungBrowser") > -1) {
          return "Samsung Internet";
        } else if (
          userAgent.indexOf("Opera") > -1 ||
          userAgent.indexOf("OPR") > -1
        ) {
          return "Opera";
        } else if (userAgent.indexOf("Edg") > -1) {
          return "Edge";
        } else if (userAgent.indexOf("Chrome") > -1) {
          return "Chrome";
        } else if (userAgent.indexOf("Safari") > -1) {
          return "Safari";
        } else {
          return "Unknown";
        }
      }

      let userData = {
        device: /Mobi|Android/i.test(navigator.userAgent)
          ? "Mobile"
          : "Desktop",
        browser: getBrowserName(), // function from earlier
        platform: navigator.platform,
        screen: screen.width + "x" + screen.height,
        language: navigator.language,
        vendor: navigator.vendor,
        url: window.location.href,
        referrer: document.referrer,
      };

      const userInfo = { ...userData };

      var formTemplate = templateFor($form);

      var formData = $(this).serialize();
      var domain_name = formTemplate.domain_name;

      var sel_price = formTemplate.sel_price;
      var price_currency = formTemplate.price_currency;
      // var price_options = formTemplate.price_options;
      // check if "offer=" already exists
      if (!/(&|^)offer=/.test(formData)) {
        // insert before proposal if it exists
        if (/(&|^)proposal=/.test(formData)) {
          formData = formData.replace(
            /(&proposal=)/,
            "&offer=" + encodeURIComponent(sel_price) + "$1",
          );
        } else {
          // if proposal not found, just append at the end
          formData += "&offer=" + encodeURIComponent(sel_price);
        }
      }
      var formData =
        formData +
        "&domain=" +
        encodeURIComponent(domain_name) +
        // "&price_options=" +
        // price_options +
        "&price_currency=" +
        encodeURIComponent(price_currency) +
        "&domain_content=" +
        encodeURIComponent(formTemplate.domain_content || "") +
        // How long the page has been open: a submission within 1.5 s is
        // not a person filling in a form.
        "&dfs_elapsed=" +
        Math.round(window.performance && performance.now ? performance.now() : 0);

      function submitForm(nonce) {
        $.ajax({
          url: confirmation.ajax_url,
          type: "post",
          data: {
            action: actionName,
            data: formData,
            userInfo,
            nonce: nonce,
          },
          success: function (response) {
            // wp_send_json_error() wraps the payload in { success, data }
            if (response && typeof response.data === "object") {
              response = response.data;
            }
            // Pro also handles `response.escrow_link` here, opening the
            // Escrow.com checkout it just created. There is no escrow endpoint
            // in this build, so no response can carry that key.
            if (response.type === "success") {
              // Lets the analytics script record the submission.
              try {
                document.dispatchEvent(
                  new CustomEvent("dfs:submitted", {
                    detail: { domain: domain_name, form: actionName },
                  }),
                );
              } catch (err) {}
              Swal.fire({
                icon: "success",
                title: response.title,
                text: response.description,
                timer: 2000,
                showConfirmButton: false,
              }).then(function () {
                $form.trigger("reset");
              });
            } else {
              Swal.fire({
                icon: "error",
                title: response.title || "Error",
                text:
                  response.description ||
                  "Something went wrong. Please try again.",
                confirmButtonText: "OK",
              });
            }
          },

          error: function (jqXHR, textStatus, errorThrown) {
            Swal.fire({
              icon: "error",
              title: "Error",
              text: errorThrown,
              confirmButtonText: "OK",
            });
          },
        });
      }

      // Cached pages can carry an expired nonce, so fetch a fresh one first.
      $.post(confirmation.ajax_url, { action: "dfs_refresh_nonce" })
        .done(function (res) {
          submitForm(res && res.nonce ? res.nonce : confirmation.nonce);
        })
        .fail(function () {
          submitForm(confirmation.nonce);
        });
    });

    // FAQ Item Toggle within each .dfs instance
    const $faqItems = $dfs.find(".dfs__faq_item");
    if ($faqItems.length) {
      $faqItems.first().addClass("faq_active");
    }

    $dfs.find(".dfs__faq__question").on("click", function () {
      const $item = $(this).closest(".dfs__faq_item");
      $item
        .toggleClass("faq_active")
        .siblings(".dfs__faq_item")
        .removeClass("faq_active");
    });

    // Floating form popup, and the panel it is showing.
    //
    // The popup holds the page's own form plus one per recommendation that can
    // be offered on, so opening it is always "open it on a panel": the round
    // button opens it on the page's own domain, a recommendation's icon opens
    // it on that domain's form.
    const $popupBtn = $dfs.find(".dfs__form__btn");
    const $popup = $dfs.find(".dfs__form_popup");
    const $popupScroll = $popup.find(".dfs__form_popup__wrapper");
    const $popupPanels = $popup.find(".dfs__form_popup__panel");

    function showPanel(panelId) {
      if (!$popupPanels.length) {
        return;
      }

      const $wanted = panelId
        ? $popupPanels.filter(function () {
            return this.id === panelId;
          })
        : $();

      $popupPanels.prop("hidden", true);
      ($wanted.length
        ? $wanted
        : $popupPanels.filter('[data-dfs-panel="default"]')
      ).prop("hidden", false);

      // A panel opened after scrolling through a long one would otherwise start
      // part-way down, with its heading out of view.
      $popupScroll.scrollTop(0);
    }

    function openPopup(panelId) {
      showPanel(panelId);
      $popupBtn.addClass("btn_active");
      $popup.addClass("form_active");
    }

    function closePopup() {
      $popupBtn.removeClass("btn_active");
      $popup.removeClass("form_active");
    }

    $popupBtn.on("click", function (e) {
      e.preventDefault();

      if ($popup.hasClass("form_active")) {
        closePopup();
      } else {
        openPopup("");
      }
    });

    // A recommendation's offer icon. The click is kept off the accordion
    // heading it sits in, which would otherwise collapse the row the visitor
    // just acted on.
    $dfs.find(".dfs__faq__offer").on("click", function (e) {
      e.preventDefault();
      e.stopPropagation();
      openPopup($(this).attr("data-dfs-offer") || "");
    });

    // Same for the link the domain name carries — following it should not also
    // toggle the row on the page being left behind.
    $dfs.find(".dfs__faq__link").on("click", function (e) {
      e.stopPropagation();
    });

    $dfs.find(".dfs_toggle_wrapper").each(function () {
      const $toggleWrapper = $(this);
      // The shortcode templates put this switch inside their contact column.
      // The single page has no such column — it wraps the switch and both
      // forms in one container instead — so where that ancestor is absent the
      // wrapper's own parent is the scope. Falling back rather than adding a
      // second selector keeps one handler driving both surfaces.
      let $parent = $toggleWrapper.closest(".dfs__contact");
      if (!$parent.length) {
        $parent = $toggleWrapper.parent();
      }
      const $btnLeft = $toggleWrapper.find(".dfs_button--left");
      const $btnRight = $toggleWrapper.find(".dfs_button--right");
      const $offerForm = $parent.find(".offers_form");
      const $transactionForm = $parent.find(".transaction_form");

      if (
        !$btnLeft.length ||
        !$btnRight.length ||
        !$offerForm.length ||
        !$transactionForm.length
      ) {
        return;
      }

      const clearActive = () => {
        $btnLeft.removeClass("active");
        $btnRight.removeClass("active");
      };

      // Maintain initial state
      if ($btnLeft.hasClass("active")) {
        $offerForm.hide();
        $transactionForm.show();
      } else {
        $offerForm.show();
        $transactionForm.hide();
      }

      $btnLeft.on("click", function () {
        $offerForm.hide();
        $transactionForm.show();
        clearActive();
        $btnLeft.addClass("active");
      });

      $btnRight.on("click", function () {
        $offerForm.show();
        $transactionForm.hide();
        clearActive();
        $btnRight.addClass("active");
      });
    });
  });

  document.addEventListener("DOMContentLoaded", function () {
    const msg = document.querySelector(".dfs-verify-msg");
    if (msg) {
      setTimeout(() => {
        msg.style.transition = "opacity 0.6s ease";
        msg.style.opacity = "0";
        setTimeout(() => msg.remove(), 600); // fully remove after fade
      }, 3000); // 10000ms = 10 seconds
    }

    var params = new URLSearchParams(window.location.search);
    params.forEach(function (value, key) {
      if (key.indexOf("paged") === 0 && parseInt(value, 10) > 1) {
        var id = key.replace("paged", "");
        var target = document.getElementById("domain_listing_" + id);
        if (target) {
          target.scrollIntoView({ behavior: "smooth", block: "start" });
        }
      }
    });
  });
})(jQuery);
