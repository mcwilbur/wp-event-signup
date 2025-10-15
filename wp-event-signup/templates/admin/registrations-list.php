<?php
/**
 * Admin registrations list template
 * Variables available: $table (Registrations_Table instance)
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Event Registrations', 'wp-event-signup' ); ?></h1>

    <form method="post">
        <?php $table->search_box( __( 'Search', 'wp-event-signup' ), 'wes_search' ); ?>
        <?php $table->display(); ?>
    </form>
</div>