<?php

namespace EventSignup\Frontend;

if (! defined('ABSPATH')) {
    exit;
}

class FormRenderer
{
    public static function render_form($event, $tickets, $atts = array())
    {
        $mode = isset($atts['mode']) ? $atts['mode'] : 'embed';
        $button_text = ! empty($atts['button_text']) ? $atts['button_text'] : '';

        // Load global settings
        $settings = array();
        if (class_exists('\\EventSignup\\Admin\\SettingsPage')) {
            $settings = \EventSignup\Admin\SettingsPage::get_settings();
        }

        // Load per-event overrides if present (optional meta key 'wes_overrides')
        $overrides = get_post_meta($event->ID, 'wes_overrides', true);
        if (! is_array($overrides)) {
            $overrides = array();
        }

        // Determine selection mode (single or multiple)
        $selection_mode = isset($atts['selection_mode']) ? $atts['selection_mode'] : (isset($overrides['selection_mode']) ? $overrides['selection_mode'] : 'single');
        if (! in_array($selection_mode, array('single', 'multiple'), true)) {
            $selection_mode = 'single';
        }

        // Determine placeholders and button text (priority: shortcode attr > event override > settings default)
        $name_placeholder = isset($atts['name_placeholder']) ? $atts['name_placeholder'] : (isset($overrides['name_placeholder']) ? $overrides['name_placeholder'] : (isset($settings['name_placeholder']) ? $settings['name_placeholder'] : __('Full name', 'wp-event-signup')));
        $email_placeholder = isset($atts['email_placeholder']) ? $atts['email_placeholder'] : (isset($overrides['email_placeholder']) ? $overrides['email_placeholder'] : (isset($settings['email_placeholder']) ? $settings['email_placeholder'] : __('Email address', 'wp-event-signup')));
        $submit_text = ! empty($button_text) ? $button_text : (isset($overrides['submit_button_text']) ? $overrides['submit_button_text'] : (isset($settings['submit_button_text']) ? $settings['submit_button_text'] : __('Register', 'wp-event-signup')));

        ob_start();
        $form_id = 'wes-form-' . esc_attr($event->ID);

        if ($mode === 'modal') {
            $button_text_esc = esc_html($submit_text);
            echo "<button class=\"button wes-open-modal\" data-event-id=\"{$event->ID}\">{$button_text_esc}</button>";
            echo "<div class=\"wes-modal" . " wes-modal-{$event->ID}\" style=\"display:none;\">";
            echo "<div class=\"wes-modal-inner\">";
            echo "<button class=\"wes-modal-close\">&times;</button>";
            echo self::build_form_html($form_id, $event, $tickets, array(
                'name_placeholder' => $name_placeholder,
                'email_placeholder' => $email_placeholder,
                'submit_text' => $submit_text,
                'selection_mode' => $selection_mode,
            ));
            echo "</div></div>";
        } else {
            echo self::build_form_html($form_id, $event, $tickets, array(
                'name_placeholder' => $name_placeholder,
                'email_placeholder' => $email_placeholder,
                'submit_text' => $submit_text,
                'selection_mode' => $selection_mode,
            ));
        }

        return ob_get_clean();
    }

