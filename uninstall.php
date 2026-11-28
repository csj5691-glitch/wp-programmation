<?php
/**
 * Uninstall: drop the plugin's MySQL table.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$table = $wpdb->prefix . 'programmation_evenements';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
