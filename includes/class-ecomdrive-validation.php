<?php
/**
 * Ecomdrive Validation Handler Class
 */
class Ecomdrive_Validation {
    private $api;

    // PHP 8.2 declared properties for bot detection
    private $honeypot_triggered = false;
    private $final_risk_score = 0;
    private $captcha_verified = false;

    public function __construct() {
        $this->api = new Ecomdrive_API();
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('woocommerce_checkout_before_customer_details', array($this, 'add_uuid_to_checkout_form'));
        add_action('wp_footer', array($this, 'add_error_modal'));
        add_action('woocommerce_checkout_update_order_meta', array($this, 'save_uuid_to_order'));

        // Save tracking data when order is created
        add_action('woocommerce_checkout_create_order', array($this, 'save_tracking_data_to_order'), 10, 2);

        // Replace existing hooks with woocommerce_new_order
        add_action('woocommerce_new_order', array($this, 'track_order_completion'), 20, 2);

        // Async order tracking handler
        add_action('ecomdrive_process_order_tracking', array($this, 'process_order_tracking_async'), 10, 1);

        // Server-side validation hook
        add_action('woocommerce_after_checkout_validation', array($this, 'validate_phone_server_side'), 10, 2);

        // Turnstile validation hook for Classic checkout (runs before bot risk validation)
        add_action('woocommerce_after_checkout_validation', array($this, 'validate_turnstile_classic'), 12, 2);

        // Turnstile validation hook for Block checkout (Store API)
        add_action('woocommerce_store_api_checkout_update_order_from_request', array($this, 'validate_turnstile_block'), 10, 2);

        // Bot risk validation hook (runs after phone validation)
        add_action('woocommerce_after_checkout_validation', array($this, 'validate_bot_risk'), 15, 2);

        // Add honeypot and math captcha fields
        add_action('woocommerce_checkout_before_customer_details', array($this, 'add_bot_prevention_fields'));

        // Turnstile widget rendering
        add_action('woocommerce_review_order_before_submit', array($this, 'render_turnstile_widget'), 5);

        // Turnstile widget for Block checkout
        add_filter('render_block_woocommerce/checkout-actions-block', array($this, 'render_turnstile_widget_block'), 999);

        // Register Store API extension for Block checkout Turnstile support
        add_action('woocommerce_blocks_loaded', array($this, 'register_turnstile_store_api_extension'));

        // AJAX handlers for OTP verification
        add_action('wp_ajax_ecomdrive_verify_otp', array($this, 'ajax_verify_otp'));
        add_action('wp_ajax_nopriv_ecomdrive_verify_otp', array($this, 'ajax_verify_otp'));

        // Admin order display hooks removed to prevent admin area display
    }

    /**
     * Normalize phone number to match client-side format: 01XXXXXXXXX
     * This ensures token lookup consistency between AJAX and form submission
     *
     * @param string $phone Raw phone number (may include +, 880, spaces, etc.)
     * @return string Normalized phone in 01XXXXXXXXX format
     */
    private function normalize_phone_for_token($phone) {
        // Remove all non-digits (including +)
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Remove 880 prefix if present (Bangladesh country code)
        if (strlen($phone) === 13 && strpos($phone, '880') === 0) {
            $phone = substr($phone, 3);
        }

        // Prepend 0 if 10-digit number starting with 1
        if (strlen($phone) === 10 && $phone[0] === '1') {
            $phone = '0' . $phone;
        }

        return $phone;
    }

