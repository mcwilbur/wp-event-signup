<?php
// File: src/Frontend/AjaxHandler.php
namespace EventSignup\Frontend;

use EventSignup\Helpers\SpamProtection;


if (! defined('ABSPATH')) {
    exit;
}


class AjaxHandler
{
    public static function register()
    {
        add_action('wp_ajax_es_register', array(__CLASS__, 'handle'));
        add_action('wp_ajax_nopriv_es_register', array(__CLASS__, 'handle'));
    }


    public static function handle()
    {
        // Expect POST
        if (empty($_POST)) {
            wp_send_json_error(array('message' => __('No data received', 'wp-event-signup')));
        }


        // Check nonce
        $nonce = isset($_POST['es_register_nonce']) ? wp_unslash($_POST['es_register_nonce']) : '';
        if (! wp_verify_nonce($nonce, 'es_register')) {
            wp_send_json_error(array('message' => __('Security check failed', 'wp-event-signup')), 403);
        }

        $event_id = isset($_POST['event_id']) ? absint($_POST['event_id']) : 0;
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $ticket_key = isset($_POST['ticket_key']) ? sanitize_text_field(wp_unslash($_POST['ticket_key'])) : '';


        if (! $event_id || empty($name) || empty($email) || empty($ticket_key)) {
            wp_send_json_error(array('message' => __('Missing required fields', 'wp-event-signup')), 422);
        }

        // Honeypot check
        if (SpamProtection::is_honeypot_triggered($_POST)) {
            wp_send_json_error(array('message' => __('Spam detected', 'wp-event-signup')), 422);
        }

        // Rate limit check
        $ip = SpamProtection::get_client_ip();
        $rl = SpamProtection::check_and_record($ip, $event_id);
        if (is_wp_error($rl)) {
            wp_send_json_error(array('message' => $rl->get_error_message()), 429);
        }
        // Load tickets and validate ticket_key
        $tickets = get_post_meta($event_id, 'wes_tickets', true);
        if (! is_array($tickets)) {
            $tickets = array();
        }


        $found_ticket = null;
        foreach ($tickets as $t) {
            if (isset($t['key']) && $t['key'] === $ticket_key) {
                $found_ticket = $t;
                break;
            }
        }


        if (! $found_ticket) {
            wp_send_json_error(array('message' => __('Selected ticket option is invalid', 'wp-event-signup')), 422);
        }


        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';


        // Duplicate check
        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_id = %d AND registrant_email = %s AND status = 'active'", $event_id, $email));
        if ($exists > 0) {
            wp_send_json_error(array('message' => __('You have already registered for this event with this email', 'wp-event-signup')), 409);
        }


        $data = array(
            'event_id' => $event_id,
            'ticket_key' => $found_ticket['key'],
            'ticket_label' => $found_ticket['label'],
            'price' => isset($found_ticket['price']) ? $found_ticket['price'] : 0.00,
            'registrant_name' => $name,
            'registrant_email' => $email,
            'registration_time' => current_time('mysql', 1),
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
            'extra_meta' => '',
            'status' => 'active',
            'confirmation_sent' => 0,
        );


        $inserted = $wpdb->insert($table, $data);
        if (! $inserted) {
            wp_send_json_error(array('message' => __('Failed to save registration', 'wp-event-signup')), 500);
        }


        $registration_id = (int) $wpdb->insert_id;
        $data['id'] = $registration_id;


        // Send confirmation email (best-effort)
        require_once WES_PLUGIN_DIR . 'src/Email/EmailManager.php';
        $sent = \EventSignup\Email\EmailManager::send_confirmation($data);


        if ($sent) {
            // mark confirmation_sent
            $wpdb->update($table, array('confirmation_sent' => 1), array('id' => $registration_id));
        }


        do_action('es_registration_created', $data, $event_id);


        wp_send_json_success(array('message' => __('Registration saved', 'wp-event-signup'), 'registration_id' => $registration_id));
    }
}
