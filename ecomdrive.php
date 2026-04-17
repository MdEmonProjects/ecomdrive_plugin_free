<?php
/**
 * Plugin Name: Ecomdrive
 * Description: Ecomdrive WooCommerce Plugin for order tracking and validation
 * Version: 6.4.0
 * Author: Ecomdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define plugin version constant
if (!defined('ECOMDRIVE_VERSION')) {
    define('ECOMDRIVE_VERSION', '6.4.0');
}

// Ensure WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    return;
}

// Load required files
require_once plugin_dir_path(__FILE__) . 'includes/class-ecomdrive-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-ecomdrive-settings.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-ecomdrive-validation.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-ecomdrive-fb-pixel-tracking.php';

/**
 * Initialize the plugin
 */
function ecomdrive_init() {
    // Initialize validation if WooCommerce is active
    if (function_exists('WC')) {
        new Ecomdrive_Validation();
    }
    
    // Initialize settings
    Ecomdrive_Settings::get_instance();
    
    // Initialize Order Flow Tracking (Facebook Pixel) if enabled
    if (get_option('enable_fb_pixel_tracking') === 'Yes') {
        $fb_pixel_tracking = Ecomdrive_FB_Pixel_Tracking::get_instance();
        
        // Save FB cookies when order is created
        add_action('woocommerce_checkout_create_order', array($fb_pixel_tracking, 'save_fb_pixel_data_to_order'), 10, 2);
        
        // Track order status changes
        add_action('woocommerce_order_status_changed', array($fb_pixel_tracking, 'track_order_status_change'), 10, 3);
        
        // Additional hook for order updates (covers REST API and programmatic updates)
        add_action('woocommerce_update_order', array($fb_pixel_tracking, 'track_order_update'), 10, 2);
        
        // Add admin notices for event results
        add_action('admin_notices', 'ecomdrive_display_fb_pixel_event_notices');
        
        // Add order meta box
        add_action('add_meta_boxes', 'ecomdrive_add_fb_pixel_meta_box');
        
        // Add action for async Facebook event processing
        add_action('ecomdrive_send_fb_event_async', array($fb_pixel_tracking, 'process_async_fb_event'), 10, 2);
    }
}
add_action('plugins_loaded', 'ecomdrive_init');

/**
 * Register custom order statuses
 */
function ecomdrive_register_custom_order_statuses() {
    // Register Delivered status
    register_post_status('wc-delivered', array(
        'label' => 'Delivered',
        'public' => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list' => true,
        'exclude_from_search' => false,
        'label_count' => _n_noop('Delivered <span class="count">(%s)</span>', 'Delivered <span class="count">(%s)</span>')
    ));
    
    // Register Fraud status
    register_post_status('wc-fraud', array(
        'label' => 'Fraud',
        'public' => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list' => true,
        'exclude_from_search' => false,
        'label_count' => _n_noop('Fraud <span class="count">(%s)</span>', 'Fraud <span class="count">(%s)</span>')
    ));
    
    // Register Return with Delivery Charge status
    register_post_status('wc-return-delivery', array(
        'label' => 'Return (Delivery Charged)',
        'public' => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list' => true,
        'exclude_from_search' => false,
        'label_count' => _n_noop('Return (Delivery Charged) <span class="count">(%s)</span>', 'Return (Delivery Charged) <span class="count">(%s)</span>')
    ));
    
    // Register Return without Delivery Charge status
    register_post_status('wc-return-no-delivery', array(
        'label' => 'Return (No Delivery Charge)',
        'public' => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list' => true,
        'exclude_from_search' => false,
        'label_count' => _n_noop('Return (No Delivery Charge) <span class="count">(%s)</span>', 'Return (No Delivery Charge) <span class="count">(%s)</span>')
    ));
    
    // Register Incomplete to Complete status
    // Note: Using 'wc-inc-complete' (shortened) due to WP's 20-char limit on post_status
    register_post_status('wc-inc-complete', array(
        'label' => 'Incomplete to Complete',
        'public' => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list' => true,
        'exclude_from_search' => false,
        'label_count' => _n_noop('Incomplete to Complete <span class="count">(%s)</span>', 'Incomplete to Complete <span class="count">(%s)</span>')
    ));
}
add_action('init', 'ecomdrive_register_custom_order_statuses');

/**
 * Add custom statuses to WooCommerce order statuses
 */
