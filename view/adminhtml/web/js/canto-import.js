require([
  "jquery",
  "Magento_Ui/js/modal/modal",
  "mage/translate",
  "cantoUniversalConnector",
], function ($, modal) {
  var cantoConfig = window.cantoUcConfig || {};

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
            jQuery("input[name='video_source']").val(selected.attr("data-url")).trigger("change");
            jQuery("input[name='poster']").val(selected.attr("data-thumb")).trigger("change");
            this.closeModal();
          },
        },
      ],
    },
    $("#canto-video-modal")
  );

  var canto_video_callback = function (id, assetList) {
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
        $("<div>").text(asset.name || asset.id).html() +
        " <span>(" +
        asset.id +
        ")</span> <em>VIDEO</em></h3>" +
        '<div class="main-one image-boxs">' +
        '<div class="m-box">' +
        '<div class="m-img"><img src="' +
        preview_url +
        '"></div>' +
        '<div class="m-content">' +
        '<input type="radio" name="canto_video" class="image_types" id="' +
        input_id +
        '" data-url="' +
        video_url +
        '" data-thumb="' +
        preview_url +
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
