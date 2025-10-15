<?php
namespace EventSignup\Exporter;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CsvExporter {
    public static function register_hooks() {
        add_action( 'admin_post_wes_export_registrations', array( __CLASS__, 'handle_admin_post' ) );
    }

    public static function handle_admin_post() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'Insufficient permissions', 'wp-event-signup' ) );
        }

        $nonce = isset( $_REQUEST['wes_export_nonce'] ) ? wp_unslash( $_REQUEST['wes_export_nonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'wes_export_registrations' ) ) {
            wp_die( __( 'Security check failed', 'wp-event-signup' ) );
        }

        $ids = isset( $_REQUEST['registrations'] ) ? (array) $_REQUEST['registrations'] : array();
        $ids = array_map( 'absint', $ids );
        $ids = array_filter( $ids );

        if ( empty( $ids ) ) {
            wp_die( __( 'No registrations selected', 'wp-event-signup' ) );
        }

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $query = "SELECT id, event_id, registrant_name, registrant_email, ticket_key, ticket_label, price, registration_time, ip_address, extra_meta FROM {$table} WHERE id IN ( {$placeholders} ) ORDER BY registration_time DESC";
        $prepared = $wpdb->prepare( $query, ...$ids );
        $rows = $wpdb->get_results( $prepared, ARRAY_A );

        // Defensive check
        if ( headers_sent( $file, $line ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[WES] CsvExporter: headers already sent in ' . $file . ' on line ' . $line );
            }
            wp_die( __( 'Unable to start CSV download — output was sent earlier. Check logs.', 'wp-event-signup' ) );
        }

        $filename = 'wes-registrations-selected-' . date( 'Y-m-d-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        $output = fopen( 'php://output', 'w' );
        // BOM for Excel
        fprintf( $output, chr(0xEF) . chr(0xBB) . chr(0xBF) );

        fputcsv( $output, array( 'id', 'event_id', 'registrant_name', 'registrant_email', 'ticket_key', 'ticket_label', 'price', 'registration_time', 'ip_address', 'extra_meta' ) );

        if ( ! empty( $rows ) ) {
            foreach ( $rows as $r ) {
                $line = array(
                    $r['id'],
                    $r['event_id'],
                    $r['registrant_name'],
                    $r['registrant_email'],
                    $r['ticket_key'],
                    $r['ticket_label'],
                    $r['price'],
                    $r['registration_time'],
                    $r['ip_address'],
                    $r['extra_meta'],
                );
                fputcsv( $output, $line );
            }
        }

        fclose( $output );
        exit;
    }
}
