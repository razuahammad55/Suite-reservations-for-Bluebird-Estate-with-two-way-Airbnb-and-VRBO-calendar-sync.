<?php
/**
 * Calendar synchronization overview.
 *
 * @var array $properties
 * @var string $last_sync
 * @var array $sync_results
 * @var string $message
 *
 * @package Bluebird_Booking
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap bbe-wrap">
    <div class="bbe-page-head">
        <div>
            <h1><?php esc_html_e('Calendar Synchronization', 'bluebird-booking'); ?></h1>
            <p class="bbe-sub"><?php esc_html_e('Airbnb and Vrbo calendar connections across all suites.', 'bluebird-booking'); ?></p>
        </div>
    </div>

    <?php if ($message !== '') : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html($message); ?></p></div>
    <?php endif; ?>

    <div class="bbe-card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <p style="margin:0;">
                <?php
                if ($last_sync) {
                    printf(
                        /* translators: %s: synchronization date and time */
                        esc_html__('Last synchronized: %s', 'bluebird-booking'),
                        esc_html($last_sync)
                    );
                } else {
                    esc_html_e('No synchronization has run yet.', 'bluebird-booking');
                }
                ?>
            </p>
            <form method="post" action="">
                <?php wp_nonce_field('bbe_calendar_sync', 'bbe_calendar_sync_nonce'); ?>
                <button type="submit" name="bbe_sync_calendars" value="1" class="button button-primary">
                    <?php esc_html_e('Sync Now', 'bluebird-booking'); ?>
                </button>
            </form>
        </div>
    </div>

    <div class="bbe-card" style="overflow-x:auto;">
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Suite', 'bluebird-booking'); ?></th>
                    <th><?php esc_html_e('Export URL', 'bluebird-booking'); ?></th>
                    <th><?php esc_html_e('Airbnb Import', 'bluebird-booking'); ?></th>
                    <th><?php esc_html_e('Vrbo Import', 'bluebird-booking'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($properties)) : ?>
                    <tr><td colspan="4"><?php esc_html_e('No suites have been created.', 'bluebird-booking'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($properties as $property) : ?>
                    <?php
                    $airbnb = get_post_meta($property->post_id, BBE_CPT::META_AIRBNB_IMPORT_URL, true);
                    $vrbo = get_post_meta($property->post_id, BBE_CPT::META_VRBO_IMPORT_URL, true);
                    $export_url = $this->plugin->calendar_sync->get_export_url($property->post_id);
                    $airbnb_result = isset($sync_results[$property->id]['Airbnb']) ? $sync_results[$property->id]['Airbnb'] : null;
                    $vrbo_result = isset($sync_results[$property->id]['Vrbo']) ? $sync_results[$property->id]['Vrbo'] : null;
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($property->name); ?></strong>
                            <?php if ($property->post_id) : ?>
                                <br><a href="<?php echo esc_url(get_edit_post_link($property->post_id)); ?>"><?php esc_html_e('Edit suite', 'bluebird-booking'); ?></a>
                            <?php endif; ?>
                        </td>
                        <td>
                            <input type="text" readonly class="widefat" value="<?php echo esc_attr($export_url); ?>">
                        </td>
                        <td>
                            <?php echo $airbnb ? '<span>Configured</span>' : '<span>Not configured</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php if ($airbnb_result) : ?>
                                <br><small><?php echo esc_html($airbnb_result['message']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $vrbo ? '<span>Configured</span>' : '<span>Not configured</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php if ($vrbo_result) : ?>
                                <br><small><?php echo esc_html($vrbo_result['message']); ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
