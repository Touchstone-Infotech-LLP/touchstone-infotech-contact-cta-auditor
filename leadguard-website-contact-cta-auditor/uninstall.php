<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
function tslg_remove_site_data() {
    global $wpdb;
    wp_clear_scheduled_hook( 'tslg_weekly' ); wp_clear_scheduled_hook( 'tslg_worker' ); delete_option( 'tslg_lock' );
    $settings = get_option( 'tslg_settings', array( 'erase'=>1 ) );
    if ( ! empty( $settings['erase'] ) ) {
        // Table identifiers are derived solely from the trusted WordPress site prefix.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit administrator-selected uninstall of plugin-owned tables.
        $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->prefix . 'tslg_pages' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit administrator-selected uninstall of plugin-owned tables.
        $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->prefix . 'tslg_runs' ) );
        delete_option( 'tslg_settings' );
    }
}
if ( is_multisite() ) {
    for ( $tslg_offset = 0; ; $tslg_offset += 100 ) {
        $tslg_sites = get_sites( array( 'fields'=>'ids','number'=>100,'offset'=>$tslg_offset ) ); if ( ! $tslg_sites ) { break; }
        foreach ( $tslg_sites as $tslg_site ) { switch_to_blog( $tslg_site ); tslg_remove_site_data(); restore_current_blog(); }
    }
} else { tslg_remove_site_data(); }
