<?php
/**
 * Deletion/cancellation email template (HTML)
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?><!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php esc_html_e( 'Registration cancelled', 'wp-event-signup' ); ?></title>
</head>
<body style="font-family: -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;line-height:1.4;color:#222;">
    <div style="max-width:700px;margin:0 auto;padding:24px;">
        <h1><?php esc_html_e( 'Registration cancelled', 'wp-event-signup' ); ?></h1>
        <p><?php printf( esc_html__( 'Hello %s,', 'wp-event-signup' ), esc_html( $vars['registrant_name'] ) ); ?></p>
        <p><?php printf( esc_html__( 'Your registration (ID: %s) for %s has been cancelled by the event administrator.', 'wp-event-signup' ), esc_html( $vars['registration_id'] ), esc_html( $vars['event_name'] ) ); ?></p>
        <hr />
        <p style="font-size:.9em;color:#666;"><?php printf( esc_html__( 'Sent by %s', 'wp-event-signup' ), esc_html( $vars['site_name'] ) ); ?></p>
    </div>
</body>
</html>