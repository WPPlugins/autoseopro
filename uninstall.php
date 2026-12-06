<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes the plugin's own settings, data tables,
 * post and user meta and scheduled events. Images in your media library, optimised-image originals and your posts are not touched.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- removing the plugin's own data on uninstall; table and key names are fixed.
$autoseopro_options = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'autoseopro\\_%' OR option_name LIKE '\\_transient\\_autoseopro\\_%' OR option_name LIKE '\\_transient\\_timeout\\_autoseopro\\_%' OR option_name = 'autoseopro-settings'");
foreach ((array) $autoseopro_options as $autoseopro_option) { delete_option($autoseopro_option); }

foreach (array('autoseopro_404', 'autoseopro_vitals', 'autoseopro_ai_visits', 'autoseopro_leads') as $autoseopro_table) {
    $wpdb->query('DROP TABLE IF EXISTS ' . esc_sql($wpdb->prefix . $autoseopro_table));
}

$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE 'autoseopro\\_%' OR meta_key LIKE '\\_autoseopro\\_%'");
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'autoseopro\\_%'");
// phpcs:enable

foreach (array('autoseopro_features_daily_hook', 'autoseopro_fallback_publish_hook', 'autoseopro_os_media_hook') as $autoseopro_hook) {
    wp_clear_scheduled_hook($autoseopro_hook);
}
