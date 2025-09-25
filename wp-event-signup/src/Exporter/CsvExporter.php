<?php
namespace EventSignup\Exporter;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CsvExporter {
    public static function output_csv( $rows, $filename = 'export.csv' ) {
        if ( headers_sent() ) {
            return false;
        }

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . esc_attr( $filename ) . '"' );

        $output = fopen( 'php://output', 'w' );

        // Header row
        $header = array( 'registration_id', 'event_id', 'event_name', 'registrant_name', 'registrant_email', 'ticket_key', 'ticket_label', 'price', 'registration_time', 'ip_address' );
        fputcsv( $output, $header );

        foreach ( $rows as $r ) {
            // If rows come from DB as objects or arrays, normalize
            $row = (array) $r;
            $event = get_post( isset( $row['event_id'] ) ? $row['event_id'] : 0 );
            $event_name = $event ? $event->post_title : '';

            $line = array(
                isset( $row['id'] ) ? $row['id'] : '',
                isset( $row['event_id'] ) ? $row['event_id'] : '',
                $event_name,
                isset( $row['registrant_name'] ) ? $row['registrant_name'] : '',
                isset( $row['registrant_email'] ) ? $row['registrant_email'] : '',
                isset( $row['ticket_key'] ) ? $row['ticket_key'] : '',
                isset( $row['ticket_label'] ) ? $row['ticket_label'] : '',
                isset( $row['price'] ) ? $row['price'] : '',
                isset( $row['registration_time'] ) ? $row['registration_time'] : '',
                isset( $row['ip_address'] ) ? $row['ip_address'] : '',
            );

            fputcsv( $output, $line );
        }

        fclose( $output );
        exit;
    }
}