    private static function build_form_html($form_id, $event, $tickets, $opts = array())
    {
        // prepare tickets with computed sold/remaining if not already present
        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        foreach ($tickets as &$t) {
            $key = isset($t['key']) ? $t['key'] : '';
            $capacity = isset($t['capacity']) ? intval($t['capacity']) : 0;

            $like = '%"' . $wpdb->esc_like($key) . '"%';
            $sold = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_id = %d AND status = 'active' AND ( ticket_key = %s OR extra_meta LIKE %s )", $event->ID, $key, $like));
            $remaining = null;
            if ($capacity > 0) {
                $remaining = max(0, $capacity - $sold);
            }
            $t['__sold'] = $sold;
            $t['__remaining'] = $remaining;
        }
        unset($t);

        // Render via template loader
        if (class_exists('\\EventSignup\\Template\\TemplateLoader')) {
            return \EventSignup\Template\TemplateLoader::render('frontend/form.php', array(
                'event' => $event,
                'tickets' => $tickets,
                'opts' => $opts,
            ), true);
        }

        //fallback to inline rendering if template loader not available

        $name_ph = isset($opts['name_placeholder']) ? $opts['name_placeholder'] : '';
        $email_ph = isset($opts['email_placeholder']) ? $opts['email_placeholder'] : '';
        $submit_text = isset($opts['submit_text']) ? $opts['submit_text'] : __('Register', 'wp-event-signup');
        $selection_mode = isset($opts['selection_mode']) ? $opts['selection_mode'] : 'single';

        ob_start();
?>
        <form id="<?php echo esc_attr($form_id); ?>" class="wes-event-form" method="post">
            <?php wp_nonce_field('es_register', 'es_register_nonce'); ?>
            <input type="hidden" name="event_id" value="<?php echo esc_attr($event->ID); ?>" />
            <input type="text" name="wes_hp" value="" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" tabindex="-1" autocomplete="off" />

            <p>
                <label for="wes_name_<?php echo esc_attr($event->ID); ?>"><?php _e('Full name', 'wp-event-signup'); ?></label><br />
                <input id="wes_name_<?php echo esc_attr($event->ID); ?>" type="text" name="name" required placeholder="<?php echo esc_attr($name_ph); ?>" />
            </p>

            <p>
                <label for="wes_email_<?php echo esc_attr($event->ID); ?>"><?php _e('Email', 'wp-event-signup'); ?></label><br />
                <input id="wes_email_<?php echo esc_attr($event->ID); ?>" type="email" name="email" required placeholder="<?php echo esc_attr($email_ph); ?>" />
            </p>

            <?php if (! empty($tickets)) : ?>
                <fieldset class="wes-ticket-options">
                    <legend><?php _e('Ticket options', 'wp-event-signup'); ?></legend>
                    <?php foreach ($tickets as $t) :
                        $key = isset($t['key']) ? $t['key'] : '';
                        $label = isset($t['label']) ? $t['label'] : '';
                        $desc = isset($t['description']) ? $t['description'] : '';
                        $price = isset($t['price']) ? $t['price'] : '0.00';
                        $capacity = isset($t['capacity']) ? intval($t['capacity']) : 0; // 0 => unlimited
                        $id = 'wes_ticket_' . esc_attr($event->ID) . '_' . esc_attr($key);

                        // compute sold and remaining
                        global $wpdb;
                        $table = $wpdb->prefix . 'es_registrations';
                        // Count rows where this ticket appears either in ticket_key (single) or inside extra_meta JSON (multi)
                        $like = '%' . $wpdb->esc_like($key) . '%'; // we'll include quotes in pattern below
                        $like = '%"' . $wpdb->esc_like($key) . '"%';
                        $sold = (int) $wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM $table WHERE event_id = %d AND status = 'active' AND ( ticket_key = %s OR extra_meta LIKE %s )",
                            $event->ID,
                            $key,
                            $like
                        ));
                        $remaining = null;
                        if ($capacity > 0) {
                            $remaining = max(0, $capacity - $sold);
                        }

                        // decide whether to show availability
                        $show_avail = true; // default
                        if (isset($settings['show_availability'])) {
                            $show_avail = ! empty($settings['show_availability']);
                        }
                        // per-event override may disable
                        if (isset($overrides['show_availability'])) {
                            $show_avail = ! empty($overrides['show_availability']);
                        }
                        // determine sold-out
                        $is_sold_out = ($capacity > 0 && $remaining <= 0);

                        $input_name = ($selection_mode === 'multiple') ? 'ticket_keys[]' : 'ticket_key';
                        $input_type = ($selection_mode === 'multiple') ? 'checkbox' : 'radio';
                        $disabled_attr = $is_sold_out ? 'disabled' : '';
                        $data_attrs = 'data-price="' . esc_attr($price) . '" data-capacity="' . esc_attr($capacity) . '" data-remaining="' . esc_attr($remaining === null ? '' : $remaining) . '" data-soldout="' . ($is_sold_out ? '1' : '0') . '"';
                    ?>
                        <p>
                            <label for="<?php echo esc_attr($id); ?>">
                                <input id="<?php echo esc_attr($id); ?>" type="<?php echo esc_attr($input_type); ?>" name="<?php echo esc_attr($input_name); ?>" value="<?php echo esc_attr($key); ?>" <?php echo $disabled_attr; ?> <?php echo $data_attrs; ?> <?php echo ($input_type === 'radio' && ! $is_sold_out) ? 'required' : ''; ?> />
                                <strong><?php echo esc_html($label); ?></strong>
                                <?php if ($price !== '0.00') : ?>
                                    — <?php echo esc_html($price); ?>
                                <?php endif; ?>
                                <?php if ($show_avail) : ?>
                                    <?php if ($capacity > 0) : ?>
                                        <br /><small><?php printf(esc_html__('Sold: %1$d — Remaining: %2$d', 'wp-event-signup'), $sold, $remaining); ?></small>
                                    <?php else : ?>
                                        <br /><small><?php printf(esc_html__('Sold: %d', 'wp-event-signup'), $sold); ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($is_sold_out) : ?>
                                    <span class="wes-sold-out">&nbsp;<strong><?php esc_html_e('Sold out', 'wp-event-signup'); ?></strong></span>
                                <?php endif; ?>
                                <?php if (! empty($desc)) : ?>
                                    <br /><small><?php echo esc_html($desc); ?></small>
                                <?php endif; ?>
                            </label>
                        </p>
                    <?php endforeach; ?>
                </fieldset>
            <?php endif; ?>

            <p>
                <button type="submit" class="button button-primary wes-submit"><?php echo esc_html($submit_text); ?></button>
            </p>

            <div class="wes-form-message" aria-hidden="true"></div>
        </form>
<?php
        return ob_get_clean();
    }
}
