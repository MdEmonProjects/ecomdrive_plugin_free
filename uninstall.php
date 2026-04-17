<?php
// If uninstall.php is not called by WordPress, die
if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

// Get the uninstall option from the URL parameter
$delete_data = isset($_GET['ecomdrive_delete_data']) ? $_GET['ecomdrive_delete_data'] : false;

// List of all options created by the plugin
$options = array(
    'ecomdrive_api_key',
    'failed_track',
    'callback_url',
    'check_duplicate',
    'ecomdrive_mobile_number',
    'ecomdrive_messageurl',
    'ecomdrive_whatsapp_number',
    'otp_verification_mode',
    'hide_amounts_until_mobile',
    'enable_autofill_detection',
    'ecomdrive_error_title',
    'ecomdrive_error_message',
    'ecomdrive_help_text',
    'ecomdrive_otp_modal_title',
    'ecomdrive_otp_modal_description',
    'enable_fb_pixel_tracking',
    'fb_pixel_id',
    'fb_pixel_access_token'
);

// If user chose to delete data
if ($delete_data) {
    // Delete all options
    foreach ($options as $option) {
        if (get_option($option) !== false) {
            delete_option($option);
        }
    }
} 
