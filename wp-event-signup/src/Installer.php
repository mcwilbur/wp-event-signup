<?php

namespace EventSignup;


if (! class_exists('\\EventSignup\\Installer')) {
    class Installer
    {
        const DB_VERSION = '0.1.0';


        public static function activate()
        {
            self::create_db_table();
            // flush rewrite rules if needed
            flush_rewrite_rules();
        }


        public static function deactivate()
        {
            // optionally cleanup transient data
            flush_rewrite_rules();
        }


        private static function create_db_table()
        {
            global $wpdb;
            $table_name = $wpdb->prefix . 'es_registrations';
            $charset_collate = $wpdb->get_charset_collate();


            $sql = "CREATE TABLE $table_name (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                event_id bigint(20) unsigned NOT NULL,
                ticket_key varchar(191) NOT NULL,
                ticket_label varchar(191) NOT NULL,
                price decimal(10,2) NOT NULL DEFAULT 0.00,
                registrant_name varchar(255) NOT NULL,
                registrant_email varchar(191) NOT NULL,
                registration_time datetime NOT NULL,
                ip_address varchar(45) DEFAULT NULL,
                user_agent text DEFAULT NULL,
                extra_meta longtext DEFAULT NULL,
                status varchar(20) DEFAULT 'active',
                confirmation_sent tinyint(1) DEFAULT 0,
                PRIMARY KEY (id),
                KEY event_id (event_id),
                KEY registrant_email (registrant_email),
                UNIQUE KEY ux_event_email (event_id, registrant_email)
                ) $charset_collate;";


            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql);


            add_option('es_db_version', self::DB_VERSION);
        }
    }
}