function ecomdrive_add_custom_order_statuses($order_statuses) {
    $new_order_statuses = array();
    
    // Add new order statuses in specific positions
    foreach ($order_statuses as $key => $status) {
        $new_order_statuses[$key] = $status;
        
        // Add Delivered after Processing
        if ('wc-processing' === $key) {
            $new_order_statuses['wc-delivered'] = 'Delivered';
            $new_order_statuses['wc-inc-complete'] = 'Incomplete to Complete';
        }
        
        // Add Fraud after Failed
        if ('wc-failed' === $key) {
            $new_order_statuses['wc-fraud'] = 'Fraud';
        }
        
        // Add Return statuses after Refunded
        if ('wc-refunded' === $key) {
            $new_order_statuses['wc-return-delivery'] = 'Return (Delivery Charged)';
            $new_order_statuses['wc-return-no-delivery'] = 'Return (No Delivery Charge)';
        }
    }
    
    return $new_order_statuses;
}
add_filter('wc_order_statuses', 'ecomdrive_add_custom_order_statuses');

/**
 * Add custom statuses to bulk actions
 */
function ecomdrive_add_custom_bulk_actions($bulk_actions) {
    $bulk_actions['mark_delivered'] = 'Mark as delivered';
    $bulk_actions['mark_fraud'] = 'Mark as fraud';
    $bulk_actions['mark_return_delivery'] = 'Mark as return (delivery charged)';
    $bulk_actions['mark_return_no_delivery'] = 'Mark as return (no delivery charge)';
    $bulk_actions['mark_incomplete_to_complete'] = 'Mark as incomplete to complete';
    return $bulk_actions;
}
add_filter('bulk_actions-edit-shop_order', 'ecomdrive_add_custom_bulk_actions');
add_filter('bulk_actions-woocommerce_page_wc-orders', 'ecomdrive_add_custom_bulk_actions'); // For HPOS

/**
 * Handle clearing of legacy Facebook test event code
 */
