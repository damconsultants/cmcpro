/**
 * Copyright © Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 */

/* global MediabrowserUtility, widgetTools, MagentovariablePlugin */
define([
  "jquery",
  "Magento_Ui/js/form/element/textarea",
  "Magento_Ui/js/modal/modal",
  "mage/adminhtml/wysiwyg/widget",
  "mage/translate",
  "mage/adminhtml/events",
  "mage/adminhtml/wysiwyg/tiny_mce/setup",
  "cantoUniversalConnector",
], function ($, Textarea, modal) {
  "use strict";

  var HTML_ID_PLACEHOLDER = "HTML_ID_PLACEHOLDER";
  var docicon = require.toUrl("DamConsultants_Cmcpro/cantoAssets/icon/Extension.png");
  var cantoConfig = window.cantoUcConfig || {};

  var escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html().replace(/"/g, "&quot;");
  };

  jQuery("body").append(
    '<div id="canto-html-modal" style="display:none;"><div id="canto-html-container"></div></div>'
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
          class: "action-primary canto_cms_button",
          click: function () {
            var tag_html = "";

            $("#canto-html-container .image_types:checked").each(function () {
              var item_url = $(this).attr("data-url");
              var item_type = $(this).attr("data-type");

              if (item_type == "image") {
                tag_html += '<img src="' + escapeHtml(item_url) + '" class="canto-view" >';
              } else if (item_type == "video") {
                tag_html +=
                  '<video controls class="canto-view" ><source src="' +
                  escapeHtml(item_url) +
                  '" type="video/mp4">Your browser does not support HTML video.</video>';
              } else {
                tag_html +=
                  '<a href="' +
                  escapeHtml(item_url) +
                  '" class="doc-view"><span class="file-icon"><img src="' +
                  escapeHtml(docicon) +
                  '" width="20px" class="img-icon"></span>' +
                  escapeHtml($(this).attr("data-name")) +
                  "</a>";
              }
            });

            if (tag_html == "") {
              alert("Sorry, you not selected any type ?");
              return false;
            }

            var cursorPos = jQuery("textarea[name=html]").prop("selectionStart");
            var v = jQuery("textarea[name=html]").val();
            var textBefore = v.substring(0, cursorPos);
            var textAfter = v.substring(cursorPos, v.length);
            jQuery("textarea[name=html]").val(textBefore + tag_html + textAfter).trigger("change");
            this.closeModal();
          },
        },
      ],
    },
    $("#canto-html-modal")
  );

  var canto_html_callback = function (id, assetList) {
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
        var input_id = "canto_html_" + asset.id + "_" + k;
        type_design +=
          '<div class="m-box">' +
          '<div class="m-img"><img src="' +
          escapeHtml(preview_url || docicon) +
          '"></div>' +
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

    $("#canto-html-container").html(type_design);
    $("#canto-html-modal").modal("openModal");
  };

  var canto_html_options = {
    env: cantoConfig.env,
    extensions: "",
    contentPage: cantoConfig.contentPage,
  };
  $.cantoUC(canto_html_options, canto_html_callback);

  return Textarea.extend({
    defaults: {
      elementTmpl: "Magento_PageBuilder/form/element/html-code",
    },

    /**
     * Click event for Insert Widget Button
     */
    clickInsertWidget: function () {
      return widgetTools.openDialog(
        this.widgetUrl.replace(HTML_ID_PLACEHOLDER, this.uid)
      );
    },

    /**
     * Click event for Insert Image Button
     */
    clickInsertImage: function () {
      return MediabrowserUtility.openDialog(
        this.imageUrl.replace(HTML_ID_PLACEHOLDER, this.uid)
      );
    },

    /**
     * Click event for Insert Variable Button
     */
    clickInsertVariable: function () {
      return MagentovariablePlugin.loadChooser(this.variableUrl, this.uid);
    },

    /**
     * Click event for Cmcpro Media Button
     */
    clickCantoImage: function () {
      $.cantoUC(canto_html_options, canto_html_callback);
      $('<span class="canto-pickup-img-btn"></span>').appendTo("body").trigger("click").remove();
    },
  });
});
