<?php
namespace EventSignup\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SpamProtection {
    // Default limits (can be made configurable later)
    const RATE_LIMIT = 5; // max submissions
    const RATE_WINDOW = 3600; // seconds (1 hour)

    /**
     * Basic IP + event rate limiting using transients. Returns true on allow, WP_Error on limit.
     *
     * @param string $ip
     * @param int $event_id
     * @return true|\WP_Error
     */
    public static function check_and_record( $ip, $event_id = 0 ) {
        if ( empty( $ip ) ) {
            $ip = 'unknown';
        }

        $key = 'wes_rl_' . md5( $ip . '|' . (int) $event_id );
        $count = (int) get_transient( $key );

        if ( $count >= self::RATE_LIMIT ) {
            return new \WP_Error( 'rate_limited', __( 'Too many submissions. Please try again later.', 'wp-event-signup' ), array( 'status' => 429 ) );
        }

        $count++;
        set_transient( $key, $count, self::RATE_WINDOW );

        return true;
    }

    /**
     * Simple honeypot check. If the honeypot field is filled, treat as spam.
     *
     * @param array $data
     * @return bool
     */
    public static function is_honeypot_triggered( $data ) {
        if ( ! is_array( $data ) ) {
            return false;
        }

        if ( isset( $data['wes_hp'] ) && ! empty( $data['wes_hp'] ) ) {
            return true;
        }

        return false;
    }

    /**
     * Helper to get a client's IP address (best-effort)
     */
    public static function get_client_ip() {
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        }
        if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $parts = explode( ',', $_SERVER['HTTP_X_FORWARDED_FOR'] );
            return sanitize_text_field( wp_unslash( trim( $parts[0] ) ) );
        }
        if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }
        return '';
    }
}