function ecomdrive_handle_clear_fb_test_code() {
    if (!current_user_can('manage_options')) {
        wp_die(__('You do not have permission to perform this action.', 'ecomdrive'));
    }

    if (empty($_POST['ecomdrive_clear_fb_test_code_nonce']) || !wp_verify_nonce($_POST['ecomdrive_clear_fb_test_code_nonce'], 'ecomdrive_clear_fb_test_code')) {
        wp_die(__('Security check failed. Please try again.', 'ecomdrive'));
    }

    delete_option('fb_pixel_test_code');

    $redirect_url = add_query_arg(
        array(
            'page' => 'ecomdrive-settings',
            'tab' => 'facebook_pixel',
            'fb-test-code-cleared' => '1'
        ),
        admin_url('admin.php')
    );

    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_post_ecomdrive_clear_fb_test_code', 'ecomdrive_handle_clear_fb_test_code');

/**
 * Show success notice when legacy test code has been cleared
 */
function ecomdrive_display_fb_test_code_cleared_notice() {
    if (!is_admin()) {
        return;
    }

    if (!isset($_GET['fb-test-code-cleared']) || $_GET['fb-test-code-cleared'] !== '1') {
        return;
    }

    if (!isset($_GET['page']) || $_GET['page'] !== 'ecomdrive-settings') {
        return;
    }

    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Legacy Facebook test event code removed successfully.', 'ecomdrive') . '</p></div>';
}
add_action('admin_notices', 'ecomdrive_display_fb_test_code_cleared_notice');

/**
 * Handle custom bulk actions
 */
function ecomdrive_handle_custom_bulk_actions($redirect_to, $action, $post_ids) {
    if ($action === 'mark_delivered') {
        foreach ($post_ids as $post_id) {
            $order = wc_get_order($post_id);
            if ($order) {
                $order->update_status('delivered', 'Order marked as delivered via bulk action');
            }
        }
        $redirect_to = add_query_arg('bulk_delivered_marked', count($post_ids), $redirect_to);
    } elseif ($action === 'mark_fraud') {
        foreach ($post_ids as $post_id) {
            $order = wc_get_order($post_id);
            if ($order) {
                $order->update_status('fraud', 'Order marked as fraud via bulk action');
            }
        }
        $redirect_to = add_query_arg('bulk_fraud_marked', count($post_ids), $redirect_to);
    } elseif ($action === 'mark_return_delivery') {
        foreach ($post_ids as $post_id) {
            $order = wc_get_order($post_id);
            if ($order) {
                $order->update_status('return-delivery', 'Order marked as return with delivery charge via bulk action');
            }
        }
        $redirect_to = add_query_arg('bulk_return_delivery_marked', count($post_ids), $redirect_to);
    } elseif ($action === 'mark_return_no_delivery') {
        foreach ($post_ids as $post_id) {
            $order = wc_get_order($post_id);
            if ($order) {
                $order->update_status('return-no-delivery', 'Order marked as return without delivery charge via bulk action');
            }
        }
        $redirect_to = add_query_arg('bulk_return_no_delivery_marked', count($post_ids), $redirect_to);
    } elseif ($action === 'mark_incomplete_to_complete') {
        foreach ($post_ids as $post_id) {
            $order = wc_get_order($post_id);
            if ($order) {
                $order->update_status('inc-complete', 'Order marked as incomplete to complete via bulk action');
            }
        }
        $redirect_to = add_query_arg('bulk_incomplete_to_complete_marked', count($post_ids), $redirect_to);
    }
    return $redirect_to;
}
add_filter('handle_bulk_actions-edit-shop_order', 'ecomdrive_handle_custom_bulk_actions', 10, 3);
add_filter('handle_bulk_actions-woocommerce_page_wc-orders', 'ecomdrive_handle_custom_bulk_actions', 10, 3); // For HPOS

/**
 * Display admin notice for bulk custom status marking
 */
function ecomdrive_custom_bulk_action_admin_notice() {
    if (!empty($_REQUEST['bulk_delivered_marked'])) {
        $count = intval($_REQUEST['bulk_delivered_marked']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>' .
            _n('Order marked as delivered.', '%s orders marked as delivered.', $count, 'ecomdrive') .
            '</p></div>',
            $count
        );
    }
    if (!empty($_REQUEST['bulk_fraud_marked'])) {
        $count = intval($_REQUEST['bulk_fraud_marked']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>' .
            _n('Order marked as fraud.', '%s orders marked as fraud.', $count, 'ecomdrive') .
            '</p></div>',
            $count
        );
    }
    if (!empty($_REQUEST['bulk_return_delivery_marked'])) {
        $count = intval($_REQUEST['bulk_return_delivery_marked']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>' .
            _n('Order marked as return with delivery charge.', '%s orders marked as return with delivery charge.', $count, 'ecomdrive') .
            '</p></div>',
            $count
        );
    }
    if (!empty($_REQUEST['bulk_return_no_delivery_marked'])) {
        $count = intval($_REQUEST['bulk_return_no_delivery_marked']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>' .
            _n('Order marked as return without delivery charge.', '%s orders marked as return without delivery charge.', $count, 'ecomdrive') .
            '</p></div>',
            $count
        );
    }
    if (!empty($_REQUEST['bulk_incomplete_to_complete_marked'])) {
        $count = intval($_REQUEST['bulk_incomplete_to_complete_marked']);
        printf(
            '<div class="notice notice-success is-dismissible"><p>' .
            _n('Order marked as incomplete to complete.', '%s orders marked as incomplete to complete.', $count, 'ecomdrive') .
            '</p></div>',
            $count
        );
    }
}
add_action('admin_notices', 'ecomdrive_custom_bulk_action_admin_notice');

// Add admin menu
function ecomdrive_add_admin_menu() {
    add_menu_page(
        'Ecomdrive Settings', // Page title
        'Ecomdrive', // Menu title
        'manage_options', // Capability required
        'ecomdrive-settings', // Menu slug
        array(Ecomdrive_Settings::get_instance(), 'render_settings_page'), // Callback function
        'dashicons-editor-code', // Icon
        30 // Position
    );
}
add_action('admin_menu', 'ecomdrive_add_admin_menu');

/**
 * Add plugin action links
 */
function ecomdrive_add_action_links($links) {
    $settings_link = '<a href="' . admin_url('admin.php?page=ecomdrive-settings') . '">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'ecomdrive_add_action_links');

/**
 * Display Facebook Pixel event notices
 */
function ecomdrive_display_fb_pixel_event_notices() {
    // Check if we're on an order-related page
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->id, array('shop_order', 'woocommerce_page_wc-orders', 'edit-shop_order'))) {
        return;
    }
    
    $event_result = null;
    $transient_to_delete = null;
    
    // Method 1: Check user-specific transient
    $user_id = get_current_user_id();
    if ($user_id > 0) {
        $event_result = get_transient('fb_pixel_event_result_' . $user_id);
        if ($event_result) {
            $transient_to_delete = 'fb_pixel_event_result_' . $user_id;
        }
    }
    
    // Method 2: Check latest event transient
    if (!$event_result) {
        $event_result = get_transient('fb_pixel_latest_event');
        if ($event_result) {
            $transient_to_delete = 'fb_pixel_latest_event';
        }
    }
    
    // Method 3: Check order-specific transient if we're on a specific order page
    if (!$event_result && isset($_GET['post'])) {
        $order_id = intval($_GET['post']);
        $event_result = get_transient('fb_pixel_event_order_' . $order_id);
        if ($event_result) {
            $transient_to_delete = 'fb_pixel_event_order_' . $order_id;
        }
    }
    
    // Display the notice if we found an event result
    if ($event_result) {
        $class = $event_result['success'] ? 'notice-success' : 'notice-error';
        $message = esc_html($event_result['message']);
        
        // Add debug info in non-production environments
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $message .= ' (Debug: Event=' . $event_result['event_name'] . ', Order=' . $event_result['order_id'] . ')';
        }
        
        printf(
            '<div class="notice %s is-dismissible"><p><strong>Order Flow Tracking:</strong> %s</p></div>',
            $class,
            $message
        );
        
        // Delete transient after displaying
        if ($transient_to_delete) {
            delete_transient($transient_to_delete);
        }
    }
    
    // Debug: Show recent events if in debug mode
    if (defined('WP_DEBUG') && WP_DEBUG && current_user_can('manage_options')) {
        $recent_events = get_option('fb_pixel_recent_events', array());
        if (!empty($recent_events) && count($recent_events) > 0) {
            $latest = $recent_events[0];
            if (time() - $latest['timestamp'] < 10) { // Show if event happened in last 10 seconds
                echo '<div class="notice notice-info"><p><strong>Debug:</strong> Latest FB Pixel event: ' . 
                     esc_html($latest['event_name']) . ' for Order #' . esc_html($latest['order_id']) . 
                     ' (' . human_time_diff($latest['timestamp']) . ' ago)</p></div>';
            }
        }
    }
}

