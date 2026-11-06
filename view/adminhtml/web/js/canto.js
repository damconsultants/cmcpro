require([
  "jquery",
  "Magento_Ui/js/modal/modal",
  "mage/translate",
  "mage/adminhtml/events",
  "mage/adminhtml/wysiwyg/tiny_mce/setup",
  "cantoUniversalConnector",
], function ($, modal) {
  var docicon = "https://img.icons8.com/cotton/2x/regular-document.png";
  var cantoConfig = window.cantoUcConfig || {};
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
            var tag_html = "";

            $("#canto-media-container .image_types:checked").each(function () {
              var item_url = $(this).attr("data-url");
              var item_type = $(this).attr("data-type");

              if (item_type == "image") {
                tag_html += '<img src="' + item_url + '" class="canto-view" >';
              } else if (item_type == "video") {
                tag_html +=
                  '<video controls class="canto-view" ><source src="' +
                  item_url +
                  '" type="video/mp4">Your browser does not support HTML video.</video>';
              } else {
                tag_html +=
                  '<a href="' +
                  item_url +
                  '" class="doc-view"><span class="file-icon"><img src="' +
                  docicon +
                  '" width="20px" class="img-icon"></span>' +
                  $(this).attr("data-name") +
                  "</a>";
              }
            });

            if (tag_html == "") {
              alert("Sorry, you not selected any type ?");
              return false;
            }

            var cursorPos = jQuery(ident + p_id + " textarea").prop("selectionStart");
            var v = jQuery(ident + p_id + " textarea").val();
            var textBefore = v.substring(0, cursorPos);
            var textAfter = v.substring(cursorPos, v.length);
            jQuery(ident + p_id + " textarea").val(textBefore + tag_html + textAfter);

            var tx_id = jQuery(ident + p_id + " textarea").attr("id");
            if (tx_id != "" && tx_id != undefined) {
              wysiwygcompany_description = new wysiwygSetup(tx_id, {
                width: "99%",
                height: "600px",
                plugins: [{ name: "image" }],
                tinymce4: {
                  toolbar:
                    "formatselect | bold italic underline | alignleft aligncenter alignright | bullist numlist | link table charmap",
                  plugins:
                    "advlist autolink lists link charmap media noneditable table contextmenu paste code help table",
                },
              });
              wysiwygcompany_description.setup("exact");

              setTimeout(function () {
                jQuery(
                  ident + p_id + " .mce-container-body.mce-flow-layout div[aria-label='Bold'] button"
                )[0].click();
              }, 500);
            }
            this.closeModal();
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

      var asset_name = $("<div>").text(asset.name || asset.id).html();
      type_design +=
        '<h3 class="canto-asset-title">' +
        asset_name +
        " <span>(" +
        asset.id +
        ")</span> <em>" +
        String(asset.scheme).toUpperCase() +
        "</em></h3>" +
        '<div class="main-one image-boxs">';

      $.each(asset_types, function (k, asset_type) {
        var input_id = "canto_media_" + asset.id + "_" + k;
        type_design +=
          '<div class="m-box">' +
          '<div class="m-img"><img src="' +
          (preview_url || docicon) +
          '"></div>' +
          '<div class="m-content">' +
          '<input type="checkbox" class="image_types" id="' +
          input_id +
          '" data-type="' +
          asset.scheme +
          '" data-name="' +
          asset_name +
          '" data-url="' +
          asset_type.url +
          '">' +
          '<label for="' +
          input_id +
          '">' +
          asset_type.name +
          (width > 0 && asset_type.size ? " ( Size: " + asset_type.size + ")" : "") +
          "</label>" +
          "</div>" +
          "</div>";
      });
      type_design += "</div>";
    });
    type_design += "</div></div>";

    $("#canto-media-container").html(type_design);
    $("#canto-media-modal").modal("openModal");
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
