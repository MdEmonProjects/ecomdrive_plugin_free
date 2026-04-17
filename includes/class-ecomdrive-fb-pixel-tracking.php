<?php
/**
 * Ecomdrive Order Flow Tracking Class
 * 
 * Handles order flow tracking for WooCommerce orders using Facebook Pixel
 */
class Ecomdrive_FB_Pixel_Tracking {
    private static $instance = null;
    private $pixel_id;
    private $access_token;
    private $api_version;

    /**
     * Initialize the class
     */
    protected function __construct() {
        $this->pixel_id = get_option('fb_pixel_id');
        $this->access_token = get_option('fb_pixel_access_token');
        $this->api_version = 'v22.0'; // Using latest API version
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
     * Check if Order Flow Tracking is enabled
     */
    public static function is_fb_pixel_enabled() {
        $enabled = get_option('enable_fb_pixel_tracking', 'No');
        $pixel_id = get_option('fb_pixel_id');
        $access_token = get_option('fb_pixel_access_token');
        
        return $enabled === 'Yes' && !empty($pixel_id) && !empty($access_token);
    }

    /**
     * Save Facebook Pixel data to order
     */
    public function save_fb_pixel_data_to_order($order, $data) {
        if (isset($_POST['fbp'])) {
            $order->update_meta_data('fbp', sanitize_text_field($_POST['fbp']));
        }
        if (isset($_POST['fbc'])) {
            $order->update_meta_data('fbc', sanitize_text_field($_POST['fbc']));
        }
    }

    /**
     * Track order updates (handles REST API and programmatic updates)
     */
    public function track_order_update($order_id, $order) {
        // Only track if FB Pixel is enabled
        if (!self::is_fb_pixel_enabled()) {
            return;
        }
        
        // Check if this is a REST API request
        if (defined('REST_REQUEST') && REST_REQUEST) {
            error_log('Facebook Pixel: Order updated via REST API - ID: ' . $order_id);
        }
        
        // Get fresh order object to ensure latest data
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        
        // Check if status actually changed by comparing with stored status
        $last_tracked_status = $order->get_meta('_fb_pixel_last_tracked_status');
        $current_status = $order->get_status();
        
        if ($last_tracked_status !== $current_status) {
            // Status has changed, track it
            $this->track_order_status_change($order_id, $last_tracked_status, $current_status);
            
            // Update the tracked status using direct meta update
            update_post_meta($order_id, '_fb_pixel_last_tracked_status', $current_status);
        }
    }

    /**
     * Track order status changes
     */
    public function track_order_status_change($order_id, $old_status, $new_status) {
        // Only track if FB Pixel is enabled
        if (!self::is_fb_pixel_enabled()) {
            return;
        }
        
        // No delay needed for modern HPOS implementations
        
        // Get fresh order object
        $order = wc_get_order($order_id);
        if (!$order) {
            error_log('Facebook Pixel: Failed to get order object for ID: ' . $order_id);
            return;
        }
        
        // Verify the status actually changed to what we expect
        if ($order->get_status() !== $new_status) {
            error_log('Facebook Pixel: Order status mismatch. Expected: ' . $new_status . ', Actual: ' . $order->get_status());
            return;
        }
        
        // Check for duplicate tracking prevention
        $event_key = 'fb_pixel_tracked_' . $new_status . '_' . time();
        $tracked_events = $order->get_meta('_fb_pixel_tracked_events', true);
        if (!is_array($tracked_events)) {
            $tracked_events = array();
        }
        
        // Check if we've tracked this status change in the last 5 minutes
        $five_minutes_ago = time() - 300;
        foreach ($tracked_events as $key => $timestamp) {
            if (strpos($key, 'fb_pixel_tracked_' . $new_status) === 0 && $timestamp > $five_minutes_ago) {
                error_log('Facebook Pixel: Duplicate event prevented for status: ' . $new_status);
                return;
            }
        }

        // Map status changes to custom events
        $event_name = $this->get_custom_event_name($new_status);
        
        if ($event_name) {
            // Schedule async event processing to avoid blocking
            wp_schedule_single_event(time(), 'ecomdrive_send_fb_event_async', array($order_id, $event_name));
            
            // Mark event as scheduled
            $tracked_events[$event_key] = time();
            // Keep only last 10 events
            $tracked_events = array_slice($tracked_events, -10, 10, true);
            
            // Use direct meta update to avoid full order save
            update_post_meta($order_id, '_fb_pixel_tracked_events', $tracked_events);
        }
    }

    /**
     * Get custom event name based on order status
     */
    private function get_custom_event_name($new_status) {
        $event_map = array(
            'delivered' => 'Delivered',
            'refunded' => 'Refund',
            'cancelled' => 'Cancelled',
            'failed' => 'Cancelled',
            'fraud' => 'Fraud',
            'return-delivery' => 'ReturnWithDeliveryCharge',
            'return-no-delivery' => 'ReturnWithoutDeliveryCharge',
            'inc-complete' => 'Purchase' // Standard Purchase event
        );
        
        return isset($event_map[$new_status]) ? $event_map[$new_status] : null;
    }

    /**
     * Send custom event to Facebook
     */
    private function send_custom_event_to_facebook($order, $event_name) {
        $url = "https://graph.facebook.com/{$this->api_version}/{$this->pixel_id}/events";
        
        $event_data = $this->prepare_event_data($order, $event_name);
        
        // Validate event data before sending
        $validation = $this->validate_event_data($event_data);
        if (!$validation['valid']) {
            error_log('Facebook Pixel: Event validation failed - ' . $validation['error']);
            $this->store_event_result($order->get_id(), $event_name, false, 'Event validation failed: ' . $validation['error']);
            return false;
        }
        
        $payload = array(
            'data' => array($event_data),
            'access_token' => $this->access_token
        );
        
        // Log the full payload only when debugging is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Facebook Pixel API Request URL: ' . $url);
            error_log('Facebook Pixel API Request Payload: ' . json_encode($payload, JSON_PRETTY_PRINT));
        }
        
        $response = wp_remote_post($url, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode($payload),
            'timeout' => 20
        ));
        
