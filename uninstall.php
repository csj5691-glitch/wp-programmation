<?php
/**
 * Uninstall: drop the plugin's MySQL table.
 *
 * @package CSJ_Programmation
 * @author  Klodd65
 * @copyright 2026 Klodd65 — CSJ Programmation
 * @license GPL v2 or later
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}programmation_evenements" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom table via $wpdb; by design.
delete_option( 'wpprog_share_settings' );
