<?php
/**
 * Plugin deactivator class.
 *
 * @package Bluebird_Booking
 */

if (!defined('ABSPATH')) {
    exit;
}

class BBE_Deactivator {

    /**
     * Deactivate without deleting booking data.
     */
    public static function deactivate() {
        $timestamp = wp_next_scheduled('bbe_calendar_sync');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'bbe_calendar_sync');
        }
        flush_rewrite_rules();
    }
}