        // Enhanced error handling and logging
        if (is_wp_error($response)) {
            $error_message = 'Facebook Pixel API Error: ' . $response->get_error_message();
            error_log($error_message);
            $this->store_event_result($order->get_id(), $event_name, false, $error_message);
            return false;
        } else {
            $body = wp_remote_retrieve_body($response);
            $response_code = wp_remote_retrieve_response_code($response);
            $decoded = json_decode($body, true);
            
            if ($response_code === 200) {
                $success_message = 'Event "' . $event_name . '" sent successfully for Order #' . $order->get_id();
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('Facebook Pixel API Success: ' . $success_message);
                }
                $this->store_event_result($order->get_id(), $event_name, true, $success_message);
                
                // Update order meta with last successful event using direct meta update
                update_post_meta($order->get_id(), '_fb_pixel_last_event', array(
                    'event_name' => $event_name,
                    'timestamp' => time(),
                    'success' => true
                ));
                
                return true;
            } else {
                $error_details = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'Unknown error';
                $error_message = 'Failed to send event "' . $event_name . '" for Order #' . $order->get_id() . ': ' . $error_details;
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('Facebook Pixel API Failed: HTTP ' . $response_code . ' - ' . $body);
                }
                $this->store_event_result($order->get_id(), $event_name, false, $error_message);
                return false;
            }
        }
    }

    /**
     * Prepare event data for Facebook API
     */
    private function prepare_event_data($order, $event_name) {
        // Get the actual order status for event_id
        $order_status = $order->get_status();
        
        // Get enhanced tracking data for all orders
        $enhanced_data = $this->get_enhanced_tracking_data($order);
        
        $event_data = array(
            'event_name' => $event_name,
            'event_time' => time(),
            'event_id' => 'order_' . $order->get_id() . '_status_' . $order_status,
            'action_source' => 'website', // REQUIRED field
            'event_source_url' => $order->get_checkout_order_received_url() ?: wc_get_checkout_url(), // REQUIRED field - use order URL if available
            'user_data' => $this->prepare_user_data($order),
            'custom_data' => $this->prepare_custom_data($order),
            'data_processing_options' => array() // Empty array for automatic geolocation
        );
        
        // Add additional tracking parameters if available
        if ($enhanced_data) {
            // Add Facebook campaign parameters to custom_data
            if (!empty($enhanced_data['campaign_id'])) {
                $event_data['custom_data']['fb_campaign_id'] = $enhanced_data['campaign_id'];
            }
            if (!empty($enhanced_data['campaign_name'])) {
                $event_data['custom_data']['fb_campaign_name'] = $enhanced_data['campaign_name'];
            }
            if (!empty($enhanced_data['adset_id'])) {
                $event_data['custom_data']['fb_adset_id'] = $enhanced_data['adset_id'];
            }
            if (!empty($enhanced_data['adset_name'])) {
                $event_data['custom_data']['fb_adset_name'] = $enhanced_data['adset_name'];
            }
            if (!empty($enhanced_data['ad_id'])) {
                $event_data['custom_data']['fb_ad_id'] = $enhanced_data['ad_id'];
            }
            if (!empty($enhanced_data['ad_name'])) {
                $event_data['custom_data']['fb_ad_name'] = $enhanced_data['ad_name'];
            }
            if (!empty($enhanced_data['placement'])) {
                $event_data['custom_data']['fb_placement'] = $enhanced_data['placement'];
            }
            if (!empty($enhanced_data['site_source'])) {
                $event_data['custom_data']['fb_site_source'] = $enhanced_data['site_source'];
            }
            
            // Add landing page and referrer
            if (!empty($enhanced_data['landing_page'])) {
                $event_data['custom_data']['landing_page'] = $enhanced_data['landing_page'];
            }
            if (!empty($enhanced_data['referrer'])) {
                $event_data['custom_data']['referrer'] = $enhanced_data['referrer'];
            }
            
            // Add Google tracking if available
            if (!empty($enhanced_data['gclid'])) {
                $event_data['custom_data']['gclid'] = $enhanced_data['gclid'];
            }
            
            // If we have the original event source URL from tracking, use it
            if (!empty($enhanced_data['landing_page'])) {
                $event_data['event_source_url'] = $enhanced_data['landing_page'];
            }
        }
        
        return $event_data;
    }

    /**
     * Prepare user data (hashed according to Facebook requirements)
     */
    private function prepare_user_data($order) {
        $user_data = array();
        
        // Email (hashed)
        $email = $order->get_billing_email();
        if ($email) {
            $user_data['em'] = hash('sha256', strtolower(trim($email)));
        }
        
        // Phone (hashed)
        $phone = $order->get_billing_phone();
        if ($phone) {
            // Remove all non-numeric characters
            $phone = preg_replace('/[^0-9]/', '', $phone);
            $user_data['ph'] = hash('sha256', $phone);
        }
        
        // First name (hashed)
        $first_name = $order->get_billing_first_name();
        if ($first_name) {
            $user_data['fn'] = hash('sha256', strtolower(trim($first_name)));
        }
        
        // Last name (hashed)
        $last_name = $order->get_billing_last_name();
        if ($last_name) {
            $user_data['ln'] = hash('sha256', strtolower(trim($last_name)));
        }
        
        // City (hashed)
        $city = $order->get_billing_city();
        if ($city) {
            $user_data['ct'] = hash('sha256', strtolower(trim($city)));
        }
        
        // State (hashed)
        $state = $order->get_billing_state();
        if ($state) {
            $user_data['st'] = hash('sha256', strtolower(trim($state)));
        }
        
        // Zip code (hashed)
        $zip = $order->get_billing_postcode();
        if ($zip) {
            $user_data['zp'] = hash('sha256', trim($zip));
        }
        
        // Country (hashed per Facebook's updated requirements)
        $country = $order->get_billing_country();
        if ($country) {
            $user_data['country'] = hash('sha256', strtolower(trim($country)));
        }
        
        // External ID (hashed user ID for logged-in users)
        $user_id = $order->get_user_id();
        if ($user_id > 0) {
            $user_data['external_id'] = hash('sha256', $user_id);
        }
        
        // Client IP address
        $ip = $order->get_customer_ip_address();
        if ($ip) {
            $user_data['client_ip_address'] = $ip;
        }
        
        // User agent - REQUIRED field for web events
        $user_agent = $order->get_customer_user_agent();
        if (empty($user_agent)) {
            // Fallback to current request user agent or a default one
            $user_agent = !empty($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
        }
        $user_data['client_user_agent'] = $user_agent;
        
        // First check for ecomdrive_fb_cookie (our own saved data)
        $ecomdrive_fb_cookie = $order->get_meta('ecomdrive_fb_cookie');
        if ($ecomdrive_fb_cookie && is_array($ecomdrive_fb_cookie)) {
            // Extract fbp from ecomdrive_fb_cookie
            if (!empty($ecomdrive_fb_cookie['fbp'])) {
                $user_data['fbp'] = $ecomdrive_fb_cookie['fbp'];
            }
            // Extract fbc from ecomdrive_fb_cookie
            if (!empty($ecomdrive_fb_cookie['fbc'])) {
                $user_data['fbc'] = $ecomdrive_fb_cookie['fbc'];
            }
        }
        
        // Then check for pys_fb_cookie if ecomdrive data not found
        if (empty($user_data['fbp']) || empty($user_data['fbc'])) {
            $pys_fb_cookie = $order->get_meta('pys_fb_cookie');
            if ($pys_fb_cookie && is_array($pys_fb_cookie)) {
                // Extract fbp from pys_fb_cookie
                if (!empty($pys_fb_cookie['fbp']) && empty($user_data['fbp'])) {
                    $user_data['fbp'] = $pys_fb_cookie['fbp'];
                }
                // Extract fbc from pys_fb_cookie
                if (!empty($pys_fb_cookie['fbc']) && empty($user_data['fbc'])) {
                    $user_data['fbc'] = $pys_fb_cookie['fbc'];
                }
            }
        }
        
        // Finally fallback to individual meta keys
        if (empty($user_data['fbp']) || empty($user_data['fbc'])) {
            // Facebook browser ID (fbp)
            if (empty($user_data['fbp'])) {
                $fbp = $order->get_meta('fbp');
                if ($fbp) {
                    $user_data['fbp'] = $fbp;
                }
            }
            
            // Facebook click ID (fbc)
            if (empty($user_data['fbc'])) {
                $fbc = $order->get_meta('fbc');
                if ($fbc) {
                    $user_data['fbc'] = $fbc;
                }
            }
        }
        
        // Extract enhanced tracking data for all orders to ensure proper attribution
        $enhanced_tracking_data = $this->get_enhanced_tracking_data($order);
        
        if ($enhanced_tracking_data) {
            // Add Facebook tracking parameters if not already present
            if (!empty($enhanced_tracking_data['fbclid']) && empty($user_data['fbc'])) {
                // Generate fbc from fbclid if not already present
                $user_data['fbc'] = 'fb.1.' . time() . '.' . $enhanced_tracking_data['fbclid'];
            }
            if (!empty($enhanced_tracking_data['fbp']) && empty($user_data['fbp'])) {
                $user_data['fbp'] = $enhanced_tracking_data['fbp'];
            }
            if (!empty($enhanced_tracking_data['fbc']) && empty($user_data['fbc'])) {
                $user_data['fbc'] = $enhanced_tracking_data['fbc'];
            }
            
            // Add customer email if available and not already set
            if (!empty($enhanced_tracking_data['customer_email']) && empty($user_data['em'])) {
                $user_data['em'] = hash('sha256', strtolower(trim($enhanced_tracking_data['customer_email'])));
            }
            
            // Add customer phone if available and not already set
            if (!empty($enhanced_tracking_data['customer_phone']) && empty($user_data['ph'])) {
                $clean_phone = preg_replace('/[^0-9]/', '', $enhanced_tracking_data['customer_phone']);
                $user_data['ph'] = hash('sha256', $clean_phone);
            }
        }
        
        // Date of birth (if available from user meta)
        if ($user_id > 0) {
            $dob = get_user_meta($user_id, 'date_of_birth', true);
            if ($dob) {
                $user_data['db'] = hash('sha256', $dob);
            }
            
            // Gender (if available from user meta)
            $gender = get_user_meta($user_id, 'billing_gender', true);
            if (!$gender) {
                $gender = get_user_meta($user_id, 'gender', true);
            }
            if ($gender) {
                // Normalize gender to single character as per Facebook requirements
                $gender = strtolower(substr($gender, 0, 1)); // m or f
                $user_data['ge'] = hash('sha256', $gender);
            }
        }
        
        return $user_data;
    }

    /**
     * Get enhanced tracking data from order meta
     */
    private function get_enhanced_tracking_data($order) {
        // First, try to get ecomdrive tracking data (our own saved data)
        $tracking_data_json = $order->get_meta('ecomdrive_tracking_data');
        
        if ($tracking_data_json) {
            // If it's already an array, return it
            if (is_array($tracking_data_json)) {
                return $tracking_data_json;
            }
            
            // If it's a JSON string, decode it
            if (is_string($tracking_data_json)) {
                $decoded = json_decode($tracking_data_json, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        
        // If no ecomdrive_tracking_data, build from available metadata
        $enhanced_data = array();
        
        // First check for ecomdrive_enrich_data
        $ecomdrive_enrich_data = $order->get_meta('ecomdrive_enrich_data');
        if ($ecomdrive_enrich_data && is_array($ecomdrive_enrich_data)) {
            // Extract landing page
            if (!empty($ecomdrive_enrich_data['ecomdrive_landing'])) {
                $enhanced_data['landing_page'] = $ecomdrive_enrich_data['ecomdrive_landing'];
            }
            
            // Extract source
            if (!empty($ecomdrive_enrich_data['ecomdrive_source'])) {
                $enhanced_data['referrer'] = $ecomdrive_enrich_data['ecomdrive_source'];
            }
            
            // Parse UTM parameters from the string format
            if (!empty($ecomdrive_enrich_data['ecomdrive_utm'])) {
                $utm_string = $ecomdrive_enrich_data['ecomdrive_utm'];
                // Parse format: "utm_source:value|utm_medium:value|..."
                $utm_pairs = explode('|', $utm_string);
                foreach ($utm_pairs as $pair) {
                    $parts = explode(':', $pair);
                    if (count($parts) == 2 && $parts[1] !== 'undefined') {
                        $enhanced_data[$parts[0]] = $parts[1];
                    }
                }
            }
            
            // Parse UTM IDs (fbadid, gadid, etc.)
            if (!empty($ecomdrive_enrich_data['ecomdrive_utm_id'])) {
                $utm_id_string = $ecomdrive_enrich_data['ecomdrive_utm_id'];
                $id_pairs = explode('|', $utm_id_string);
                foreach ($id_pairs as $pair) {
                    $parts = explode(':', $pair);
                    if (count($parts) == 2 && $parts[1] !== 'undefined') {
                        // Map fbadid to campaign_id for consistency
                        if ($parts[0] === 'fbadid') {
                            $enhanced_data['campaign_id'] = $parts[1];
                        } elseif ($parts[0] === 'gadid') {
                            $enhanced_data['gclid'] = $parts[1];
                        }
                    }
                }
            }
        }
        
        // Then check for pys_enrich_data if ecomdrive data not found
        $pys_enrich_data = $order->get_meta('pys_enrich_data');
        if ($pys_enrich_data && is_array($pys_enrich_data) && empty($enhanced_data)) {
            // Extract landing page
            if (!empty($pys_enrich_data['pys_landing'])) {
                $enhanced_data['landing_page'] = $pys_enrich_data['pys_landing'];
            }
            
            // Extract source
            if (!empty($pys_enrich_data['pys_source'])) {
                $enhanced_data['referrer'] = $pys_enrich_data['pys_source'];
            }
            
            // Parse UTM parameters from the string format
            if (!empty($pys_enrich_data['pys_utm'])) {
                $utm_string = $pys_enrich_data['pys_utm'];
                // Parse format: "utm_source:value|utm_medium:value|..."
                $utm_pairs = explode('|', $utm_string);
                foreach ($utm_pairs as $pair) {
                    $parts = explode(':', $pair);
                    if (count($parts) == 2 && $parts[1] !== 'undefined') {
                        $enhanced_data[$parts[0]] = $parts[1];
                    }
                }
            }
            
            // Parse UTM IDs (fbadid, gadid, etc.)
            if (!empty($pys_enrich_data['pys_utm_id'])) {
                $utm_id_string = $pys_enrich_data['pys_utm_id'];
                $id_pairs = explode('|', $utm_id_string);
                foreach ($id_pairs as $pair) {
                    $parts = explode(':', $pair);
                    if (count($parts) == 2 && $parts[1] !== 'undefined') {
                        // Map fbadid to campaign_id for consistency
                        if ($parts[0] === 'fbadid') {
                            $enhanced_data['campaign_id'] = $parts[1];
                        } elseif ($parts[0] === 'gadid') {
                            $enhanced_data['gclid'] = $parts[1];
                        }
                    }
                }
            }
        }
        
        // First check for ecomdrive_fb_cookie data
        $ecomdrive_fb_cookie = $order->get_meta('ecomdrive_fb_cookie');
        if ($ecomdrive_fb_cookie && is_array($ecomdrive_fb_cookie)) {
            if (!empty($ecomdrive_fb_cookie['fbp'])) {
                $enhanced_data['fbp'] = $ecomdrive_fb_cookie['fbp'];
            }
            if (!empty($ecomdrive_fb_cookie['fbc'])) {
                $enhanced_data['fbc'] = $ecomdrive_fb_cookie['fbc'];
                // Extract fbclid from fbc if present (format: fb.1.timestamp.fbclid)
                $fbc_parts = explode('.', $ecomdrive_fb_cookie['fbc']);
                if (count($fbc_parts) >= 4) {
                    $enhanced_data['fbclid'] = $fbc_parts[3];
                }
            }
        }
        
        // Then check pys_fb_cookie data if ecomdrive data not found
        if (empty($enhanced_data['fbp']) || empty($enhanced_data['fbc'])) {
            $pys_fb_cookie = $order->get_meta('pys_fb_cookie');
            if ($pys_fb_cookie && is_array($pys_fb_cookie)) {
                if (!empty($pys_fb_cookie['fbp']) && empty($enhanced_data['fbp'])) {
                    $enhanced_data['fbp'] = $pys_fb_cookie['fbp'];
                }
                if (!empty($pys_fb_cookie['fbc']) && empty($enhanced_data['fbc'])) {
                    $enhanced_data['fbc'] = $pys_fb_cookie['fbc'];
                    // Extract fbclid from fbc if present (format: fb.1.timestamp.fbclid)
                    $fbc_parts = explode('.', $pys_fb_cookie['fbc']);
                    if (count($fbc_parts) >= 4 && empty($enhanced_data['fbclid'])) {
                        $enhanced_data['fbclid'] = $fbc_parts[3];
                    }
                }
            }
        }
        
        // Get WooCommerce attribution data
        $wc_utm_source = $order->get_meta('_wc_order_attribution_utm_source');
        if ($wc_utm_source && $wc_utm_source !== '(direct)') {
            $enhanced_data['utm_source'] = $wc_utm_source;
        }
        
        $session_entry = $order->get_meta('_wc_order_attribution_session_entry');
        if ($session_entry && empty($enhanced_data['landing_page'])) {
            $enhanced_data['landing_page'] = $session_entry;
        }
        
        // Add order details
        $enhanced_data['order_total'] = $order->get_total();
        $enhanced_data['order_currency'] = $order->get_currency();
        $enhanced_data['customer_email'] = $order->get_billing_email();
        $enhanced_data['customer_phone'] = $order->get_billing_phone();
        
        return !empty($enhanced_data) ? $enhanced_data : null;
    }
    
    /**
     * Prepare custom data for the event
     */
    private function prepare_custom_data($order) {
        // Get enhanced tracking data for all orders
        $enhanced_data = $this->get_enhanced_tracking_data($order);
        
        // Get contents - use enhanced product data if available
        $contents = $this->get_order_contents($order);
        
        // If we have enhanced product data, use it for more accurate information
        $enhanced_products_json = $order->get_meta('ecomdrive_products');
        if ($enhanced_products_json) {
            $enhanced_products = is_string($enhanced_products_json) ? json_decode($enhanced_products_json, true) : $enhanced_products_json;
            if (is_array($enhanced_products) && !empty($enhanced_products)) {
                $contents = array();
                foreach ($enhanced_products as $product) {
                    $contents[] = array(
                        'id' => strval($product['sku'] ?? 'unknown'), // Use SKU as ID
                        'quantity' => intval($product['quantity'] ?? 1),
                        'item_price' => round(floatval($product['price'] ?? 0), 2),
                        'title' => $product['name'] ?? ''
                    );
                }
            }
        }
        
        // Extract content IDs from contents
        $content_ids = array();
        $content_names = array();
        foreach ($contents as $content) {
            $content_ids[] = strval($content['id']); // Ensure IDs are strings
            if (!empty($content['title'])) {
                $content_names[] = $content['title'];
            }
        }
        
        // Use enhanced data for value if available
        $order_value = $order->get_total();
        if ($enhanced_data && isset($enhanced_data['order_total'])) {
            $order_value = floatval($enhanced_data['order_total']);
        }
        
        // Get currency - use BDT if specified in enhanced data
        $currency = $order->get_currency();
        if ($enhanced_data && isset($enhanced_data['order_currency'])) {
            $currency = $enhanced_data['order_currency'];
        }
        
        $custom_data = array(
            'currency' => $currency,
            'value' => round(floatval($order_value), 2), // Ensure it's a float with 2 decimal places
            'order_id' => strval($order->get_id()), // Ensure order_id is string
            'content_type' => 'product',
            'contents' => $contents,
            'content_ids' => $content_ids,
            'content_name' => implode(', ', $content_names), // Add product names
            'num_items' => intval($order->get_item_count()) // Ensure it's an integer
        );
        
        // Add enhanced tracking data if available
        if ($enhanced_data) {
            // Add delivery charge if available
            if (isset($enhanced_data['delivery_charge'])) {
                $custom_data['delivery_cost'] = round(floatval($enhanced_data['delivery_charge']), 2);
            }
            
            // Add discount if available
            if (isset($enhanced_data['discount'])) {
                $custom_data['discount'] = round(floatval($enhanced_data['discount']), 2);
            }
            
            // Add subtotal if available
            if (isset($enhanced_data['order_subtotal'])) {
                $custom_data['subtotal'] = round(floatval($enhanced_data['order_subtotal']), 2);
            }
            
            // Add source/medium from UTM parameters
            if (!empty($enhanced_data['utm_source'])) {
                $custom_data['source'] = $enhanced_data['utm_source'];
            }
            if (!empty($enhanced_data['utm_medium'])) {
                $custom_data['medium'] = $enhanced_data['utm_medium'];
            }
            if (!empty($enhanced_data['utm_campaign'])) {
                $custom_data['campaign'] = $enhanced_data['utm_campaign'];
            }
        }
        
        return $custom_data;
    }

    /**
     * Get order contents for Facebook Pixel
     */
    private function get_order_contents($order) {
        $contents = array();
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $contents[] = array(
                    'id' => strval($product->get_id()), // Ensure ID is string
                    'quantity' => intval($item->get_quantity()), // Ensure quantity is integer
                    'item_price' => round(floatval($item->get_total()) / max(1, intval($item->get_quantity())), 2) // Ensure price is float with 2 decimals
                );
            }
        }
        
        return $contents;
    }
    
    /**
     * Check if HPOS (High Performance Order Storage) is enabled
     */
    private function is_hpos_enabled() {
        if (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')) {
            try {
                $controller = wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class);
                return $controller && method_exists($controller, 'custom_orders_table_usage_is_enabled') && $controller->custom_orders_table_usage_is_enabled();
            } catch (Exception $e) {
                error_log('Facebook Pixel: Error checking HPOS status - ' . $e->getMessage());
                return false;
            }
        }
        return false;
    }
    
    /**
     * Store event result for admin notification
     */
    private function store_event_result($order_id, $event_name, $success, $message) {
        // Debug logging
        error_log('Storing FB Pixel event result - Order: ' . $order_id . ', Event: ' . $event_name . ', Success: ' . ($success ? 'YES' : 'NO'));
        
        // Store using multiple methods to ensure notifications work
        $user_id = get_current_user_id();
        
        // Method 1: User-specific transient (for logged-in users)
        if ($user_id > 0) {
            set_transient('fb_pixel_event_result_' . $user_id, array(
                'order_id' => $order_id,
                'event_name' => $event_name,
                'success' => $success,
                'message' => $message,
                'timestamp' => time()
            ), 60);
        }
        
        // Method 2: Order-specific transient (for all cases)
        set_transient('fb_pixel_event_order_' . $order_id, array(
            'event_name' => $event_name,
            'success' => $success,
            'message' => $message,
            'timestamp' => time(),
            'user_id' => $user_id
        ), 300); // Keep for 5 minutes
        
        // Method 3: Global latest event transient
        set_transient('fb_pixel_latest_event', array(
            'order_id' => $order_id,
            'event_name' => $event_name,
            'success' => $success,
            'message' => $message,
            'timestamp' => time()
        ), 60);
        
        // Also store in option for persistent display
        $recent_events = get_option('fb_pixel_recent_events', array());
        array_unshift($recent_events, array(
            'order_id' => $order_id,
            'event_name' => $event_name,
            'success' => $success,
            'message' => $message,
            'timestamp' => time(),
            'user_id' => $user_id
        ));
        // Keep only last 20 events for better debugging
        $recent_events = array_slice($recent_events, 0, 20);
        update_option('fb_pixel_recent_events', $recent_events);
    }
    
    /**
     * Manually track an order (for testing purposes)
     */
    public function manual_track_order($order_id) {
        if (!self::is_fb_pixel_enabled()) {
            return array('success' => false, 'message' => 'Facebook Pixel tracking is not enabled');
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('success' => false, 'message' => 'Order not found');
        }
        
        $status = $order->get_status();
        $event_name = $this->get_custom_event_name($status);
        
        if (!$event_name) {
            return array('success' => false, 'message' => 'No event mapping for status: ' . $status);
        }
        
        $result = $this->send_custom_event_to_facebook($order, $event_name);
        
        return array(
            'success' => $result,
            'message' => $result ? 'Event sent successfully' : 'Failed to send event',
            'event_name' => $event_name,
            'order_status' => $status,
            'order_id' => $order_id,
            'is_hpos_enabled' => $this->is_hpos_enabled()
        );
    }
    
    /**
     * Process Facebook event asynchronously
     */
    public function process_async_fb_event($order_id, $event_name) {
        $order = wc_get_order($order_id);
        if (!$order) {
            error_log('Facebook Pixel Async: Failed to get order object for ID: ' . $order_id);
            return;
        }
        
        // Send the event to Facebook
        $this->send_custom_event_to_facebook($order, $event_name);
    }
    
    /**
     * Validate event data before sending to Facebook
     */
    private function validate_event_data($event_data) {
        $errors = array();
        
        // Check required top-level fields
        $required_fields = array('event_name', 'event_time', 'action_source', 'event_source_url', 'user_data');
        foreach ($required_fields as $field) {
            if (!isset($event_data[$field]) || empty($event_data[$field])) {
                $errors[] = "Missing required field: {$field}";
            }
        }
        
        // Validate user_data has required fields for web events
        if (isset($event_data['user_data'])) {
            if (!isset($event_data['user_data']['client_user_agent']) || empty($event_data['user_data']['client_user_agent'])) {
                $errors[] = "Missing required user_data field: client_user_agent";
            }
        }
        
        // Validate custom_data types
        if (isset($event_data['custom_data'])) {
            if (isset($event_data['custom_data']['value']) && !is_numeric($event_data['custom_data']['value'])) {
                $errors[] = "custom_data.value must be numeric, got: " . gettype($event_data['custom_data']['value']);
            }
            if (isset($event_data['custom_data']['num_items']) && !is_int($event_data['custom_data']['num_items'])) {
                $errors[] = "custom_data.num_items must be integer, got: " . gettype($event_data['custom_data']['num_items']);
            }
        }
        
        // Validate event_time is an integer timestamp
        if (isset($event_data['event_time']) && !is_int($event_data['event_time'])) {
            $errors[] = "event_time must be integer timestamp, got: " . gettype($event_data['event_time']);
        }
        
        return array(
            'valid' => empty($errors),
            'error' => implode(', ', $errors)
        );
    }
    
    /**
     * Test Facebook Pixel configuration
     */
    public static function test_configuration($pixel_id, $access_token) {
        $api_version = 'v22.0';
        $url = "https://graph.facebook.com/{$api_version}/{$pixel_id}/events";
        
        // Prepare test event data with all required fields
        $test_event = array(
            'event_name' => 'TestEvent',
            'event_time' => time(),
            'event_id' => 'test_' . uniqid(),
            'action_source' => 'website', // REQUIRED field
            'event_source_url' => home_url(), // REQUIRED field
            'user_data' => array(
                // Use real user agent or fallback to common one
                'client_user_agent' => !empty($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'client_ip_address' => !empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',
                // Add test email (hashed) for better match quality
                'em' => hash('sha256', strtolower('test@example.com')),
                // Add test external ID
                'external_id' => hash('sha256', 'test_user_' . time()),
                // Add test first name (hashed)
                'fn' => hash('sha256', strtolower('test')),
                // Add test last name (hashed)
                'ln' => hash('sha256', strtolower('user'))
            ),
            'custom_data' => array(
                'test_mode' => true,
                'currency' => get_woocommerce_currency(),
                'value' => 0.01,
                'plugin' => 'ecomdrive',
                'plugin_version' => defined('ECOMDRIVE_VERSION') ? ECOMDRIVE_VERSION : '1.0.0'
            )
        );
        
        $payload = array(
            'data' => array($test_event),
            'access_token' => $access_token
        );
        
        // Send test request
        $response = wp_remote_post($url, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode($payload),
            'timeout' => 10
        ));
        
        // Handle response
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => 'Network error: ' . $response->get_error_message(),
                'error_type' => 'network_error'
            );
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);
        
        if ($response_code === 200) {
            return array(
                'success' => true,
                'message' => 'Configuration validated successfully!',
                'events_received' => isset($decoded['events_received']) ? $decoded['events_received'] : 1
            );
        } else {
            // Parse error message
            $error_message = 'Configuration test failed';
            $error_type = 'unknown';
            
            if (isset($decoded['error'])) {
                $error = $decoded['error'];
                $error_message = isset($error['message']) ? $error['message'] : $error_message;
                
                // Determine error type
                if ($response_code === 400 && strpos($error_message, 'Invalid parameter') !== false) {
                    $error_type = 'invalid_pixel_id';
                    $error_message = 'Invalid Facebook Pixel ID. Please check your pixel ID format.';
                } elseif ($response_code === 401 || strpos($error_message, 'access token') !== false) {
                    $error_type = 'invalid_token';
                    $error_message = 'Invalid access token. Please verify your Facebook access token.';
                } elseif (strpos($error_message, 'permissions') !== false || strpos($error_message, 'OAuthException') !== false) {
                    $error_type = 'permissions';
                    $error_message = 'Invalid access token. Please generate a token from Events Manager → Settings → Set up direct integration → Set up with Dataset Quality API.';
                }
            }
            
            return array(
                'success' => false,
                'message' => $error_message,
                'error_type' => $error_type,
                'response_code' => $response_code,
                'raw_error' => $decoded
            );
        }
    }
}
