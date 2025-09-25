<?php
// File: src/Frontend/Shortcode.php
namespace EventSignup\Frontend;


if (! defined('ABSPATH')) {
    exit;
}


class Shortcode
{
    public static function register()
    {
        add_shortcode('es_event_signup', array(__CLASS__, 'render_shortcode'));
        // Enqueue assets when shortcode is present (we also enqueue globally for simplicity)
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }


    public static function enqueue_assets()
    {
        $frontend_js = WES_PLUGIN_DIR . 'assets/js/frontend.js';
        wp_enqueue_style('wes-frontend-style', WES_PLUGIN_URL . 'assets/css/frontend.css', array(), file_exists(WES_PLUGIN_DIR . 'assets/css/frontend.css') ? filemtime(WES_PLUGIN_DIR . 'assets/css/frontend.css') : null);
        wp_enqueue_script('wes-frontend', WES_PLUGIN_URL . 'assets/js/frontend.js', array('jquery'), file_exists($frontend_js) ? filemtime($frontend_js) : '0.1.0', true);

        wp_localize_script('wes-frontend', 'WES_FRONTEND', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('es_register'),
            'i18n' => array(
                'sending' => __('Sending...', 'wp-event-signup'),
                'success' => __('Registration successful — a confirmation email has been sent.', 'wp-event-signup'),
                'error' => __('There was a problem processing your registration.', 'wp-event-signup'),
            ),
        ));
    }


    public static function render_shortcode($atts = array())
    {
        $atts = shortcode_atts(array(
            'id' => 0,
            'mode' => 'embed', // or modal
            'button_text' => ''
        ), $atts, 'es_event_signup');


        $event_id = absint($atts['id']);
        if (! $event_id) {
            return '<!-- es_event_signup: missing id -->';
        }


        $event = get_post($event_id);
        if (! $event || $event->post_type !== 'es_event') {
            return '<!-- es_event_signup: invalid event id -->';
        }


        // Load tickets from post meta
        $tickets = get_post_meta($event_id, '\\EventSignup\\Admin\\EventEditScreen::META_KEY', true);
        if (! is_array($tickets)) {
            $tickets = get_post_meta($event_id, 'wes_tickets', true); // fallback
            if (! is_array($tickets)) {
                $tickets = array();
            }
        }


        return FormRenderer::render_form($event, $tickets, $atts);
    }
}
