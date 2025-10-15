<?php

namespace EventSignup\Admin;

// Exit if accessed directly
if (! defined('ABSPATH')) {
    exit;
}

class EventEditScreen
{
    const META_KEY = 'wes_tickets';
    const OVERRIDE_KEY = 'wes_overrides';
    const NONCE = 'wes_event_tickets_nonce';

    public static function add_meta_boxes()
    {
        add_meta_box(
            'wes_tickets_mb',
            __('Event Tickets & Form Overrides', 'wp-event-signup'),
            array(__CLASS__, 'render_meta_box'),
            'es_event',
            'normal',
            'high'
        );
    }

    public static function enqueue_assets($hook)
    {
        // Only on post.php / post-new.php for our CPT
        if (! in_array($hook, array('post.php', 'post-new.php'), true)) {
            return;
        }

        global $post;
        if (empty($post) || $post->post_type !== 'es_event') {
            return;
        }

        // Register and enqueue admin JS
        wp_register_script('wes-admin-event-edit', plugins_url('../../assets/js/admin-event-edit.js', __FILE__), array('jquery'), '0.1.0', true);
        wp_enqueue_script('wes-admin-event-edit');

        // Localize strings / template
        wp_localize_script('wes-admin-event-edit', 'WES_EVENT_EDIT', array(
            'row_template' => self::get_row_template_html(),
            'i18n' => array(
                'add_ticket' => __('Add ticket', 'wp-event-signup'),
                'remove' => __('Remove', 'wp-event-signup'),
            ),
        ));

        // Admin CSS
        wp_enqueue_style('wes-admin-style', plugins_url('../../assets/css/admin-event-edit.css', __FILE__));
    }

