require([
    'jquery',
    'select2'
], function ($) {
    jQuery(document).ready(function () {
        jQuery('#canto_property').select2();
        jQuery('#canto_property_image_role').select2();
        jQuery('#canto_property_alt_tax').select2();
        jQuery('#canto_property_media_order').select2();
        jQuery('#canto_property_sub_type').select2();
        jQuery('#canto_property_asset_type').select2();
        jQuery('#canto_property_sync_flag').select2();
    });
});