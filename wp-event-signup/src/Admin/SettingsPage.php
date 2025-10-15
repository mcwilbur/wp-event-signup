<?php
namespace EventSignup\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SettingsPage {
    const OPTION_KEY = 'wes_settings';

    public static function add_menu_page() {
        add_options_page(
            __( 'Event Signup', 'wp-event-signup' ),
            __( 'Event Signup', 'wp-event-signup' ),
            'manage_options',
            'wes-settings',
            array( __CLASS__, 'render_page' )
        );
    }

    public static function register_settings() {
        register_setting( 'wes_settings_group', self::OPTION_KEY, array( __CLASS__, 'sanitize_settings' ) );

        add_settings_section( 'wes_main_section', __( 'General settings', 'wp-event-signup' ), '__return_false', 'wes-settings' );
add_settings_field( 'show_availability', __( 'Show ticket availability on forms', 'wp-event-signup' ), array( __CLASS__, 'field_show_availability' ), 'wes-settings', 'wes_main_section' );

        add_settings_field( 'name_placeholder', __( 'Name placeholder', 'wp-event-signup' ), array( __CLASS__, 'field_name_placeholder' ), 'wes-settings', 'wes_main_section' );
        add_settings_field( 'email_placeholder', __( 'Email placeholder', 'wp-event-signup' ), array( __CLASS__, 'field_email_placeholder' ), 'wes-settings', 'wes_main_section' );
        add_settings_field( 'submit_button_text', __( 'Submit button text', 'wp-event-signup' ), array( __CLASS__, 'field_submit_button_text' ), 'wes-settings', 'wes_main_section' );

        add_settings_section( 'wes_email_section', __( 'Email templates', 'wp-event-signup' ), '__return_false', 'wes-settings' );
        add_settings_field( 'confirmation_subject', __( 'Confirmation subject', 'wp-event-signup' ), array( __CLASS__, 'field_confirmation_subject' ), 'wes-settings', 'wes_email_section' );
        add_settings_field( 'confirmation_body', __( 'Confirmation email body', 'wp-event-signup' ), array( __CLASS__, 'field_confirmation_body' ), 'wes-settings', 'wes_email_section' );
        add_settings_field( 'deletion_subject', __( 'Deletion subject', 'wp-event-signup' ), array( __CLASS__, 'field_deletion_subject' ), 'wes-settings', 'wes_email_section' );
        add_settings_field( 'deletion_body', __( 'Deletion email body', 'wp-event-signup' ), array( __CLASS__, 'field_deletion_body' ), 'wes-settings', 'wes_email_section' );
    }

    public static function sanitize_settings( $input ) {
        $output = array();
        $output['name_placeholder'] = isset( $input['name_placeholder'] ) ? sanitize_text_field( $input['name_placeholder'] ) : '';
        $output['email_placeholder'] = isset( $input['email_placeholder'] ) ? sanitize_text_field( $input['email_placeholder'] ) : '';
        $output['submit_button_text'] = isset( $input['submit_button_text'] ) ? sanitize_text_field( $input['submit_button_text'] ) : '';
$output['show_availability'] = ! empty( $input['show_availability'] ) ? 1 : 0;

        $output['confirmation_subject'] = isset( $input['confirmation_subject'] ) ? sanitize_text_field( $input['confirmation_subject'] ) : '';
        // allow some HTML in body but sanitize
        $output['confirmation_body'] = isset( $input['confirmation_body'] ) ? wp_kses_post( $input['confirmation_body'] ) : '';

        $output['deletion_subject'] = isset( $input['deletion_subject'] ) ? sanitize_text_field( $input['deletion_subject'] ) : '';
        $output['deletion_body'] = isset( $input['deletion_body'] ) ? wp_kses_post( $input['deletion_body'] ) : '';

        return $output;
    }

    public static function get_settings() {
        $defaults = array(
            'name_placeholder' => __( 'Full name', 'wp-event-signup' ),
            'email_placeholder' => __( 'Email address', 'wp-event-signup' ),
            'submit_button_text' => __( 'Register', 'wp-event-signup' ),
            'show_availability' => 1, // show by default
            'confirmation_subject' => __( 'Registration confirmation', 'wp-event-signup' ),
            'confirmation_body' => "{registrant_name},\n\n" . __( "Thanks for registering for {event_name}.", 'wp-event-signup' ),
            'deletion_subject' => __( 'Registration cancelled', 'wp-event-signup' ),
            'deletion_body' => "{registrant_name},\n\n" . __( "Your registration for {event_name} has been cancelled.", 'wp-event-signup' ),
        );

        $opts = get_option( self::OPTION_KEY, array() );
        return wp_parse_args( $opts, $defaults );
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'Insufficient permissions', 'wp-event-signup' ) );
        }

        $settings = self::get_settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Event Signup Settings', 'wp-event-signup' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'wes_settings_group' );
                do_settings_sections( 'wes-settings' );
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"></th>
                        <td>
                            <?php submit_button(); ?>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
        <?php
    }

    // Field callbacks
    public static function field_name_placeholder() {
        $s = self::get_settings();
        printf( '<input type="text" name="%s[name_placeholder]" value="%s" class="regular-text" />', esc_attr( self::OPTION_KEY ), esc_attr( $s['name_placeholder'] ) );
    }

    public static function field_email_placeholder() {
        $s = self::get_settings();
        printf( '<input type="text" name="%s[email_placeholder]" value="%s" class="regular-text" />', esc_attr( self::OPTION_KEY ), esc_attr( $s['email_placeholder'] ) );
    }

    public static function field_submit_button_text() {
        $s = self::get_settings();
        printf( '<input type="text" name="%s[submit_button_text]" value="%s" class="regular-text" />', esc_attr( self::OPTION_KEY ), esc_attr( $s['submit_button_text'] ) );
    }

    public static function field_confirmation_subject() {
        $s = self::get_settings();
        printf( '<input type="text" name="%s[confirmation_subject]" value="%s" class="regular-text" />', esc_attr( self::OPTION_KEY ), esc_attr( $s['confirmation_subject'] ) );
    }

    public static function field_confirmation_body() {
        $s = self::get_settings();
        wp_editor( $s['confirmation_body'], 'wes_confirmation_body', array( 'textarea_name' => esc_attr( self::OPTION_KEY ) . '[confirmation_body]', 'textarea_rows' => 8 ) );
    }

    public static function field_deletion_subject() {
        $s = self::get_settings();
        printf( '<input type="text" name="%s[deletion_subject]" value="%s" class="regular-text" />', esc_attr( self::OPTION_KEY ), esc_attr( $s['deletion_subject'] ) );
    }

    public static function field_deletion_body() {
        $s = self::get_settings();
        wp_editor( $s['deletion_body'], 'wes_deletion_body', array( 'textarea_name' => esc_attr( self::OPTION_KEY ) . '[deletion_body]', 'textarea_rows' => 8 ) );
    }
}
