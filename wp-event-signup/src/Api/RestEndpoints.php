<?php

namespace EventSignup\Api;

use EventSignup\Helpers\SpamProtection;


if (! defined('ABSPATH')) {
    exit;
}

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

class RestEndpoints extends WP_REST_Controller
{
    public function register_routes()
    {
        $namespace = 'es/v1';

        register_rest_route($namespace, '/events/(?P<id>\d+)/registrations', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_event_registrations'),
            'permission_callback' => function (WP_REST_Request $request) {
                return current_user_can('manage_options');
            },
            'args' => array(
                'id' => array('required' => true, 'validate_callback' => 'is_numeric'),
                'page' => array('required' => false),
                'per_page' => array('required' => false),
                's' => array('required' => false),
            ),
        ));

        register_rest_route($namespace, '/register', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'register_via_rest'),
            'permission_callback' => array(__CLASS__, 'register_permission'),
            'args' => array(
                'event_id' => array('required' => true, 'type' => 'integer'),
                'name' => array('required' => true, 'type' => 'string'),
                'email' => array('required' => true, 'type' => 'string'),
                'ticket_key' => array('required' => true, 'type' => 'string'),
                'nonce' => array('required' => true, 'type' => 'string'),
            ),
        ));
    }

    public static function get_event_registrations(WP_REST_Request $request)
    {
        $event_id = (int) $request->get_param('id');
        $page = max(1, (int) $request->get_param('page'));
        $per_page = $request->get_param('per_page') ? (int) $request->get_param('per_page') : 50;
        $search = $request->get_param('s');

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        $where_sql = $wpdb->prepare("WHERE event_id = %d AND status = 'active'", $event_id);
        $params = array();

        if (! empty($search)) {
            $like = '%' . $wpdb->esc_like(sanitize_text_field($search)) . '%';
            $where_sql .= $wpdb->prepare(" AND (registrant_name LIKE %s OR registrant_email LIKE %s)", $like, $like);
        }

        $offset = ($page - 1) * $per_page;

        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table $where_sql ORDER BY registration_time DESC LIMIT %d, %d", $offset, $per_page), ARRAY_A);
        if ($rows === null) {
            return new WP_Error('db_error', __('Database error', 'wp-event-signup'), array('status' => 500));
        }

        // sanitize output
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id' => (int) $r['id'],
                'event_id' => (int) $r['event_id'],
                'registrant_name' => $r['registrant_name'],
                'registrant_email' => $r['registrant_email'],
                'ticket_key' => $r['ticket_key'],
                'ticket_label' => $r['ticket_label'],
                'price' => $r['price'],
                'registration_time' => $r['registration_time'],
                'ip_address' => $r['ip_address'],
            );
        }

        $response = new WP_REST_Response($out);
        $response->set_status(200);
        return $response;
    }

    public static function register_permission(WP_REST_Request $request)
    {
        // Allow both authenticated and unauthenticated; but require a valid nonce for CSRF protection
        $nonce = $request->get_param('nonce');
        if (! $nonce) {
            return new WP_Error('rest_forbidden', __('Missing nonce', 'wp-event-signup'), array('status' => 403));
        }

        if (! wp_verify_nonce($nonce, 'es_register')) {
            return new WP_Error('rest_forbidden', __('Invalid nonce', 'wp-event-signup'), array('status' => 403));
        }

        return true;
    }

    public function register_via_rest(WP_REST_Request $request)
    {
        $event_id = (int) $request->get_param('event_id');
        $name = sanitize_text_field($request->get_param('name'));
        $email = sanitize_email($request->get_param('email'));

        // Accept either 'ticket_key' or array 'ticket_keys'
        $ticket_keys = array();
        $tk = $request->get_param('ticket_keys');
        if (! empty($tk)) {
            $ticket_keys = array_map('sanitize_text_field', (array) $tk);
        } elseif ($request->get_param('ticket_key')) {
            $ticket_keys = array(sanitize_text_field($request->get_param('ticket_key')));
        }

        if (! $event_id || empty($name) || empty($email) || empty($ticket_keys)) {
            return new WP_Error('invalid_data', __('Missing required fields', 'wp-event-signup'), array('status' => 422));
        }

        // Validate ticket keys
        $tickets = get_post_meta($event_id, 'wes_tickets', true);
        if (! is_array($tickets)) {
            $tickets = array();
        }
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
                return new WP_Error('invalid_ticket', __('Selected ticket option is invalid', 'wp-event-signup'), array('status' => 422));
            }
            $selected[] = $tickets_lookup[$tk];
            $total_price += floatval(isset($tickets_lookup[$tk]['price']) ? $tickets_lookup[$tk]['price'] : 0);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        // capacity checks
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
            return new WP_Error('sold_out', $msg, array('status' => 409));
        }


        
        // Honeypot check (REST clients can pass 'wes_hp' optionally)
        if (SpamProtection::is_honeypot_triggered($request->get_params())) {
            return new WP_Error('spam_detected', __('Spam detected', 'wp-event-signup'), array('status' => 422));
        }

        // Rate limit (use get_client_ip)
        $ip = SpamProtection::get_client_ip();
        $rl = SpamProtection::check_and_record($ip, $event_id);
        if (is_wp_error($rl)) {
            return $rl; // contains status 429
        }


        // Duplicate check
        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_id = %d AND registrant_email = %s AND status = 'active'", $event_id, $email));
        if ($exists > 0) {
            return new WP_Error('duplicate', __('You have already registered for this event with this email', 'wp-event-signup'), array('status' => 409));
        }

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
            return new WP_Error('db_error', __('Failed to save registration', 'wp-event-signup'), array('status' => 500));
        }

        $registration_id = (int) $wpdb->insert_id;
        $data['id'] = $registration_id;

        // Send confirmation email
        $preview_url = null;
        if (class_exists('\\EventSignup\\Email\\EmailManager')) {
            $res = \EventSignup\Email\EmailManager::send_confirmation($data);
            if (is_array($res) && ! empty($res['ok']) && ! empty($res['preview_url'])) {
                $preview_url = $res['preview_url'];
            } elseif (is_array($res) && ! empty($res['ok'])) {
                $wpdb->update($table, array('confirmation_sent' => 1), array('id' => $registration_id));
            }
        }

        do_action('es_registration_created', $data, $event_id);

        $payload = array('registration_id' => $registration_id);
        if ($preview_url) {
            $payload['preview_url'] = $preview_url;
        }

        $response = new WP_REST_Response($payload, 201);
        return $response;
    }
}
