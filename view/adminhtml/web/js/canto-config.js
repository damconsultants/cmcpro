require([
  "jquery",
  "mage/url",
  "Magento_Ui/js/modal/modal",
  "cantoUniversalConnector"
], function ($, url, modal) {
  var cantoConfig = window.cantoUcConfig || {};
  var docicon = require.toUrl("DamConsultants_Cmcpro/cantoAssets/icon/Extension.png");

  var escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html().replace(/"/g, "&quot;");
  };

  jQuery("body").append(
    '<div id="popup-modal" style="display:none;"><div id="compactViewContainer"></div></div>'
  );

  /**
   * Shared placeholder picker used by both the base and the small placeholder
   * config fields. Opens the Cmcpro connector, resolves the selected assets
   * through the admin cantosave endpoint and writes the chosen URL into the
   * target field.
   *
   * Note: historically the "base" handler assigned (=) the first selected URL
   * while the "small" handler appended (+=); both end up storing a single
   * value in practice, so the append behaviour is kept for both.
   *
   * @param {String} fieldSelector target input selector
   */
  function openCantoPlaceholderPicker(fieldSelector) {
    var saveUrl = cantoConfig.cantoSaveUrl;

    if (!saveUrl) {
      console.error(
        "Cmcpro: window.cantoUcConfig.cantoSaveUrl is not available; cannot open the placeholder picker."
      );
      return false;
    }

    var canto_placeholder_callback = function (id, assetList) {
      var dataset_ids = [];
      var dataset_type = [];
      var video_url = [];

      $.each(assetList || [], function (index, asset) {
        dataset_ids.push(asset.id);
        dataset_type.push(String(asset.scheme || "").toUpperCase());
        if (asset.scheme == "video") {
          var asset_url = asset.url || {};
          video_url[asset.id] = asset_url.directUrlPreviewPlay ||
            asset_url.directUrlOriginal || asset.directUrlOriginal;
        }
      });

      if (!dataset_ids.length) {
        alert("Sorry, you not selected any type ?");
        return false;
      }

      $.ajax({
        showLoader: true,
        url: saveUrl,
        type: "POST",
        data: {
          databaseId: dataset_ids,
          bdomain: cantoConfig.cantoDomain,
          datasetType: dataset_type,
          form_key: window.FORM_KEY
        },
        dataType: "json",
      }).done(function (data) {

        var total_images = 0;
        if (data.status == 2) {
          alert(data.message);
          return false;
        } else if (data.status == 1) {
          var type_design = "";
          type_design +=
            '<div class="main-part canto-imgbox-div">' +
            '<div class="middle-content">' +
            '<div class="main-one image-boxs" >';

          $.each(data.data, function (index, r) {
            $.each(r, function (i, res) {
              if (res.image_link == null) {
                type_design +=
                  '<h5 style="color:red;">' +
                  'You don\'t have access.<img src="' + escapeHtml(res.main_link1) + '">' +
                  'Please Make It Public from Cmcpro</h5>';
                return false;
              } else {
                var dataset_tag = '<img src="' + escapeHtml(res.image_link) + '">';
                total_images++;
              }

              if (res.dataset_type == "VIDEO") {
                dataset_tag =
                  '<video width="100%" controls>' +
                  '<source src="' + escapeHtml(res.image_link) + '" type="video/mp4">' +
                  '<source src="' + escapeHtml(res.main_link) + '" type="video/ogg">' +
                  'Your browser does not support HTML video.</video>';
              }

              var dataset_size = "( Size: " + escapeHtml(res.size) + ")";
              if (res.size == "0x0") {
                dataset_size = " ";
              }

              if ((res.size == "0x0" && res.dataset_type == "DOCUMENT") ||
                (res.dataset_type == "IMAGE" || res.dataset_type == "VIDEO" && res.size != "0x0")) {

                type_design +=
                  '<div class="m-box">' +
                  '<div class="m-img">' +
                  dataset_tag +
                  "</div>" +
                  '<div class="m-content">' +
                  '<input type="checkbox" class="image_types" id="image_type_' +
                  total_images +
                  '" name="image_type" value="' +
                  escapeHtml(res.type + index) +
                  '">' +
                  '<label for="image_type_' +
                  total_images +
                  '">' +
                  escapeHtml(res.type) +
                  " " +
                  dataset_size +
                  "</label>" +
                  "</div>" +
                  "</div>";
              }
            });
          });

          // jQuery to allow only one checkbox selection
          $(document).on("change", ".image_types", function () {
            $(".image_types").not(this).prop("checked", false);
          });

          type_design += "</div> </div> </div>";
          $("#compactViewContainer").html(type_design);

          var tag_html = "";
          var options = {
            type: "popup",
            responsive: true,
            innerScroll: true,
            title: "Select Cmcpro Image",
            buttons: [
              {
                text: $.mage.__("Continue"),
                id: "selected_item_btn",
                class: "",
                click: function () {
                  var selected_types = [];
                  $(".image_types").each(function () {
                    var select_val = $(this).val();
                    if ($(this).prop("checked")) {
                      selected_types.push(select_val);
                    }
                  });

                  if (selected_types.length > 0) {
                    $.each(data.data, function (index, r) {
                      $.each(r, function (i, res) {
                        var type_val = res.type + index;
                        if ($.inArray(type_val, selected_types) != -1) {
                          if (res.dataset_type == "IMAGE") {
                            tag_html += res.public_url;
                          } else if (res.dataset_type == "VIDEO") {
                            if (video_url[res.cantoid] != undefined) {
                              tag_html += video_url[res.cantoid];
                            }
                          } else if (res.dataset_type == "DOCUMENT") {
                            tag_html +=
                              '<a href="' +
                              escapeHtml(res.main_link) +
                              '" class="doc-view"><span class="file-icon"><img src="' +
                              escapeHtml(docicon) +
                              '" width="20px" class="img-icon"></span>' +
                              escapeHtml(res.name) +
                              "</a>";
                          }
                        }
                      });
                    });

                    jQuery(fieldSelector).val("");
                    jQuery(fieldSelector).val(tag_html);
                  } else {
                    alert("Sorry, you not selected any type ?");
                  }
                  this.closeModal();
                },
              },
            ],
          };
          var popupModal = $("#popup-modal");
          modal(options, popupModal);

          popupModal.modal("openModal");
          return true;
        } else {
          alert(data.message);
          return false;
        }
      });
    };

    var canto_placeholder_options = {
      env: cantoConfig.env,
      extensions: "",
      contentPage: cantoConfig.contentPage
    };

    $.cantoUC(canto_placeholder_options, canto_placeholder_callback);
    $('<span class="canto-pickup-img-btn"></span>').appendTo("body").trigger("click").remove();
  }

  jQuery(document).on("click", "#bt_id_placeholder", function () {
    openCantoPlaceholderPicker("#cantoimageconfig_canto_image_placeholder_base");
  });

  jQuery(document).on("click", "#bt_id_placeholder_small", function () {
    openCantoPlaceholderPicker("#cantoimageconfig_canto_image_placeholder_small");
  });
});
