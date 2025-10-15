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

        // Accept either single 'ticket_key' or array 'ticket_keys'
        $ticket_keys = array();
        if (isset($_POST['ticket_keys'])) {
            $ticket_keys = array_map('sanitize_text_field', (array) wp_unslash($_POST['ticket_keys']));
        } elseif (isset($_POST['ticket_key'])) {
            $ticket_keys = array(sanitize_text_field(wp_unslash($_POST['ticket_key'])));
        }

        if (! $event_id || empty($name) || empty($email) || empty($ticket_keys)) {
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

        // Load tickets and validate ticket_keys
        $tickets = get_post_meta($event_id, 'wes_tickets', true);
        if (! is_array($tickets)) {
            $tickets = array();
        }

        // Build lookup
        $tickets_lookup = array();
        foreach ($tickets as $t) {
            if (isset($t['key'])) {
                $tickets_lookup[$t['key']] = $t;
            }
        }

        $selected = array();
        $total_price = 0.00;
        foreach ($ticket_keys as $tk) {
            if (! isset($tickets_lookup[$tk])) {
                wp_send_json_error(array('message' => __('Selected ticket option is invalid', 'wp-event-signup')), 422);
            }
            $selected[] = $tickets_lookup[$tk];
            $total_price += floatval(isset($tickets_lookup[$tk]['price']) ? $tickets_lookup[$tk]['price'] : 0);
        }


        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        // capacity checks — ensure each selected ticket has available capacity
        $sold_out_labels = array();
        foreach ($ticket_keys as $tk) {
            if (isset($tickets_lookup[$tk])) {
                $cap = isset($tickets_lookup[$tk]['capacity']) ? intval($tickets_lookup[$tk]['capacity']) : 0;
                if ($cap > 0) {
                    $like = '%"' . $wpdb->esc_like($tk) . '"%';
                    $sold = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_id = %d AND status = 'active' AND ( ticket_key = %s OR extra_meta LIKE %s )", $event_id, $tk, $like));
                    if ($sold >= $cap) {
                        $sold_out_labels[] = isset($tickets_lookup[$tk]['label']) ? $tickets_lookup[$tk]['label'] : $tk;
                    }
                }
            }
        }

        if (! empty($sold_out_labels)) {
            $msg = sprintf(_n('Ticket "%s" is sold out', 'Tickets "%s" are sold out', count($sold_out_labels), 'wp-event-signup'), implode('", "', $sold_out_labels));
            wp_send_json_error(array('message' => $msg), 409);
        }

        // Duplicate check
        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_id = %d AND registrant_email = %s AND status = 'active'", $event_id, $email));
        if ($exists > 0) {
            wp_send_json_error(array('message' => __('You have already registered for this event with this email', 'wp-event-signup')), 409);
        }

        // Prepare data for insert
        $data = array(
            'event_id' => $event_id,
            'ticket_key' => isset($ticket_keys[0]) ? $ticket_keys[0] : '',
            'ticket_label' => implode(', ', array_map(function ($t) {
                return isset($t['label']) ? $t['label'] : '';
            }, $selected)),
            'price' => number_format($total_price, 2, '.', ''),
            'registrant_name' => $name,
            'registrant_email' => $email,
            'registration_time' => current_time('mysql', 1),
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
            'extra_meta' => wp_json_encode(array('selected_tickets' => $ticket_keys)),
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
        if (class_exists('\\EventSignup\\Email\\EmailManager')) {
            $res = \EventSignup\Email\EmailManager::send_confirmation($data);
            if (is_array($res) && ! empty($res['ok'])) {
                if (empty($res['preview_url'])) {
                    $wpdb->update($table, array('confirmation_sent' => 1), array('id' => $registration_id));
                    wp_send_json_success(array('message' => __('Registration saved', 'wp-event-signup'), 'registration_id' => $registration_id));
                } else {
                    // dev preview returned: include URL so client can open in new tab
                    wp_send_json_success(array('message' => __('Registration saved (preview)', 'wp-event-signup'), 'registration_id' => $registration_id, 'preview_url' => $res['preview_url']));
                }
            } else {
                wp_send_json_success(array('message' => __('Registration saved', 'wp-event-signup'), 'registration_id' => $registration_id));
            }
        }

        do_action('es_registration_created', $data, $event_id);

        wp_send_json_success(array('message' => __('Registration saved', 'wp-event-signup'), 'registration_id' => $registration_id));
    }
}
