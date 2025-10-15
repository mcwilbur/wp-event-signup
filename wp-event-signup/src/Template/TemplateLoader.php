<?php
// File: src/Template/TemplateLoader.php
namespace EventSignup\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TemplateLoader {
    /**
     * Render a template with variables. Looks first in the active theme under
     * {theme}/wp-event-signup/<template>, then falls back to plugin /templates/.
     *
     * @param string $template_filename e.g. 'frontend/form.php' or 'admin/registrations-list.php'
     * @param array $vars variables to extract for the template
     * @param bool $return whether to return the rendered HTML instead of echoing
     * @return string|null
     */
    public static function render( $template_filename, $vars = array(), $return = false ) {
        // prepare potential theme paths
        $theme_path = trailingslashit( get_stylesheet_directory() ) . 'wp-event-signup/' . ltrim( $template_filename, '\\/');
        $parent_theme_path = trailingslashit( get_template_directory() ) . 'wp-event-signup/' . ltrim( $template_filename, '\\/');

        // plugin path
        $plugin_path = trailingslashit( WES_PLUGIN_DIR ) . 'templates/' . ltrim( $template_filename, '\\/');

        // choose first readable file
        $file = null;
        if ( file_exists( $theme_path ) ) {
            $file = $theme_path;
        } elseif ( file_exists( $parent_theme_path ) ) {
            $file = $parent_theme_path;
        } elseif ( file_exists( $plugin_path ) ) {
            $file = $plugin_path;
        }

        if ( ! $file ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[WES] Template not found: ' . $template_filename );
            }
            return null;
        }

        // extract variables safely
        if ( is_array( $vars ) ) {
            // keep original scope safe by extracting into local scope
            extract( $vars, EXTR_SKIP );
        }

        if ( $return ) {
            ob_start();
            include $file;
            return ob_get_clean();
        }

        include $file;
        return null;
    }
}
