<?php
/**
 * Uninstall GatherPress ActivityPub.
 *
 * Removes all plugin data from the database when the plugin is uninstalled.
 * Replace the placeholder option name(s) below with whatever your companion
 * plugin actually persists, or remove this file if you never write options.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

// Exit if accessed directly or not called from WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete plugin options.
 */
delete_option( 'gatherpress_activitypub_todo' );

/**
 * For multisite installations, delete the option from all sites.
 */
if ( is_multisite() ) {
	global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$gatherpress_activitypub_blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );

	foreach ( $blog_ids as $gatherpress_activitypub_blog_ids ) {
		switch_to_blog( $blog_id );
		delete_option( 'gatherpress_activitypub_todo' );
		restore_current_blog();
	}
}