    /**
     * AJAX handler: Verify OTP with upstream API and generate token
     * Called from client-side when user enters OTP
     */
    public function ajax_verify_otp() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ecomdrive_otp_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'), 403);
            return;
        }

        $phone = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
        $otp = isset($_POST['otp']) ? sanitize_text_field($_POST['otp']) : '';

        if (empty($phone) || empty($otp)) {
            wp_send_json_error(array('message' => 'Phone and OTP required'), 400);
            return;
        }

        // Normalize phone to 01XXXXXXXXX format (matches client-side sanitization)
        $phone = $this->normalize_phone_for_token($phone);

        // Rate limiting: max 5 attempts per phone per 5 minutes
        $attempt_key = 'ecomdrive_otp_attempts_' . md5($phone);
        $attempts = intval(get_transient($attempt_key));
        if ($attempts >= 5) {
            wp_send_json_error(array('message' => 'Too many OTP attempts. Please try again in a few minutes.'), 429);
            return;
        }

        // Call upstream API to verify OTP
        $api_url = $this->api->get_remote_api_base_url() . 'verify_checkout_otp';

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode(array(
                'phone' => $phone,
                'otp' => $otp
            )),
            'timeout' => 10
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'Failed to verify OTP'), 500);
            return;
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if ($result && isset($result['status']) && $result['status'] === 'success') {
            // Generate verification token
            $token = bin2hex(random_bytes(32));
            $transient_key = 'ecomdrive_otp_' . md5($phone);

            // Store token for 5 minutes
            set_transient($transient_key, $token, 300);
            // Clear attempt counter on success
            delete_transient($attempt_key);

            wp_send_json_success(array(
                'message' => 'OTP verified',
                'token' => $token
            ));
        } else {
            // Increment attempt counter on failure
            $attempts++;
            set_transient($attempt_key, $attempts, 300);
            wp_send_json_error(array('message' => 'Invalid OTP'), 400);
        }
    }

    /**
     * Server-side phone validation (balanced/strict mode enforcement)
     * Prevents all client-side bypasses by enforcing validation at server level
     * NOTE: Runs independently of tracking setting - enforcement mode controls validation
     */
    public function validate_phone_server_side($data, $errors) {
        // Get settings
        $otp_mode = get_option('otp_verification_mode', 'dont_send');
        $enforcement_mode = get_option('validation_enforcement_mode', 'normal');

        // Early exit if OTP disabled
        if ($otp_mode === 'dont_send') {
            return;
        }

        // Get phone number
        $phone = isset($data['billing_phone']) ? sanitize_text_field($data['billing_phone']) : '';
        if (empty($phone) && isset($_POST['billing_phone'])) {
            $phone = sanitize_text_field($_POST['billing_phone']);
        }
        if (empty($phone)) {
            return;
        }
        // Normalize phone to 01XXXXXXXXX format (matches client-side sanitization)
        $phone = $this->normalize_phone_for_token($phone);

        // Check if OTP fields exist (JS validation ran)
        $otp_fields_exist = isset($_POST['ecomdrive_otp_status']) || isset($_POST['ecomdrive_otp_token']);

        // STRICT MODE: Block if OTP fields missing
        if (!$otp_fields_exist) {
            if ($enforcement_mode === 'strict') {
                $errors->add('otp-required', __('OTP verification is required. Please enable JavaScript and try again.', 'ecomdrive'));
                return;
            }
            // Balanced/Normal: Fail-open
            return;
        }

        // Get OTP fields
        $otp_token = isset($_POST['ecomdrive_otp_token']) ? sanitize_text_field($_POST['ecomdrive_otp_token']) : '';
        $otp_status = isset($_POST['ecomdrive_otp_status']) ? sanitize_text_field($_POST['ecomdrive_otp_status']) : '';

        // OTP Mode: always_send
        if ($otp_mode === 'always_send') {
            // STRICT MODE: Block bypassed OTP (network failure bypass)
            if ($enforcement_mode === 'strict' && $otp_status === 'otpBypassed') {
                $errors->add('otp-required', __('OTP verification failed. Please try again.', 'ecomdrive'));
                return;
            }
            if ($otp_status !== 'verified' && $otp_status !== 'otpVerified') {
                $errors->add('otp-required', __('OTP verification is required to place an order.', 'ecomdrive'));
                return;
            }
            if (empty($otp_token)) {
                $errors->add('otp-invalid', __('OTP verification token is missing.', 'ecomdrive'));
                return;
            }
            // Verify token
            $transient_key = 'ecomdrive_otp_' . md5($phone);
            $stored_token = get_transient($transient_key);
            if ($stored_token !== $otp_token) {
                $errors->add('otp-invalid', __('OTP verification token is invalid or expired.', 'ecomdrive'));
                return;
            }
            delete_transient($transient_key);

        // OTP Mode: smart_otp
        } elseif ($otp_mode === 'smart_otp') {
            $smart_otp_result = isset($_POST['ecomdrive_smart_otp_result']) ? sanitize_text_field($_POST['ecomdrive_smart_otp_result']) : '';

            // Block if API said invalid
            if ($smart_otp_result === 'invalid') {
                $errors->add('validation-failed', __('Phone number validation failed.', 'ecomdrive'));
                return;
            }

            // If OTP was needed, verify token
            if ($smart_otp_result === 'needs_otp') {
                // STRICT MODE: Block bypassed OTP when OTP was required
                if ($enforcement_mode === 'strict' && $otp_status === 'otpBypassed') {
                    $errors->add('otp-required', __('OTP verification failed. Please try again.', 'ecomdrive'));
                    return;
                }
                if ($otp_status !== 'verified' && $otp_status !== 'otpVerified') {
                    $errors->add('otp-required', __('OTP verification is required for this order.', 'ecomdrive'));
                    return;
                }
                if (empty($otp_token)) {
                    $errors->add('otp-invalid', __('OTP verification token is missing.', 'ecomdrive'));
                    return;
                }
                $transient_key = 'ecomdrive_otp_' . md5($phone);
                $stored_token = get_transient($transient_key);
                if ($stored_token !== $otp_token) {
                    $errors->add('otp-invalid', __('OTP verification token is invalid or expired.', 'ecomdrive'));
                    return;
                }
                delete_transient($transient_key);
            }
        }
    }

    /**
     * Add bot prevention fields (honeypot and math captcha)
     */
    public function add_bot_prevention_fields() {
        if (!Ecomdrive_Settings::is_bot_detection_enabled()) {
            return;
        }

        // Honeypot field (hidden, should remain empty)
        if (get_option('bot_enable_honeypot', '1') === '1') {
            echo '<div style="position:absolute;left:-9999px;top:-9999px;opacity:0;pointer-events:none;" aria-hidden="true">';
            echo '<input type="text" name="ecomdrive_website_url" value="" tabindex="-1" autocomplete="off">';
            echo '</div>';
        }

        // Hidden inputs for captcha data (populated by JS dialog when threshold met)
        $action = get_option('bot_detection_action', 'flag_only');
        $captcha_threshold = intval(get_option('bot_risk_threshold_captcha', 0));

        if ($action === 'challenge_block' && $captcha_threshold > 0) {
            echo '<input type="hidden" name="ecomdrive_captcha_num1" id="ecomdrive_captcha_num1" value="">';
            echo '<input type="hidden" name="ecomdrive_captcha_num2" id="ecomdrive_captcha_num2" value="">';
            echo '<input type="hidden" name="ecomdrive_captcha_answer" id="ecomdrive_captcha_answer" value="">';
        }
    }

    /**
     * Render Cloudflare Turnstile widget for Classic checkout
     */
    public function render_turnstile_widget() {
        $mode = Ecomdrive_Settings::get_turnstile_mode();

        // Skip if Turnstile is off
        if ($mode === 'off') {
            return;
        }

        // Skip if no credentials
        if (!Ecomdrive_Settings::has_turnstile_credentials()) {
            return;
        }

        $site_key = get_option('ecomdrive_turnstile_site_key', '');
        ?>
        <div id="ecomdrive-turnstile-container" style="margin-bottom: 15px;">
            <div id="ecomdrive-turnstile-widget"></div>
            <input type="hidden" id="ecomdrive-turnstile-token" name="ecomdrive_turnstile_token" value="">
            <noscript>
                <p style="color: #dc3545;">
                    <?php esc_html_e('JavaScript is required for security verification. Please enable JavaScript and refresh the page.', 'ecomdrive'); ?>
                </p>
            </noscript>
        </div>
        <?php
    }

    /**
     * Render Cloudflare Turnstile widget for Block checkout
     *
     * @param string $content The rendered block HTML
     * @return string Modified HTML with Turnstile widget prepended
     */
    public function render_turnstile_widget_block($content) {
        $mode = Ecomdrive_Settings::get_turnstile_mode();

        // Skip if Turnstile is off
        if ($mode === 'off') {
            return $content;
        }

        // Skip if no credentials
        if (!Ecomdrive_Settings::has_turnstile_credentials()) {
            return $content;
        }

        // Duplication guard: Don't inject if already present
        if (strpos($content, 'ecomdrive-turnstile-container') !== false) {
            return $content;
        }

        // Inject widget container before checkout actions
        $widget = '<div id="ecomdrive-turnstile-container" style="margin-bottom: 15px;">';
        $widget .= '<div id="ecomdrive-turnstile-widget"></div>';
        $widget .= '<input type="hidden" id="ecomdrive-turnstile-token" name="ecomdrive_turnstile_token" value="">';
        $widget .= '</div>';

        return $widget . $content;
    }

    /**
     * Register Turnstile extension data for WooCommerce Store API (Block checkout)
     * This is REQUIRED for setExtensionData() to work in Block checkout
     */
    public function register_turnstile_store_api_extension() {
        // Check if Store API function exists
        if (!function_exists('woocommerce_store_api_register_endpoint_data')) {
            return;
        }

        // Skip if Turnstile is not configured
        if (!Ecomdrive_Settings::is_turnstile_enabled() || !Ecomdrive_Settings::has_turnstile_credentials()) {
            return;
        }

        woocommerce_store_api_register_endpoint_data(
            array(
                'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
                'namespace'       => 'ecomdrive-turnstile',
                'data_callback'   => array($this, 'turnstile_extension_data_callback'),
                'schema_callback' => array($this, 'turnstile_extension_schema_callback'),
                'schema_type'     => ARRAY_A,
            )
        );
    }

    /**
     * Data callback for Turnstile Store API extension
     * Returns default/empty data structure
     */
    public function turnstile_extension_data_callback() {
        return array(
            'token' => '',
        );
    }

    /**
     * Schema callback for Turnstile Store API extension
     * Defines the expected data structure
     */
    public function turnstile_extension_schema_callback() {
        return array(
            'token' => array(
                'description' => __('Cloudflare Turnstile verification token', 'ecomdrive'),
                'type'        => 'string',
                'context'     => array('view', 'edit'),
                'readonly'    => false,
            ),
        );
    }

    /**
     * Validate Turnstile token on Classic checkout
     *
     * @param array $data Checkout data
     * @param WP_Error $errors Validation errors
     */
    public function validate_turnstile_classic($data, $errors) {
        $mode = Ecomdrive_Settings::get_turnstile_mode();

        // Skip if Turnstile is off
        if ($mode === 'off') {
            return;
        }

        // Skip if no credentials configured
        if (!Ecomdrive_Settings::has_turnstile_credentials()) {
            return;
        }

        // Get token from POST data (Classic checkout)
        $token = isset($_POST['ecomdrive_turnstile_token'])
            ? sanitize_text_field($_POST['ecomdrive_turnstile_token'])
            : '';

        // Also check cf-turnstile-response (Cloudflare's default field name)
        if (empty($token) && isset($_POST['cf-turnstile-response'])) {
            $token = sanitize_text_field($_POST['cf-turnstile-response']);
        }

        // Validate the token
        $this->process_turnstile_validation($token, $errors);
    }

    /**
     * Validate Turnstile token on Block checkout (Store API)
     *
     * @param \WC_Order $order The order object
     * @param \WP_REST_Request $request The REST request
     */
    public function validate_turnstile_block($order, $request) {
        $mode = Ecomdrive_Settings::get_turnstile_mode();

        // Skip if Turnstile is off
        if ($mode === 'off') {
            return;
        }

        // Skip if no credentials configured
        if (!Ecomdrive_Settings::has_turnstile_credentials()) {
            return;
        }

        // Get token from Store API extension data
        $extensions = $request->get_param('extensions');
        $token = '';

        if (is_array($extensions) && isset($extensions['ecomdrive-turnstile']['token'])) {
            $token = sanitize_text_field($extensions['ecomdrive-turnstile']['token']);
        }

        // Create error handler for Store API
        $errors = new \WP_Error();

        // Validate the token
        $this->process_turnstile_validation($token, $errors);

        // If there are errors, throw RouteException for Store API
        // RouteException is the proper way to halt checkout in Store API
        if ($errors->has_errors()) {
            $error_message = $errors->get_error_message();
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'turnstile_validation_failed',
                $error_message,
                400
            );
        }
    }

    /**
     * Process Turnstile token validation (shared between Classic and Block checkout)
     *
     * @param string $token The Turnstile token
     * @param WP_Error $errors Error collector
     */
    private function process_turnstile_validation($token, $errors) {
        // Handle missing token
        if (empty($token)) {
            $this->handle_turnstile_failure('missing_token', array(), $errors);
            return;
        }

        // Verify token with Cloudflare
        $result = $this->verify_turnstile_token($token);

        if (!$result['success']) {
            $this->handle_turnstile_failure('verification_failed', $result, $errors);
            return;
        }

        // Token valid - store verification status in session
        if (WC()->session) {
            WC()->session->set('ecomdrive_turnstile_verified', true);
            WC()->session->set('ecomdrive_turnstile_timestamp', current_time('mysql'));
        }
    }

    /**
     * Handle Turnstile verification failure based on fallback setting
     *
     * @param string $reason Failure reason code
     * @param array $result Verification result (optional)
     * @param WP_Error $errors WooCommerce validation errors
     */
    private function handle_turnstile_failure($reason, $result = array(), $errors = null) {
        $fallback = get_option('ecomdrive_turnstile_fallback', 'block');
        $mode = Ecomdrive_Settings::get_turnstile_mode();

        // Log failure for debugging
        $log_data = array(
            'reason' => $reason,
            'result' => $result,
            'fallback' => $fallback,
            'mode' => $mode,
        );
        error_log('Ecomdrive Turnstile: Verification failed - ' . json_encode($log_data));

        switch ($fallback) {
            case 'allow':
                // Fail-open: Let order proceed but flag it
                if (WC()->session) {
                    WC()->session->set('ecomdrive_turnstile_bypassed', true);
                    WC()->session->set('ecomdrive_turnstile_bypass_reason', $reason);
                }
                return; // Don't add error

            case 'block':
            default:
                // Fail-closed: Block the order
                $message = __('Security verification failed. Please refresh the page and try again.', 'ecomdrive');

                // Provide more specific message for missing token (JS disabled)
                if ($reason === 'missing_token') {
                    $message = __('Security verification required. Please enable JavaScript and refresh the page.', 'ecomdrive');
                }

                if ($errors) {
                    $errors->add('turnstile-failed', $message);
                }
                return;
        }
    }

    /**
     * Verify Turnstile token with Cloudflare Siteverify API
     *
     * @param string $token The Turnstile response token
     * @return array Result with 'success' boolean and optional 'error' message
     *               - success: bool - Whether verification passed
     *               - error: string - Error code if failed (missing_secret, missing_token, api_error, invalid_response, http_error)
     *               - error_codes: array - Cloudflare error codes (e.g., 'invalid-input-secret', 'timeout-or-duplicate')
     *               - hostname: string - Hostname from Cloudflare response
     *               - challenge_ts: string - Timestamp of challenge
     */
    private function verify_turnstile_token($token) {
        $secret = get_option('ecomdrive_turnstile_secret_key', '');

        if (empty($secret)) {
            return array('success' => false, 'error' => 'missing_secret');
        }

        if (empty($token)) {
            return array('success' => false, 'error' => 'missing_token');
        }

        // Get user IP - Cloudflare header takes priority for sites behind CF proxy
        $ip = '';
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }

        $response = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
            'timeout' => 10,
            'body' => array(
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ),
        ));

        // Handle WP_Error (network failure, timeout, etc.)
        if (is_wp_error($response)) {
            error_log('Ecomdrive Turnstile: Siteverify API error - ' . $response->get_error_message());
            return array('success' => false, 'error' => 'api_error', 'wp_error' => $response);
        }

        // Check HTTP status code
        $http_code = wp_remote_retrieve_response_code($response);
        if ($http_code !== 200) {
            error_log('Ecomdrive Turnstile: Siteverify returned HTTP ' . $http_code);
            return array('success' => false, 'error' => 'http_error', 'http_code' => $http_code);
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($body)) {
            error_log('Ecomdrive Turnstile: Invalid JSON response from Siteverify');
            return array('success' => false, 'error' => 'invalid_response');
        }

        return array(
            'success' => !empty($body['success']),
            'error_codes' => isset($body['error-codes']) ? $body['error-codes'] : array(),
            'hostname' => isset($body['hostname']) ? $body['hostname'] : '',
            'challenge_ts' => isset($body['challenge_ts']) ? $body['challenge_ts'] : '',
        );
    }

    /**
     * Validate bot risk score and prevention measures
     * Three-tier system: Block → OTP → Captcha (highest severity first)
     */
    public function validate_bot_risk($data, $errors) {
        if (!Ecomdrive_Settings::is_bot_detection_enabled()) {
            return;
        }

        // Skip bot detection in Turnstile Standalone mode
        if (Ecomdrive_Settings::is_turnstile_standalone()) {
            return;
        }

        $action = get_option('bot_detection_action', 'flag_only');

        // Flag only mode - skip validation, just log
        if ($action !== 'challenge_block') {
            return;
        }

        // Get all three thresholds
        $captcha_threshold = intval(get_option('bot_risk_threshold_captcha', 0));
        $otp_threshold = intval(get_option('bot_risk_threshold_otp', 0));
        $block_threshold = intval(get_option('bot_risk_threshold_block', 80));

        // Check honeypot first (always blocks if triggered)
        if (get_option('bot_enable_honeypot', '1') === '1') {
            $honeypot_value = isset($_POST['ecomdrive_website_url']) ? sanitize_text_field($_POST['ecomdrive_website_url']) : '';
            if (!empty($honeypot_value)) {
                $this->honeypot_triggered = true;
                $errors->add('bot-detected', __('Unable to process your order. Please try again.', 'ecomdrive'));

                // Tag incomplete order as blocked
                $this->tag_incomplete_order('blocked', array(
                    'reason' => 'honeypot_triggered'
                ));
                return;
            }
        }

        // Get bot detection data from JS
        $bot_data = isset($_POST['ecomdrive_bot_detection']) ? json_decode(stripslashes($_POST['ecomdrive_bot_detection']), true) : null;

        // Security: Handle missing bot data (JS bypass prevention)
        if (!$bot_data || !isset($bot_data['riskScore'])) {
            // Missing bot data is suspicious - block if any challenge threshold is set
            // since we can't show OTP/captcha without client-side data
            $this->final_risk_score = 75;
            if ($block_threshold > 0 && $this->final_risk_score >= $block_threshold) {
                $errors->add('bot-detected', __('Unable to process your order. Please try again.', 'ecomdrive'));

                // Tag incomplete order as blocked
                $this->tag_incomplete_order('blocked', array(
                    'reason' => 'missing_bot_data',
                    'score' => $this->final_risk_score
                ));
                return;
            }
            // If OTP/captcha thresholds are enabled but we have no bot data, hard block
            // to avoid dead-end where server requires challenge that client can't show
            if (($otp_threshold > 0 && $this->final_risk_score >= $otp_threshold) ||
                ($captcha_threshold > 0 && $this->final_risk_score >= $captcha_threshold)) {
                $errors->add('bot-detected', __('Unable to process your order. Please try again.', 'ecomdrive'));

                // Tag incomplete order as blocked
                $this->tag_incomplete_order('blocked', array(
                    'reason' => 'missing_bot_data_challenge_required',
                    'score' => $this->final_risk_score
                ));
                return;
            }
            return;
        }

        // Calculate scores separately for proper tier handling
        $client_score = intval($bot_data['riskScore']);
        $attribution_score = $this->calculate_attribution_risk_score($bot_data);
        $combined_score = min(100, $client_score + $attribution_score);

        // Store combined score for order meta (logging purposes)
        $this->final_risk_score = $combined_score;

        // Tier 1: Block (highest severity) - uses COMBINED score (client + attribution)
        // Attribution scoring is designed for high-confidence blocking
        if ($block_threshold > 0 && $combined_score >= $block_threshold) {
            $errors->add('bot-detected', __('Unable to process your order. Please try again.', 'ecomdrive'));

            // Tag incomplete order as blocked with score breakdown
            $this->tag_incomplete_order('blocked', array(
                'reason' => 'bot_detection',
                'client_score' => $client_score,
                'attribution_score' => $attribution_score,
                'combined_score' => $combined_score
            ));
            return;
        }

        // Tier 2: OTP - uses CLIENT score only (client shows OTP based on its own score)
        // This prevents server requiring OTP that client never showed
        if ($otp_threshold > 0 && $client_score >= $otp_threshold) {
            $otp_status = isset($_POST['ecomdrive_otp_status']) ? sanitize_text_field($_POST['ecomdrive_otp_status']) : '';
            if ($otp_status !== 'verified' && $otp_status !== 'otpVerified') {
                $errors->add('otp-required', __('Phone verification required due to suspicious activity.', 'ecomdrive'));
                return;
            }
            // OTP verified - skip captcha check (higher tier passed)
            return;
        }

        // Tier 3: Captcha - uses CLIENT score only (client shows captcha based on its own score)
        if ($captcha_threshold > 0 && $client_score >= $captcha_threshold) {
            // Validate client-side generated captcha
            $num1 = isset($_POST['ecomdrive_captcha_num1']) ? intval($_POST['ecomdrive_captcha_num1']) : 0;
            $num2 = isset($_POST['ecomdrive_captcha_num2']) ? intval($_POST['ecomdrive_captcha_num2']) : 0;
            $user_answer = isset($_POST['ecomdrive_captcha_answer']) ? intval($_POST['ecomdrive_captcha_answer']) : -1;

            // Verify the numbers are in valid range (1-9)
            if ($num1 < 1 || $num1 > 9 || $num2 < 1 || $num2 > 9) {
                $errors->add('captcha-required', __('Security verification required. Please complete the security check.', 'ecomdrive'));
                return;
            }

            // Server recalculates and verifies
            $correct_answer = $num1 + $num2;
            if ($user_answer !== $correct_answer) {
                $errors->add('math-captcha-failed', __('Please answer the security question correctly.', 'ecomdrive'));
                return;
            }

            // Mark captcha as verified for order meta tracking
            $this->captcha_verified = true;
        }
    }

    /**
     * Tag an incomplete order in Ecomdrive with a status tag
     * Used to mark orders as 'blocked' when fraud detection prevents checkout
     * Uses existing /api/post-incomplete-orders_v2 endpoint with tag parameter
     *
     * @param string $tag Tag to apply ('blocked' or 'suspicious')
     * @param array $metadata Additional metadata about the tag reason
     */
    private function tag_incomplete_order($tag, $metadata = array()) {
        // Get UUID from POST or session
        $uuid = isset($_POST['ecomdrive_uuid']) ? sanitize_text_field($_POST['ecomdrive_uuid']) : '';
        if (empty($uuid) && WC()->session) {
            $uuid = WC()->session->get('ecomdrive_uuid');
        }
        if (empty($uuid) && isset($_COOKIE['ecomdrive_uuid'])) {
            $uuid = sanitize_text_field($_COOKIE['ecomdrive_uuid']);
        }

        if (empty($uuid)) {
            return;
        }

        // Get API config
        $config = $this->api->get_js_config();

        // Use external endpoint with tag query parameter (custom host override)
        $endpoint = $this->api->get_remote_api_base_url() . 'woocommerce-incomplete-orders?tag=' . urlencode($tag);

        $body = array(
            'uid' => $uuid,
            'tag' => $tag,
            'tag_metadata' => $metadata,
            'source_web' => home_url()
        );

        // Non-blocking request to not slow down checkout error display
        wp_remote_post($endpoint, array(
            'body' => wp_json_encode($body),
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'timeout' => 5,
            'blocking' => false
        ));
    }

    /**
     * Calculate attribution-based risk score from WooCommerce order attribution data
     * Adds to client-side bot detection score for more accurate fake order detection
     *
     * Signals detected:
     * - utm_source = "an" (Audience Network): +30 points - strong fake indicator
     * - Touch events 0-5 (mobile): +25 points - very low interaction
     * - Touch events 6-9 (mobile): +10 points - borderline low interaction
     *
     * @param array $bot_data Bot detection data from client-side
     * @return int Attribution risk score (0-55)
     */
    private function calculate_attribution_risk_score($bot_data) {
        $score = 0;

        // 1. utm_source = "an" (Audience Network) → +30 points
        // Real Facebook ads use "fb", fakes often use "an"
        $utm_source = isset($_POST['wc_order_attribution_utm_source'])
            ? strtolower(sanitize_text_field($_POST['wc_order_attribution_utm_source'])) : '';
        if ($utm_source === 'an') {
            $score += 30;
        }

        // 2. Tiered touch events scoring (mobile only)
        // Real mobile users have 17-23 touch events, bots have 4-5
        $touch_events = isset($bot_data['signals']['touchEvents'])
            ? intval($bot_data['signals']['touchEvents']) : 0;
        $is_mobile = wp_is_mobile();
        if ($is_mobile && $touch_events >= 0) {
            if ($touch_events <= 5) {
                // Very low touch events (0-5) → +25 points
                $score += 25;
            } elseif ($touch_events <= 9) {
                // Low touch events (6-9) → +10 points
                $score += 10;
            }
            // 10+ touch events → no penalty
        }

        return $score;
    }

    /**
     * Generate or get UUID
     */
    private function get_or_generate_uuid() {
        $uuid = isset($_COOKIE['ecomdrive_uuid']) ? sanitize_text_field($_COOKIE['ecomdrive_uuid']) : '';
        
        if (empty($uuid)) {
            $data = openssl_random_pseudo_bytes(16);
            $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
            $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
            
            // Set cookie for 30 days
            setcookie('ecomdrive_uuid', $uuid, time() + (30 * DAY_IN_SECONDS), COOKIEPATH, COOKIE_DOMAIN);
        }
        
        return $uuid;
    }

    /**
     * Add UUID to checkout form
     */
    public function add_uuid_to_checkout_form() {
        if (!Ecomdrive_Settings::is_tracking_enabled()) {
            return;
        }

        $uuid = $this->get_or_generate_uuid();
        echo '<input type="hidden" name="ecomdrive_uuid" value="' . esc_attr($uuid) . '">';
    }

    /**
     * Save UUID to order meta
     */
    public function save_uuid_to_order($order_id) {
        if (!Ecomdrive_Settings::is_tracking_enabled()) {
            return;
        }

        $uuid = isset($_POST['ecomdrive_uuid']) ? sanitize_text_field($_POST['ecomdrive_uuid']) : '';
        if (empty($uuid)) {
            $uuid = $this->get_or_generate_uuid();
        }

        $order = wc_get_order($order_id);
        if ($order) {
            $order->update_meta_data('ecomdrive_uuid', $uuid);
            
            // Save autofill metadata and mobile history if enabled
            if (Ecomdrive_Settings::is_autofill_detection_enabled()) {
                // Save autofill metadata
                if (isset($_POST['ecomdrive_autofill_metadata'])) {
                    $metadata = json_decode(stripslashes($_POST['ecomdrive_autofill_metadata']), true);
                    if (is_array($metadata)) {
                        $order->update_meta_data('ecomdrive_autofill_metadata', $metadata);
                    }
                }

                // Save mobile history as separate field
                if (isset($_POST['ecomdrive_mobile_history']) && !empty($_POST['ecomdrive_mobile_history'])) {
                    $mobile_history_json = stripslashes($_POST['ecomdrive_mobile_history']);
                    $mobile_history = json_decode($mobile_history_json, true);

                    if (is_array($mobile_history)) {
                        $order->update_meta_data('ecomdrive_mobile_history', $mobile_history);
                    }
                }
            }

            // Save bot detection metadata if enabled and available
            if (Ecomdrive_Settings::is_bot_detection_enabled() && isset($_POST['ecomdrive_bot_detection'])) {
                $bot_metadata = json_decode(stripslashes($_POST['ecomdrive_bot_detection']), true);
                if (is_array($bot_metadata)) {
                    $order->update_meta_data('ecomdrive_bot_detection', $bot_metadata);

                    // Also save risk score for easy filtering
                    if (isset($bot_metadata['riskScore'])) {
                        $order->update_meta_data('ecomdrive_bot_risk_score', intval($bot_metadata['riskScore']));
                    }
                }
            }

            // Save OTP status if available
            if (isset($_POST['ecomdrive_otp_status']) && !empty($_POST['ecomdrive_otp_status'])) {
                $otp_status = sanitize_text_field($_POST['ecomdrive_otp_status']);
                $order->update_meta_data('ecomdrive_otp_status', $otp_status);
            }

            // Save captcha verification status if captcha was verified
            if ($this->captcha_verified) {
                $order->update_meta_data('ecomdrive_captcha_verified', true);
            }

            $order->save();
        }
    }

    /**
     * Save tracking data to order (Facebook cookies, UTM params, etc.)
     */
    public function save_tracking_data_to_order($order, $data) {
        if (!Ecomdrive_Settings::is_tracking_enabled()) {
            return;
        }

        // Save Facebook cookies if available
        $fb_cookie_data = array();
        
        // Check for fbp cookie
        if (isset($_POST['fbp']) && !empty($_POST['fbp'])) {
            $fb_cookie_data['fbp'] = sanitize_text_field($_POST['fbp']);
        } elseif (isset($_COOKIE['_fbp']) && !empty($_COOKIE['_fbp'])) {
            $fb_cookie_data['fbp'] = sanitize_text_field($_COOKIE['_fbp']);
        }
        
        // Check for fbc cookie
        if (isset($_POST['fbc']) && !empty($_POST['fbc'])) {
            $fb_cookie_data['fbc'] = sanitize_text_field($_POST['fbc']);
        } elseif (isset($_COOKIE['_fbc']) && !empty($_COOKIE['_fbc'])) {
            $fb_cookie_data['fbc'] = sanitize_text_field($_COOKIE['_fbc']);
        }
        
        // Save Facebook cookies if we have any
        if (!empty($fb_cookie_data)) {
            $order->update_meta_data('ecomdrive_fb_cookie', $fb_cookie_data);
            
            // Also save individually for backward compatibility
            if (isset($fb_cookie_data['fbp'])) {
                $order->update_meta_data('fbp', $fb_cookie_data['fbp']);
            }
            if (isset($fb_cookie_data['fbc'])) {
                $order->update_meta_data('fbc', $fb_cookie_data['fbc']);
            }
        }
        
        // Save enriched tracking data
        $enrich_data = array();
        
        // Get landing page from referrer or current URL
        if (isset($_POST['ecomdrive_landing_page'])) {
            $enrich_data['ecomdrive_landing'] = esc_url_raw($_POST['ecomdrive_landing_page']);
        } elseif (isset($_SESSION['ecomdrive_landing_page'])) {
            $enrich_data['ecomdrive_landing'] = esc_url_raw($_SESSION['ecomdrive_landing_page']);
        }
        
        // Get referrer
        if (isset($_POST['ecomdrive_referrer'])) {
            $enrich_data['ecomdrive_source'] = esc_url_raw($_POST['ecomdrive_referrer']);
        } elseif (!empty($_SERVER['HTTP_REFERER'])) {
            $enrich_data['ecomdrive_source'] = esc_url_raw($_SERVER['HTTP_REFERER']);
        }
        
        // Get UTM parameters
        $utm_params = array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content');
        $utm_data = array();
        foreach ($utm_params as $utm) {
            if (isset($_POST[$utm]) && !empty($_POST[$utm])) {
                $utm_data[] = $utm . ':' . sanitize_text_field($_POST[$utm]);
            }
        }
        if (!empty($utm_data)) {
            $enrich_data['ecomdrive_utm'] = implode('|', $utm_data);
        }
        
        // Get campaign IDs (fbadid, gclid, etc.)
        $id_params = array('fbadid' => 'fbadid', 'gclid' => 'gadid');
        $id_data = array();
        foreach ($id_params as $param => $key) {
            if (isset($_POST[$param]) && !empty($_POST[$param])) {
                $id_data[] = $key . ':' . sanitize_text_field($_POST[$param]);
            }
        }
        if (!empty($id_data)) {
            $enrich_data['ecomdrive_utm_id'] = implode('|', $id_data);
        }
        
        // Save enriched data if we have any
        if (!empty($enrich_data)) {
            $order->update_meta_data('ecomdrive_enrich_data', $enrich_data);
        }
        
        // Save complete tracking data if provided
        if (isset($_POST['ecomdrive_tracking_data'])) {
            $tracking_data = json_decode(stripslashes($_POST['ecomdrive_tracking_data']), true);
            if (is_array($tracking_data)) {
                $order->update_meta_data('ecomdrive_tracking_data', $tracking_data);
            }
        }

        // Save Turnstile verification data
        if (WC()->session) {
            $turnstile_verified = WC()->session->get('ecomdrive_turnstile_verified', false);
            if ($turnstile_verified) {
                $order->update_meta_data('ecomdrive_turnstile_verified', true);
                $order->update_meta_data('ecomdrive_turnstile_timestamp', WC()->session->get('ecomdrive_turnstile_timestamp', ''));
                $order->update_meta_data('ecomdrive_turnstile_mode', Ecomdrive_Settings::get_turnstile_mode());
            }

            // Save Turnstile bypass data if applicable
            $turnstile_bypassed = WC()->session->get('ecomdrive_turnstile_bypassed', false);
            if ($turnstile_bypassed) {
                $order->update_meta_data('ecomdrive_turnstile_bypassed', true);
                $order->update_meta_data('ecomdrive_turnstile_bypass_reason', WC()->session->get('ecomdrive_turnstile_bypass_reason', ''));
            }
        }
    }

    /**
     * Get product data from order
     */
    private function get_order_product_data($order) {
        $product_skus = array();
        $product_data = array();
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $sku = $product->get_sku();
                if ($sku) {
                    $product_skus[] = $sku;
                } else {
                    // Use product ID as fallback if no SKU
                    $product_skus[] = 'ID_' . $product->get_id();
                }
                
                $attributes = array();
                if ($product->is_type('variation')) {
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

                $product_data[] = array(
                    'product_title' => $product->get_name(),
                    'product_type' => $product->is_type('variation') ? 'Variable' : 'Simple',
                    'product_sku' => $sku ?: 'ID_' . $product->get_id(),
                    'product_id' => $product->get_id(),
                    'attributes' => $attributes,
                    'quantity' => $item->get_quantity(),
                    'selling_price' => $order->get_item_total($item, true)
                );
            }
        }

        return array(
            'skus' => $product_skus,
            'data' => $product_data
        );
    }

    /**
     * Build line items array matching WooCommerce REST API output
     */
    private function get_order_line_items($order) {
        $line_items = array();

        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();

            // Build meta_data with display_key and display_value
            $meta_data = array();
            foreach ($item->get_meta_data() as $meta) {
                $meta_data[] = array(
                    'id' => $meta->id,
                    'key' => $meta->key,
                    'value' => $meta->value,
                    'display_key' => wc_attribute_label($meta->key, $product),
                    'display_value' => $meta->value,
                );
            }

            // Get parent product name for variations
            $parent_name = null;
            if ($item->get_variation_id() && $product) {
                $parent_product = wc_get_product($item->get_product_id());
                if ($parent_product) {
                    $parent_name = $parent_product->get_name();
                }
            }

            $line_items[] = array(
                'id' => $item_id,
                'name' => $item->get_name(),
                'product_id' => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'quantity' => $item->get_quantity(),
                'tax_class' => $product ? $product->get_tax_class() : '',
                'subtotal' => wc_format_decimal($item->get_subtotal(), 2),
                'subtotal_tax' => wc_format_decimal($item->get_subtotal_tax(), 2),
                'total' => wc_format_decimal($item->get_total(), 2),
                'total_tax' => wc_format_decimal($item->get_total_tax(), 2),
                'taxes' => array(),
                'meta_data' => $meta_data,
                'sku' => $product ? $product->get_sku() : '',
                'global_unique_id' => $product ? $product->get_global_unique_id() : '',
                'price' => $order->get_item_total($item, false),
                'image' => array(
                    'id' => ($product && $product->get_image_id()) ? $product->get_image_id() : '',
                    'src' => ($product && $product->get_image_id()) ? wp_get_attachment_url($product->get_image_id()) : ''
                ),
                'parent_name' => $parent_name
            );
        }

        return $line_items;
    }

    /**
     * Build tax lines array
     */
    private function get_order_tax_lines($order) {
        $tax_lines = array();

        foreach ($order->get_taxes() as $tax_id => $tax) {
            $tax_lines[] = array(
                'id' => $tax_id,
                'rate_code' => $tax->get_rate_code(),
                'rate_id' => $tax->get_rate_id(),
                'label' => $tax->get_label(),
                'compound' => $tax->get_compound(),
                'tax_total' => $tax->get_tax_total(),
                'shipping_tax_total' => $tax->get_shipping_tax_total(),
            );
        }

        return $tax_lines;
    }

    /**
     * Build shipping lines array
     */
    private function get_order_shipping_lines($order) {
        $shipping_lines = array();

        foreach ($order->get_shipping_methods() as $shipping_id => $shipping) {
            // Build meta_data with display_key and display_value
            $meta_data = array();
            foreach ($shipping->get_meta_data() as $meta) {
                $meta_data[] = array(
                    'id' => $meta->id,
                    'key' => $meta->key,
                    'value' => $meta->value,
                    'display_key' => $meta->key,
                    'display_value' => $meta->value,
                );
            }

            $shipping_lines[] = array(
                'id' => $shipping_id,
                'method_title' => $shipping->get_method_title(),
                'method_id' => $shipping->get_method_id(),
                'instance_id' => $shipping->get_instance_id(),
                'total' => wc_format_decimal($shipping->get_total(), 2),
                'total_tax' => wc_format_decimal($shipping->get_total_tax(), 2),
                'taxes' => array(),
                'tax_status' => 'taxable',
                'meta_data' => $meta_data,
            );
        }

        return $shipping_lines;
    }

    /**
     * Build fee lines array
     */
    private function get_order_fee_lines($order) {
        $fee_lines = array();

        foreach ($order->get_fees() as $fee_id => $fee) {
            $fee_lines[] = array(
                'id' => $fee_id,
                'name' => $fee->get_name(),
                'tax_class' => $fee->get_tax_class(),
                'tax_status' => $fee->get_tax_status(),
                'amount' => $fee->get_amount(),
                'total' => $fee->get_total(),
                'total_tax' => $fee->get_total_tax(),
                'taxes' => array(),
            );
        }

        return $fee_lines;
    }

    /**
     * Build coupon lines array
     */
    private function get_order_coupon_lines($order) {
        $coupon_lines = array();

        foreach ($order->get_items('coupon') as $coupon_id => $coupon) {
            $coupon_lines[] = array(
                'id' => $coupon_id,
                'code' => $coupon->get_code(),
                'discount' => $coupon->get_discount(),
                'discount_tax' => $coupon->get_discount_tax(),
            );
        }

        return $coupon_lines;
    }

    /**
     * Get complete order data in WooCommerce REST style format
     */
    private function get_complete_order_data($order) {
        if (!$order) {
            return array();
        }

        $date_created = $order->get_date_created();
        $date_modified = $order->get_date_modified();
        $date_paid = $order->get_date_paid();
        $date_completed = $order->get_date_completed();

        $meta_data = array_map(function($meta) {
            return array(
                'id' => $meta->id,
                'key' => $meta->key,
                'value' => $meta->value,
            );
        }, $order->get_meta_data());

        $refunds = array();
        foreach ($order->get_refunds() as $refund) {
            $refunds[] = array(
                'id' => $refund->get_id(),
                'reason' => $refund->get_reason(),
                'total' => $refund->get_amount(),
            );
        }

        return array(
            'id' => $order->get_id(),
            'parent_id' => $order->get_parent_id(),
            'status' => $order->get_status(),
            'currency' => $order->get_currency(),
            'version' => $order->get_version(),
            'prices_include_tax' => $order->get_prices_include_tax(),
            'date_created' => $date_created ? $date_created->format('Y-m-d\TH:i:s') : '',
            'date_modified' => $date_modified ? $date_modified->format('Y-m-d\TH:i:s') : '',
            'discount_total' => wc_format_decimal($order->get_discount_total(), 2),
            'discount_tax' => wc_format_decimal($order->get_discount_tax(), 2),
            'shipping_total' => wc_format_decimal($order->get_shipping_total(), 2),
            'shipping_tax' => wc_format_decimal($order->get_shipping_tax(), 2),
            'cart_tax' => wc_format_decimal($order->get_cart_tax(), 2),
            'total' => wc_format_decimal($order->get_total(), 2),
            'total_tax' => wc_format_decimal($order->get_total_tax(), 2),
            'customer_id' => $order->get_customer_id(),
            'order_key' => $order->get_order_key(),
            'customer_ip_address' => $order->get_customer_ip_address(),
            'customer_user_agent' => $order->get_customer_user_agent(),
            'created_via' => $order->get_created_via(),
            'customer_note' => $order->get_customer_note(),
            'billing' => array(
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'company' => $order->get_billing_company(),
                'address_1' => $order->get_billing_address_1(),
                'address_2' => $order->get_billing_address_2(),
                'city' => $order->get_billing_city(),
                'state' => $order->get_billing_state(),
                'postcode' => $order->get_billing_postcode(),
                'country' => $order->get_billing_country(),
                'email' => $order->get_billing_email(),
                'phone' => $order->get_billing_phone(),
            ),
            'shipping' => array(
                'first_name' => $order->get_shipping_first_name(),
                'last_name' => $order->get_shipping_last_name(),
                'company' => $order->get_shipping_company(),
                'address_1' => $order->get_shipping_address_1(),
                'address_2' => $order->get_shipping_address_2(),
                'city' => $order->get_shipping_city(),
                'state' => $order->get_shipping_state(),
                'postcode' => $order->get_shipping_postcode(),
                'country' => $order->get_shipping_country(),
                'phone' => $order->get_shipping_phone(),
            ),
            'payment_method' => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id' => $order->get_transaction_id(),
            'date_completed' => $date_completed ? $date_completed->format('Y-m-d\TH:i:s') : null,
            'date_paid' => $date_paid ? $date_paid->format('Y-m-d\TH:i:s') : null,
            'cart_hash' => $order->get_cart_hash(),
            'number' => $order->get_order_number(),
            'meta_data' => $meta_data,
            'line_items' => $this->get_order_line_items($order),
            'tax_lines' => $this->get_order_tax_lines($order),
            'shipping_lines' => $this->get_order_shipping_lines($order),
            'fee_lines' => $this->get_order_fee_lines($order),
            'coupon_lines' => $this->get_order_coupon_lines($order),
            'refunds' => $refunds,
            'payment_url' => $order->get_checkout_payment_url(),
            'is_editable' => $order->is_editable(),
            'needs_payment' => $order->needs_payment(),
            'needs_processing' => $order->needs_processing(),
            'date_created_gmt' => $date_created ? $date_created->format('Y-m-d\TH:i:s') : '',
            'date_modified_gmt' => $date_modified ? $date_modified->format('Y-m-d\TH:i:s') : '',
            'date_completed_gmt' => $date_completed ? $date_completed->format('Y-m-d\TH:i:s') : null,
            'date_paid_gmt' => $date_paid ? $date_paid->format('Y-m-d\TH:i:s') : null,
            'email' => $order->get_billing_email(),
            'final_amount' => wc_format_decimal($order->get_total(), 0),
            'currency_symbol' => get_woocommerce_currency_symbol($order->get_currency()),
            '_links' => array(
                'self' => array(
                    array(
                        'href' => home_url('/wp-json/wc/v3/orders/' . $order->get_id()),
                        'targetHints' => array(
                            'allow' => array('GET', 'POST', 'PUT', 'PATCH', 'DELETE')
                        )
                    )
                ),
                'collection' => array(
                    array('href' => home_url('/wp-json/wc/v3/orders'))
                ),
                'customer' => $order->get_customer_id() ? array(
                    array('href' => home_url('/wp-json/wc/v3/customers/' . $order->get_customer_id()))
                ) : array()
            ),
        );
    }

    /**
     * Enqueue necessary scripts and styles
     */
    public function enqueue_scripts() {
        // Only load on checkout and order-received pages
        if (!is_checkout() && !is_order_received_page()) {
            return;
        }

        // Enqueue jQuery
        wp_enqueue_script('jquery');

        // Enqueue custom CSS
        wp_enqueue_style(
            'ecomdrive-error-modal',
            plugins_url('assets/css/error-modal.css', dirname(__FILE__)),
            array(),
            ECOMDRIVE_VERSION
        );

        // Enqueue OTP modal CSS
        wp_enqueue_style(
            'ecomdrive-otp-modal',
            plugins_url('assets/css/otp-modal.css', dirname(__FILE__)),
            array(),
            ECOMDRIVE_VERSION
        );

        // Enqueue captcha modal CSS
        wp_enqueue_style(
            'ecomdrive-captcha-modal',
            plugins_url('assets/css/captcha-modal.css', dirname(__FILE__)),
            array(),
            ECOMDRIVE_VERSION
        );

        // Enqueue checkout loading CSS
        wp_enqueue_style(
            'ecomdrive-checkout-loading',
            plugins_url('assets/css/checkout-loading.css', dirname(__FILE__)),
            array(),
            ECOMDRIVE_VERSION
        );

        // Enqueue phone validation module first
        wp_enqueue_script(
            'ecomdrive-phone-validation',
            plugins_url('assets/js/phone-validation.min.js', dirname(__FILE__)),
            array('jquery'),
            ECOMDRIVE_VERSION,
            true
        );

        // === ALWAYS ENQUEUE: Core dependencies ===
        // These scripts are required for basic checkout functionality

        // 1. Order tracking (depends on: jquery, phone-validation)
        wp_enqueue_script(
            'ecomdrive-order-tracking',
            plugins_url('assets/js/order-tracking.min.js', dirname(__FILE__)),
            array('jquery', 'ecomdrive-phone-validation'),
            ECOMDRIVE_VERSION,
            true
        );

        // === CHECKOUT-ONLY SCRIPTS ===
        // Only load validation and behavioral modules on checkout page (not order-received)
        if (is_checkout() && !is_order_received_page()) {
            // === CONDITIONALLY ENQUEUE: Cloudflare Turnstile ===
            $turnstile_mode = Ecomdrive_Settings::get_turnstile_mode();
            $load_turnstile = $turnstile_mode !== 'off' && Ecomdrive_Settings::has_turnstile_credentials();

            if ($load_turnstile) {
                // Cloudflare Turnstile API script (must not be cached/proxied)
                wp_enqueue_script(
                    'cloudflare-turnstile',
                    'https://challenges.cloudflare.com/turnstile/v0/api.js',
                    array(),
                    null,
                    true
                );

                // Ecomdrive Turnstile handler
                wp_enqueue_script(
                    'ecomdrive-turnstile',
                    plugins_url('assets/js/checkout-turnstile.min.js', dirname(__FILE__)),
                    array('jquery', 'cloudflare-turnstile'),
                    ECOMDRIVE_VERSION,
                    true
                );

                // Localize Turnstile config
                wp_localize_script('ecomdrive-turnstile', 'ecomdriveTurnstileConfig', array(
                    'siteKey' => get_option('ecomdrive_turnstile_site_key', ''),
                    'widgetType' => get_option('ecomdrive_turnstile_widget_type', 'managed'),
                    'theme' => get_option('ecomdrive_turnstile_theme', 'auto'),
                    'mode' => $turnstile_mode,
                ));
            }

            // === CONDITIONALLY ENQUEUE: Behavior tracker ===
            // Only load if ANY behavioral tracking is enabled AND not in Turnstile Standalone mode
            $turnstile_standalone = Ecomdrive_Settings::is_turnstile_standalone();
            $load_behavior_tracker = !$turnstile_standalone && (
                Ecomdrive_Settings::is_bot_detection_enabled() ||
                Ecomdrive_Settings::is_autofill_detection_enabled()
            );

            if ($load_behavior_tracker) {
                wp_enqueue_script(
                    'ecomdrive-behavior-tracker',
                    plugins_url('assets/js/behavior-tracker.min.js', dirname(__FILE__)),
                    array('jquery'),  // Independent, no dependency on other ecomdrive scripts
                    ECOMDRIVE_VERSION,
                    true
                );
            }

            // === ALWAYS ENQUEUE: Core validation logic (checkout only) ===
            // Build dependency array based on whether behavior tracker is loaded
            $core_deps = array('jquery', 'ecomdrive-phone-validation', 'ecomdrive-order-tracking');
            if ($load_behavior_tracker) {
                $core_deps[] = 'ecomdrive-behavior-tracker';  // Add if loaded
            }

            wp_enqueue_script(
                'ecomdrive-checkout-validation-core',
                plugins_url('assets/js/checkout-validation-core.min.js', dirname(__FILE__)),
                $core_deps,
                ECOMDRIVE_VERSION,
                true
            );

            // === CONDITIONALLY ENQUEUE: Autofill detection module ===
            if (Ecomdrive_Settings::is_autofill_detection_enabled()) {
                wp_enqueue_script(
                    'ecomdrive-autofill-detection',
                    plugins_url('assets/js/checkout-autofill-detection.min.js', dirname(__FILE__)),
                    array(
                        'jquery',
                        'ecomdrive-checkout-validation-core',  // Must load after core
                        'ecomdrive-behavior-tracker'           // Requires behavior tracker
                    ),
                    ECOMDRIVE_VERSION,
                    true
                );
            }

            // === CONDITIONALLY ENQUEUE: Bot detection module ===
            // Skip in Turnstile Standalone mode
            if (Ecomdrive_Settings::is_bot_detection_enabled() && !Ecomdrive_Settings::is_turnstile_standalone()) {
                wp_enqueue_script(
                    'ecomdrive-bot-detection',
                    plugins_url('assets/js/checkout-bot-detection.min.js', dirname(__FILE__)),
                    array(
                        'jquery',
                        'ecomdrive-checkout-validation-core',  // Must load after core
                        'ecomdrive-behavior-tracker'           // Requires behavior tracker
                    ),
                    ECOMDRIVE_VERSION,
                    true
                );
            }

            // === CONDITIONALLY ENQUEUE: Hide amounts module ===
            if (Ecomdrive_Settings::is_hide_amounts_enabled()) {
                wp_enqueue_script(
                    'ecomdrive-hide-amounts',
                    plugins_url('assets/js/checkout-hide-amounts.min.js', dirname(__FILE__)),
                    array(
                        'jquery',
                        'ecomdrive-checkout-validation-core'  // Must load after core
                    ),
                    ECOMDRIVE_VERSION,
                    true
                );
            }

            // === CONDITIONALLY ENQUEUE: OTP module ===
            if (Ecomdrive_Settings::is_otp_enabled()) {
                wp_enqueue_script(
                    'ecomdrive-checkout-otp',
                    plugins_url('assets/js/checkout-otp.min.js', dirname(__FILE__)),
                    array(
                        'jquery',
                        'ecomdrive-checkout-validation-core'  // Must load after core
                    ),
                    ECOMDRIVE_VERSION,
                    true
                );
            }
        }

        // Get base config
        $base_config = $this->api->get_js_config();
        
        // Add custom error messages to config
        $base_config['defaultErrorMessage'] = get_option('ecomdrive_error_message', '');
        $base_config['errorTitle'] = get_option('ecomdrive_error_title', 'Order Cannot Be Placed');
        $base_config['helpText'] = get_option('ecomdrive_help_text', 'Need Help?');
        
        // Add OTP modal settings
        $base_config['otpModalTitle'] = get_option('ecomdrive_otp_modal_title', 'Enter OTP');
        $base_config['otpModalDescription'] = get_option('ecomdrive_otp_modal_description', 'Please enter the OTP sent to your mobile number');

        // Add OTP verification mode setting
        $base_config['otpVerificationMode'] = get_option('otp_verification_mode', 'dont_send');

        // Add enforcement mode setting (normal/balanced/strict)
        $base_config['enforcementMode'] = get_option('validation_enforcement_mode', 'normal');

        // Add OTP AJAX settings
        $base_config['ajaxUrl'] = admin_url('admin-ajax.php');
        $base_config['otpNonce'] = wp_create_nonce('ecomdrive_otp_nonce');

        // Add autofill detection setting
        $base_config['enableAutofillDetection'] = Ecomdrive_Settings::is_autofill_detection_enabled();

        // Add bot detection setting
        $base_config['enableBotDetection'] = Ecomdrive_Settings::is_bot_detection_enabled();

        // Add bot detection config for JS
        if (Ecomdrive_Settings::is_bot_detection_enabled()) {
            $base_config['botDetectionAction'] = get_option('bot_detection_action', 'flag_only');
            $base_config['botRiskThresholdCaptcha'] = intval(get_option('bot_risk_threshold_captcha', 0));
            $base_config['botRiskThresholdOtp'] = intval(get_option('bot_risk_threshold_otp', 0));
            $base_config['botRiskThresholdBlock'] = intval(get_option('bot_risk_threshold_block', 80));
            $base_config['botEnableTiming'] = get_option('bot_enable_timing', '1') === '1';
            $base_config['botEnableHeadless'] = get_option('bot_enable_headless', '1') === '1';
            $base_config['botEnableCanvas'] = get_option('bot_enable_canvas', '1') === '1';
            $base_config['botEnableWebgl'] = get_option('bot_enable_webgl', '1') === '1';
        }

        // Add hide amounts setting
        $base_config['enableHideAmounts'] = Ecomdrive_Settings::is_hide_amounts_enabled();

        // Add phone validation disable setting
        $base_config['disablePhoneValidation'] = Ecomdrive_Settings::is_phone_validation_disabled();

        // Add UUID to config for block checkout compatibility
        $base_config['uuid'] = $this->get_or_generate_uuid();

        // Add dual channel tracking configuration (optional)
        $base_config['cloudflareWorkerUrl'] = get_option('ecomdrive_dual_channel_url', '');
        $base_config['cloudflareBackupSecret'] = get_option('ecomdrive_dual_channel_secret', '');

        // Add contact information
        $base_config['contactInfo'] = array(
            'phone' => get_option('ecomdrive_mobile_number', ''),
            'whatsapp' => get_option('ecomdrive_whatsapp_number', ''),
            'messageUrl' => get_option('ecomdrive_messageurl', '')
        );
        
        // Add Facebook Pixel config if enabled
        if (get_option('enable_fb_pixel_tracking') === 'Yes' && is_checkout()) {
            $base_config['fbPixelEnabled'] = true;
            
            // Enqueue Facebook cookie capture script
            wp_enqueue_script(
                'ecomdrive-fb-cookie-capture',
                plugins_url('assets/js/fb-cookie-capture.min.js', dirname(__FILE__)),
                array('jquery'),
                ECOMDRIVE_VERSION,
                true
            );
        }

        // Add isOrderCompletionPage flag if we're on the order received page
        if (is_order_received_page()) {
            $base_config['isOrderCompletionPage'] = true;
            
            // Try to get order ID from URL
            $order_id = absint(get_query_var('order-received'));
            if ($order_id) {
                $order = wc_get_order($order_id);
                if ($order) {
                    // Add basic order data
                    $base_config['orderId'] = $order_id;
                    $base_config['mobileNumber'] = $order->get_billing_phone();
                    $base_config['uuid'] = $order->get_meta('ecomdrive_uuid');

                    // Add product data
                    $product_data = $this->get_order_product_data($order);
                    $base_config['productSKUs'] = $product_data['skus'];
                    $base_config['productDatas'] = $product_data['data'];
                    
                    // Add complete order data
                    $base_config['orderData'] = $this->get_complete_order_data($order);
                }
            }
        }

        // Localize to core validation handle (for checkout pages)
        wp_localize_script('ecomdrive-checkout-validation-core', 'ecomdriveCheckoutConfig', $base_config);

        // ALSO localize to order tracking handle (for order-received/completion pages)
        // This ensures order-tracking.js can read window.ecomdriveCheckoutConfig
        wp_localize_script('ecomdrive-order-tracking', 'ecomdriveCheckoutConfig', $base_config);

        // Only load checkout validation on the checkout page
        if (is_checkout() && !is_order_received_page()) {
            // Get current cart items
            $cart_product_data = array();
            $cart_product_skus = array();
            
            if (!WC()->cart) {
            } else {
                foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
                    $product = $cart_item['data'];
                    if ($product) {
                        $sku = $product->get_sku();
                        if (empty($sku)) {
                            $sku = 'ID_' . $product->get_id();
                        } else {
                        }
                        
                        $cart_product_skus[] = $sku;
                        $cart_product_data[] = array(
                            'product_title' => $product->get_name(),
                            'product_type' => $product->is_type('variation') ? 'Variable' : 'Simple',
                            'product_sku' => $sku,
                            'product_id' => $product->get_id(),
                            'quantity' => $cart_item['quantity'],
                            'selling_price' => $product->get_price()
                        );
                    } else {
                    }
                }
            }
            
            // Add cart data to base config
            $base_config['productSKUs'] = $cart_product_skus;
            $base_config['productDatas'] = $cart_product_data;

            // Re-localize with cart data for checkout pages
            wp_localize_script('ecomdrive-checkout-validation-core', 'ecomdriveCheckoutConfig', $base_config);
            wp_localize_script('ecomdrive-order-tracking', 'ecomdriveCheckoutConfig', $base_config);

            // Add inline script to core validation handle (CHECKOUT ONLY)
            wp_add_inline_script('ecomdrive-checkout-validation-core', '
                // Create legacy alias SYNCHRONOUSLY (before DOM ready)
                // fb-cookie-capture.js:9 reads window.ecomdriveConfig immediately at load
                // Must be set before any other scripts execute
                window.ecomdriveConfig = window.ecomdriveCheckoutConfig;
                
                // Patch for direct API endpoint (no API key required)
                if (window.ecomdriveCheckoutConfig) {
                    window.ecomdriveCheckoutConfig.directApiMode = true;
                    window.ecomdriveCheckoutConfig.apiEndpointDirect = "https://wazihashop.com/api/woocommerce-incomplete-orders";
                }
                
                // Patch jQuery.ajax to intercept Ecomdrive API calls and fix the endpoints
                if (typeof jQuery !== "undefined") {
                    var originalAjax = jQuery.ajax;
                    jQuery.ajax = function(settings) {
                        var url = settings.url || "";
                        
                        // Intercept incomplete orders API calls
                        if (url.includes("post-incomplete-orders")) {
                            // Replace the endpoint with the direct one
                            settings.url = "https://wazihashop.com/api/woocommerce-incomplete-orders";
                            if (url.includes("orderCompleted=true")) {
                                settings.url += "?orderCompleted=true";
                            }
                            if (url.includes("tag=")) {
                                var tagMatch = url.match(/tag=([^&]*)/);
                                if (tagMatch) {
                                    settings.url += (settings.url.includes("?") ? "&" : "?") + "tag=" + tagMatch[1];
                                }
                            }
                            
                            // Remove Authorization header since we don't need API key
                            if (settings.headers && settings.headers.Authorization) {
                                delete settings.headers.Authorization;
                            }
                            if (settings.beforeSend) {
                                var originalBeforeSend = settings.beforeSend;
                                settings.beforeSend = function(xhr) {
                                    // Call original but ignore the auth header it might set
                                    originalBeforeSend(xhr);
                                    // Remove auth header if it was added
                                    xhr.setRequestHeader("Authorization", "");
                                };
                            } else {
                                settings.beforeSend = function(xhr) {
                                    // Ensure no auth header
                                    xhr.setRequestHeader("Authorization", "");
                                };
                            }
                        }
                        
                        // Call original ajax
                        return originalAjax.call(jQuery, settings);
                    };
                }

                jQuery(document).ready(function($) {
                    if (typeof EcomdriveCheckoutValidation !== "undefined") {
                        window.ecomdriveValidation = new EcomdriveCheckoutValidation(ecomdriveCheckoutConfig);
                    }

                    // Initialize order tracking if present (guard prevents double-init)
                    if (typeof EcomdriveOrderTracking !== "undefined" && !window.ecomdriveOrderTracking) {
                        window.ecomdriveOrderTracking = new EcomdriveOrderTracking(ecomdriveCheckoutConfig);
                    }
                });
            ', 'before');
        }

        // Add inline script to order tracking handle (for order-received/completion pages)
        wp_add_inline_script('ecomdrive-order-tracking', '
            // Create legacy alias if not already set by core validation
            // This handles order-received pages where validation core never loads
            if (typeof window.ecomdriveConfig === "undefined" && typeof window.ecomdriveCheckoutConfig !== "undefined") {
                window.ecomdriveConfig = window.ecomdriveCheckoutConfig;
            }

            jQuery(document).ready(function($) {
                // Initialize order tracking if not already initialized by core
                if (typeof EcomdriveOrderTracking !== "undefined" && !window.ecomdriveOrderTracking) {
                    window.ecomdriveOrderTracking = new EcomdriveOrderTracking(ecomdriveCheckoutConfig);
                }
            });
        ', 'before');
    }

    /**
     * Add error modal to footer
     */
    public function add_error_modal() {
        if (!is_checkout()) {
            return;
        }

        include dirname(dirname(__FILE__)) . '/templates/error-modal.php';
    }

    /**
     * Track order completion - schedules async processing
     */
    public function track_order_completion($order_id, $order = null) {
        // Check if sync is enabled
        if (!$order_id || !Ecomdrive_Settings::is_tracking_enabled() || !Ecomdrive_Settings::is_order_completion_sync_enabled()) {
            return;
        }

        // Get order object if not provided
        if (!$order) {
            $order = wc_get_order($order_id);
        }

        if (!$order) {
            return;
        }

        // Check if we've already tracked or queued this order
        $tracked = $order->get_meta('ecomdrive_order_tracked');
        $queued = $order->get_meta('ecomdrive_order_queued');
        if ($tracked || $queued) {
            return;
        }

        // Schedule async processing using Action Scheduler (WooCommerce built-in)
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(
                time(),
                'ecomdrive_process_order_tracking',
                array('order_id' => $order_id),
                'ecomdrive'
            );
        } else {
            // Fallback: use wp_schedule_single_event if Action Scheduler unavailable
            wp_schedule_single_event(time(), 'ecomdrive_process_order_tracking', array($order_id));
        }

        // Mark as queued
        $order->update_meta_data('ecomdrive_order_queued', true);
        $order->save();
    }

    /**
     * Process order tracking asynchronously (called by Action Scheduler)
     *
     * @param int $order_id Order ID to process
     */
    public function process_order_tracking_async($order_id) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        // Check if already tracked
        $tracked = $order->get_meta('ecomdrive_order_tracked');
        if ($tracked) {
            return;
        }

        // Get UUID
        $uuid = $order->get_meta('ecomdrive_uuid');
        if (empty($uuid)) {
            $data = openssl_random_pseudo_bytes(16);
            $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
            $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
            $order->update_meta_data('ecomdrive_uuid', $uuid);
        }

        // Get mobile number
        $mobile_number = $order->get_billing_phone();
        if (empty($mobile_number)) {
            return;
        }

        // Get product data
        $product_data_result = $this->get_order_product_data($order);
        $skus = $product_data_result['skus'];
        $product_data = $product_data_result['data'];

        // Get base config
        $base_config = $this->api->get_js_config();

        // Get order data
        $order_data = $this->get_complete_order_data($order);

        // Build request data
        $request_data = array(
            'uid' => $uuid,
            'mobile_number' => $mobile_number,
            'sku' => $skus,
            'product_data' => $product_data,
            'source_web' => home_url(),
            'user_ip' => $order->get_customer_ip_address(),
            'user_agent' => $order->get_customer_user_agent(),
            'order_id' => (string) $order->get_id(),
            'order_data' => $order_data,
        );

        // Add tracking data if stored
        $tracking_data = $order->get_meta('ecomdrive_tracking_data', true);
        if ($tracking_data && is_array($tracking_data)) {
            $first_touch = $order->get_meta('ecomdrive_first_touch', true);
            if ($first_touch && is_array($first_touch)) {
                $tracking_data['first_touch'] = $first_touch;
            }
            $request_data['tracking_data'] = $tracking_data;
        }

        // Add autofill metadata if available
        if (Ecomdrive_Settings::is_autofill_detection_enabled()) {
            $metadata = $order->get_meta('ecomdrive_autofill_metadata', true);
            if ($metadata && is_array($metadata)) {
                $request_data['metadata'] = $metadata;
            }
        }

        // Add bot detection metadata
        $bot_detection = $order->get_meta('ecomdrive_bot_detection', true);
        if ($bot_detection && is_array($bot_detection)) {
            if (!isset($request_data['metadata'])) {
                $request_data['metadata'] = array();
            }
            $request_data['metadata']['bot_detection'] = $bot_detection;
        }

        // Add enrichment data
        $enrich_data = $order->get_meta('ecomdrive_enrich_data', true);
        if ($enrich_data && is_array($enrich_data)) {
            $request_data['enrich_data'] = $enrich_data;
        }

        // Determine if order should be tagged as bot_check_passed (passed OTP or captcha verification)
        $tag = null;
        $otp_status = $order->get_meta('ecomdrive_otp_status', true);
        $captcha_verified = $order->get_meta('ecomdrive_captcha_verified', true);
        if ($otp_status === 'verified' || $otp_status === 'otpVerified' || $captcha_verified) {
            $tag = 'bot_check_passed';
        }

        // Build API URL with optional tag parameter
        $api_url = $base_config['apiEndpoint'] . 'woocommerce-incomplete-orders?orderCompleted=true';
        if ($tag) {
            $api_url .= '&tag=' . $tag;
        }

        // Make API request
        $response = wp_remote_post(
            $api_url,
            array(
                'headers' => array(
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode($request_data),
                'timeout' => 30
            )
        );

        // Check for WP_Error or non-2xx HTTP response codes
        $is_error = is_wp_error($response);
        if (!$is_error) {
            $response_code = wp_remote_retrieve_response_code($response);
            $is_error = $response_code < 200 || $response_code >= 300;
        }

        if ($is_error) {
            // Log error and schedule retry
            $retry_count = (int) $order->get_meta('ecomdrive_sync_retry_count', true);
            if ($retry_count < 3) {
                $order->update_meta_data('ecomdrive_sync_retry_count', $retry_count + 1);
                $order->save();

                // Schedule retry with exponential backoff (1min, 5min, 15min)
                $delay = pow(5, $retry_count) * 60;
                if (function_exists('as_schedule_single_action')) {
                    as_schedule_single_action(
                        time() + $delay,
                        'ecomdrive_process_order_tracking',
                        array('order_id' => $order_id),
                        'ecomdrive'
                    );
                }
            }
            return;
        }

        // Mark order as tracked
        $order->update_meta_data('ecomdrive_order_tracked', true);
        $order->delete_meta_data('ecomdrive_order_queued');
        $order->delete_meta_data('ecomdrive_sync_retry_count');
        $order->save();
    }
}
