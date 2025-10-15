<?php
/**
 * Confirmation email template (HTML)
 * Variables available via $vars array:
 * - event_name, event_date, ticket_label, ticket_price, registrant_name, registrant_email, registration_id, site_name, site_url, admin_email, edit_link (optional)
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?><!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( $vars['event_name'] ); ?> - <?php esc_html_e( 'Registration confirmation', 'wp-event-signup' ); ?></title>
</head>
<body style="font-family: -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;line-height:1.4;color:#222;">
    <div style="max-width:700px;margin:0 auto;padding:24px;">
        <h1><?php echo esc_html( $vars['event_name'] ); ?></h1>
        <p><?php printf( esc_html__( 'Bonjour %s,', 'wp-event-signup' ), esc_html( $vars['registrant_name'] ) ); ?></p>
        <p><?php printf( esc_html__( 'Merci pour votre inscription à %s qui aura lieu le %s.', 'wp-event-signup' ), esc_html( $vars['event_name'] ), esc_html( $vars['event_date'] ) ); ?></p>

        <?php if ( ! empty( $vars['ticket_label'] ) ) : ?>
            <h3><?php esc_html_e( 'Ticket', 'wp-event-signup' ); ?></h3>
            <p><?php echo esc_html( $vars['ticket_label'] ); ?> — Total CHF <?php echo esc_html( $vars['ticket_price'] ); ?></p>
        <?php endif; ?>

        <p><?php printf( esc_html__( 'Registration ID: %s', 'wp-event-signup' ), esc_html( $vars['registration_id'] ) ); ?></p>

        <?php if ( ! empty( $vars['edit_link'] ) ) : ?>
            <p><?php printf( __( '<a href="%1$s">Edit your registration</a> (dev/test links only)', 'wp-event-signup' ), esc_url( $vars['edit_link'] ) ); ?></p>
        <?php endif; ?>

        <p>Pour toute question ou modification, contactez-nous en répondant à cet email.</p>

        <hr />
        <p style="font-size:.9em;color:#666;"><?php printf( /* translators: %s = site name */ esc_html__( 'Sent by %s', 'wp-event-signup' ), esc_html( $vars['site_name'] ) ); ?></p>
    </div>
</body>
</html>