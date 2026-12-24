/**
 * Copyright © Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
  "jquery",
  "underscore",
  "uiRegistry",
  "Magento_Ui/js/form/element/image-uploader",
  "Magento_Ui/js/modal/modal",
  "Magento_PageBuilder/js/resource/resize-observer/ResizeObserver",
  "Magento_PageBuilder/js/events",
  "mage/translate",
  "cantoUniversalConnector",
], function ($, _, uiRegistry, Uploader, modal, ResizeObserver, events, $t) {
  "use strict";
  var initializedOnce = false;

  var escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html().replace(/"/g, "&quot;");
  };

  jQuery("body").append(
    '<div id="popup-modal" style="display:none;"><div id="compactViewContainer"></div></div>'
  );

  return Uploader.extend({
    defaults: {
      $uploadArea: null,
      isShowImageUploadInstructions: true,
      isShowImageUploadOptions: false,
      visibleControls: true,
      classes: {
        dragging: "dragging",
        draggingInside: "dragging-inside",
        draggingOutside: "dragging-outside",
      },
      // listed in ascending order
      elementWidthModifierClasses: {
        "_micro-ui": {
          maxWidth: 130,
        },
        "_compact-ui": {
          minWidth: 131,
          maxWidth: 440,
        },
      },
      translations: {
        allowedFileTypes: $t("Allowed file types"),
        dragImageHere: $t("Drag image here"),
        dropHere: $t("Drop here"),
        maximumFileSize: $t("Maximum file size"),
        cantoImage: $t("Cmcpro Image"),
        or: $t('or'),
        uploadImage: $t('Upload Image'),
        uploadNewImage: $t('Upload New Image'),
        selectFromGallery: $t('Select from Gallery')
      },
      tracks: {
        visibleControls: true,
      },
    },

    /**
     * Bind drag events to highlight/unhighlight dropzones
     * {@inheritDoc}
     */
    initialize: function () {
      var $document = $(document);

      this._super();

      events.on(
        "image:" + this.id + ":assignAfter",
        this.onAssignedFile.bind(this)
      );

      // bind dropzone highlighting using event delegation only once
      if (!initializedOnce) {
        // dropzone highlighting
        $document.on("dragover", this.highlightDropzone.bind(this));

        // dropzone unhighlighting
        $document.on(
          "dragend dragleave mouseup",
          this.unhighlightDropzone.bind(this)
        );

        initializedOnce = true;
      }
    },

    /**
     * {@inheritDoc}
     */
    initUploader: function (fileInput) {
      this._super(fileInput);
      this.$uploadArea = $(this.$fileInput).closest(
        ".pagebuilder-image-empty-preview"
      );
      new ResizeObserver(this.updateResponsiveClasses.bind(this)).observe(
        this.$uploadArea.get(0)
      );
    },

    /**
     * Checks if provided file is allowed to be uploaded.
     * {@inheritDoc}
     */
    isFileAllowed: function () {
      var result = this._super(),
        allowedExtensions =
          this.getAllowedFileExtensionsInCommaDelimitedFormat();

      if (!result.passed && result.rule === "validate-file-type") {
        result.message +=
          " " +
          this.translations.allowedFileTypes +
          ": " +
          allowedExtensions +
          ".";
      }

      return result;
    },

    /**
     * Remove draggable classes from dropzones
     * {@inheritDoc}
     */
    onBeforeFileUpload: function () {
      this.removeDraggableClassesFromDropzones();
      this._super();
    },

    /**
     * Add/remove CSS classes to $dropzone element to provide UI feedback
     *
     * @param {jQuery.event} e
     */
    highlightDropzone: function (e) {
      var $dropzone = $(e.target).closest(this.dropZone),
        $otherDropzones = $(this.dropZone).not($dropzone),
        isInsideDropzone = !!$dropzone.length;

      if (isInsideDropzone) {
        $dropzone
          .removeClass(this.classes.draggingOutside)
          .addClass(
            [this.classes.dragging, this.classes.draggingInside].join(" ")
          );
      }

      $otherDropzones
        .removeClass(this.classes.draggingInside)
        .addClass(
          [this.classes.dragging, this.classes.draggingOutside].join(" ")
        );
    },

    /**
     * Remove all UI styling from dropzone
     *
     * @param {jQuery.event} e
     */
    unhighlightDropzone: function (e) {
      var isMouseReleased = e.type === "mouseup" || e.type === "dragend",
        isActuallyLeavingThePage =
          e.type === "dragleave" && (e.clientX === 0 || e.clientY === 0);

      if (!isMouseReleased && !isActuallyLeavingThePage) {
        return;
      }

      this.removeDraggableClassesFromDropzones();
    },

    /**
     * Remove draggable CSS classes from dropzone elements
     */
    removeDraggableClassesFromDropzones: function () {
      var $dropzones = $(this.dropZone);

      $dropzones.removeClass(
        [
          this.classes.dragging,
          this.classes.draggingInside,
          this.classes.draggingOutside,
        ].join(" ")
      );
    },

    /**
     * Trigger image:uploadAfter event to be handled by PageBuilder image component
     * {@inheritDoc}
     */
    addFile: function (file) {
      this._super();

      events.trigger("image:" + this.id + ":uploadAfter", [file]);

      return this;
    },

    /**
     * Trigger image:deleteFileAfter event to be handled by PageBuilder image component
     * {inheritDoc}
     */
    clear: function () {
      this._super();

      events.trigger("image:" + this.id + ":deleteFileAfter");

      return this;
    },

    /**
     * Propagate file changes through all image uploaders sharing the same id
     *
     * @param {Object} file
     */
    onAssignedFile: function (file) {
      this.value([file]);
    },

    /**
     * Adds the appropriate ui state class to the upload control area based on the current rendered size
     */
    updateResponsiveClasses: function () {
      var classesToAdd = [],
        classConfig,
        elementWidth = this.$uploadArea.width(),
        modifierClass;

      if (!this.$uploadArea.is(":visible")) {
        return;
      }

      this.$uploadArea.removeClass(
        Object.keys(this.elementWidthModifierClasses).join(" ")
      );

      for (modifierClass in this.elementWidthModifierClasses) {
        if (!this.elementWidthModifierClasses.hasOwnProperty(modifierClass)) {
          // jscs:disable disallowKeywords
          continue;
          // jscs:enable disallowKeywords
        }

        classConfig = this.elementWidthModifierClasses[modifierClass];

        if (
          (classConfig.minWidth &&
            classConfig.maxWidth &&
            classConfig.minWidth <= elementWidth &&
            elementWidth <= classConfig.maxWidth) ||
          (classConfig.minWidth &&
            !classConfig.maxWidth &&
            classConfig.minWidth <= elementWidth) ||
          (classConfig.maxWidth &&
            !classConfig.minWidth &&
            elementWidth <= classConfig.maxWidth)
        ) {
          classesToAdd.push(modifierClass);
        }
      }

      if (classesToAdd.length) {
        this.$uploadArea.addClass(classesToAdd.join(" "));
      }
    },

    /**
     * {@inheritDoc}
     */
    hasData: function () {
      // Some of the components automatically add an empty object if the value is unset.
      return this._super() && !$.isEmptyObject(this.value()[0]);
    },

    /**
     * Stop event to prevent it from reaching any objects other than the current object.
     *
     * @param {Object} uploader
     * @param {Event} event
     * @returns {Boolean}
     */
    stopEvent: function (uploader, event) {
      event.stopPropagation();

      return true;
    },

    /**
     * Open the Cmcpro (Canto) connector, download the selected images into
     * pub/media/wysiwyg and place the first one into the PageBuilder figure.
     */
    clickCantoImage: function () {
      var cantoConfig = window.cantoUcConfig || {};
      var callurl = cantoConfig.cantoIndexUrl;
      var dir_path = "idex";

      if (!callurl) {
        console.error(
          "Cmcpro: window.cantoUcConfig.cantoIndexUrl is not available; cannot import images."
        );
        return false;
      }

      function addtodirectory(img_data, file_names) {
        if (img_data == "") {
          alert("Something went wrong. Please reload the page and try again.");
          return false;
        }

        $.ajax({
          showLoader: true,
          url: callurl,
          type: "POST",
          data: {
            img_data: img_data,
            form_key: window.FORM_KEY,
            dir_path: dir_path,
          },
          dataType: "json",
        }).done(function (res) {
          if (res.status == 1) {
            $("figure")
              .find(".pagebuilder-image-uploader-container")
              .find(".pagebuilder-options-middle")
              .css("display", "block");
            $("figure")
              .find(".pagebuilder-image-uploader-container")
              .find(".pagebuilder-image-empty-preview")
              .css("display", "none");

            $.each(file_names, function (i, file_name) {
              jQuery("figure")
                .append(
                  '<img src="' +
                    escapeHtml(
                      window.location.origin +
                        "/media/wysiwyg/" +
                        dir_path +
                        "/" +
                        String(file_name).toLowerCase()
                    ) +
                    '" class="canto-view" >'
                )
                .trigger("imageAdded");
            });

            return true;
          }

          alert(res.message);
          return false;
        });
      }

      var canto_uploader_callback = function (id, assetList) {
        var type_design =
          '<div class="main-part canto-imgbox-div"><div class="middle-content">';
        var total_images = 0;

        $.each(assetList || [], function (index, asset) {
          if (asset.scheme != "image") {
            return;
          }
          var asset_url = asset.url || {};
          var preview_url = asset_url.directUrlPreview || asset.directUrlPreview;
          var original_url =
            asset_url.directUrlOriginal || asset.directUrlOriginal;
          var width = parseInt(asset.width, 10) || 0;
          var height = parseInt(asset.height, 10) || 0;
          var scale = Math.min(1, 800 / Math.max(width, height, 1));
          var file_name = asset.name || asset.id;
          total_images++;

          var asset_types = [
            {
              name: "Preview",
              file_name: "preview-" + file_name,
              url:
                preview_url +
                (preview_url.indexOf("?") > -1 ? "&" : "?") +
                "magento_name=" +
                encodeURIComponent("preview-" + file_name),
              size:
                Math.round(width * scale) + "x" + Math.round(height * scale),
            },
            {
              name: "Original",
              file_name: file_name,
              url:
                original_url +
                (original_url.indexOf("?") > -1 ? "&" : "?") +
                "magento_name=" +
                encodeURIComponent(file_name),
              size: width + "x" + height,
            },
          ];

          type_design +=
            '<h3 class="canto-asset-title">' +
            escapeHtml(file_name) +
            " <span>(" +
            escapeHtml(asset.id) +
            ")</span> <em>IMAGE</em></h3>" +
            '<div class="main-one image-boxs">';
          $.each(asset_types, function (k, asset_type) {
            var input_id = "canto_uploader_" + asset.id + "_" + k;
            type_design +=
              '<div class="m-box">' +
              '<div class="m-img"><img src="' +
              escapeHtml(preview_url) +
              '"></div>' +
              '<div class="m-content">' +
              '<input type="checkbox" class="image_types" id="' +
              escapeHtml(input_id) +
              '" data-url="' +
              escapeHtml(asset_type.url) +
              '" data-filename="' +
              escapeHtml(asset_type.file_name) +
              '">' +
              '<label for="' +
              escapeHtml(input_id) +
              '">' +
              escapeHtml(asset_type.name) +
              (width > 0 ? " ( Size: " + escapeHtml(asset_type.size) + ")" : "") +
              "</label>" +
              "</div>" +
              "</div>";
          });
          type_design += "</div>";
        });
        type_design += "</div></div>";

        if (!total_images) {
          alert("Please select an image.");
          return;
        }

        $("#compactViewContainer").html(type_design);

        modal(
          {
            type: "popup",
            responsive: true,
            innerScroll: true,
            title: "Select Cmcpro Image",
            buttons: [
              {
                text: $.mage.__("Continue"),
                id: "selected_item_btn",
                class: "canto_cms_button",
                click: function () {
                  var database_array = [];
                  var file_names = [];

                  $("#compactViewContainer .image_types:checked").each(
                    function () {
                      database_array.push($(this).attr("data-url"));
                      file_names.push($(this).attr("data-filename"));
                    }
                  );

                  if (database_array.length > 0) {
                    addtodirectory(database_array, file_names);
                  } else {
                    alert("Sorry, you not selected any type ?");
                  }
                  this.closeModal();
                },
              },
            ],
          },
          $("#popup-modal")
        );
        $("#popup-modal").modal("openModal");
      };

      var canto_uploader_options = {
        env: cantoConfig.env,
        extensions: "jpg;JPG;jpeg;JPEG;png;PNG;gif;GIF;webp;WEBP",
        scheme: "image",
        contentPage: cantoConfig.contentPage,
      };

      $.cantoUC(canto_uploader_options, canto_uploader_callback);
      $('<span class="canto-pickup-img-btn"></span>')
        .appendTo("body")
        .trigger("click")
        .remove();
    },
  });
});
