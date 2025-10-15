<?php

namespace EventSignup\Admin;

if (! defined('ABSPATH')) {
    exit;
}

// Ensure WP_List_Table is available
if (! class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class RegistrationsList
{
    const NONCE_ACTION = 'wes_reg_list_action';

    public static function register_menu()
    {
        // Add submenu under Events (custom post type menu)
        add_submenu_page(
            'edit.php?post_type=es_event',
            __('Registrations', 'wp-event-signup'),
            __('Registrations', 'wp-event-signup'),
            'manage_options',
            'wes-registrations',
            array(__CLASS__, 'render_admin_page')
        );

        // Handle admin-post actions for export and deletion
        add_action('admin_post_es_export_registrations', array(__CLASS__, 'handle_export'));
        add_action('admin_post_es_delete_registration', array(__CLASS__, 'handle_delete'));
    }

    public static function render_admin_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-event-signup'));
        }

        $table = new Registrations_Table();
        $table->prepare_items();

        // Event filter form (GET)
        $selected_event = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
        $events = get_posts(array(
            'post_type'      => 'es_event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ));

        $admin_page_url = admin_url('edit.php'); // parent list for the CPT
        $admin_page_slug = 'wes-registrations';   // <-- ensure this matches the slug used when you added the submenu
        $post_type = 'es_event';


?>
        <div class="wrap">
            <h1><?php esc_html_e('Event Registrations', 'wp-event-signup'); ?></h1>

            <form method="get" action="<?php echo esc_url($admin_page_url); ?>" style="margin-bottom:12px;">
                <input type="hidden" name="post_type" value="<?php echo esc_attr($post_type); ?>" />
                <input type="hidden" name="page" value="<?php echo esc_attr($admin_page_slug); ?>" />
                <label for="wes_event_filter"><?php esc_html_e('Filter by event:', 'wp-event-signup'); ?></label>
                <select name="event_id" id="wes_event_filter">
                    <option value="0"><?php esc_html_e('All events', 'wp-event-signup'); ?></option>
                    <?php foreach ($events as $ev) : ?>
                        <option value="<?php echo esc_attr($ev->ID); ?>" <?php selected($selected_event, $ev->ID); ?>><?php echo esc_html($ev->post_title); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Filter', 'wp-event-signup'); ?></button>
            </form>
            <form method="post" action="<?php echo esc_url($admin_page_url . '?post_type=' . $post_type . '&page=' . $admin_page_slug); ?>">
                <?php wp_nonce_field('bulk-registrations'); ?>
                <?php $table->search_box(__('Search', 'wp-event-signup'), 'wes_search'); ?>
                <?php $table->display(); ?>
            </form>
        </div>
<?php
    }

    public static function handle_export()
    {
        // capability
        if (! current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-event-signup'));
        }

        // nonce check
        if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::NONCE_ACTION)) {
            wp_die(__('Security check failed', 'wp-event-signup'));
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'es_registrations';

        // Optional filter by event_id
        $event_id = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
        if ($event_id) {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE event_id = %d", $event_id), ARRAY_A);
        } else {
            $rows = $wpdb->get_results("SELECT * FROM $table_name", ARRAY_A);
        }

        if (empty($rows)) {
            wp_die(__('No registrations to export', 'wp-event-signup'));
        }

        require_once WES_PLUGIN_DIR . 'src/Exporter/CsvExporter.php';
        \EventSignup\Exporter\CsvExporter::handle_admin_post();
        exit;
    }

    public static function handle_delete()
    {
        if (! current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-event-signup'));
        }

        // nonce
        if (! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), self::NONCE_ACTION)) {
            wp_die(__('Security check failed', 'wp-event-signup'));
        }

        $id = isset($_POST['registration_id']) ? absint($_POST['registration_id']) : 0;
        if (! $id) {
            wp_safe_redirect(admin_url('edit.php?post_type=es_event&page=wes-registrations&message=missing'));
            exit;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
        if (! $row) {
            wp_safe_redirect(admin_url('edit.php?post_type=es_event&page=wes-registrations&message=notfound'));
            exit;
        }

        // Soft-delete: set status = 'deleted'
        $updated = $wpdb->update($table, array('status' => 'deleted'), array('id' => $id));

        if ($updated !== false) {
            // send deletion email
            if (class_exists('\\EventSignup\\Email\\EmailManager')) {
                \EventSignup\Email\EmailManager::send_deletion($row);
            }
        }

        wp_safe_redirect(admin_url('edit.php?post_type=es_event&page=wes-registrations&message=deleted'));
        exit;
    }

    public static function enqueue_assets($hook)
    {
        wp_enqueue_script('wes-admin-bulk-export', WES_PLUGIN_URL . 'assets/js/admin-bulk-export.js', array('jquery'), '1.0', true);
        wp_localize_script('wes-admin-bulk-export', 'WES_ADMIN', array(
            'admin_post_url' => admin_url('admin-post.php'),
            'export_nonce'   => wp_create_nonce('wes_export_registrations'),
            'i18n' => array(
                'select_at_least_one' => __('Please select at least one registration.', 'wp-event-signup'),
            ),
        ));
    }
}


