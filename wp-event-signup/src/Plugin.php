<?php

namespace EventSignup;

use EventSignup\PostType\EventPostType;

if (! class_exists('\\EventSignup\\Plugin')) {
    class Plugin
    {
        /** @var Plugin */
        private static $instance;


        public static function instance()
        {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }


        private function __construct()
        {
            $this->register_hooks();
        }


        private function register_hooks()
        {
            add_action('init', array($this, 'register_post_types'));
            add_action('init', array('\\EventSignup\\Frontend\\Shortcode', 'register'));
            add_action('init', array('\\EventSignup\\Frontend\\AjaxHandler', 'register'));
            add_action('admin_menu', array($this, 'register_admin_pages'));
            add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
            add_action('wp_enqueue_scripts', array($this, 'frontend_assets'));

            add_action( 'rest_api_init', array( new \EventSignup\Api\RestEndpoints(), 'register_routes' ) );

            \EventSignup\Exporter\CsvExporter::register_hooks();



            // Admin: register the Registrations submenu (only in admin)
            if (is_admin()) {
                add_action('admin_menu', array('\\EventSignup\\Admin\\RegistrationsList', 'register_menu'));
                add_action('admin_menu', array('\\EventSignup\\Admin\\SettingsPage', 'add_menu_page'));
                add_action('admin_init', array('\\EventSignup\\Admin\\SettingsPage', 'register_settings'));
            }
        }


        public function register_post_types()
        {
            EventPostType::register();
        }


        public function register_admin_pages()
        {
            // settings page placeholder (capability checks inside class when built)
            add_options_page(__('Event Signup', 'wp-event-signup'), __('Event Signup', 'wp-event-signup'), 'manage_options', 'wes-settings', array($this, 'render_settings'));
        }


        public function render_settings()
        {
            echo '<div class="wrap">
                <h1>' . esc_html(__('Event Signup Settings', 'wp-event-signup')) . '</h1>
                <p>' . esc_html__('Settings will be available here in later implementations.', 'wp-event-signup') . '</p>
            </div>';
        }


        public function admin_assets($hook)
        {
            // enqueue admin CSS/JS later as needed
        }


        public function frontend_assets()
        {
            // enqueue frontend CSS/JS later as needed
        }
    }
}
