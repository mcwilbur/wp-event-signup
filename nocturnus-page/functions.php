<?php
// In your child theme's functions.php

/**
 * On the Nocturnus page, remove all enqueued styles and load only the page CSS.
 * Adjust the is_page() check to match the page slug or ID you use.
 */
add_action( 'wp_enqueue_scripts', 'nocturnus_only_page_css', 100 );
function nocturnus_only_page_css() {
    // change this to your page slug OR ID; example uses slug 'nocturnus'
    if ( ! is_page( 'nocturnus' ) ) {
        return;
    }

    // Dequeue and deregister all currently queued styles
    global $wp_styles;
    if ( isset( $wp_styles ) && ! empty( $wp_styles->queue ) ) {
        foreach ( $wp_styles->queue as $handle ) {
            wp_dequeue_style( $handle );
            wp_deregister_style( $handle );
        }
    }

    // Register and enqueue a handle for our page CSS, then add inline CSS from file
    wp_register_style( 'nocturnus-inline', false );
    wp_enqueue_style( 'nocturnus-inline' );


    // load the CSS file (path relative to child theme)
    $css_file = get_stylesheet_directory() . '/templates/nocturnus-inline.css';
    if ( file_exists( $css_file ) ) {
        $css = file_get_contents( $css_file );
        wp_add_inline_style( 'nocturnus-inline', $css );
    } else {
        // Optional: provide a minimal fallback so the page is not empty
        wp_add_inline_style( 'nocturnus-inline', '/* Nocturnus CSS missing: upload templates/nocturnus-inline.css */' );
    }

        $theme_dir = get_stylesheet_directory_uri();

    // Register script (defer & versioning)
    wp_register_script(
        'nocturnus-script',
        $theme_dir . '/templates/nocturnus-script.js',
        array(), // dependencies (add 'jquery' if the script needs it)
        filemtime( get_stylesheet_directory() . '/templates/nocturnus-script.js' ),
        true // in_footer
    );

    // Localize / pass data to the script (ajax URLs, nonces, strings)
    $localize = array(
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'rest_base' => esc_url_raw( rest_url( 'nocturnus/v1/' ) ), // if you have a REST route
        'nonce'    => wp_create_nonce( 'nocturnus_front_nonce' ),
        'site_url' => esc_url_raw( home_url( '/' ) ),
        'lang'     => get_locale(),
    );
    wp_localize_script( 'nocturnus-script', 'NocturnusData', $localize );

    // Enqueue (registered above)
    wp_enqueue_script( 'nocturnus-script' );
}