/**
 * Add Facebook Pixel meta box to order edit page
 */
function ecomdrive_add_fb_pixel_meta_box() {
    $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') && 
              wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
              ? 'woocommerce_page_wc-orders'
              : 'shop_order';
    
    add_meta_box(
        'ecomdrive_fb_pixel_events',
        'Order Flow Tracking Events',
        'ecomdrive_render_fb_pixel_meta_box',
        $screen,
        'side',
        'default'
    );
}

/**
 * Render Facebook Pixel meta box content
 */
function ecomdrive_render_fb_pixel_meta_box($post_or_order) {
    // Get order object
    $order = ($post_or_order instanceof WP_Post) ? wc_get_order($post_or_order->ID) : $post_or_order;
    if (!$order) {
        echo '<p>Unable to load order data.</p>';
        return;
    }
    
    // Get last event data
    $last_event = $order->get_meta('_fb_pixel_last_event');
    $tracked_events = $order->get_meta('_fb_pixel_tracked_events', true);
    
    echo '<div style="margin: 10px 0;">';
    
    // Show last event
    if ($last_event && is_array($last_event)) {
        echo '<p><strong>Last Event:</strong></p>';
        echo '<ul style="margin: 5px 0; font-size: 12px;">';
        echo '<li>Event: ' . esc_html($last_event['event_name']) . '</li>';
        echo '<li>Time: ' . date('Y-m-d H:i:s', $last_event['timestamp']) . '</li>';
        echo '<li>Status: ' . ($last_event['success'] ? '✅ Success' : '❌ Failed') . '</li>';
        echo '</ul>';
    } else {
        echo '<p style="color: #666; font-style: italic;">No events tracked yet.</p>';
    }
    
    // Show tracked events count
    if (is_array($tracked_events) && !empty($tracked_events)) {
        echo '<hr style="margin: 10px 0;">';
        echo '<p style="font-size: 12px;"><strong>Event History:</strong> ' . count($tracked_events) . ' events tracked</p>';
    }
    
    // Add manual tracking button
    $current_status = $order->get_status();
    echo '<hr style="margin: 10px 0;">';
    echo '<p><button type="button" class="button" onclick="ecomdrive_manual_track_order(' . $order->get_id() . ')">Manually Send Event</button></p>';
    echo '<p style="font-size: 11px; color: #666;">Current status: ' . $current_status . '</p>';
    
    echo '</div>';
    
    // Add JavaScript for manual tracking
    ?>
    <script type="text/javascript">
    function ecomdrive_manual_track_order(orderId) {
        if (confirm('Send an event for the current order status?')) {
            // In a real implementation, this would make an AJAX call
            alert('Manual event functionality would be implemented here for Order #' + orderId);
        }
    }
    </script>
    <?php
}

