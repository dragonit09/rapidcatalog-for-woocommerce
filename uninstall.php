<?php
/**
 * Uninstall handler for RapidCatalog for WooCommerce.
 *
 * Cleans up all plugin options when the plugin is deleted.
 *
 * @package RapidCatalog_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    die;
}

// Remove all plugin options.
delete_option( 'rapidcatalog_settings' );
delete_option( 'rapidcatalog_queue' );
delete_option( 'rapidcatalog_progress' );

// Clear any pending cron events.
wp_clear_scheduled_hook( 'rapidcatalog_process_batch' );
