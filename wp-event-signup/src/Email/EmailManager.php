<?php

// File: src/Email/EmailManager.php
namespace EventSignup\Email;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EmailManager {
    /**
     * Send confirmation email using templates from settings (with placeholders).
     * $registration is an array with keys matching DB columns.
     */
    public static function send_confirmation( $registration ) {
        // Fetch templates from settings
        $settings = self::get_settings();

        $subject_tmpl = isset( $settings['confirmation_subject'] ) ? $settings['confirmation_subject'] : __( 'Registration confirmation', 'wp-event-signup' );
        $body_tmpl = isset( $settings['confirmation_body'] ) ? $settings['confirmation_body'] : "{registrant_name},\n\n" . __( "Thanks for registering for {event_name}.", 'wp-event-signup' );

        $vars = self::build_vars( $registration );
        $vars = apply_filters( 'es_email_template_vars', $vars, $registration );

        $subject = self::interpolate( $subject_tmpl, $vars );
        $body = self::interpolate( $body_tmpl, $vars );

        $headers = array();
        // detect simple HTML presence
        if ( strpos( $body, '<' ) !== false && strpos( $body, '>' ) !== false ) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        }

        $to = isset( $vars['registrant_email'] ) ? $vars['registrant_email'] : '';
        if ( empty( $to ) ) {
            return false;
        }

        return wp_mail( $to, $subject, $body, $headers );
    }

    /**
     * Send deletion notification email.
     */
    public static function send_deletion( $registration ) {
        $settings = self::get_settings();

        $subject_tmpl = isset( $settings['deletion_subject'] ) ? $settings['deletion_subject'] : __( 'Registration cancelled', 'wp-event-signup' );
        $body_tmpl = isset( $settings['deletion_body'] ) ? $settings['deletion_body'] : "{registrant_name},\n\n" . __( "Your registration for {event_name} has been cancelled.", 'wp-event-signup' );

        $vars = self::build_vars( $registration );
        $vars = apply_filters( 'es_email_template_vars', $vars, $registration );

        $subject = self::interpolate( $subject_tmpl, $vars );
        $body = self::interpolate( $body_tmpl, $vars );

        $headers = array();
        if ( strpos( $body, '<' ) !== false && strpos( $body, '>' ) !== false ) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        }

        $to = isset( $vars['registrant_email'] ) ? $vars['registrant_email'] : '';
        if ( empty( $to ) ) {
            return false;
        }

        return wp_mail( $to, $subject, $body, $headers );
    }

    /**
     * Build interpolation variables array from registration and event data
     * Returns associative array of placeholders without braces, e.g. ['event_name' => '...']
     */
    private static function build_vars( $registration ) {
        $event = get_post( isset( $registration['event_id'] ) ? $registration['event_id'] : 0 );

        $event_date = '';
        if ( $event ) {
            // prefer post meta 'event_date' if set, otherwise post_date
            $meta_date = get_post_meta( $event->ID, 'event_date', true );
            $timestamp = $meta_date ? strtotime( $meta_date ) : strtotime( $event->post_date );
            if ( $timestamp ) {
                $event_date = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
            }
        }

        $vars = array(
            'event_name' => $event ? $event->post_title : '',
            'event_date' => $event_date,
            'ticket_label' => isset( $registration['ticket_label'] ) ? $registration['ticket_label'] : '',
            'ticket_price' => isset( $registration['price'] ) ? $registration['price'] : '',
            'registrant_name' => isset( $registration['registrant_name'] ) ? $registration['registrant_name'] : '',
            'registrant_email' => isset( $registration['registrant_email'] ) ? $registration['registrant_email'] : '',
            'registration_id' => isset( $registration['id'] ) ? $registration['id'] : '',
            'site_name' => get_bloginfo( 'name' ),
            'site_url' => get_bloginfo( 'url' ),
            'admin_email' => get_option( 'admin_email' ),
        );

        return $vars;
    }

    /**
     * Replace placeholders like {event_name} with values from $vars array.
     */
    private static function interpolate( $template, $vars ) {
        if ( empty( $template ) ) {
            return '';
        }

        // Prepare replacements
        $replace = array();
        foreach ( $vars as $k => $v ) {
            $replace['{' . $k . '}'] = $v;
        }

        $result = strtr( $template, $replace );
        return $result;
    }

    /**
     * Get templates/settings from SettingsPage if available
     */
    private static function get_settings() {
        if ( class_exists( '\\EventSignup\\Admin\\SettingsPage' ) ) {
            return \EventSignup\Admin\SettingsPage::get_settings();
        }

        // fallback defaults
        return array(
            'confirmation_subject' => __( 'Registration confirmation', 'wp-event-signup' ),
            'confirmation_body' => "{registrant_name},\n\n" . __( "Thanks for registering for {event_name}.", 'wp-event-signup' ),
            'deletion_subject' => __( 'Registration cancelled', 'wp-event-signup' ),
            'deletion_body' => "{registrant_name},\n\n" . __( "Your registration for {event_name} has been cancelled.", 'wp-event-signup' ),
        );
    }
}



