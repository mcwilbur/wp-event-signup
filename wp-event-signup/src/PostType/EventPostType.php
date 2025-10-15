<?php

namespace EventSignup\PostType;


if (! class_exists('\\EventSignup\\EventPostType')) {
    class EventPostType
    {
        public static function register()
        {
            $labels = array(
                'name' => __('Event Forms', 'wp-event-signup'),
                'singular_name' => __('Event', 'wp-event-signup'),
                'add_new' => __('Add New', 'wp-event-signup'),
                'add_new_item' => __('Add New Form', 'wp-event-signup'),
                'edit_item' => __('Edit Event', 'wp-event-signup'),
                'new_item' => __('New Event', 'wp-event-signup'),
                'all_items' => __('All Forms', 'wp-event-signup'),
                'view_item' => __('View Event', 'wp-event-signup'),
                'search_items' => __('Search Events', 'wp-event-signup'),
                'not_found' => __('No events found', 'wp-event-signup'),
                'not_found_in_trash' => __('No events found in Trash', 'wp-event-signup'),
                'menu_name' => __('Event Forms', 'wp-event-signup'),
            );


            $args = array(
                'labels' => $labels,
                'public' => true,
                'show_in_menu' => true,
                'supports' => array('title', 'editor', 'thumbnail'),
                'has_archive' => true,
                'rewrite' => array('slug' => 'event_forms'),
                'capability_type' => 'post',
            );


            register_post_type('es_event', $args);
        }
    }
}
