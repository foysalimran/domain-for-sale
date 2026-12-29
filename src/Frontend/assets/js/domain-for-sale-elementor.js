(function ($) {
  "use strict";
  $(window).on("elementor/frontend/init", function () {
    elementorFrontend.hooks.addAction(
      "frontend/element_ready/domain-for-sale-shortcode-ew.default",
      function (scope, $) {
        // Wrap entire code inside foreach for each .dfs class element
        $(".dfs").each(function () {
          var $dfs = $(this);
          $dfs.find(".form").on("submit", function (e) {
            e.preventDefault();

            const $form = $(this);
            const formData = $(this).serialize();
            $.ajax({
              url: confirmation.ajax_url,
              type: "post",
              data: {
                action: "dfs_form_submit",
                data: formData,
                nonce: confirmation.nonce,
              },
              success: function (response) {
                if (response.data.type === "success") {
                  Swal.fire({
                    icon: "success",
                    title: response.data.title,
                    text: response.data.description,
                    timer: 2000,
                    showConfirmButton: false,
                  }).then(function () {
                    $form.trigger("reset");
                  });
                } else {
                  Swal.fire({
                    icon: "error",
                    title: response.data.title,
                    text: `${response.data.title}\n${response.data.description}`,
                    confirmButtonText: `${response.data.okay}`,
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

          // FAQ Form Button Toggle within each .dfs instance
          $dfs.find(".dfs__form__btn").on("click", function (e) {
            e.preventDefault();
            $(this).toggleClass("btn_active");
            $dfs.find(".dfs__form_popup").toggleClass("form_active");
          });
        });
      }
    );

    // The listing widget.
    //
    // Elementor renders a widget over AJAX and re-renders it on every setting
    // change, so the listing markup lands long after the listing script's own
    // DOMContentLoaded pass has run — in the editor preview that pass finds
    // nothing at all. Wiring whatever just arrived is what keeps search,
    // sorting and paging alive there; roots that are already wired are
    // skipped, so the front end, where the script has wired them itself, is
    // unaffected.
    elementorFrontend.hooks.addAction(
      "frontend/element_ready/domain-for-sale-listing-ew.default",
      function (scope) {
        if (typeof window.dfsListingInit === "function") {
          window.dfsListingInit(scope[0] || scope);
        }
      }
    );
  });
})(jQuery);