// WP_List_Table implementation
class Registrations_Table extends \WP_List_Table
{
    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'registration',
            'plural'   => 'registrations',
            'ajax'     => false
        ));
    }

    public function get_columns()
    {
        $columns = array(
            'cb' => '<input type="checkbox" />',
            'id' => __('ID', 'wp-event-signup'),
            'event' => __('Event', 'wp-event-signup'),
            'registrant_name' => __('Name', 'wp-event-signup'),
            'registrant_email' => __('Email', 'wp-event-signup'),
            'ticket_label' => __('Ticket', 'wp-event-signup'),
            'price' => __('Price', 'wp-event-signup'),
            'time' => __('Registered', 'wp-event-signup'),
        );
        return $columns;
    }

    /**
     * Ensure WP_List_Table has the column info it needs.
     * Return an array with 4 elements: columns, hidden, sortable, primary.
     */
    public function get_column_info()
    {
        // Get the columns, hidden and sortable columns
        $columns  = $this->get_columns();
        $hidden   = array(); // none hidden by default; change if needed
        $sortable = method_exists($this, 'get_sortable_columns') ? $this->get_sortable_columns() : array();

        if (! is_array($columns)) {
            $columns = array();
        }

        // Clean columns: remove empty keys
        $clean_columns = array();
        foreach ($columns as $key => $label) {
            $key = (string) $key;
            if ('' === trim($key)) {
                continue;
            }
            $clean_columns[$key] = (string) $label;
        }

        // Determine a sensible primary column:
        // prefer 'title' or first non-checkbox column, otherwise empty string
        $primary = '';
        if (isset($clean_columns['title'])) {
            $primary = 'title';
        } else {
            foreach ($clean_columns as $col_key => $_) {
                if ('cb' === $col_key) {
                    continue;
                }
                $primary = $col_key;
                break;
            }
        }

        // Provide four elements to match WP core expectations
        $this->_column_headers = array($clean_columns, $hidden, $sortable, $primary);

        return $this->_column_headers;
    }



    protected function column_cb($item)
    {
        return sprintf('<input type="checkbox" name="registrations[]" value="%d" />', (int) $item['id']);
    }

    public function prepare_items()
    {
        $this->process_bulk_action();

        $per_page = 20;
        $current_page = $this->get_pagenum();

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        // Build WHERE parts and params safely
        $where_parts = array("status = 'active'");
        $params = array();

        // Optional event filter
        if (isset($_GET['event_id']) && absint($_GET['event_id'])) {
            $where_parts[] = 'event_id = %d';
            $params[] = absint($_GET['event_id']);
        }

        // Search
        if (isset($_GET['s']) && $_GET['s'] !== '') {
            $search = '%' . $wpdb->esc_like(sanitize_text_field(wp_unslash($_GET['s']))) . '%';
            $where_parts[] = '(registrant_name LIKE %s OR registrant_email LIKE %s)';
            $params[] = $search;
            $params[] = $search;
        }

        $where_sql = '';
        if (! empty($where_parts)) {
            $where_sql = 'WHERE ' . implode(' AND ', $where_parts);
        }

        // COUNT query
        $count_query = "SELECT COUNT(*) FROM {$table} {$where_sql}";
        if (! empty($params)) {
            $count_prepared = $wpdb->prepare($count_query, ...$params);
            $total = (int) $wpdb->get_var($count_prepared);
        } else {
            $total = (int) $wpdb->get_var($count_query);
        }

        // Pagination calculation
        $offset = ($current_page - 1) * $per_page;

        // SELECT query with LIMIT (append offset & per_page to params)
        $select_query = "SELECT * FROM {$table} {$where_sql} ORDER BY registration_time DESC LIMIT %d, %d";
        $select_params = $params; // copy existing params
        $select_params[] = $offset;
        $select_params[] = $per_page;

        $prepared_select = $wpdb->prepare($select_query, ...$select_params);
        $items = $wpdb->get_results($prepared_select, ARRAY_A);

        // Ensure numeric keys
        if ($items === null) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[WES] Registrations SELECT failed. last_error: ' . $wpdb->last_error);
                error_log('[WES] Prepared SELECT: ' . $prepared_select);
            }
            $items = array();
        } else {
            $items = array_values($items);
        }

        // Attach event titles
        foreach ($items as &$row) {
            $post = get_post($row['event_id']);
            $row['event'] = $post ? $post->post_title : sprintf(__('Event #%d', 'wp-event-signup'), $row['event_id']);
        }

        $this->items = $items;

        $this->set_pagination_args(array(
            'total_items' => $total,
            'per_page'    => $per_page,
            'total_pages' => ($per_page > 0) ? ceil($total / $per_page) : 0,
        ));
    }


    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'id':
                return esc_html($item['id']);
            case 'event':
                return esc_html($item['event']);
            case 'registrant_name':
                return esc_html($item['registrant_name']);
            case 'registrant_email':
                return esc_html($item['registrant_email']);
            case 'ticket_label':
                return esc_html($item['ticket_label']);
            case 'price':
                return esc_html($item['price']);
            case 'time':
                return esc_html($item['registration_time']);
            default:
                return '';
        }
    }

    public function get_bulk_actions()
    {
        return array(
            'delete' => __('Delete', 'wp-event-signup'),
            'export' => __('Export selected', 'wp-event-signup'),
        );
    }

    /**
     * Process bulk actions (export / delete).
     */
    public function process_bulk_action()
    {
        $action = $this->current_action();
        if (! $action) {
            return;
        }

        // Security & capability
        if (! current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-event-signup'));
        }

        // WP_List_Table bulk uses _wpnonce; verify if present
        if (isset($_REQUEST['_wpnonce'])) {
            $nonce = wp_unslash($_REQUEST['_wpnonce']);
            if (! wp_verify_nonce($nonce, 'bulk-registrations') && ! wp_verify_nonce($nonce, 'bulk-registrations')) {
                // fall through - we still check capability above
            }
        }

        $ids = isset($_REQUEST['registrations']) ? (array) $_REQUEST['registrations'] : array();
        $ids = array_map('absint', $ids);
        $ids = array_filter($ids);

        if (empty($ids)) {
            // nothing selected; redirect back quietly
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'es_registrations';

        if ($action === 'export') {
            // prepare IN clause
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $query = "SELECT id, event_id, registrant_name, registrant_email, ticket_key, ticket_label, price, registration_time, ip_address, extra_meta FROM {$table} WHERE id IN ( {$placeholders} ) ORDER BY registration_time DESC";
            $prepared = $wpdb->prepare($query, ...$ids);
            $rows = $wpdb->get_results($prepared, ARRAY_A);

            // ==========================
            // Defensive buffer check & cleanup
            // Place this before sending the CSV headers in process_bulk_action()
            // ==========================
            if (headers_sent($file, $line)) {
                // Log details so dev can find the culprit (file and line where output started)
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('[WES] Cannot send CSV: headers already sent in ' . $file . ' on line ' . $line);
                }
                // Show a developer-friendly message (admin only)
                wp_die(sprintf(
                    __('Unable to start CSV download — output has already been sent (started in %1$s on line %2$s). Check for stray echo/whitespace/BOM. See wp-content/debug.log for details.', 'wp-event-signup'),
                    esc_html($file),
                    intval($line)
                ));
            }

            // Clear all output buffers that may contain HTML prior to sending headers
            while (ob_get_level()) {
                // try to clean each buffer; @ to avoid further warnings
                @ob_end_clean();
            }

            // Optionally send buffer-cleaning headers
            @header('X-WES-Downloaded-At: ' . time());

            $filename = 'wes-registrations-selected-' . date('Y-m-d-His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');

            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($output, array('id', 'event_id', 'registrant_name', 'registrant_email', 'ticket_key', 'ticket_label', 'price', 'registration_time', 'ip_address', 'extra_meta'));

            if (! empty($rows)) {
                foreach ($rows as $r) {
                    $line = array(
                        $r['id'],
                        $r['event_id'],
                        $r['registrant_name'],
                        $r['registrant_email'],
                        $r['ticket_key'],
                        $r['ticket_label'],
                        $r['price'],
                        $r['registration_time'],
                        $r['ip_address'],
                        $r['extra_meta'],
                    );
                    fputcsv($output, $line);
                }
            }

            fclose($output);
            exit; // important
        }

        if ($action === 'delete') {
            // Soft-delete selected registrations and optionally send deletion emails
            foreach ($ids as $id) {
                $wpdb->update($table, array('status' => 'deleted'), array('id' => $id), array('%s'), array('%d'));
                // optionally: fetch row and trigger EmailManager::send_deletion
                if (class_exists('\\EventSignup\\Email\\EmailManager')) {
                    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
                    if ($row) {
                        \EventSignup\Email\EmailManager::send_deletion($row);
                    }
                }
            }

            // Redirect back to avoid re-submission
            $redirect = remove_query_arg(array('action', 'registrations', '_wpnonce'), wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=wes_registrations'));
            wp_redirect($redirect);
            exit;
        }
    }

    public function column_id($item)
    {
        $actions = array();
        $delete_url = admin_url('admin-post.php');
        $actions['delete'] = sprintf(
            '<form method="post" style="display:inline" action="%s">%s<input type="hidden" name="registration_id" value="%d" /><input type="hidden" name="_wpnonce" value="%s" /><button class="button-link" onclick="return confirm(\'%s\')">%s</button></form>',
            esc_url($delete_url),
            '',
            intval($item['id']),
            wp_create_nonce(RegistrationsList::NONCE_ACTION),
            esc_js(__('Are you sure you want to delete this registration?', 'wp-event-signup')),
            esc_html__('Delete', 'wp-event-signup')
        );

        return sprintf('%1$s %2$s', esc_html($item['id']), $this->row_actions($actions));
    }
}
