<?php
/**
 * Calendar import and export synchronization.
 *
 * @package Bluebird_Booking
 */

if (!defined('ABSPATH')) {
    exit;
}

class BBE_Calendar_Sync {

    const META_AIRBNB = '_bbe_airbnb_import_url';
    const META_VRBO = '_bbe_vrbo_import_url';
    const CRON_HOOK = 'bbe_calendar_sync';

    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;

        add_action('init', array($this, 'register_rewrite'));
        add_action('template_redirect', array($this, 'serve_export'));
        add_filter('query_vars', array($this, 'add_query_vars'));
        add_action('init', array($this, 'schedule_sync'));
        add_action(self::CRON_HOOK, array($this, 'sync_all'));
    }

    public function register_rewrite() {
        add_rewrite_rule('^bbe-ical/([^/]+)/?$', 'index.php?bbe_ical=$matches[1]', 'top');
    }

    public function add_query_vars($vars) {
        $vars[] = 'bbe_ical';
        return $vars;
    }

    public function schedule_sync() {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 300, 'hourly', self::CRON_HOOK);
        }
    }

    public function get_export_url($post_id) {
        $post_id = intval($post_id);
        $property = $post_id ? $this->plugin->properties->get_by_post_id($post_id) : null;
        $slug = $property ? $property->slug : ($post_id ? get_post_field('post_name', $post_id) : '');
        if ($slug) {
            return home_url('/bbe-ical/' . rawurlencode($slug) . '/');
        }
        return add_query_arg('bbe_ical', $post_id, home_url('/'));
    }

    public function serve_export() {
        $suite = get_query_var('bbe_ical');
        if (!$suite) {
            $suite = isset($_GET['bbe_ical']) ? sanitize_text_field(wp_unslash($_GET['bbe_ical'])) : '';
        }
        if ($suite === '') {
            return;
        }

        $property = null;
        if (is_numeric($suite)) {
            $property = $this->plugin->properties->get_by_post_id(intval($suite));
        } else {
            $property = $this->plugin->properties->get_by_slug(sanitize_title($suite));
        }

        if (!$property) {
            wp_die(esc_html__('Calendar not found.', 'bluebird-booking'), '', array('response' => 404));
        }

        $start = gmdate('Y-m-d', strtotime('-1 year'));
        $end = gmdate('Y-m-d', strtotime('+2 years'));
        $bookings = $this->plugin->db->get_bookings_in_range($start, $end, $property->id);
        $blocks = $this->plugin->db->get_blocked_dates($start, $end, $property->id);

        $lines = array(
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Bluebird Booking//Calendar Sync//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escape_ical($property->name),
        );

        foreach ($bookings as $booking) {
            $lines = array_merge($lines, $this->event_lines(
                'BBE-BOOKING-' . intval($booking->id),
                $booking->check_in,
                $booking->check_out,
                'Booked'
            ));
        }

        foreach ($blocks as $block) {
            $lines = array_merge($lines, $this->event_lines(
                'BBE-BLOCK-' . intval($block->id),
                $block->start_date,
                $block->end_date,
                $block->reason !== '' ? $block->reason : 'Unavailable'
            ));
        }

        $lines[] = 'END:VCALENDAR';

        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="suite-' . intval($property->id) . '.ics"');
        echo implode("\r\n", $lines) . "\r\n";
        exit;
    }

    private function event_lines($uid, $start, $end, $summary) {
        $start_stamp = gmdate('Ymd', strtotime($start));
        $end_stamp = gmdate('Ymd', strtotime($end));
        return array(
            'BEGIN:VEVENT',
            'UID:' . $uid . '@' . wp_parse_url(home_url(), PHP_URL_HOST),
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:' . $start_stamp,
            'DTEND;VALUE=DATE:' . $end_stamp,
            'SUMMARY:' . $this->escape_ical($summary),
            'END:VEVENT',
        );
    }

    private function escape_ical($value) {
        $value = str_replace(array("\\", "\r", "\n", ';', ','), array("\\\\", '', '\\n', '\\;', '\\,'), (string) $value);
        return $value;
    }

    public function sync_all() {
        $results = array();
        $properties = $this->plugin->properties->get_all();

        foreach ($properties as $property) {
            $airbnb = get_post_meta($property->post_id, self::META_AIRBNB, true);
            $vrbo = get_post_meta($property->post_id, self::META_VRBO, true);

            foreach (array('Airbnb' => $airbnb, 'Vrbo' => $vrbo) as $source => $url) {
                if (!$url) {
                    continue;
                }
                $results[$property->id][$source] = $this->sync_source($property, $source, $url);
            }
        }

        update_option('bbe_calendar_last_sync', current_time('mysql'), false);
        update_option('bbe_calendar_last_sync_results', $results, false);
        return $results;
    }

    private function sync_source($property, $source, $url) {
        $response = wp_safe_remote_get($url, array('timeout' => 20));
        if (is_wp_error($response)) {
            return array('success' => false, 'message' => $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            return array('success' => false, 'message' => sprintf(__('HTTP %d', 'bluebird-booking'), $status));
        }

        $body = wp_remote_retrieve_body($response);
        $events = $this->parse_ical_events($body);
        if (
            strpos($body, 'BEGIN:VCALENDAR') === false
            || strpos($body, 'END:VCALENDAR') === false
        ) {
            return array('success' => false, 'message' => __('Invalid iCalendar response.', 'bluebird-booking'));
        }

        global $wpdb;
        $reason = 'Calendar Sync: ' . $source;
        $wpdb->delete(
            $this->plugin->db->blocked_table,
            array('property_id' => $property->id, 'reason' => $reason),
            array('%d', '%s')
        );

        $added = 0;
        foreach ($events as $event) {
            if (empty($event['start']) || empty($event['end']) || $event['end'] <= $event['start']) {
                continue;
            }
            $id = $this->plugin->db->insert_blocked_date(array(
                'property_id' => $property->id,
                'start_date' => $event['start'],
                'end_date' => $event['end'],
                'reason' => $reason,
            ));
            if ($id) {
                $added++;
            }
        }

        return array('success' => true, 'message' => sprintf(__('%d date ranges synchronized.', 'bluebird-booking'), $added));
    }

    private function parse_ical_events($ical) {
        $lines = preg_split('/\r\n|\n|\r/', (string) $ical);
        $unfolded = array();
        foreach ($lines as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && !empty($unfolded)) {
                $unfolded[count($unfolded) - 1] .= substr($line, 1);
            } else {
                $unfolded[] = $line;
            }
        }

        $events = array();
        $event = null;
        foreach ($unfolded as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $event = array();
                continue;
            }
            if ($line === 'END:VEVENT') {
                if ($event) {
                    $events[] = $event;
                }
                $event = null;
                continue;
            }
            if (!$event) {
                continue;
            }

            $parts = explode(':', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $key = strtoupper(trim(explode(';', $parts[0])[0]));
            $value = trim($parts[1]);
            if ($key === 'DTSTART') {
                $event['start'] = $this->parse_ical_date($value);
            } elseif ($key === 'DTEND') {
                $event['end'] = $this->parse_ical_date($value);
            } elseif ($key === 'STATUS') {
                $event['status'] = strtoupper($value);
            }
        }

        $events = array_values(array_filter($events, function ($event) {
            return empty($event['status']) || $event['status'] !== 'CANCELLED';
        }));

        foreach ($events as &$event) {
            if (!empty($event['start']) && empty($event['end'])) {
                $event['end'] = gmdate('Y-m-d', strtotime($event['start'] . ' +1 day'));
            }
        }
        unset($event);

        return $events;
    }

    private function parse_ical_date($value) {
        $value = trim(strtoupper($value));
        if (preg_match('/^(\d{8})(?:T\d{6}Z?)?/', $value, $matches)) {
            $date = $matches[1];
            $formatted = substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2);
            $timestamp = strtotime($formatted . ' UTC');
            return $timestamp ? gmdate('Y-m-d', $timestamp) : '';
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $matches)) {
            return $matches[1];
        }
        return '';
    }
}
