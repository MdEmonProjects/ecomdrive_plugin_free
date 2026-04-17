<?php
/**
 * Ecomdrive API Handler Class
 */
class Ecomdrive_API {
    private $api_base_url;

    public function __construct() {
        $this->api_base_url = 'https://wazihashop.com/api/';
    }

    /**
     * Get the configured external API base URL for plugin callbacks
     * Returns the hardcoded Wazih Shop API endpoint.
     */
    public function get_remote_api_base_url() {
        return 'https://wazihashop.com/api';
    }

    /**
     * Get client IP address
     */
    public function get_client_ip() {
        $ip_address = null;
        if (isset($_SERVER['HTTP_CLIENT_IP'])) {
            $ip_address = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip_list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip_address = ($ip_list[0] ?? null) ? trim($ip_list[0]) : null;
        } elseif (isset($_SERVER['REMOTE_ADDR'])) {
            $ip_address = $_SERVER['REMOTE_ADDR'];
        }
        return $ip_address;
    }

    /**
     * Get cart items formatted for API
     */
    public function get_cart_items() {
        // Ensure WooCommerce is active, WC() is available, and the cart object is accessible
        if (
            !function_exists('WC')
            || !class_exists('WooCommerce')
            || !WC()
            || !isset(WC()->cart)
            || !WC()->cart
        ) {
            return array();
        }

        $cart = WC()->cart->get_cart();
        $cart_items = array();

        foreach ($cart as $cart_item_key => $cart_item) {
            $product = $cart_item['data'];
            $attributes = array();

            try {
                if ($product && $product->is_type('variation')) {
                    $variation_attributes = $product->get_variation_attributes();
                    foreach ($variation_attributes as $attribute_name => $attribute_value) {
                        $formatted_name = wc_attribute_label(str_replace('attribute_', '', $attribute_name));
                        $formatted_value = get_term_by('slug', $attribute_value, $attribute_name);
                        if ($formatted_value) {
                            $attributes[] = esc_html($formatted_name) . ':' . esc_html($formatted_value->name);
                        } else {
                            $attributes[] = esc_html($formatted_name) . ':' . esc_html($attribute_value);
                        }
                    }
                }
            } catch (Exception $e) {
                // Silently handle error
            }

            $cart_items[] = [
                'product_title' => $product ? $product->get_name() : '',
                'product_type' => ($product && $product->is_type('variation')) ? 'Variable' : 'Simple',
                'product_sku' => $product ? $product->get_sku() : '',
                'product_id' => $product ? $product->get_id() : '',
                'attributes' => $attributes,
                'quantity' => $cart_item['quantity'],
                'selling_price' => $product ? $product->get_price() : ''
            ];
        }

        return $cart_items;
    }

    /**
     * Get configuration for JavaScript
     * Provides configuration for frontend order tracking
     */
    public function get_js_config() {
        $api_endpoint = $this->get_remote_api_base_url();
        
        // Initialize base config
        $base_config = array(
            'apiEndpoint' => $api_endpoint,
            'apiKey' => 'direct', // Mock value for backward compatibility with JavaScript
            'callbackUrl' => $api_endpoint, // For backward compatibility - will be used but without Auth header
            'userIp' => $this->get_client_ip(),
            'userAgent' => isset($_SERVER["HTTP_USER_AGENT"]) ? $_SERVER["HTTP_USER_AGENT"] : "",
            'sourceWeb' => get_site_url(),
            'checkDuplicate' => get_option('check_duplicate')
        );

        // Only add cart items if we're in a frontend context
        if (function_exists('WC') && !is_admin()) {
            $base_config['productDatas'] = $this->get_cart_items();
        } else {
            $base_config['productDatas'] = array();
        }

        return $base_config;
    }
}