    public static function render_meta_box($post)
    {
        wp_nonce_field(basename(__FILE__), self::NONCE);

        $tickets = get_post_meta($post->ID, self::META_KEY, true);
        if (! is_array($tickets)) {
            $tickets = array();
        }

        // Load per-event overrides
        $overrides = get_post_meta($post->ID, self::OVERRIDE_KEY, true);
        if (! is_array($overrides)) {
            $overrides = array();
        }

?>
        <div id="wes-tickets-wrap">
            <h4><?php esc_html_e('Tickets', 'wp-event-signup'); ?></h4>
            <table class="widefat wes-tickets-table" id="wes-tickets-table">
                <thead>
                    <tr>
                        <th><?php _e('Key (slug)', 'wp-event-signup'); ?></th>
                        <th><?php _e('Label', 'wp-event-signup'); ?></th>
                        <th><?php _e('Description / Provision', 'wp-event-signup'); ?></th>
                        <th><?php _e('Price', 'wp-event-signup'); ?></th>
                        <th><?php _e('Capacity', 'wp-event-signup'); ?></th>
                        <th><?php _e('Actions', 'wp-event-signup'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (! empty($tickets)) : ?>
                        <?php foreach ($tickets as $t) :
                            $key = isset($t['key']) ? $t['key'] : '';
                            $label = isset($t['label']) ? $t['label'] : '';
                            $desc = isset($t['description']) ? $t['description'] : '';
                            $price = isset($t['price']) ? $t['price'] : 0.00;
                            $capacity = isset($t['capacity']) ? intval($t['capacity']) : 0; // 0 => unlimited
                        ?>
                            <tr class="wes-ticket-row">
                                <td><input type="text" name="wes_tickets_keys[]" value="<?php echo esc_attr($key); ?>" /></td>
                                <td><input type="text" name="wes_tickets_labels[]" value="<?php echo esc_attr($label); ?>" /></td>
                                <td><input type="text" name="wes_tickets_descriptions[]" value="<?php echo esc_attr($desc); ?>" /></td>
                                <td><input type="number" step="0.01" name="wes_tickets_prices[]" value="<?php echo esc_attr($price); ?>" /></td>
                                <td><input type="number" min="0" name="wes_tickets_capacities[]" value="<?php echo esc_attr($capacity); ?>" class="small-text" /></td>
                                <td><button class="button wes-remove-ticket" type="button"><?php _e('Remove', 'wp-event-signup'); ?></button></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <p>
                <button type="button" class="button button-primary" id="wes-add-ticket"><?php _e('Add ticket', 'wp-event-signup'); ?></button>
            </p>

            <p class="description"><?php _e('Define one or more ticket options for this event. Each registration may pick one or more tickets depending on the selection mode below.', 'wp-event-signup'); ?></p>
        </div>

        <hr />

        <div id="wes-overrides-wrap">
            <h4><?php esc_html_e('Per-event Form Overrides (optional)', 'wp-event-signup'); ?></h4>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="wes_override_name_placeholder"><?php esc_html_e('Name placeholder', 'wp-event-signup'); ?></label></th>
                    <td><input type="text" id="wes_override_name_placeholder" name="wes_overrides[name_placeholder]" value="<?php echo esc_attr(isset($overrides['name_placeholder']) ? $overrides['name_placeholder'] : ''); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="wes_override_email_placeholder"><?php esc_html_e('Email placeholder', 'wp-event-signup'); ?></label></th>
                    <td><input type="text" id="wes_override_email_placeholder" name="wes_overrides[email_placeholder]" value="<?php echo esc_attr(isset($overrides['email_placeholder']) ? $overrides['email_placeholder'] : ''); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="wes_override_submit_text"><?php esc_html_e('Submit button text', 'wp-event-signup'); ?></label></th>
                    <td><input type="text" id="wes_override_submit_text" name="wes_overrides[submit_button_text]" value="<?php echo esc_attr(isset($overrides['submit_button_text']) ? $overrides['submit_button_text'] : ''); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Selection mode', 'wp-event-signup'); ?></th>
                    <td>
                        <?php $mode = isset($overrides['selection_mode']) ? $overrides['selection_mode'] : 'single'; ?>
                        <fieldset>
                            <label><input type="radio" name="wes_overrides[selection_mode]" value="single" <?php checked($mode, 'single'); ?> /> <?php esc_html_e('Single choice (radio buttons)', 'wp-event-signup'); ?></label><br />
                            <label><input type="radio" name="wes_overrides[selection_mode]" value="multiple" <?php checked($mode, 'multiple'); ?> /> <?php esc_html_e('Multiple choice (checkboxes)', 'wp-event-signup'); ?></label>
                        </fieldset>
                        <p class="description"><?php esc_html_e('Choose whether registrants may select one ticket (radio) or multiple tickets (checkboxes) for this event.', 'wp-event-signup'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Show ticket availability', 'wp-event-signup'); ?></th>
                    <td>
                        <label><input type="checkbox" name="wes_overrides[show_availability]" value="1" <?php checked(isset($overrides['show_availability']) ? $overrides['show_availability'] : 1, 1); ?> /> <?php esc_html_e('Show sold/remaining counts on the form', 'wp-event-signup'); ?></label>
                    </td>
                </tr>
            </table>
            <p class="description"><?php esc_html_e('Optional: override the default form labels and button text for this specific event.', 'wp-event-signup'); ?></p>
        </div>
    <?php
    }

    private static function get_row_template_html()
    {
        ob_start();
    ?>
        <tr class="wes-ticket-row">
            <td><input type="text" name="wes_tickets_keys[]" value="" /></td>
            <td><input type="text" name="wes_tickets_labels[]" value="" /></td>
            <td><input type="text" name="wes_tickets_descriptions[]" value="" /></td>
            <td><input type="number" step="0.01" name="wes_tickets_prices[]" value="0.00" /></td>
            <td><input type="number" min="0" name="wes_tickets_capacities[]" value="0" class="small-text" /></td>
            <td><button class="button wes-remove-ticket" type="button"><?php echo esc_html__('Remove', 'wp-event-signup'); ?></button></td>
        </tr>
<?php
        return ob_get_clean();
    }

    public static function save_post($post_id, $post)
    {
        // Verify nonce
        if (! isset($_POST[self::NONCE]) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), basename(__FILE__))) {
            return;
        }

        // Autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check post type
        if (isset($post->post_type) && $post->post_type !== 'es_event') {
            return;
        }

        // Capability
        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        // Gather ticket fields
        $keys = isset($_POST['wes_tickets_keys']) ? (array) $_POST['wes_tickets_keys'] : array();
        $labels = isset($_POST['wes_tickets_labels']) ? (array) $_POST['wes_tickets_labels'] : array();
        $descs = isset($_POST['wes_tickets_descriptions']) ? (array) $_POST['wes_tickets_descriptions'] : array();
        $prices = isset($_POST['wes_tickets_prices']) ? (array) $_POST['wes_tickets_prices'] : array();
        $capacities = isset($_POST['wes_tickets_capacities']) ? (array) $_POST['wes_tickets_capacities'] : array();


        $tickets = array();
        $count = max(count($keys), count($labels), count($descs), count($prices), count($capacities));

        for ($i = 0; $i < $count; $i++) {
            $key = isset($keys[$i]) ? sanitize_title(wp_unslash($keys[$i])) : '';
            $label = isset($labels[$i]) ? sanitize_text_field(wp_unslash($labels[$i])) : '';
            $desc = isset($descs[$i]) ? sanitize_text_field(wp_unslash($descs[$i])) : '';
            $price = isset($prices[$i]) ? floatval(str_replace(',', '.', wp_unslash($prices[$i]))) : 0.00;
            $capacity = isset($capacities[$i]) ? intval(wp_unslash($capacities[$i])) : 0; // 0 => unlimited

            if (empty($key) && empty($label)) {
                continue;
            }
            if (empty($key)) {
                $key = sanitize_title($label);
            }

            $tickets[] = array(
                'key' => $key,
                'label' => $label,
                'description' => $desc,
                'price' => number_format($price, 2, '.', ''),
                'capacity' => $capacity,
            );
        }

        update_post_meta($post_id, self::META_KEY, $tickets);

        // Update tickets post meta
        update_post_meta($post_id, self::META_KEY, $tickets);

        // Save per-event overrides (including selection_mode)
        $overrides_in = isset($_POST['wes_overrides']) ? (array) $_POST['wes_overrides'] : array();
        $overrides = array();
        if (isset($overrides_in['name_placeholder'])) {
            $overrides['name_placeholder'] = sanitize_text_field(wp_unslash($overrides_in['name_placeholder']));
        }
        if (isset($overrides_in['email_placeholder'])) {
            $overrides['email_placeholder'] = sanitize_text_field(wp_unslash($overrides_in['email_placeholder']));
        }
        if (isset($overrides_in['submit_button_text'])) {
            $overrides['submit_button_text'] = sanitize_text_field(wp_unslash($overrides_in['submit_button_text']));
        }
        if (isset($overrides_in['show_availability'])) {
            $overrides['show_availability'] = ! empty($overrides_in['show_availability']) ? 1 : 0;
        }
        if (isset($overrides_in['selection_mode'])) {
            $mode = sanitize_text_field(wp_unslash($overrides_in['selection_mode']));
            $overrides['selection_mode'] = in_array($mode, array('single', 'multiple'), true) ? $mode : 'single';
        }

        if (! empty($overrides)) {
            update_post_meta($post_id, self::OVERRIDE_KEY, $overrides);
        } else {
            delete_post_meta($post_id, self::OVERRIDE_KEY);
        }
    }
}
