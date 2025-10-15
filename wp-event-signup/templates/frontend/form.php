<?php

/**
 * Frontend form template
 * Variables available: $event (WP_Post), $tickets (array), $opts (array)
 * - $opts['name_placeholder'], $opts['email_placeholder'], $opts['submit_text'], $opts['selection_mode']
 * - Use esc_* functions when printing user data
 */
if (! defined('ABSPATH')) {
    exit;
}

$event_id = isset($event->ID) ? (int) $event->ID : 0;
$name_ph = isset($opts['name_placeholder']) ? $opts['name_placeholder'] : '';
$email_ph = isset($opts['email_placeholder']) ? $opts['email_placeholder'] : '';
$submit_text = isset($opts['submit_text']) ? $opts['submit_text'] : __('Register', 'wp-event-signup');
$selection_mode = isset($opts['selection_mode']) ? $opts['selection_mode'] : 'single';

?>
<form id="wes-form-<?php echo esc_attr($event_id); ?>" class="wes-event-form" method="post">
    <?php wp_nonce_field('es_register', 'es_register_nonce'); ?>
    <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>" />
    <input type="text" name="wes_hp" value="" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" tabindex="-1" autocomplete="off" />

    <p>
        <label for="wes_name_<?php echo esc_attr($event_id); ?>"><?php _e('Full name', 'wp-event-signup'); ?></label><br />
        <input id="wes_name_<?php echo esc_attr($event_id); ?>" type="text" name="name" required placeholder="<?php echo esc_attr($name_ph); ?>" />
    </p>

    <p>
        <label for="wes_email_<?php echo esc_attr($event_id); ?>"><?php _e('Email', 'wp-event-signup'); ?></label><br />
        <input id="wes_email_<?php echo esc_attr($event_id); ?>" type="email" name="email" required placeholder="<?php echo esc_attr($email_ph); ?>" />
    </p>

    <?php if (! empty($tickets)) : ?>
        <fieldset class="wes-ticket-options">
            <legend><?php _e('Ticket options', 'wp-event-signup'); ?></legend>

            <?php foreach ($tickets as $t) :
                $key = isset($t['key']) ? $t['key'] : '';
                $label = isset($t['label']) ? $t['label'] : '';
                $desc = isset($t['description']) ? $t['description'] : '';
                $price = isset($t['price']) ? $t['price'] : '0.00';
                $capacity = isset($t['capacity']) ? intval($t['capacity']) : 0;
                $id = 'wes_ticket_' . esc_attr($event_id) . '_' . esc_attr($key);

                // sold/remaining and sold-out attributes are expected to be provided by the renderer
                $sold = isset($t['__sold']) ? intval($t['__sold']) : 0;
                $remaining = isset($t['__remaining']) && $t['__remaining'] !== null ? intval($t['__remaining']) : null;
                $is_sold_out = ($capacity > 0 && $remaining !== null && $remaining <= 0);

                $input_name = ($selection_mode === 'multiple') ? 'ticket_keys[]' : 'ticket_key';
                $input_type = ($selection_mode === 'multiple') ? 'checkbox' : 'radio';
                $disabled = $is_sold_out ? 'disabled' : '';
                $data_attrs = sprintf('data-price="%s" data-capacity="%s" data-remaining="%s" data-soldout="%s"', esc_attr($price), esc_attr($capacity), esc_attr($remaining === null ? '' : $remaining), $is_sold_out ? '1' : '0');
            ?>



                <p class="<?php echo $is_sold_out ? 'wes-disabled ticket-option' : 'ticket-option'; ?> ticket-row">
                    <?php
                    // ensure unique ids
                    $input_id = esc_attr($id);
                    $label_id = $input_id . '_label';
                    ?>

                    <label for="<?php echo $input_id; ?>" id="<?php echo $label_id; ?>" class="ticket-label">
                        <!-- Minimal inline label (clickable) -->
                        <span class="ticket-text">
                            <span class="ticket-name-inline"><?php echo esc_html($label); ?></span>
                            <?php if ($price !== '0.00' && ! $is_sold_out) : ?>
                                <span class="ticket-price"><?php echo esc_html($price); ?> CHF</span>
                            <?php elseif ($is_sold_out) : ?>
                                <span class="wes-sold-out"><strong><?php esc_html_e('Sold out', 'wp-event-signup'); ?></strong></span>
                            <?php endif; ?>
                        </span>
                        <span class="ticket-text">
                            <?php if (! empty($desc)) : ?>
                                <span class="ticket-desc"><?php echo esc_html($desc); ?></span>

                            <?php else : ?>
                                <span class="ticket-desc">&nbsp;</span>
                            <?php endif; ?>
                            <?php if ($capacity > 0) : ?>
                                <span class="ticket-capacity"><?php printf(esc_html__('Places : %1$d / %2$d', 'wp-event-signup'), $remaining, $capacity); ?></span>
                            <?php else : ?>
                                <span class="ticket-capacity"><?php printf(esc_html__('Inscrits : %d', 'wp-event-signup'), $sold); ?></span>
                            <?php endif; ?>

                        </span>

                    </label><!-- .ticket-content -->
                    <input
                    class="ticket-input"
                        id="<?php echo $input_id; ?>"
                        type="<?php echo esc_attr($input_type); ?>"
                        name="<?php echo esc_attr($input_name); ?>"
                        value="<?php echo esc_attr($key); ?>"
                        <?php echo $disabled; ?>
                        <?php echo $data_attrs; ?>
                        aria-labelledby="<?php echo esc_attr($label_id); ?>"
                        <?php echo ($input_type === 'radio' && ! $is_sold_out) ? 'required' : ''; ?> />
                </p>

            <?php endforeach; ?>

        </fieldset>
    <?php endif; ?>

    <p>
        <button type="submit" class="button button-primary wes-submit"><?php echo esc_html($submit_text); ?></button>
    </p>

    <div class="wes-form-message" aria-hidden="true"></div>
</form>