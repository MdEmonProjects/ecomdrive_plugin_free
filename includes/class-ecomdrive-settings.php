<?php
/**
 * Ecomdrive Settings Handler Class
 */
class Ecomdrive_Settings {
    private static $instance = null;

    /**
     * Initialize settings
     */
    protected function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_styles'));
    }

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register plugin settings
     */
    public function register_settings() {
        // Register settings with proper sanitization callbacks
        register_setting('woo-plugin-settings', 'failed_track', array(
            'sanitize_callback' => array($this, 'sanitize_yes_no'),
            'default' => 'No'
        ));
        register_setting('woo-plugin-settings', 'enable_order_completion_sync', array(
            'sanitize_callback' => array($this, 'sanitize_yes_no'),
            'default' => 'No'
        ));
        register_setting('woo-plugin-settings', 'callback_url', array(
            'sanitize_callback' => array($this, 'sanitize_url_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'check_duplicate', array(
            'sanitize_callback' => array($this, 'sanitize_yes_no'),
            'default' => 'No'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_mobile_number', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => '+1234567890'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_messageurl', array(
            'sanitize_callback' => array($this, 'sanitize_url_tab_aware'),
            'default' => 'https://m.me/yourbusiness'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_whatsapp_number', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => '+1234567890'
        ));
        register_setting('woo-plugin-settings', 'otp_verification_mode', array(
            'sanitize_callback' => array($this, 'sanitize_otp_mode'),
            'default' => 'dont_send'
        ));
        register_setting('woo-plugin-settings', 'hide_amounts_until_mobile', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => false
        ));
        register_setting('woo-plugin-settings', 'enable_autofill_detection', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => false
        ));
        // Bot detection settings
        register_setting('woo-plugin-settings', 'enable_bot_detection', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => false
        ));
        register_setting('woo-plugin-settings', 'bot_detection_action', array(
            'sanitize_callback' => array($this, 'sanitize_bot_action'),
            'default' => 'flag_only'
        ));
        register_setting('woo-plugin-settings', 'bot_risk_threshold_block', array(
            'sanitize_callback' => array($this, 'sanitize_threshold'),
            'default' => 80
        ));
        register_setting('woo-plugin-settings', 'bot_risk_threshold_otp', array(
            'sanitize_callback' => array($this, 'sanitize_threshold'),
            'default' => 0
        ));
        register_setting('woo-plugin-settings', 'bot_risk_threshold_captcha', array(
            'sanitize_callback' => array($this, 'sanitize_threshold'),
            'default' => 0
        ));
        register_setting('woo-plugin-settings', 'bot_enable_honeypot', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => true
        ));
        register_setting('woo-plugin-settings', 'bot_enable_timing', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => true
        ));
        register_setting('woo-plugin-settings', 'bot_enable_headless', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => true
        ));
        register_setting('woo-plugin-settings', 'bot_enable_canvas', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => true
        ));
        register_setting('woo-plugin-settings', 'bot_enable_webgl', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => true
        ));

        // Cloudflare Turnstile settings
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_mode', array(
            'sanitize_callback' => array($this, 'sanitize_turnstile_mode'),
            'default' => 'off'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_site_key', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_secret_key', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_widget_type', array(
            'sanitize_callback' => array($this, 'sanitize_turnstile_widget_type'),
            'default' => 'managed'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_theme', array(
            'sanitize_callback' => array($this, 'sanitize_turnstile_theme'),
            'default' => 'auto'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_turnstile_fallback', array(
            'sanitize_callback' => array($this, 'sanitize_turnstile_fallback'),
            'default' => 'block'
        ));

        register_setting('woo-plugin-settings', 'disable_phone_validation', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => false
        ));
        register_setting('woo-plugin-settings', 'validation_enforcement_mode', array(
            'sanitize_callback' => array($this, 'sanitize_validation_mode'),
            'default' => 'normal'
        ));

        // Dual channel tracking settings
        register_setting('woo-plugin-settings', 'ecomdrive_dual_channel_url', array(
            'sanitize_callback' => array($this, 'sanitize_url_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_dual_channel_secret', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_error_title', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => 'Invalid Order'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_error_message', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => 'Sorry, we cannot process your order at this time. Please try again later.'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_help_text', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => 'Need Assistance?'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_otp_modal_title', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => 'Enter OTP'
        ));
        register_setting('woo-plugin-settings', 'ecomdrive_otp_modal_description', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => 'Please enter the OTP sent to your mobile number'
        ));
        
        // Facebook Pixel settings
        register_setting('woo-plugin-settings', 'enable_fb_pixel_tracking', array(
            'sanitize_callback' => array($this, 'validate_fb_pixel_settings'),
            'default' => 'No'
        ));
        register_setting('woo-plugin-settings', 'fb_pixel_id', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => ''
        ));
        register_setting('woo-plugin-settings', 'fb_pixel_access_token', array(
            'sanitize_callback' => array($this, 'sanitize_text_field_tab_aware'),
            'default' => ''
        ));
    }

    /**
     * Get the tab that a field belongs to
     */
    private function get_field_tab($field_name) {
        $field_tabs = array(
            // Settings tab fields
            'failed_track' => 'settings',
            'enable_order_completion_sync' => 'settings',
            'check_duplicate' => 'settings',
            'otp_verification_mode' => 'settings',
            'hide_amounts_until_mobile' => 'settings',
            'enable_autofill_detection' => 'settings',
            'disable_phone_validation' => 'settings',
            'validation_enforcement_mode' => 'settings',

            // Bot Prevention tab fields
            'enable_bot_detection' => 'bot_prevention',
            'bot_detection_action' => 'bot_prevention',
            'bot_risk_threshold_block' => 'bot_prevention',
            'bot_risk_threshold_otp' => 'bot_prevention',
            'bot_risk_threshold_captcha' => 'bot_prevention',
            'bot_enable_honeypot' => 'bot_prevention',
            'bot_enable_timing' => 'bot_prevention',
            'bot_enable_headless' => 'bot_prevention',
            'bot_enable_canvas' => 'bot_prevention',
            'bot_enable_webgl' => 'bot_prevention',

            // Turnstile settings (bot_prevention tab)
            'ecomdrive_turnstile_mode' => 'bot_prevention',
            'ecomdrive_turnstile_site_key' => 'bot_prevention',
            'ecomdrive_turnstile_secret_key' => 'bot_prevention',
            'ecomdrive_turnstile_widget_type' => 'bot_prevention',
            'ecomdrive_turnstile_theme' => 'bot_prevention',
            'ecomdrive_turnstile_fallback' => 'bot_prevention',

            // Customization tab fields
            'ecomdrive_mobile_number' => 'customization',
            'ecomdrive_messageurl' => 'customization',
            'ecomdrive_whatsapp_number' => 'customization',
            'ecomdrive_error_title' => 'customization',
            'ecomdrive_error_message' => 'customization',
            'ecomdrive_help_text' => 'customization',
            'ecomdrive_otp_modal_title' => 'customization',
            'ecomdrive_otp_modal_description' => 'customization',
            
            // Facebook Pixel tab fields
            'enable_fb_pixel_tracking' => 'facebook_pixel',
            'fb_pixel_id' => 'facebook_pixel',
            'fb_pixel_access_token' => 'facebook_pixel',

            // Dual Channel Tracking tab fields
            'ecomdrive_dual_channel_url' => 'dual_channel',
            'ecomdrive_dual_channel_secret' => 'dual_channel'
        );

        return isset($field_tabs[$field_name]) ? $field_tabs[$field_name] : null;
    }
    
    /**
     * Check if we should process a field based on active tab
     */
    private function should_process_field($field_name) {
        // Get active tab from POST data
        $active_tab = isset($_POST['active_tab']) ? sanitize_text_field($_POST['active_tab']) : 'api';
        
        // Get the tab this field belongs to
        $field_tab = $this->get_field_tab($field_name);
        
        // Only process if field belongs to active tab
        return $field_tab === $active_tab;
    }

    /**
     * Sanitize text field with tab awareness
     */
    public function sanitize_text_field_tab_aware($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        
        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }
        
        return sanitize_text_field($value);
    }
    
    /**
     * Sanitize URL with tab awareness
     */
    public function sanitize_url_tab_aware($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        
        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }
        
        return esc_url_raw($value);
    }

    /**
     * Sanitize Yes/No radio inputs
     */
    public function sanitize_yes_no($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        
        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }
        
        return ($value === 'Yes') ? 'Yes' : 'No';
    }

    /**
     * Sanitize checkbox inputs
     */
    public function sanitize_checkbox($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        
        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }
        
        return !empty($value);
    }

    /**
     * Sanitize OTP mode selection
     */
    public function sanitize_otp_mode($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);

        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }

        $valid_modes = array('dont_send', 'smart_otp', 'always_send');
        return in_array($value, $valid_modes) ? $value : 'dont_send';
    }

    /**
     * Sanitize validation enforcement mode
     */
    public function sanitize_validation_mode($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);

        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }

        $valid_modes = array('normal', 'balanced', 'strict');
        return in_array($value, $valid_modes) ? $value : 'normal';
    }

    /**
     * Sanitize bot detection action
     */
    public function sanitize_bot_action($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        $valid = array('flag_only', 'challenge_block');
        return in_array($value, $valid) ? $value : 'flag_only';
    }

    /**
     * Sanitize threshold values (0-100)
     */
    public function sanitize_threshold($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        return max(0, min(100, absint($value)));
    }

    /**
     * Sanitize Turnstile mode
     */
    public function sanitize_turnstile_mode($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        $allowed = array('off', 'standalone', 'layered');
        return in_array($value, $allowed) ? $value : 'off';
    }

    /**
     * Sanitize Turnstile widget type
     */
    public function sanitize_turnstile_widget_type($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        $allowed = array('managed', 'non-interactive', 'interactive');
        return in_array($value, $allowed) ? $value : 'managed';
    }

    /**
     * Sanitize Turnstile theme
     */
    public function sanitize_turnstile_theme($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        $allowed = array('auto', 'light', 'dark');
        return in_array($value, $allowed) ? $value : 'auto';
    }

    /**
     * Sanitize Turnstile fallback
     * NOTE: Only 'block' and 'allow' supported. 'use_existing' removed due to architectural constraints.
     */
    public function sanitize_turnstile_fallback($value) {
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        if (!$this->should_process_field($option_name)) {
            return get_option($option_name);
        }
        $allowed = array('block', 'allow');
        return in_array($value, $allowed) ? $value : 'block';
    }

    /**
     * Validate Facebook Pixel settings
     */
    public function validate_fb_pixel_settings($value) {
        // Get the current filter to determine which option is being sanitized
        $current_filter = current_filter();
        $option_name = str_replace('sanitize_option_', '', $current_filter);
        
        // Check if we should process this field based on active tab
        if (!$this->should_process_field($option_name)) {
            // Return existing value if field is on a different tab
            return get_option($option_name);
        }
        
        // First sanitize the Yes/No value
        $sanitized = ($value === 'Yes') ? 'Yes' : 'No';
        
        // If enabling FB pixel tracking, validate the configuration
        if ($sanitized === 'Yes') {
            // Check for preserved fields first, then regular fields
            $pixel_id = isset($_POST['fb_pixel_id']) ? sanitize_text_field($_POST['fb_pixel_id']) : 
                       (isset($_POST['fb_pixel_id_preserve']) ? sanitize_text_field($_POST['fb_pixel_id_preserve']) : '');
            $access_token = isset($_POST['fb_pixel_access_token']) ? sanitize_text_field($_POST['fb_pixel_access_token']) : 
                           (isset($_POST['fb_pixel_access_token_preserve']) ? sanitize_text_field($_POST['fb_pixel_access_token_preserve']) : '');
            
            // Check if pixel ID and access token are provided
            if (empty($pixel_id) || empty($access_token)) {
                add_settings_error(
                    'ecomdrive_messages',
                    'fb_pixel_missing_config',
                    'Order Flow Tracking requires both Pixel ID and Access Token to be configured.',
                    'error'
                );
                return 'No'; // Don't enable if configuration is incomplete
            }
            
            // Test the configuration
            require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-ecomdrive-fb-pixel-tracking.php';
            $test_result = Ecomdrive_FB_Pixel_Tracking::test_configuration($pixel_id, $access_token);
            
            if ($test_result['success']) {
                add_settings_error(
                    'ecomdrive_messages',
                    'fb_pixel_config_success',
                    'Order Flow Tracking configuration validated successfully!',
                    'success'
                );
            } else {
                add_settings_error(
                    'ecomdrive_messages',
                    'fb_pixel_config_error',
                    'Order Flow Tracking configuration failed: ' . $test_result['message'],
                    'error'
                );
                // Still allow enabling, but warn the user
            }
        }
        
        return $sanitized;
    }

    /**
     * Enqueue admin styles and scripts
     */
    public function enqueue_admin_styles($hook) {
        if ($hook != 'toplevel_page_ecomdrive-settings') {
            return;
        }
        
        // Enqueue styles
        wp_enqueue_style('ecomdrive-settings', plugins_url('/assets/css/settings.css', dirname(__FILE__)), array(), ECOMDRIVE_VERSION);
        
        // Enqueue admin settings JavaScript
        wp_enqueue_script('ecomdrive-admin-settings', plugins_url('/assets/js/admin-settings.min.js', dirname(__FILE__)), array('jquery'), ECOMDRIVE_VERSION, true);
    }

    /**
     * Save settings
     */
    private function save_settings() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get active tab
        $active_tab = isset($_POST['active_tab']) ? sanitize_text_field($_POST['active_tab']) : 'api';

        // Get all existing settings first
        $current_settings = array(
            'failed_track' => get_option('failed_track'),
            'callback_url' => get_option('callback_url'),
            'check_duplicate' => get_option('check_duplicate'),
            'ecomdrive_mobile_number' => get_option('ecomdrive_mobile_number'),
            'ecomdrive_messageurl' => get_option('ecomdrive_messageurl'),
            'ecomdrive_whatsapp_number' => get_option('ecomdrive_whatsapp_number'),
            'otp_verification_mode' => get_option('otp_verification_mode'),
            'hide_amounts_until_mobile' => get_option('hide_amounts_until_mobile'),
            'enable_autofill_detection' => get_option('enable_autofill_detection'),
            'enable_bot_detection' => get_option('enable_bot_detection'),
            'bot_detection_action' => get_option('bot_detection_action'),
            'bot_risk_threshold_block' => get_option('bot_risk_threshold_block'),
            'bot_risk_threshold_otp' => get_option('bot_risk_threshold_otp'),
            'bot_risk_threshold_captcha' => get_option('bot_risk_threshold_captcha'),
            'bot_enable_honeypot' => get_option('bot_enable_honeypot'),
            'bot_enable_timing' => get_option('bot_enable_timing'),
            'bot_enable_headless' => get_option('bot_enable_headless'),
            'bot_enable_canvas' => get_option('bot_enable_canvas'),
            'bot_enable_webgl' => get_option('bot_enable_webgl'),
            'disable_phone_validation' => get_option('disable_phone_validation'),
            'validation_enforcement_mode' => get_option('validation_enforcement_mode'),
            'ecomdrive_error_title' => get_option('ecomdrive_error_title'),
            'ecomdrive_error_message' => get_option('ecomdrive_error_message'),
            'ecomdrive_help_text' => get_option('ecomdrive_help_text'),
            'ecomdrive_otp_modal_title' => get_option('ecomdrive_otp_modal_title'),
            'ecomdrive_otp_modal_description' => get_option('ecomdrive_otp_modal_description'),
            'enable_fb_pixel_tracking' => get_option('enable_fb_pixel_tracking'),
            'fb_pixel_id' => get_option('fb_pixel_id'),
            'fb_pixel_access_token' => get_option('fb_pixel_access_token'),
            'ecomdrive_dual_channel_url' => get_option('ecomdrive_dual_channel_url'),
            'ecomdrive_dual_channel_secret' => get_option('ecomdrive_dual_channel_secret'),
            'enable_order_completion_sync' => get_option('enable_order_completion_sync')
        );

        // Define checkbox arrays for tab-specific handling
        $settings_tab_checkboxes = array('hide_amounts_until_mobile', 'enable_autofill_detection', 'disable_phone_validation');
        $bot_prevention_checkboxes = array('enable_bot_detection', 'bot_enable_honeypot', 'bot_enable_timing', 'bot_enable_headless', 'bot_enable_canvas', 'bot_enable_webgl');
        $all_checkboxes = array_merge($settings_tab_checkboxes, $bot_prevention_checkboxes, array('enable_fb_pixel_tracking'));

        // Update only the settings that were submitted
        foreach ($current_settings as $option_name => $current_value) {
            // First check if the field was submitted normally
            if (isset($_POST[$option_name])) {
                $value = $_POST[$option_name];
            }
            // If not, check if it was preserved from another tab
            elseif (isset($_POST[$option_name . '_preserve'])) {
                $value = $_POST[$option_name . '_preserve'];
            }
            // For checkboxes, check if they're unchecked on the current tab
            elseif (in_array($option_name, $all_checkboxes)) {
                // Only set to false if we're on the tab that contains this checkbox
                if (($active_tab === 'settings' && in_array($option_name, $settings_tab_checkboxes)) ||
                    ($active_tab === 'bot_prevention' && in_array($option_name, $bot_prevention_checkboxes)) ||
                    ($active_tab === 'facebook_pixel' && $option_name === 'enable_fb_pixel_tracking')) {
                    $value = false;
                } else {
                    // Keep existing value if checkbox is on another tab
                    continue;
                }
            }
            else {
                // Field not submitted and not a checkbox, keep existing value
                continue;
            }

            // Sanitize and save the value
            if (in_array($option_name, $all_checkboxes)) {
                $value = $this->sanitize_checkbox($value);
            }
            elseif ($option_name === 'otp_verification_mode') {
                $value = $this->sanitize_otp_mode($value);
            }
            elseif ($option_name === 'validation_enforcement_mode') {
                $value = $this->sanitize_validation_mode($value);
            }
            elseif ($option_name === 'bot_detection_action') {
                $value = $this->sanitize_bot_action($value);
            }
            elseif (in_array($option_name, array('bot_risk_threshold_block', 'bot_risk_threshold_otp', 'bot_risk_threshold_captcha'))) {
                $value = max(0, min(100, absint($value)));
            }
            elseif (in_array($option_name, array('failed_track', 'check_duplicate', 'enable_fb_pixel_tracking', 'enable_order_completion_sync'))) {
                $value = $this->sanitize_yes_no($value);
            }
            elseif (in_array($option_name, array('callback_url', 'ecomdrive_messageurl'))) {
                $value = esc_url_raw($value);
            }
            else {
                $value = sanitize_text_field($value);
            }
            
            update_option($option_name, $value);
        }
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Handle form submission
        if (isset($_POST['submit']) && check_admin_referer('woo-plugin-settings-options')) {
            $this->save_settings();
            
            // Get the active tab
            $active_tab = isset($_POST['active_tab']) ? sanitize_text_field($_POST['active_tab']) : 'api';
            
            // Redirect to the same page with success message
            wp_redirect(add_query_arg(array(
                'page' => 'ecomdrive-settings',
                'tab' => $active_tab,
                'settings-updated' => 'true'
            ), admin_url('admin.php')));
            exit;
        }

        // Show success message if settings were updated
        if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {
            add_settings_error(
                'ecomdrive_messages',
                'ecomdrive_message',
                __('Settings Saved', 'ecomdrive'),
                'updated'
            );
        }

        ?>
        <div class="wrap ecomdrive-settings-wrap">
            <?php settings_errors('ecomdrive_messages'); ?>
            <div class="ecomdrive-header">
                <div class="ecomdrive-header-content">
                    <div class="ecomdrive-header-top">
                        <div class="ecomdrive-logo">
                            <svg width="44" height="44" viewBox="0 0 44 44" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <defs>
                                    <linearGradient id="logoGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" style="stop-color:#7c3aed"/>
                                        <stop offset="100%" style="stop-color:#a855f7"/>
                                    </linearGradient>
                                </defs>
                                <rect width="44" height="44" rx="12" fill="url(#logoGradient)"/>
                                <path d="M12 14h20v3H15v5h14v3H15v5h17v3H12V14z" fill="white"/>
                            </svg>
                        </div>
                        <div class="ecomdrive-title-group">
                            <h1>
                                Ecomdrive
                                <span class="ecomdrive-version-badge">v<?php echo ECOMDRIVE_VERSION; ?></span>
                            </h1>
                            <p class="ecomdrive-description">Configure your WooCommerce integration settings</p>
                        </div>
                    </div>
                    <?php
                    $callback_url = get_option('callback_url');
                    if (!empty($callback_url)) {
                        echo '<a href="' . esc_url($callback_url) . '" target="_blank" class="ecomdrive-dashboard-link">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
                                <polyline points="15 3 21 3 21 9"/>
                                <line x1="10" y1="14" x2="21" y2="3"/>
                            </svg>
                            Go to Dashboard
                        </a>';
                    }
                    ?>
                </div>
            </div>

            <div class="ecomdrive-main-content">
                <div class="ecomdrive-card">
                    <form method="post" action="options.php" id="ecomdrive-settings-form">
                        <?php
                        settings_fields('woo-plugin-settings');
                        
                        // Get active tab, default to 'settings' (removed api tab)
                        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'settings';
                        // Fallback if api tab is requested
                        if ($active_tab === 'api') {
                            $active_tab = 'settings';
                        }
                        ?>
                        
                        <div class="ecomdrive-tabs">
                            <a href="?page=ecomdrive-settings&tab=settings" class="ecomdrive-tab <?php echo $active_tab == 'settings' ? 'active' : ''; ?>">
                                <span class="dashicons dashicons-admin-settings"></span>
                                Settings
                            </a>
                            <a href="?page=ecomdrive-settings&tab=bot_prevention" class="ecomdrive-tab <?php echo $active_tab == 'bot_prevention' ? 'active' : ''; ?>">
                                <span class="dashicons dashicons-shield-alt"></span>
                                Bot Prevention
                            </a>
                            <a href="?page=ecomdrive-settings&tab=customization" class="ecomdrive-tab <?php echo $active_tab == 'customization' ? 'active' : ''; ?>">
                                <span class="dashicons dashicons-admin-customizer"></span>
                                Customization
                            </a>
                            <a href="?page=ecomdrive-settings&tab=facebook_pixel" class="ecomdrive-tab <?php echo $active_tab == 'facebook_pixel' ? 'active' : ''; ?>">
                                <span class="dashicons dashicons-chart-line"></span>
                                Order Flow Tracking
                            </a>
                            <a href="?page=ecomdrive-settings&tab=dual_channel" class="ecomdrive-tab <?php echo $active_tab == 'dual_channel' ? 'active' : ''; ?>">
                                <span class="dashicons dashicons-backup"></span>
                                Dual Channel Tracking
                            </a>
                        </div>

                        <input type="hidden" name="active_tab" value="<?php echo esc_attr($active_tab); ?>" />
                        <div class="ecomdrive-form-section">
                            <?php if ($active_tab == 'settings'): ?>
                                <!-- Settings Tab -->
                                <div class="ecomdrive-field-group">
                                    <div class="ecomdrive-field">
                                        <label for="failed_track">
                                            <span class="dashicons dashicons-shield"></span>
                                            Track Incomplete Orders
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-toggle-group">
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="failed_track" 
                                                        value="No"
                                                        <?php echo (esc_attr(get_option('failed_track')) != 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">No</span>
                                                </label>
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="failed_track" 
                                                        value="Yes"
                                                        <?php echo ((esc_attr(get_option('failed_track')) ?? 'No') == 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">Yes</span>
                                                </label>
                                            </div>
                                            <p class="description">Configure order tracking settings.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="enable_order_completion_sync">
                                            <span class="dashicons dashicons-update"></span>
                                            Order Completion Sync
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-toggle-group">
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio"
                                                        name="enable_order_completion_sync"
                                                        value="No"
                                                        <?php echo (esc_attr(get_option('enable_order_completion_sync')) != 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">No</span>
                                                </label>
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio"
                                                        name="enable_order_completion_sync"
                                                        value="Yes"
                                                        <?php echo ((esc_attr(get_option('enable_order_completion_sync')) ?? 'No') == 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">Yes</span>
                                                </label>
                                            </div>
                                            <p class="description">Sync completed orders to Ecomdrive via plugin. Not required if using WooCommerce webhooks for order sync.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="check_duplicate">
                                            <span class="dashicons dashicons-shield"></span>
                                            Check Duplicate Orders
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-toggle-group">
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="check_duplicate" 
                                                        value="No"
                                                        <?php echo (esc_attr(get_option('check_duplicate')) != 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">No</span>
                                                </label>
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="check_duplicate" 
                                                        value="Yes"
                                                        <?php echo ((esc_attr(get_option('check_duplicate')) ?? 'No') == 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">Yes</span>
                                                </label>
                                            </div>
                                            <p class="description">Configure order validation settings.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="otp_verification_mode">
                                            <span class="dashicons dashicons-lock"></span>
                                            OTP Verification Mode
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-radio-group">
                                                <label class="ecomdrive-radio">
                                                    <input type="radio" 
                                                        name="otp_verification_mode" 
                                                        value="dont_send"
                                                        <?php echo (get_option('otp_verification_mode', 'dont_send') == 'dont_send' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Don't Send OTP</strong>
                                                        <span class="ecomdrive-radio-description">Orders proceed without OTP verification</span>
                                                    </span>
                                                </label>
                                                <label class="ecomdrive-radio">
                                                    <input type="radio" 
                                                        name="otp_verification_mode" 
                                                        value="smart_otp"
                                                        <?php echo (get_option('otp_verification_mode') == 'smart_otp' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Smart OTP</strong>
                                                        <span class="ecomdrive-radio-description">Intelligent OTP verification based on risk assessment</span>
                                                    </span>
                                                </label>
                                                <label class="ecomdrive-radio">
                                                    <input type="radio" 
                                                        name="otp_verification_mode" 
                                                        value="always_send"
                                                        <?php echo (get_option('otp_verification_mode') == 'always_send' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Always Send OTP</strong>
                                                        <span class="ecomdrive-radio-description">Require OTP verification for all orders</span>
                                                    </span>
                                                </label>
                                            </div>
                                            <p class="description">Choose how OTP verification should work during checkout.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="hide_amounts_until_mobile">
                                            <span class="dashicons dashicons-hidden"></span>
                                            Hide Amounts Until Mobile Number
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="checkbox" 
                                                id="hide_amounts_until_mobile" 
                                                name="hide_amounts_until_mobile" 
                                                value="1" 
                                                <?php echo get_option('hide_amounts_until_mobile') ? 'checked' : ''; ?> 
                                            />
                                            <p class="description">Hide cart totals and amounts until customer enters a valid mobile number.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="enable_autofill_detection">
                                            <span class="dashicons dashicons-forms"></span>
                                            Enable Autofill Detection
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="checkbox"
                                                id="enable_autofill_detection"
                                                name="enable_autofill_detection"
                                                value="1"
                                                <?php echo get_option('enable_autofill_detection', false) ? 'checked' : ''; ?>
                                            />
                                            <p class="description">Track whether phone numbers are autofilled vs manually typed. Data sent to API for fraud analysis.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="disable_phone_validation">
                                            <span class="dashicons dashicons-dismiss"></span>
                                            Disable Phone Number Validation
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="checkbox"
                                                id="disable_phone_validation"
                                                name="disable_phone_validation"
                                                value="1"
                                                <?php echo get_option('disable_phone_validation', false) ? 'checked' : ''; ?>
                                            />
                                            <p class="description">Turn off phone number format validation error modal. Orders will proceed without validating Bangladeshi phone format. OTP and incomplete order tracking remain active.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="validation_enforcement_mode">
                                            <span class="dashicons dashicons-shield-alt"></span>
                                            Validation Enforcement Mode
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-radio-group">
                                                <label class="ecomdrive-radio">
                                                    <input type="radio"
                                                        name="validation_enforcement_mode"
                                                        value="normal"
                                                        <?php echo (get_option('validation_enforcement_mode', 'normal') == 'normal' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Normal Mode</strong>
                                                        <span class="ecomdrive-radio-description">Client-side validation only. Can be bypassed via browser tools.</span>
                                                    </span>
                                                </label>
                                                <label class="ecomdrive-radio">
                                                    <input type="radio"
                                                        name="validation_enforcement_mode"
                                                        value="balanced"
                                                        <?php echo (get_option('validation_enforcement_mode', 'normal') == 'balanced' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Balanced Mode</strong>
                                                        <span class="ecomdrive-radio-description">Server-side enforcement. Blocks console manipulation and bypasses. Orders allowed if API unreachable.</span>
                                                    </span>
                                                </label>
                                                <label class="ecomdrive-radio">
                                                    <input type="radio"
                                                        name="validation_enforcement_mode"
                                                        value="strict"
                                                        <?php echo (get_option('validation_enforcement_mode', 'normal') == 'strict' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-radio-label">
                                                        <strong>Strict Mode</strong>
                                                        <span class="ecomdrive-radio-description">Maximum security. Server-side enforcement with fail-closed. Orders blocked if API unreachable.</span>
                                                    </span>
                                                </label>
                                            </div>
                                            <p class="description">Choose validation enforcement level.</p>
                                        </div>
                                    </div>
                                </div>

                            <?php elseif ($active_tab == 'bot_prevention'): ?>
                                <!-- Bot Prevention Tab - Restructured Layout -->
                                <div class="bot-prevention-container">
                                    <!-- AI-Powered Protection Banner - First -->
                                    <div class="bot-hero-banner">
                                        <div class="bot-hero-glow"></div>
                                        <div class="bot-hero-content">
                                            <div class="bot-hero-icon">
                                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                                    <path d="M9 12l2 2 4-4"/>
                                                </svg>
                                            </div>
                                            <div class="bot-hero-text">
                                                <div class="bot-hero-title">
                                                    AI-Powered Bot Protection
                                                    <span class="bot-hero-badge">Machine Learning</span>
                                                </div>
                                                <p>Advanced algorithms analyze visitor behavior in real-time to detect and block automated bots, protecting your store from fraudulent orders.</p>
                                                <div class="bot-hero-features">
                                                    <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Behavioral Analysis</span>
                                                    <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Device Fingerprinting</span>
                                                    <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Real-time Detection</span>
                                                </div>
                                            </div>
                                            <label class="bot-hero-switch">
                                                <input type="checkbox" id="enable_bot_detection" name="enable_bot_detection" value="1"
                                                    <?php echo get_option('enable_bot_detection', false) ? 'checked' : ''; ?>>
                                                <span class="bot-hero-switch-slider"></span>
                                                <span class="bot-hero-switch-label"><?php echo get_option('enable_bot_detection', false) ? 'Enabled' : 'Disabled'; ?></span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Two Column Layout -->
                                    <div class="bot-settings-grid">
                                        <!-- Left Column: Action & Thresholds -->
                                        <div class="bot-settings-column">
                                            <!-- Detection Action Card -->
                                            <div class="bot-card">
                                                <div class="bot-card-header">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <path d="M12 16v-4M12 8h.01"/>
                                                    </svg>
                                                    <span>Detection Action</span>
                                                </div>
                                                <div class="bot-card-body">
                                                    <div class="bot-action-options">
                                                        <label class="bot-action-option <?php echo (get_option('bot_detection_action', 'flag_only') == 'flag_only' ? 'selected' : ''); ?>">
                                                            <input type="radio" name="bot_detection_action" value="flag_only"
                                                                <?php echo (get_option('bot_detection_action', 'flag_only') == 'flag_only' ? 'checked' : ''); ?>>
                                                            <div class="bot-action-icon flag">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/>
                                                                    <line x1="4" y1="22" x2="4" y2="15"/>
                                                                </svg>
                                                            </div>
                                                            <div class="bot-action-text">
                                                                <strong>Flag Only</strong>
                                                                <span>Record in order meta, no blocking</span>
                                                            </div>
                                                        </label>
                                                        <label class="bot-action-option <?php echo (get_option('bot_detection_action') == 'challenge_block' ? 'selected' : ''); ?>">
                                                            <input type="radio" name="bot_detection_action" value="challenge_block"
                                                                <?php echo (get_option('bot_detection_action') == 'challenge_block' ? 'checked' : ''); ?>>
                                                            <div class="bot-action-icon block">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                                                </svg>
                                                            </div>
                                                            <div class="bot-action-text">
                                                                <strong>Challenge &amp; Block</strong>
                                                                <span>Use thresholds to challenge or block</span>
                                                            </div>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Risk Thresholds Card -->
                                            <div class="bot-card">
                                                <div class="bot-card-header">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>
                                                    </svg>
                                                    <span>Risk Thresholds</span>
                                                    <span class="bot-card-badge">0-100</span>
                                                </div>
                                                <div class="bot-card-body">
                                                    <p class="bot-threshold-hint">Set to 0 to disable. Higher actions override lower ones.</p>
                                                    <div class="bot-threshold-list">
                                                        <div class="bot-threshold-item captcha">
                                                            <div class="bot-threshold-label">
                                                                <div class="bot-threshold-dot"></div>
                                                                <span>Captcha</span>
                                                            </div>
                                                            <div class="bot-threshold-input">
                                                                <input type="number" id="bot_risk_threshold_captcha" name="bot_risk_threshold_captcha"
                                                                    value="<?php echo esc_attr(get_option('bot_risk_threshold_captcha', 0)); ?>"
                                                                    min="0" max="100" placeholder="0">
                                                                <span class="bot-threshold-unit">%</span>
                                                            </div>
                                                        </div>
                                                        <div class="bot-threshold-item otp">
                                                            <div class="bot-threshold-label">
                                                                <div class="bot-threshold-dot"></div>
                                                                <span>OTP Required</span>
                                                            </div>
                                                            <div class="bot-threshold-input">
                                                                <input type="number" id="bot_risk_threshold_otp" name="bot_risk_threshold_otp"
                                                                    value="<?php echo esc_attr(get_option('bot_risk_threshold_otp', 0)); ?>"
                                                                    min="0" max="100" placeholder="0">
                                                                <span class="bot-threshold-unit">%</span>
                                                            </div>
                                                        </div>
                                                        <div class="bot-threshold-item block">
                                                            <div class="bot-threshold-label">
                                                                <div class="bot-threshold-dot"></div>
                                                                <span>Block Order</span>
                                                            </div>
                                                            <div class="bot-threshold-input">
                                                                <input type="number" id="bot_risk_threshold_block" name="bot_risk_threshold_block"
                                                                    value="<?php echo esc_attr(get_option('bot_risk_threshold_block', 80)); ?>"
                                                                    min="0" max="100" placeholder="80">
                                                                <span class="bot-threshold-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Cloudflare Turnstile Section -->
                                        <div class="bot-card turnstile-card" style="margin-top: 24px;">
                                            <div class="bot-card-header" style="background: linear-gradient(135deg, #f6821f 0%, #faad3f 100%); color: white;">
                                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                                </svg>
                                                <span>Cloudflare Turnstile</span>
                                                <span class="bot-card-badge" style="background: rgba(255,255,255,0.2);">Third-Party</span>
                                            </div>
                                            <div class="bot-card-body">
                                                <p class="description" style="margin-bottom: 16px;">
                                                    Cloudflare Turnstile provides invisible bot protection with server-side verification.
                                                    <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank">Get your keys from Cloudflare Dashboard</a>
                                                </p>

                                                <!-- Mode Selection -->
                                                <div class="ecomdrive-field-row" style="margin-bottom: 16px;">
                                                    <label for="ecomdrive_turnstile_mode"><strong>Turnstile Mode</strong></label>
                                                    <select id="ecomdrive_turnstile_mode" name="ecomdrive_turnstile_mode" style="width: 100%; max-width: 300px;">
                                                        <option value="off" <?php selected(get_option('ecomdrive_turnstile_mode', 'off'), 'off'); ?>>Off - Disabled</option>
                                                        <option value="standalone" <?php selected(get_option('ecomdrive_turnstile_mode', 'off'), 'standalone'); ?>>Standalone - Turnstile only</option>
                                                        <option value="layered" <?php selected(get_option('ecomdrive_turnstile_mode', 'off'), 'layered'); ?>>Layered - Both Turnstile + Bot Detection</option>
                                                    </select>
                                                    <p class="description">Standalone disables Ecomdrive bot detection. Layered runs both systems.</p>
                                                </div>

                                                <!-- Site Key -->
                                                <div class="ecomdrive-field-row" style="margin-bottom: 16px;">
                                                    <label for="ecomdrive_turnstile_site_key"><strong>Site Key</strong></label>
                                                    <input type="text" id="ecomdrive_turnstile_site_key" name="ecomdrive_turnstile_site_key"
                                                        value="<?php echo esc_attr(get_option('ecomdrive_turnstile_site_key', '')); ?>"
                                                        placeholder="0x..." style="width: 100%; max-width: 400px;">
                                                </div>

                                                <!-- Secret Key -->
                                                <div class="ecomdrive-field-row" style="margin-bottom: 16px;">
                                                    <label for="ecomdrive_turnstile_secret_key"><strong>Secret Key</strong></label>
                                                    <input type="password" id="ecomdrive_turnstile_secret_key" name="ecomdrive_turnstile_secret_key"
                                                        value="<?php echo esc_attr(get_option('ecomdrive_turnstile_secret_key', '')); ?>"
                                                        placeholder="0x..." style="width: 100%; max-width: 400px;">
                                                    <p class="description">Keep this secret. Used for server-side verification.</p>
                                                </div>

                                                <!-- Widget Type -->
                                                <div class="ecomdrive-field-row" style="margin-bottom: 16px;">
                                                    <label for="ecomdrive_turnstile_widget_type"><strong>Widget Type</strong></label>
                                                    <select id="ecomdrive_turnstile_widget_type" name="ecomdrive_turnstile_widget_type" style="width: 100%; max-width: 300px;">
                                                        <option value="managed" <?php selected(get_option('ecomdrive_turnstile_widget_type', 'managed'), 'managed'); ?>>Managed (Recommended)</option>
                                                        <option value="non-interactive" <?php selected(get_option('ecomdrive_turnstile_widget_type', 'managed'), 'non-interactive'); ?>>Non-interactive</option>
                                                        <option value="interactive" <?php selected(get_option('ecomdrive_turnstile_widget_type', 'managed'), 'interactive'); ?>>Interactive</option>
                                                    </select>
                                                    <p class="description">Managed: invisible for most users, escalates during attacks.</p>
                                                </div>

                                                <!-- Theme -->
                                                <div class="ecomdrive-field-row" style="margin-bottom: 16px;">
                                                    <label for="ecomdrive_turnstile_theme"><strong>Widget Theme</strong></label>
                                                    <select id="ecomdrive_turnstile_theme" name="ecomdrive_turnstile_theme" style="width: 100%; max-width: 300px;">
                                                        <option value="auto" <?php selected(get_option('ecomdrive_turnstile_theme', 'auto'), 'auto'); ?>>Auto</option>
                                                        <option value="light" <?php selected(get_option('ecomdrive_turnstile_theme', 'auto'), 'light'); ?>>Light</option>
                                                        <option value="dark" <?php selected(get_option('ecomdrive_turnstile_theme', 'auto'), 'dark'); ?>>Dark</option>
                                                    </select>
                                                </div>

                                                <!-- Fallback Behavior -->
                                                <div class="ecomdrive-field-row">
                                                    <label for="ecomdrive_turnstile_fallback"><strong>Fallback Behavior</strong></label>
                                                    <select id="ecomdrive_turnstile_fallback" name="ecomdrive_turnstile_fallback" style="width: 100%; max-width: 300px;">
                                                        <option value="block" <?php selected(get_option('ecomdrive_turnstile_fallback', 'block'), 'block'); ?>>Block Order (Recommended)</option>
                                                        <option value="allow" <?php selected(get_option('ecomdrive_turnstile_fallback', 'block'), 'allow'); ?>>Allow Order (Fail-open)</option>
                                                    </select>
                                                    <p class="description">What happens if Turnstile fails to load or verify. "Block" is more secure.</p>
                                                </div>
                                            </div>
                                        </div>

                                    </div>

                                    <!-- Hidden inputs for detection methods (always enabled) -->
                                    <input type="hidden" name="bot_enable_honeypot" value="1">
                                    <input type="hidden" name="bot_enable_timing" value="1">
                                    <input type="hidden" name="bot_enable_headless" value="1">
                                    <input type="hidden" name="bot_enable_canvas" value="1">
                                    <input type="hidden" name="bot_enable_webgl" value="1">
                                </div>

                                <style>
                                    /* Bot Prevention Container */
                                    .bot-prevention-container {
                                        display: flex;
                                        flex-direction: column;
                                        gap: 24px;
                                    }

                                    /* Hero Banner */
                                    .bot-hero-banner {
                                        position: relative;
                                        background: linear-gradient(135deg, #1e1b4b 0%, #312e81 50%, #4c1d95 100%);
                                        border-radius: 20px;
                                        padding: 32px;
                                        overflow: hidden;
                                        box-shadow: 0 10px 40px rgba(79, 70, 229, 0.25);
                                    }

                                    .bot-hero-glow {
                                        position: absolute;
                                        top: -100px;
                                        right: -100px;
                                        width: 300px;
                                        height: 300px;
                                        background: radial-gradient(circle, rgba(139, 92, 246, 0.4) 0%, transparent 70%);
                                        pointer-events: none;
                                    }

                                    .bot-hero-content {
                                        position: relative;
                                        z-index: 1;
                                        display: flex;
                                        align-items: flex-start;
                                        gap: 24px;
                                    }

                                    .bot-hero-icon {
                                        width: 64px;
                                        height: 64px;
                                        background: linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%);
                                        border-radius: 18px;
                                        display: flex;
                                        align-items: center;
                                        justify-content: center;
                                        color: white;
                                        flex-shrink: 0;
                                        box-shadow: 0 8px 24px rgba(139, 92, 246, 0.4);
                                    }

                                    .bot-hero-text {
                                        flex: 1;
                                    }

                                    .bot-hero-title {
                                        display: flex;
                                        align-items: center;
                                        gap: 12px;
                                        font-size: 22px;
                                        font-weight: 700;
                                        color: #fff;
                                        margin-bottom: 10px;
                                        flex-wrap: wrap;
                                    }

                                    .bot-hero-badge {
                                        font-size: 10px;
                                        font-weight: 700;
                                        padding: 5px 12px;
                                        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
                                        color: #fff;
                                        border-radius: 20px;
                                        text-transform: uppercase;
                                        letter-spacing: 0.05em;
                                    }

                                    .bot-hero-text p {
                                        margin: 0 0 16px 0;
                                        color: rgba(255, 255, 255, 0.8);
                                        font-size: 14px;
                                        line-height: 1.7;
                                        max-width: 550px;
                                    }

                                    .bot-hero-features {
                                        display: flex;
                                        flex-wrap: wrap;
                                        gap: 16px;
                                    }

                                    .bot-hero-features span {
                                        display: flex;
                                        align-items: center;
                                        gap: 6px;
                                        color: rgba(255, 255, 255, 0.9);
                                        font-size: 13px;
                                    }

                                    .bot-hero-features svg {
                                        color: #a78bfa;
                                    }

                                    /* Hero Switch */
                                    .bot-hero-switch {
                                        display: flex;
                                        flex-direction: column;
                                        align-items: center;
                                        gap: 8px;
                                        cursor: pointer;
                                        flex-shrink: 0;
                                    }

                                    .bot-hero-switch input {
                                        opacity: 0;
                                        width: 0;
                                        height: 0;
                                        position: absolute;
                                    }

                                    .bot-hero-switch-slider {
                                        position: relative;
                                        width: 64px;
                                        height: 34px;
                                        background: rgba(255, 255, 255, 0.2);
                                        border-radius: 34px;
                                        transition: all 0.3s ease;
                                    }

                                    .bot-hero-switch-slider:before {
                                        content: "";
                                        position: absolute;
                                        height: 26px;
                                        width: 26px;
                                        left: 4px;
                                        bottom: 4px;
                                        background: white;
                                        border-radius: 50%;
                                        transition: all 0.3s ease;
                                        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
                                    }

                                    .bot-hero-switch input:checked + .bot-hero-switch-slider {
                                        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
                                    }

                                    .bot-hero-switch input:checked + .bot-hero-switch-slider:before {
                                        transform: translateX(30px);
                                    }

                                    .bot-hero-switch-label {
                                        font-size: 12px;
                                        font-weight: 600;
                                        color: rgba(255, 255, 255, 0.7);
                                        text-transform: uppercase;
                                        letter-spacing: 0.05em;
                                    }

                                    /* Settings Grid - Single Column */
                                    .bot-settings-grid {
                                        display: grid;
                                        grid-template-columns: 1fr 1fr;
                                        gap: 24px;
                                    }

                                    @media (max-width: 900px) {
                                        .bot-settings-grid {
                                            grid-template-columns: 1fr;
                                        }
                                        .bot-hero-content {
                                            flex-direction: column;
                                        }
                                        .bot-hero-switch {
                                            flex-direction: row;
                                            gap: 12px;
                                        }
                                    }

                                    .bot-settings-column {
                                        display: flex;
                                        flex-direction: column;
                                        gap: 24px;
                                    }

                                    /* Cards */
                                    .bot-card {
                                        background: #fff;
                                        border-radius: 14px;
                                        border: 1px solid #e5e7eb;
                                        overflow: hidden;
                                        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
                                    }

                                    .bot-card-header {
                                        display: flex;
                                        align-items: center;
                                        gap: 10px;
                                        padding: 16px 20px;
                                        background: #f8fafc;
                                        border-bottom: 1px solid #e5e7eb;
                                        font-weight: 600;
                                        font-size: 14px;
                                        color: #334155;
                                    }

                                    .bot-card-header svg {
                                        color: #6366f1;
                                    }

                                    .bot-card-badge {
                                        margin-left: auto;
                                        font-size: 11px;
                                        font-weight: 600;
                                        padding: 3px 8px;
                                        background: #e0e7ff;
                                        color: #4f46e5;
                                        border-radius: 6px;
                                    }

                                    .bot-card-body {
                                        padding: 20px;
                                    }

                                    /* Action Options */
                                    .bot-action-options {
                                        display: flex;
                                        flex-direction: column;
                                        gap: 12px;
                                    }

                                    .bot-action-option {
                                        display: flex;
                                        align-items: center;
                                        gap: 14px;
                                        padding: 16px;
                                        background: #f8fafc;
                                        border: 2px solid #e5e7eb;
                                        border-radius: 12px;
                                        cursor: pointer;
                                        transition: all 0.2s ease;
                                    }

                                    .bot-action-option:hover {
                                        border-color: #c7d2fe;
                                        background: #f5f7ff;
                                    }

                                    .bot-action-option.selected,
                                    .bot-action-option:has(input:checked) {
                                        border-color: #6366f1;
                                        background: #eef2ff;
                                    }

                                    .bot-action-option input {
                                        display: none;
                                    }

                                    .bot-action-icon {
                                        width: 42px;
                                        height: 42px;
                                        border-radius: 10px;
                                        display: flex;
                                        align-items: center;
                                        justify-content: center;
                                        flex-shrink: 0;
                                    }

                                    .bot-action-icon.flag {
                                        background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
                                        color: white;
                                    }

                                    .bot-action-icon.block {
                                        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
                                        color: white;
                                    }

                                    .bot-action-text {
                                        flex: 1;
                                    }

                                    .bot-action-text strong {
                                        display: block;
                                        font-size: 14px;
                                        color: #1e293b;
                                        margin-bottom: 2px;
                                    }

                                    .bot-action-text span {
                                        font-size: 13px;
                                        color: #64748b;
                                    }

                                    /* Threshold List */
                                    .bot-threshold-hint {
                                        margin: 0 0 16px 0;
                                        font-size: 13px;
                                        color: #64748b;
                                    }

                                    .bot-threshold-list {
                                        display: flex;
                                        flex-direction: column;
                                        gap: 12px;
                                    }

                                    .bot-threshold-item {
                                        display: flex;
                                        align-items: center;
                                        justify-content: space-between;
                                        padding: 14px 16px;
                                        background: #f8fafc;
                                        border-radius: 10px;
                                        border: 1px solid #e5e7eb;
                                    }

                                    .bot-threshold-label {
                                        display: flex;
                                        align-items: center;
                                        gap: 10px;
                                        font-size: 14px;
                                        font-weight: 500;
                                        color: #334155;
                                    }

                                    .bot-threshold-dot {
                                        width: 10px;
                                        height: 10px;
                                        border-radius: 50%;
                                    }

                                    .bot-threshold-item.captcha .bot-threshold-dot { background: #22c55e; }
                                    .bot-threshold-item.otp .bot-threshold-dot { background: #f59e0b; }
                                    .bot-threshold-item.block .bot-threshold-dot { background: #ef4444; }

                                    .bot-threshold-input {
                                        display: flex;
                                        align-items: center;
                                        gap: 4px;
                                    }

                                    .bot-threshold-input input {
                                        width: 60px;
                                        padding: 8px 10px;
                                        border: 2px solid #e5e7eb;
                                        border-radius: 8px;
                                        font-size: 14px;
                                        font-weight: 600;
                                        text-align: center;
                                        color: #1e293b;
                                        background: #fff;
                                        transition: all 0.2s ease;
                                    }

                                    .bot-threshold-input input:focus {
                                        outline: none;
                                        border-color: #6366f1;
                                        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
                                    }

                                    .bot-threshold-unit {
                                        font-size: 13px;
                                        color: #94a3b8;
                                        font-weight: 500;
                                    }
                                </style>

                            <?php elseif ($active_tab == 'customization'): ?>
                                <!-- Customization Tab -->
                                <div class="ecomdrive-field-group">
                                    <!-- Contact Information Section -->
                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_mobile_number">
                                            <span class="dashicons dashicons-phone"></span>
                                            Mobile Number
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_mobile_number" 
                                                name="ecomdrive_mobile_number" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_mobile_number', '+1234567890')); ?>" 
                                                placeholder="+1234567890"
                                            />
                                            <p class="description">Enter your contact mobile number.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_whatsapp_number">
                                            <span class="dashicons dashicons-whatsapp"></span>
                                            WhatsApp Number
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_whatsapp_number" 
                                                name="ecomdrive_whatsapp_number" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_whatsapp_number', '+1234567890')); ?>" 
                                                placeholder="+1234567890"
                                            />
                                            <p class="description">Enter your WhatsApp contact number.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_messageurl">
                                            <span class="dashicons dashicons-admin-comments"></span>
                                            Message URL
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="url" 
                                                id="ecomdrive_messageurl" 
                                                name="ecomdrive_messageurl" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_messageurl', 'https://m.me/yourbusiness')); ?>" 
                                                placeholder="https://m.me/yourbusiness"
                                            />
                                            <p class="description">Enter your message URL (e.g., Messenger link).</p>
                                        </div>
                                    </div>

                                    <!-- OTP Messages Section -->
                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_otp_modal_title">
                                            <span class="dashicons dashicons-heading"></span>
                                            OTP Modal Title
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_otp_modal_title" 
                                                name="ecomdrive_otp_modal_title" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_otp_modal_title', 'Enter OTP')); ?>" 
                                                placeholder="Enter OTP"
                                            />
                                            <p class="description">Customize the title shown in the OTP verification modal.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_otp_modal_description">
                                            <span class="dashicons dashicons-text"></span>
                                            OTP Modal Description
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_otp_modal_description" 
                                                name="ecomdrive_otp_modal_description" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_otp_modal_description', 'Please enter the OTP sent to your mobile number')); ?>" 
                                                placeholder="Please enter the OTP sent to your mobile number"
                                            />
                                            <p class="description">Customize the description text shown in the OTP verification modal.</p>
                                        </div>
                                    </div>

                                    <!-- Error Messages Section -->
                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_error_title">
                                            <span class="dashicons dashicons-heading"></span>
                                            Error Title
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_error_title" 
                                                name="ecomdrive_error_title" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_error_title', 'Invalid Order')); ?>" 
                                                placeholder="Invalid Order"
                                            />
                                            <p class="description">Customize the error modal title.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_error_message">
                                            <span class="dashicons dashicons-text"></span>
                                            Default Error Message
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_error_message" 
                                                name="ecomdrive_error_message" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_error_message', 'Sorry, we cannot process your order at this time. Please try again later.')); ?>" 
                                                placeholder="Sorry, we cannot process your order at this time. Please try again later."
                                            />
                                            <p class="description">Set the custom error message (will override API message).</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_help_text">
                                            <span class="dashicons dashicons-editor-help"></span>
                                            Help Section Title
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="ecomdrive_help_text" 
                                                name="ecomdrive_help_text" 
                                                value="<?php echo esc_attr(get_option('ecomdrive_help_text', 'Need Assistance?')); ?>" 
                                                placeholder="Need Assistance?"
                                            />
                                            <p class="description">Customize the help section title in error modal.</p>
                                        </div>
                                    </div>
                                </div>
                                
                            <?php elseif ($active_tab == 'facebook_pixel'): ?>
                                <!-- Order Flow Tracking Tab -->
                                <div class="ecomdrive-field-group">
                                    <div class="ecomdrive-field">
                                        <label for="enable_fb_pixel_tracking">
                                            <span class="dashicons dashicons-chart-line"></span>
                                            Enable Order Flow Tracking
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <div class="ecomdrive-toggle-group">
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="enable_fb_pixel_tracking" 
                                                        value="No"
                                                        <?php echo (esc_attr(get_option('enable_fb_pixel_tracking', 'No')) != 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">No</span>
                                                </label>
                                                <label class="ecomdrive-toggle">
                                                    <input type="radio" 
                                                        name="enable_fb_pixel_tracking" 
                                                        value="Yes"
                                                        <?php echo (esc_attr(get_option('enable_fb_pixel_tracking', 'No')) == 'Yes' ? 'checked' : ''); ?>
                                                    >
                                                    <span class="ecomdrive-toggle-label">Yes</span>
                                                </label>
                                            </div>
                                            <p class="description">Enable order flow tracking to send events to Facebook Pixel.</p>
                                            <div id="fb-pixel-test-result" style="margin-top: 10px;"></div>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="fb_pixel_id">
                                            <span class="dashicons dashicons-tag"></span>
                                            Facebook Pixel ID
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="text" 
                                                id="fb_pixel_id" 
                                                name="fb_pixel_id" 
                                                value="<?php echo esc_attr(get_option('fb_pixel_id')); ?>" 
                                                placeholder="1234567890123456"
                                            />
                                            <p class="description">Enter your Facebook Pixel ID.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="fb_pixel_access_token">
                                            <span class="dashicons dashicons-key"></span>
                                            Facebook Access Token
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="password" 
                                                id="fb_pixel_access_token" 
                                                name="fb_pixel_access_token" 
                                                value="<?php echo esc_attr(get_option('fb_pixel_access_token')); ?>" 
                                            />
                                            <p class="description">Enter your Facebook access token. <a href="https://business.facebook.com/events_manager" target="_blank">Generate from Events Manager</a> → Your Pixel → Settings → Set up direct integration → Set up with Dataset Quality API.</p>
                                        </div>
                                    </div>

                                </div>

                            <?php elseif ($active_tab == 'dual_channel'): ?>
                                <!-- Dual Channel Tracking Tab -->
                                <div class="ecomdrive-field-group">
                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_dual_channel_url">
                                            <span class="dashicons dashicons-cloud"></span>
                                            Secondary Channel URL
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="url"
                                                id="ecomdrive_dual_channel_url"
                                                name="ecomdrive_dual_channel_url"
                                                value="<?php echo esc_attr(get_option('ecomdrive_dual_channel_url', '')); ?>"
                                                placeholder="https://your-worker.workers.dev/incomplete-orders"
                                            />
                                            <p class="description">Secondary tracking channel URL for dual channel tracking. Get this from your EcomDrive admin panel.</p>
                                        </div>
                                    </div>

                                    <div class="ecomdrive-field">
                                        <label for="ecomdrive_dual_channel_secret">
                                            <span class="dashicons dashicons-lock"></span>
                                            Security Key
                                        </label>
                                        <div class="ecomdrive-field-input">
                                            <input type="password"
                                                id="ecomdrive_dual_channel_secret"
                                                name="ecomdrive_dual_channel_secret"
                                                value="<?php echo esc_attr(get_option('ecomdrive_dual_channel_secret', '')); ?>"
                                                placeholder="Enter security key"
                                            />
                                            <p class="description">Security key for dual channel authorization. Get this from your EcomDrive admin panel.</p>
                                        </div>
                                    </div>
                                </div>

                                <div style="background: #f0f9ff; border-left: 4px solid #3b82f6; padding: 20px; margin-top: 20px; border-radius: 8px;">
                                    <h3 style="margin-top: 0; color: #1e40af; display: flex; align-items: center; gap: 8px;">
                                        <span class="dashicons dashicons-info" style="color: #3b82f6;"></span>
                                        About Dual Channel Tracking
                                    </h3>
                                    <p style="margin: 12px 0; line-height: 1.6;">
                                        <strong>Never miss any incomplete order if the server is offline.</strong>
                                    </p>
                                    <p style="margin: 12px 0; line-height: 1.6;">
                                        When the main API endpoint is unreachable, the plugin will automatically route requests through a secondary channel (Cloudflare Worker), which will queue and retry delivery until the main API is back online.
                                    </p>
                                    <p style="margin: 12px 0; line-height: 1.6;">
                                        <strong>Benefits:</strong>
                                    </p>
                                    <ul style="margin: 8px 0 0 20px; line-height: 1.8;">
                                        <li>✅ Zero data loss for incomplete orders during server downtime</li>
                                        <li>✅ Automatic recovery when your server comes back online</li>
                                        <li>✅ No configuration needed - leave blank to disable</li>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php submit_button('Save Changes'); ?>

                            <?php $legacy_test_code = get_option('fb_pixel_test_code'); ?>
                            <?php if (!empty($legacy_test_code)) : ?>
                                <div class="notice notice-warning" style="margin-top: 20px;">
                                    <p><strong>Legacy test event code detected:</strong> This leftover Meta Pixel test code can cause real purchases to appear as Test Events. Remove it to resume normal reporting.</p>
                                    <p style="margin-bottom: 12px; font-style: italic;">Current legacy code: <?php echo esc_html($legacy_test_code); ?></p>
                                    <?php wp_nonce_field('ecomdrive_clear_fb_test_code', 'ecomdrive_clear_fb_test_code_nonce', false); ?>
                                    <button type="submit"
                                        class="button button-secondary"
                                        formaction="<?php echo esc_url(admin_url('admin-post.php?action=ecomdrive_clear_fb_test_code')); ?>"
                                        formmethod="post"
                                    >Remove Legacy Test Code</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <style>
            .ecomdrive-settings-wrap {
                max-width: 1200px;
                margin: 20px auto;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            }

            .ecomdrive-header {
                background: rgba(255, 255, 255, 0.85);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                padding: 28px 32px;
                border-radius: 16px;
                margin-bottom: 24px;
                box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06), 0 1px 2px rgba(0, 0, 0, 0.04);
                border: 1px solid rgba(0, 0, 0, 0.06);
                position: relative;
            }

            .ecomdrive-header-content {
                position: relative;
                z-index: 1;
            }

            .ecomdrive-header-top {
                display: flex;
                align-items: center;
                gap: 20px;
            }

            .ecomdrive-logo {
                flex-shrink: 0;
            }

            .ecomdrive-logo svg {
                display: block;
                filter: drop-shadow(0 2px 4px rgba(124, 58, 237, 0.2));
            }

            .ecomdrive-title-group {
                flex: 1;
            }

            .ecomdrive-header h1 {
                display: flex;
                align-items: center;
                gap: 10px;
                color: #1e293b;
                font-size: 24px;
                margin: 0 0 4px 0;
                font-weight: 700;
                letter-spacing: -0.02em;
            }

            .ecomdrive-version-badge {
                font-size: 11px;
                font-weight: 600;
                background: linear-gradient(135deg, #7c3aed 0%, #a855f7 100%);
                color: white;
                padding: 4px 10px;
                border-radius: 20px;
                letter-spacing: 0.02em;
            }

            .ecomdrive-description {
                color: #64748b;
                font-size: 14px;
                margin: 0;
                line-height: 1.5;
            }

            .ecomdrive-dashboard-link {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                margin-top: 20px;
                padding: 10px 18px;
                background: linear-gradient(135deg, #7c3aed 0%, #a855f7 100%);
                border: none;
                border-radius: 10px;
                color: #fff;
                font-size: 13px;
                font-weight: 600;
                text-decoration: none;
                transition: all 0.2s ease;
                box-shadow: 0 2px 8px rgba(124, 58, 237, 0.25);
            }

            .ecomdrive-dashboard-link svg {
                width: 14px;
                height: 14px;
            }

            .ecomdrive-dashboard-link:hover {
                background: linear-gradient(135deg, #6d28d9 0%, #9333ea 100%);
                transform: translateY(-2px);
                box-shadow: 0 4px 16px rgba(124, 58, 237, 0.35);
                color: #fff;
                text-decoration: none;
            }

            .ecomdrive-main-content {
                background: #fff;
                border-radius: 12px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.08);
                overflow: hidden;
            }

            .ecomdrive-tabs {
                display: flex;
                gap: 0;
                padding: 0;
                background: #f8f9fa;
                border-bottom: 1px solid #e5e7eb;
            }

            .ecomdrive-tab {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 18px 28px;
                color: #6b7280;
                text-decoration: none;
                font-weight: 500;
                font-size: 14px;
                background: transparent;
                border-bottom: 3px solid transparent;
                margin-bottom: -1px;
                transition: all 0.2s ease;
                position: relative;
            }

            .ecomdrive-tab:hover {
                color: #2271b1;
                background: rgba(34, 113, 177, 0.05);
            }

            .ecomdrive-tab.active {
                color: #2271b1;
                background: #fff;
                border-bottom-color: #2271b1;
                font-weight: 600;
            }
            
            .ecomdrive-tab .dashicons {
                font-size: 18px;
                width: 18px;
                height: 18px;
            }

            .ecomdrive-form-section {
                padding: 40px;
                background: #f9fafb;
            }

            .ecomdrive-field-group {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
                gap: 30px;
                margin-bottom: 30px;
            }

            .ecomdrive-field {
                background: #fff;
                padding: 24px;
                border-radius: 10px;
                border: 1px solid #e5e7eb;
                transition: all 0.3s ease;
                box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            }
            
            .ecomdrive-field:hover {
                border-color: #d1d5db;
                box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            }

            .ecomdrive-field label {
                display: flex;
                align-items: center;
                gap: 10px;
                font-weight: 600;
                color: #111827;
                font-size: 15px;
                margin-bottom: 12px;
            }
            
            .ecomdrive-field label .dashicons {
                color: #6366f1;
                font-size: 20px;
                width: 20px;
                height: 20px;
            }

            .ecomdrive-field-input {
                display: flex;
                flex-direction: column;
                gap: 8px;
            }

            .ecomdrive-field-input input[type="text"],
            .ecomdrive-field-input input[type="password"],
            .ecomdrive-field-input input[type="url"],
            .ecomdrive-field-input select {
                width: 100%;
                padding: 12px 16px;
                border: 2px solid #e5e7eb;
                border-radius: 8px;
                font-size: 14px;
                transition: all 0.2s ease;
                background: #f9fafb;
            }

            .ecomdrive-field-input input[type="text"]:focus,
            .ecomdrive-field-input input[type="password"]:focus,
            .ecomdrive-field-input input[type="url"]:focus,
            .ecomdrive-field-input select:focus {
                border-color: #6366f1;
                box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
                outline: none;
                background: #fff;
            }
            
            .ecomdrive-field-input input[type="checkbox"] {
                width: 20px;
                height: 20px;
                margin-right: 10px;
                cursor: pointer;
                accent-color: #6366f1;
                transition: transform 0.2s ease;
            }
            
            .ecomdrive-field-input input[type="checkbox"]:hover {
                transform: scale(1.1);
            }
            
            .ecomdrive-field-input input[type="checkbox"]:checked {
                transform: scale(1.05);
            }

            .description {
                color: #6b7280;
                font-size: 13px;
                margin: 0;
                line-height: 1.5;
            }

            .ecomdrive-toggle-group {
                display: inline-flex;
                align-items: stretch;
                gap: 0;
                border: 2px solid #e5e7eb;
                border-radius: 8px;
                padding: 3px;
                background: #f3f4f6;
                overflow: hidden;
            }

            .ecomdrive-toggle {
                position: relative;
                display: inline-block;
                cursor: pointer;
            }

            .ecomdrive-toggle input[type="radio"] {
                position: absolute;
                opacity: 0;
                width: 0;
                height: 0;
            }

            .ecomdrive-toggle-label {
                display: inline-block;
                padding: 8px 24px;
                line-height: 1.4;
                background: transparent;
                border: none;
                border-radius: 6px;
                font-size: 14px;
                font-weight: 500;
                transition: all 0.2s ease;
                color: #6b7280;
                text-align: center;
            }

            .ecomdrive-toggle input[type="radio"]:checked + .ecomdrive-toggle-label {
                background: #6366f1;
                color: #fff;
                box-shadow: 0 2px 4px rgba(99, 102, 241, 0.2);
            }
            
            .ecomdrive-toggle:hover .ecomdrive-toggle-label {
                color: #4b5563;
            }
            
            .ecomdrive-toggle input[type="radio"]:checked:hover + .ecomdrive-toggle-label {
                color: #fff;
            }

            .ecomdrive-radio-group {
                display: flex;
                flex-direction: column;
                gap: 12px;
                padding: 16px;
                background: #f9fafb;
                border-radius: 8px;
                border: 1px solid #e5e7eb;
            }

            .ecomdrive-radio {
                position: relative;
                display: flex;
                align-items: flex-start;
                cursor: pointer;
                padding: 16px;
                background: #fff;
                border: 2px solid #e5e7eb;
                border-radius: 8px;
                transition: all 0.2s ease;
                box-shadow: 0 1px 2px rgba(0,0,0,0.02);
            }

            .ecomdrive-radio:hover {
                border-color: #a5b4fc;
                box-shadow: 0 2px 8px rgba(99, 102, 241, 0.1);
                transform: translateY(-1px);
            }

            .ecomdrive-radio input[type="radio"] {
                margin-top: 2px;
                margin-right: 12px;
                width: 18px;
                height: 18px;
                cursor: pointer;
            }

            .ecomdrive-radio input[type="radio"]:checked {
                accent-color: #6366f1;
            }

            .ecomdrive-radio input[type="radio"]:checked ~ .ecomdrive-radio-label {
                color: #111827;
            }

            .ecomdrive-radio input[type="radio"]:checked ~ .ecomdrive-radio-label strong {
                color: #6366f1;
            }

            .ecomdrive-radio input[type="radio"]:checked + * {
                font-weight: 500;
            }

            .ecomdrive-radio:has(input[type="radio"]:checked) {
                border-color: #6366f1;
                background: #f0f1ff;
                box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
            }

            .ecomdrive-radio-label {
                display: flex;
                flex-direction: column;
                gap: 4px;
                flex: 1;
            }

            .ecomdrive-radio-label strong {
                font-size: 14px;
                color: #1d2327;
                font-weight: 600;
            }

            .ecomdrive-radio-description {
                font-size: 13px;
                color: #6b7280;
                line-height: 1.5;
            }

            /* Submit Button Styling */
            .ecomdrive-form-section .button-primary {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                border: none;
                padding: 14px 32px;
                font-size: 15px;
                font-weight: 600;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
                transition: all 0.3s ease;
                cursor: pointer;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }

            .ecomdrive-form-section .button-primary:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
                background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
            }

            .ecomdrive-form-section .button-primary:active {
                transform: translateY(0);
                box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
            }

            .ecomdrive-form-section .button-primary.has-changes {
                background: linear-gradient(135deg, #f59e0b 0%, #dc2626 100%);
                animation: pulse 2s infinite;
            }

            @keyframes pulse {
                0% {
                    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
                }
                50% {
                    box-shadow: 0 4px 20px rgba(245, 158, 11, 0.5);
                }
                100% {
                    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
                }
            }

            /* Responsive Design */
            @media screen and (max-width: 782px) {
                .ecomdrive-tabs {
                    flex-direction: column;
                    padding: 10px;
                }

                .ecomdrive-tab {
                    padding: 10px;
                }

                .ecomdrive-field-group {
                    grid-template-columns: 1fr;
                }
            }
        </style>
        <?php
    }

    /**
     * Check if tracking is enabled
     * Always enabled since we're using hardcoded endpoint
     */
    public static function is_tracking_enabled() {
        return true;
    }
    
    /**
     * Check if autofill detection is enabled
     */
    public static function is_autofill_detection_enabled() {
        return (bool) get_option('enable_autofill_detection', false);
    }

    /**
     * Check if bot detection is enabled
     */
    public static function is_bot_detection_enabled() {
        return (bool) get_option('enable_bot_detection', false);
    }

    /**
     * Check if hide amounts until mobile is enabled
     */
    public static function is_hide_amounts_enabled() {
        return (bool) get_option('hide_amounts_until_mobile', false);
    }

    /**
     * Check if phone number validation is disabled
     */
    public static function is_phone_validation_disabled() {
        return (bool) get_option('disable_phone_validation', false);
    }

    /**
     * Check if OTP verification is enabled
     * @return bool True if OTP mode is not 'dont_send'
     */
    public static function is_otp_enabled() {
        $mode = get_option('otp_verification_mode', 'dont_send');
        return $mode !== 'dont_send';
    }

    /**
     * Check if order completion sync is enabled
     * @return bool True if order completion sync is enabled
     */
    public static function is_order_completion_sync_enabled() {
        return get_option('enable_order_completion_sync', 'No') === 'Yes';
    }

    /**
     * Check if server-side validation is enabled
     * @return bool True if validation enforcement mode is 'balanced' or 'strict'
     */
    public static function is_server_validation_enabled() {
        $mode = get_option('validation_enforcement_mode', 'normal');
        return in_array($mode, array('balanced', 'strict'));
    }

    /**
     * Check if strict mode (fail-closed) is enabled
     * @return bool True if validation enforcement mode is 'strict'
     */
    public static function is_strict_mode_enabled() {
        $mode = get_option('validation_enforcement_mode', 'normal');
        return $mode === 'strict';
    }

    /**
     * Get validation enforcement mode
     * @return string 'normal', 'balanced', or 'strict'
     */
    public static function get_validation_mode() {
        return get_option('validation_enforcement_mode', 'normal');
    }

    /**
     * Check if Turnstile is enabled (any mode except 'off')
     */
    public static function is_turnstile_enabled() {
        return get_option('ecomdrive_turnstile_mode', 'off') !== 'off';
    }

    /**
     * Get Turnstile mode
     */
    public static function get_turnstile_mode() {
        return get_option('ecomdrive_turnstile_mode', 'off');
    }

    /**
     * Check if Turnstile is in standalone mode (disables existing bot detection)
     */
    public static function is_turnstile_standalone() {
        return get_option('ecomdrive_turnstile_mode', 'off') === 'standalone';
    }

    /**
     * Check if Turnstile is in layered mode (both systems active)
     */
    public static function is_turnstile_layered() {
        return get_option('ecomdrive_turnstile_mode', 'off') === 'layered';
    }

    /**
     * Check if Turnstile has valid credentials
     */
    public static function has_turnstile_credentials() {
        $site_key = get_option('ecomdrive_turnstile_site_key', '');
        $secret_key = get_option('ecomdrive_turnstile_secret_key', '');
        return !empty($site_key) && !empty($secret_key);
    }
}
