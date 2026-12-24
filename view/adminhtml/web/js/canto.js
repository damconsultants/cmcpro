require([
  "jquery",
  "Magento_Ui/js/modal/modal",
  "mage/translate",
  "mage/adminhtml/events",
  "mage/adminhtml/wysiwyg/tiny_mce/setup",
  "cantoUniversalConnector",
], function ($, modal) {
  var docicon = require.toUrl("DamConsultants_Cmcpro/cantoAssets/icon/Extension.png");
  var cantoConfig = window.cantoUcConfig || {};

  var escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html().replace(/"/g, "&quot;");
  };
  var p_id;
  var ident = "#";

  jQuery("body").append(
    '<div id="canto-media-modal" style="display:none;"><div id="canto-media-container"></div></div>'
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
            var modal = this;
            var items = [];
            $("#canto-media-container .image_types:checked").each(function () {
              items.push({
                url: $(this).attr("data-url"),
                type: $(this).attr("data-type"),
                name: $(this).attr("data-name"),
              });
            });

            if (items.length === 0) {
              alert("Sorry, you not selected any type ?");
              return false;
            }

            var contentImageUrl = cantoConfig.contentImageUrl || "";

            // Build the tag for one item. Images use the downloaded local URL (so the
            // editor keeps them on save and they load without hot-link); videos/docs
            // keep their Canto URL.
            var buildTag = function (it, localUrl) {
              var u = localUrl || it.url;
              if (it.type == "image") {
                return '<img src="' + escapeHtml(u) + '" class="canto-view" >';
              }
              if (it.type == "video") {
                return '<video controls class="canto-view" ><source src="' +
                  escapeHtml(u) + '" type="video/mp4">Your browser does not support HTML video.</video>';
              }
              return '<a href="' + escapeHtml(u) + '" class="doc-view"><span class="file-icon"><img src="' +
                escapeHtml(docicon) + '" width="20px" class="img-icon"></span>' + escapeHtml(it.name) + "</a>";
            };

            var insertAll = function (results) {
              var tag_html = "";
              for (var i = 0; i < items.length; i++) {
                tag_html += buildTag(items[i], results[i]);
              }
              var textarea = jQuery(ident + p_id + " textarea");
              var tx_id = textarea.attr("id");
              var editor = (typeof tinymce !== "undefined" && tx_id) ? tinymce.get(tx_id) : null;
              if (editor) {
                editor.execCommand("mceInsertContent", false, tag_html);
                editor.save(); // sync editor -> textarea
              } else {
                var cursorPos = textarea.prop("selectionStart") || 0;
                var v = textarea.val();
                textarea.val(v.substring(0, cursorPos) + tag_html + v.substring(cursorPos));
              }
              // The product form submits the knockout-bound value, not the raw DOM.
              // Fire change/keyup so the UI component picks up the inserted content;
              // without this the field is submitted empty and the image "disappears".
              textarea.trigger("change").trigger("keyup");
              jQuery("body").trigger("processStop");
              modal.closeModal();
            };

            // Download each image to local media, then insert. Non-image items need no
            // download. If the endpoint is missing, fall back to the original URL.
            var results = new Array(items.length);
            var pending = 0;
            jQuery("body").trigger("processStart");
            items.forEach(function (it, i) {
              if (it.type === "image" && contentImageUrl) {
                pending++;
                jQuery.ajax({
                  url: contentImageUrl,
                  type: "POST",
                  data: { url: it.url, form_key: window.FORM_KEY },
                  success: function (resp) {
                    if (resp && resp.url) {
                      results[i] = resp.url;
                    }
                  },
                  complete: function () {
                    pending--;
                    if (pending === 0) {
                      insertAll(results);
                    }
                  },
                });
              }
            });
            if (pending === 0) {
              insertAll(results);
            }
          },
        },
      ],
    },
    $("#canto-media-modal")
  );

  var canto_media_callback = function (id, assetList) {
    var type_design = '<div class="main-part canto-imgbox-div"><div class="middle-content">';

    $.each(assetList || [], function (index, asset) {
      var asset_url = asset.url || {};
      var preview_url = asset_url.directUrlPreview || asset.directUrlPreview;
      var original_url = asset_url.directUrlOriginal || asset.directUrlOriginal;
      var width = parseInt(asset.width, 10) || 0;
      var height = parseInt(asset.height, 10) || 0;
      var scale = Math.min(1, 800 / Math.max(width, height, 1));
      var asset_types = [];

      if (asset.scheme == "image") {
        asset_types.push({
          name: "Preview",
          url: preview_url,
          size: Math.round(width * scale) + "x" + Math.round(height * scale),
        });
        asset_types.push({ name: "Original", url: original_url, size: width + "x" + height });
      } else if (asset.scheme == "video") {
        asset_types.push({
          name: "Video",
          url: asset_url.directUrlPreviewPlay || original_url,
          size: width + "x" + height,
        });
      } else {
        asset_types.push({ name: "Document", url: original_url, size: "" });
      }

      var asset_name = escapeHtml(asset.name || asset.id);
      type_design +=
        '<h3 class="canto-asset-title">' +
        asset_name +
        " <span>(" +
        escapeHtml(asset.id) +
        ")</span> <em>" +
        escapeHtml(String(asset.scheme).toUpperCase()) +
        "</em></h3>" +
        '<div class="main-one image-boxs">';

      $.each(asset_types, function (k, asset_type) {
        var input_id = "canto_media_" + asset.id + "_" + k;
        type_design +=
          '<div class="m-box">' +
          '<div class="m-img"><img data-preview-url="' +
          escapeHtml(preview_url || "") +
          '" alt="" onerror="this.style.display=\'none\';this.parentNode.classList.add(\'m-img--empty\');"></div>' +
          '<div class="m-content">' +
          '<input type="checkbox" class="image_types" id="' +
          escapeHtml(input_id) +
          '" data-type="' +
          escapeHtml(asset.scheme) +
          '" data-name="' +
          asset_name +
          '" data-url="' +
          escapeHtml(asset_type.url) +
          '">' +
          '<label for="' +
          escapeHtml(input_id) +
          '">' +
          escapeHtml(asset_type.name) +
          (width > 0 && asset_type.size ? " ( Size: " + escapeHtml(asset_type.size) + ")" : "") +
          "</label>" +
          "</div>" +
          "</div>";
      });
      type_design += "</div>";
    });
    type_design += "</div></div>";

    $("#canto-media-container").html(type_design);
    $("#canto-media-modal").modal("openModal");

    // Load each thumbnail through the server-side proxy (Canto preview URLs are
    // hot-link protected and the admin CSP blocks blob: images). Assets without a
    // preview (e.g. documents) fall back to the extension icon.
    var proxyUrl = cantoConfig.previewProxyUrl || "";
    $("#canto-media-container .m-img img").each(function () {
      var img = this;
      var pUrl = img.getAttribute("data-preview-url");
      if (pUrl && proxyUrl) {
        img.src = proxyUrl + (proxyUrl.indexOf("?") > -1 ? "&" : "?") + "url=" + encodeURIComponent(pUrl);
      } else {
        img.src = docicon;
      }
    });
  };

  var canto_media_options = {
    env: cantoConfig.env,
    extensions: "",
    contentPage: cantoConfig.contentPage,
  };
  $.cantoUC(canto_media_options, canto_media_callback);

  jQuery(".cms_canto_action_btn").bind("click", function () {
    p_id = jQuery(this).parent().parent().attr("id");
    ident = "#";
    if (p_id == "" || p_id == undefined) {
      var res = jQuery(this).parent().parent().attr("class");
      if (res != undefined && res != "") {
        res = res.split(" ");
        p_id = res[0];
        ident = ".";
      } else {
        p_id = undefined;
        return false;
      }
    }
    $.cantoUC(canto_media_options, canto_media_callback);
  });
});
