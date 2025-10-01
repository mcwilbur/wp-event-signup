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
?>
        <div class="wrap">
            <h1><?php esc_html_e('Event Registrations', 'wp-event-signup'); ?></h1>

            <form method="post">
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
        \EventSignup\Exporter\CsvExporter::output_csv($rows, 'event-registrations-' . date('Y-m-d') . '.csv');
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
        return sprintf('<input type="checkbox" name="bulk[]" value="%s" />', $item['id']);
    }

    public function prepare_items()
    {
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

    public function process_bulk_action()
    {
        if ('delete' === $this->current_action()) {
            // handle bulk delete
            $nonce = isset($_REQUEST['_wpnonce']) ? wp_unslash($_REQUEST['_wpnonce']) : '';
            if (! wp_verify_nonce($nonce, 'bulk-' . $this->_args['plural'])) {
                wp_die(__('Security check failed', 'wp-event-signup'));
            }

            if (isset($_REQUEST['bulk']) && is_array($_REQUEST['bulk'])) {
                global $wpdb;
                $table = $wpdb->prefix . 'es_registrations';
                foreach ($_REQUEST['bulk'] as $id) {
                    $id = absint($id);
                    $wpdb->update($table, array('status' => 'deleted'), array('id' => $id));
                    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
                    if ($row && class_exists('\\EventSignup\\Email\\EmailManager')) {
                        \EventSignup\Email\EmailManager::send_deletion($row);
                    }
                }
            }
        }

        if ('export' === $this->current_action()) {
            // Export selected
            if (isset($_REQUEST['bulk']) && is_array($_REQUEST['bulk'])) {
                global $wpdb;
                $table = $wpdb->prefix . 'es_registrations';
                $ids = array_map('absint', $_REQUEST['bulk']);
                $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
                $query = $wpdb->prepare("SELECT * FROM $table WHERE id IN ($placeholders)", $ids);
                $rows = $wpdb->get_results($query, ARRAY_A);
                require_once WES_PLUGIN_DIR . 'src/Exporter/CsvExporter.php';
                \EventSignup\Exporter\CsvExporter::output_csv($rows, 'event-registrations-selected-' . date('Y-m-d') . '.csv');
                exit;
            }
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
