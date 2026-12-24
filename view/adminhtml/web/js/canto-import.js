require([
  "jquery",
  "Magento_Ui/js/modal/modal",
  "mage/translate",
  "cantoUniversalConnector",
], function ($, modal) {
  var cantoConfig = window.cantoUcConfig || {};
  var cantoVideoAuth = {};

  var escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html().replace(/"/g, "&quot;");
  };

  jQuery("body").append(
    '<div id="canto-video-modal" style="display:none;"><div id="canto-video-container"></div></div>'
  );
  modal(
    {
      type: "popup",
      responsive: true,
      innerScroll: true,
      title: "Selected Cmcpro Assets",
      buttons: [
        {
          text: $.mage.__("Continue"),
          class: "action-primary",
          click: function () {
            var selected = $("#canto-video-container .image_types:checked");
            if (!selected.length) {
              alert("Sorry, you not selected any type ?");
              return false;
            }
            var modal = this;
            var cantoVideoUrl = selected.attr("data-url");
            var posterUrl = selected.attr("data-thumb");
            var importUrl = cantoConfig.importVideoUrl || "";

            // The poster is an image handled by the server-side cache on render.
            jQuery("input[name='poster']").val(posterUrl).trigger("change");

            // Canto /direct/video URLs are auth-gated + hot-link protected and won't
            // play in the storefront <video>. Download the file to local media first,
            // then point the field at the local copy. Fall back to the Canto URL if
            // the import fails, so behaviour is never worse than before.
            if (!importUrl) {
              jQuery("input[name='video_source']").val(cantoVideoUrl).trigger("change");
              modal.closeModal();
              return;
            }
            $("body").trigger("processStart");
            $.ajax({
              url: importUrl,
              type: "POST",
              dataType: "json",
              data: {
                url: cantoVideoUrl,
                token: cantoVideoAuth.accessToken || "",
                token_type: cantoVideoAuth.tokenType || "",
                form_key: window.FORM_KEY || ""
              }
            }).done(function (res) {
              var finalUrl = (res && res.status == 1 && res.url) ? res.url : cantoVideoUrl;
              jQuery("input[name='video_source']").val(finalUrl).trigger("change");
              if (!(res && res.status == 1 && res.url)) {
                alert((res && res.message) ? res.message : "Could not import the video locally; using the Cmcpro link.");
              }
            }).fail(function () {
              jQuery("input[name='video_source']").val(cantoVideoUrl).trigger("change");
              alert("Video import request failed; using the Cmcpro link.");
            }).always(function () {
              $("body").trigger("processStop");
              modal.closeModal();
            });
          },
        },
      ],
    },
    $("#canto-video-modal")
  );

  var canto_video_callback = function (id, assetList, auth) {
    cantoVideoAuth = auth || {};
    var proxyUrl = cantoConfig.previewProxyUrl || "";
    var type_design = '<div class="main-part canto-imgbox-div"><div class="middle-content">';
    var total_videos = 0;

    $.each(assetList || [], function (index, asset) {
      if (asset.scheme != "video") {
        return;
      }
      var asset_url = asset.url || {};
      var preview_url = asset_url.directUrlPreview || asset.directUrlPreview;
      var video_url = asset_url.directUrlOriginal || asset.directUrlOriginal;
      var width = parseInt(asset.width, 10) || 0;
      var height = parseInt(asset.height, 10) || 0;
      var input_id = "canto_video_" + asset.id;
      total_videos++;

      type_design +=
        '<h3 class="canto-asset-title">' +
        escapeHtml(asset.name || asset.id) +
        " <span>(" +
        escapeHtml(asset.id) +
        ")</span> <em>VIDEO</em></h3>" +
        '<div class="main-one image-boxs">' +
        '<div class="m-box">' +
        '<div class="m-img"><img data-preview-url="' +
        escapeHtml(preview_url) +
        '" alt="" onerror="this.style.display=\'none\';this.parentNode.classList.add(\'m-img--empty\');"></div>' +
        '<div class="m-content">' +
        '<input type="radio" name="canto_video" class="image_types" id="' +
        escapeHtml(input_id) +
        '" data-url="' +
        escapeHtml(video_url) +
        '" data-thumb="' +
        escapeHtml(preview_url) +
        '"' +
        (total_videos == 1 ? " checked" : "") +
        ">" +
        '<label for="' +
        input_id +
        '">Video' +
        (width > 0 ? " ( Size: " + width + "x" + height + ")" : "") +
        "</label>" +
        "</div>" +
        "</div>" +
        "</div>";
    });
    type_design += "</div></div>";

    if (!total_videos) {
      alert("Please select a video.");
      return;
    }
    $("#canto-video-container").html(type_design);
    // Canto /direct/ preview URLs are hot-link protected, so they never load in a
    // bare <img>. Route the poster preview through the server-side proxy (same as
    // the image picker) so the admin actually sees the video thumbnail.
    $("#canto-video-container .m-img img[data-preview-url]").each(function () {
      var img = this, p = img.getAttribute("data-preview-url");
      if (p && proxyUrl) {
        img.src = proxyUrl + (proxyUrl.indexOf("?") > -1 ? "&" : "?") + "url=" + encodeURIComponent(p);
      } else {
        img.style.display = "none";
        img.parentNode.classList.add("m-img--empty");
      }
    });
    $("#canto-video-modal").modal("openModal");
  };

  var canto_video_options = {
    env: cantoConfig.env,
    extensions: "",
    scheme: "video",
    contentPage: cantoConfig.contentPage,
  };

  jQuery(document).on("click", ".icon-admin-pagebuilder-systems", function () {
    var tries = 0;
    var interval = setInterval(function () {
      var video_source = jQuery('div[data-index="video_source"]');
      if (++tries > 50) {
        clearInterval(interval);
      }
      if (video_source.length) {
        if (!video_source.find(".video_canto_action_btn").length) {
          video_source.append(
            '<button type="button" class="video_canto_action_btn">Import Cmcpro Video</button>'
          );
        }
        clearInterval(interval);
      }
    }, 100);
  });

  jQuery(document).on("click", ".video_canto_action_btn", function () {
    $.cantoUC(canto_video_options, canto_video_callback);
    $('<span class="canto-pickup-img-btn"></span>').appendTo("body").trigger("click").remove();
  });
});
