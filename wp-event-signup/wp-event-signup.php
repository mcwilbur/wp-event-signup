<?php
/**
 * Plugin Name: WP Event Signup
 * Plugin URI:  https://example.com/wp-event-signup
 * Description: Create event signup forms with multiple ticket options, registration management, and CSV export.
 * Version:     0.1.1
 * Author:      Your Name
 * Text Domain: wp-event-signup
 * Domain Path: /languages
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'WES_PLUGIN_FILE', __FILE__ );
define( 'WES_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WES_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WES_NAMESPACE', 'EventSignup' );

// Simple PSR-4-ish autoloader for the src/ directory
spl_autoload_register( function ( $class ) {
    $prefix = 'EventSignup\\';
    $base_dir = WES_PLUGIN_DIR . 'src/';

    // does the class use the namespace prefix?
    $len = strlen( $prefix );
    if ( strncmp( $prefix, $class, $len ) !== 0 ) {
        return;
    }

    // get the relative class name
    $relative_class = substr( $class, $len );

    // replace namespace separators with directory separators, append with .php
    $file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

// Bootstrap the plugin
add_action( 'plugins_loaded', function() {
    // Load textdomain
    load_plugin_textdomain( 'wp-event-signup', false, dirname( plugin_basename( WES_PLUGIN_FILE ) ) . '/languages' );

    // Initialize main plugin class
    if ( class_exists( 'EventSignup\\Plugin' ) ) {
        EventSignup\Plugin::instance();
    }

    // Wire admin edit handlers (ensure class exists before hooking)
    if ( is_admin() && class_exists( '\\EventSignup\\Admin\\RegistrationsList' ) ) {
        add_action( 'admin_enqueue_scripts', array( '\\EventSignup\\Admin\\RegistrationsList', 'enqueue_assets' ) );
    }

    // Wire admin edit handlers (ensure class exists before hooking)
    if ( is_admin() && class_exists( '\\EventSignup\\Admin\\EventEditScreen' ) ) {
        // meta boxes and save handlers for the event edit screen
        add_action( 'add_meta_boxes', array( '\\EventSignup\\Admin\\EventEditScreen', 'add_meta_boxes' ) );
        add_action( 'save_post', array( '\\EventSignup\\Admin\\EventEditScreen', 'save_post' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( '\\EventSignup\\Admin\\EventEditScreen', 'enqueue_assets' ) );
    }
} );

// Activation and deactivation hooks
register_activation_hook( __FILE__, array( '\\EventSignup\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\EventSignup\\Installer', 'deactivate' ) );

// NOTE: The main Plugin class and other classes live in src/ and are autoloaded. Below is only a lightweight inline fallback
// for environments that open the file in the editor. The actual heavy lifting lives in src/Plugin.php etc.

// Provide a small helper in case tests or environments load this file directly.
if ( ! class_exists( 'EventSignup\\Plugin' ) ) {
    // Minimal fallback Plugin class to ensure admin menu and CPT registration if src/Plugin.php not loaded yet.
    class_alias( '\\EventSignup\\FallbackPlugin', 'EventSignup\\Plugin' );
}

// Provide a lightweight fallback implementation (only used if src/Plugin.php is unavailable)
if ( ! class_exists( '\\EventSignup\\FallbackPlugin' ) ) {
    //namespace EventSignup;
    class FallbackPlugin {
        private static $instance;
        public static function instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }
        private function __construct() {
            add_action( 'init', array( $this, 'register_post_types' ) );
            add_action( 'admin_menu', array( $this, 'register_admin_pages' ) );
        }
        public function register_post_types() {
            $labels = array(
                'name' => __( 'Event Forms', 'wp-event-signup' ),
                'singular_name' => __( 'Event Form', 'wp-event-signup' ),
                'menu_name' => __( 'Event Forms', 'wp-event-signup' ),
            );
            $args = array(
                'labels' => $labels,
                'public' => true,
                'show_in_menu' => true,
                'supports' => array( 'title', 'editor' ),
                'has_archive' => true,
            );
            register_post_type( 'es_event', $args );
        }
        public function register_admin_pages() {
            add_options_page( __( 'Event Signup', 'wp-event-signup' ), __( 'Event Signup', 'wp-event-signup' ), 'manage_options', 'wes-settings', array( $this, 'render_settings' ) );
        }
        public function render_settings() {
            echo '<div class="wrap"><h1>' . esc_html( __( 'Event Signup Settings', 'wp-event-signup' ) ) . '</h1><p>' . esc_html__( 'Settings will be available here in later implementations.', 'wp-event-signup' ) . '</p></div>';
        }
    }
}

// End of bootstrap file