/**
 * Enqueue admin scripts and styles
 */
function ecomdrive_admin_scripts($hook) {
    if ('plugins.php' !== $hook) {
        return;
    }
    
    wp_enqueue_script('jquery');
    wp_add_inline_script('jquery', '
        jQuery(document).ready(function($) {
            $("body").append(`
                <div id="ecomdrive-deactivation-dialog" style="display: none;">
                    <div class="ecomdrive-dialog-content">
                        <h2>Deactivate Ecomdrive</h2>
                        <p>Would you like to delete all plugin data from the database?</p>
                        <p class="description">This will permanently delete all settings and configurations.</p>
                        <form method="post" action="">
                            <label>
                                <input type="checkbox" name="ecomdrive_delete_data" value="1">
                                Yes, delete all plugin data
                            </label>
                            <div class="button-group">
                                <button type="button" class="button button-secondary cancel-button">Cancel</button>
                                <button type="submit" class="button button-primary">Proceed with Deactivation</button>
                            </div>
                        </form>
                    </div>
                </div>
            `);

            var deactivateUrl = $("tr[data-plugin=\'ecomdrive/ecomdrive.php\'] .deactivate a").attr("href");

            $("tr[data-plugin=\'ecomdrive/ecomdrive.php\'] .deactivate a").click(function(e) {
                e.preventDefault();
                $("#ecomdrive-deactivation-dialog").show();
            });

            $("#ecomdrive-deactivation-dialog .cancel-button").click(function() {
                $("#ecomdrive-deactivation-dialog").hide();
            });

            $("#ecomdrive-deactivation-dialog").click(function(e) {
                if (e.target.id === "ecomdrive-deactivation-dialog") {
                    $(this).hide();
                }
            });

            $("#ecomdrive-deactivation-dialog form").submit(function(e) {
                e.preventDefault();
                var deleteData = $("input[name=\'ecomdrive_delete_data\']").is(":checked");
                window.location.href = deactivateUrl + "&ecomdrive_delete_data=" + (deleteData ? "1" : "0");
            });
        });
    ');

    wp_add_inline_style('admin-bar', '
        #ecomdrive-deactivation-dialog {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999999;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .ecomdrive-dialog-content {
            background: #fff;
            padding: 30px;
            border-radius: 8px;
            max-width: 400px;
            width: 100%;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
        }
        .ecomdrive-dialog-content h2 {
            margin-top: 0;
            margin-bottom: 15px;
            color: #23282d;
        }
        .ecomdrive-dialog-content .button-group {
            margin-top: 20px;
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        .ecomdrive-dialog-content label {
            display: block;
            margin: 15px 0;
            color: #23282d;
        }
        .ecomdrive-dialog-content .description {
            color: #666;
            font-style: italic;
        }
    ');
}
add_action('admin_enqueue_scripts', 'ecomdrive_admin_scripts');

/**
 * Handle plugin deactivation
 */
function ecomdrive_deactivate() {
    if (isset($_GET['ecomdrive_delete_data']) && $_GET['ecomdrive_delete_data'] === '1') {
        // List of all options created by the plugin
        $options = array(
            'ecomdrive_api_key',
            'failed_track',
            'callback_url',
            'check_duplicate',
            'ecomdrive_mobile_number',
            'ecomdrive_messageurl',
            'ecomdrive_whatsapp_number',
            'enable_checkout_otp',
            'hide_amounts_until_mobile',
            'enable_autofill_detection',
            'ecomdrive_error_title',
            'ecomdrive_error_message',
            'ecomdrive_help_text',
            'ecomdrive_otp_modal_title',
            'ecomdrive_otp_modal_description',
            'otp_verification_mode',
            'enable_fb_pixel_tracking',
            'fb_pixel_id',
            'fb_pixel_access_token'
        );
        
        // Delete all options
        foreach ($options as $option) {
            if (get_option($option) !== false) {
                delete_option($option);
            }
        }
    }
}
register_deactivation_hook(__FILE__, 'ecomdrive_deactivate');
