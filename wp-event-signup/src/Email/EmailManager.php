<?php
// File: src/Email/EmailManager.php
namespace EventSignup\Email;

if (! defined('ABSPATH')) {
    exit;
}

class EmailManager
{

    /**
     * Set the WP mail content type to HTML while we're sending.
     * Registered/removed dynamically around wp_mail calls.
     */
    public static function set_html_content_type()
    {
        return 'text/html';
    }

    /** Render a template using TemplateLoader safely. */
    private static function render_template($template, $vars)
    {
        if (class_exists('\\EventSignup\\Template\\TemplateLoader')) {
            // Provide both: individual keys AND the original $vars array under 'vars'.
            // This covers TemplateLoader implementations that extract top-level variables
            // as well as those that expect the 'vars' array.
            $payload = is_array($vars) ? $vars : array();
            $payload['vars'] = $vars;

            $out = \EventSignup\Template\TemplateLoader::render($template, $payload, true);
            if ($out !== null) {
                return $out;
            }
        }
        return '';
    }


    /**
     * Send confirmation email to participant and admin.
     * Returns array with details for easier debugging.
     */
    public static function send_confirmation($registration)
    {
        $results = array(
            'ok' => false,
            'participant_sent' => false,
            'admin_sent' => false,
            'errors' => array(),
        );

        $settings = self::get_settings();

        $subject_tmpl = isset($settings['confirmation_subject']) ? $settings['confirmation_subject'] : __('Registration confirmation', 'wp-event-signup');

        $vars = self::build_vars($registration);
        $vars = apply_filters('es_email_template_vars', $vars, $registration);

        $subject = self::interpolate($subject_tmpl, $vars);
        $subject = wp_strip_all_tags($subject);

        // Render HTML body via template or fallback to simple body
        $body_html = self::render_template('emails/confirmation.php', $vars);
        if (empty($body_html)) {
            $fallback = isset($settings['confirmation_body']) ? $settings['confirmation_body'] : "{registrant_name},\n\nThanks for registering for {event_name}.";
            $fallback = self::interpolate($fallback, $vars);
            // keep simple formatting: escape and convert newlines
            $body_html = '<div style="font-family:system-ui,Arial,sans-serif;color:#111;">' . nl2br(esc_html($fallback)) . '</div>';
        }

        // Plain text alternative (best-effort)
        $body_text = self::build_plain_text_from_html($body_html);

        // Recipient
        $to = isset($registration['registrant_email']) ? $registration['registrant_email'] : '';
        if (empty($to) || ! is_email($to)) {
            $results['errors'][] = 'Missing or invalid recipient email';
            return $results;
        }

        // Headers: From + Reply-To
        $from_name = isset($settings['from_name']) ? $settings['from_name'] : get_bloginfo('name');
        $from_email = isset($settings['from_email']) ? $settings['from_email'] : get_option('admin_email');
        $from_header = 'From: ' . wp_strip_all_tags($from_name) . ' <' . sanitize_email($from_email) . '>';

        $headers = array();
        $headers[] = $from_header;

        if (! empty($settings['reply_to']) && is_email($settings['reply_to'])) {
            $headers[] = 'Reply-To: ' . sanitize_email($settings['reply_to']);
        } elseif (! empty($vars['event_organizer_email']) && is_email($vars['event_organizer_email'])) {
            $headers[] = 'Reply-To: ' . sanitize_email($vars['event_organizer_email']);
        }

        // Attachments handling: support either registration['attachments'] (array) or registration['ics'] path
        $attachments = array();
        if (! empty($registration['attachments']) && is_array($registration['attachments'])) {
            foreach ($registration['attachments'] as $att) {
                if (file_exists($att)) $attachments[] = $att;
            }
        }
        if (empty($attachments) && ! empty($registration['ics']) && file_exists($registration['ics'])) {
            $attachments[] = $registration['ics'];
        }

        // Temporarily force HTML content-type for wp_mail, then remove it after sending
        add_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));

        // send participant email
        $participant_sent = wp_mail($to, $subject, $body_html, $headers, $attachments);

        // clean up content type filter immediately
        remove_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));

        $results['participant_sent'] = (bool) $participant_sent;

        if (! $participant_sent) {
            $results['errors'][] = 'wp_mail participant returned false';
        }

        // Send admin notification if admin_email provided or fallback to site admin
        $admin_to = ! empty($settings['admin_email']) ? $settings['admin_email'] : get_option('admin_email');
        if (! empty($admin_to)) {
            // Build a compact admin HTML message (you can render a template here too)
            $admin_subject = sprintf('[%s] Nouvelle inscription — %s', get_bloginfo('name'), $vars['registrant_name'] ?? '');
            $admin_body = '<h3>Nouvelle inscription</h3><pre style="white-space:pre-wrap;">' . esc_html(self::build_plain_text_from_html($body_html)) . '</pre>';

            add_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));
            $admin_sent = wp_mail($admin_to, $admin_subject, $admin_body, $headers);
            remove_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));
            $results['admin_sent'] = (bool) $admin_sent;
            if (! $admin_sent) {
                $results['errors'][] = 'wp_mail admin returned false';
            }
        }

        $results['ok'] = $results['participant_sent'] && (empty($admin_to) || $results['admin_sent']);
        return $results;
    }

    /**
     * Send deletion/cancellation email
     */
    public static function send_deletion($registration)
    {
        $results = array(
            'ok' => false,
            'sent' => false,
            'errors' => array(),
        );

        $settings = self::get_settings();
        $subject_tmpl = isset($settings['deletion_subject']) ? $settings['deletion_subject'] : __('Registration cancelled', 'wp-event-signup');

        $vars = self::build_vars($registration);
        $vars = apply_filters('es_email_template_vars', $vars, $registration);

        $subject = self::interpolate($subject_tmpl, $vars);
        $subject = wp_strip_all_tags($subject);

        $body_html = self::render_template('emails/deletion.php', $vars);
        if (empty($body_html)) {
            $fallback = isset($settings['deletion_body']) ? $settings['deletion_body'] : "{registrant_name},\n\nYour registration for {event_name} has been cancelled.";
            $fallback = self::interpolate($fallback, $vars);
            $body_html = '<div style="font-family:system-ui,Arial,sans-serif;color:#111;">' . nl2br(esc_html($fallback)) . '</div>';
        }

        $to = isset($registration['registrant_email']) ? $registration['registrant_email'] : '';
        if (empty($to) || ! is_email($to)) {
            $results['errors'][] = 'Missing or invalid recipient email';
            return $results;
        }

        $from_name = isset($settings['from_name']) ? $settings['from_name'] : get_bloginfo('name');
        $from_email = isset($settings['from_email']) ? $settings['from_email'] : get_option('admin_email');
        $from_header = 'From: ' . wp_strip_all_tags($from_name) . ' <' . sanitize_email($from_email) . '>';
        $headers = array($from_header);
        if (! empty($settings['reply_to']) && is_email($settings['reply_to'])) {
            $headers[] = 'Reply-To: ' . sanitize_email($settings['reply_to']);
        }

        add_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));
        $sent = wp_mail($to, $subject, $body_html, $headers);
        remove_filter('wp_mail_content_type', array(__CLASS__, 'set_html_content_type'));

        $results['sent'] = (bool) $sent;
        $results['ok'] = $results['sent'];
        if (! $sent) $results['errors'][] = 'wp_mail returned false';
        return $results;
    }

    /**
     * Build variables for templates
     */
    private static function build_vars($registration)
    {
        $event = null;
        if (! empty($registration['event_id'])) {
            $event = get_post(intval($registration['event_id']));
        }

        $event_date = '';
        if ($event) {
            $meta_date = get_post_meta($event->ID, 'event_date', true);
            $timestamp = $meta_date ? strtotime($meta_date) : strtotime($event->post_date);
            if ($timestamp) {
                $event_date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
            }
        }

        $vars = array(
            // event
            'event_name' => $event ? $event->post_title : '',
            'event_date' => $event_date,
            'event_time' => $event_date, // legacy alias (you may override in registration)
            'event_location' => $event ? get_post_meta($event->ID, 'event_location', true) : '',
            'event_organizer' => $event ? get_post_meta($event->ID, 'event_organizer', true) : '',
            'event_organizer_email' => $event ? get_post_meta($event->ID, 'event_organizer_email', true) : '',

            // registration
            'ticket_label' => isset($registration['ticket_label']) ? $registration['ticket_label'] : '',
            'ticket_price' => isset($registration['price']) ? $registration['price'] : '',
            'ticket_type' => isset($registration['ticket_type']) ? $registration['ticket_type'] : '',
            'registrant_name' => isset($registration['registrant_name']) ? $registration['registrant_name'] : '',
            'registrant_email' => isset($registration['registrant_email']) ? $registration['registrant_email'] : '',
            'registration_id' => isset($registration['id']) ? $registration['id'] : '',
            'notes' => isset($registration['notes']) ? $registration['notes'] : '',
            'seats_left' => isset($registration['seats_left']) ? intval($registration['seats_left']) : null,
            'payment_link' => isset($registration['payment_link']) ? $registration['payment_link'] : '',

            // site
            'site_name' => get_bloginfo('name'),
            'site_url' => get_bloginfo('url'),
            'admin_email' => get_option('admin_email'),
        );

        // backward-compatible alias: some templates expect 'registrant_name' vs 'participant_name'
        if (empty($vars['registrant_name']) && ! empty($registration['participant_name'])) {
            $vars['registrant_name'] = $registration['participant_name'];
        }

        // edit link if available
        if (isset($registration['id']) && isset($registration['edit_token']) && ! empty($registration['edit_token'])) {
            $vars['edit_link'] = add_query_arg(array('reg_id' => $registration['id'], 'edit_token' => $registration['edit_token']), site_url('/?es_edit_registration=1'));
        } else {
            $vars['edit_link'] = '';
        }

        return $vars;
    }

    /**
     * Interpolate placeholders like {registrant_name} using $vars
     */
    private static function interpolate($template, $vars)
    {
        if (empty($template)) {
            return '';
        }

        $replace = array();
        foreach ($vars as $k => $v) {
            $replace['{' . $k . '}'] = is_scalar($v) ? $v : '';
        }
        $result = strtr($template, $replace);
        return $result;
    }

    /**
     * Build plain text from HTML (simple approach)
     */
    private static function build_plain_text_from_html($html)
    {
        // strip tags and convert multiple spaces/newlines to single newline
        $text = wp_strip_all_tags($html);
        $text = preg_replace("/\r|\n{2,}/", "\n\n", $text);
        $text = trim($text);
        return $text;
    }

    /**
     * Get plugin settings (keeps your existing default fallback)
     */
    private static function get_settings()
    {
        if (class_exists('\\EventSignup\\Admin\\SettingsPage')) {
            return \EventSignup\Admin\SettingsPage::get_settings();
        }

        return array(
            'confirmation_subject' => __('Registration confirmation', 'wp-event-signup'),
            'confirmation_body' => "{registrant_name},\n\n" . __("Thanks for registering for {event_name}.", 'wp-event-signup'),
            'deletion_subject' => __('Registration cancelled', 'wp-event-signup'),
            'deletion_body' => "{registrant_name},\n\n" . __("Your registration for {event_name} has been cancelled.", 'wp-event-signup'),
        );
    }
}
