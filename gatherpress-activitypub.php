<?php
/**
 * Plugin Name:      GatherPress ActivityPub
 * Plugin URI:       https://event-federation.eu/gatherpress-activitypub
 * Description:      Adding ActivityPub support for GatherPress
 * Author:           André Menrath
 * Author URI:       https://graz.social/@linos
 * Version:          1.0.0
 * Requires PHP:     8.1
 * Text Domain:      gatherpress-activitypub
 * Domain Path:      /languages
 * License:          AGPL-3.0-or-later
 * License URI:      https://www.gnu.org/licenses/agpl-3.0.html
 * Requires Plugins: activitypub, gatherpress
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

// Bail when a sibling copy is already loaded (e.g., when WordPress includes a
// duplicate folder during activation).
if ( defined( 'GATHERPRESS_ACTIVITYPUB_VERSION' ) ) {
	return;
}

// Runtime constants.
define( 'GATHERPRESS_ACTIVITYPUB_VERSION', current( get_file_data( __FILE__, array( 'Version' ), 'plugin' ) ) );
define( 'GATHERPRESS_ACTIVITYPUB_PATH', __DIR__ );
define( 'GATHERPRESS_ACTIVITYPUB_FILE', __FILE__ );

/**
 * Adds the GatherPress_ActivityPub namespace to the autoloader.
 *
 * This function hooks into the 'gatherpress_autoloader' filter and adds the
 * GatherPress_ActivityPub namespace to the list of namespaces with its core path.
 *
 * @param array $namespaces An associative array of namespaces and their paths.
 *
 * @return array Modified array of namespaces and their paths.
 *
 * @psalm-pure
 */
function gatherpress_activitypub_autoloader( array $namespaces ): array {
	$namespaces['GatherPress_ActivityPub'] = GATHERPRESS_ACTIVITYPUB_PATH;

	return $namespaces;
}
add_filter( 'gatherpress_autoloader', 'gatherpress_activitypub_autoloader' );

/**
 * Initializes the GatherPress ActivityPub plugin.
 *
 * Boots the runtime once all plugins have loaded, but only when GatherPress
 * itself is present. Surfaces an admin notice when it isn't, so the failure
 * mode is visible instead of silent.
 *
 * @return void
 */
function gatherpress_activitypub_setup(): void {
	if ( ! defined( 'GATHERPRESS_VERSION' ) ) {
		add_action(
			'admin_notices',
			static function (): void {
				?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'GatherPress is not installed.', 'gatherpress-activitypub' ); ?></p>
				</div>
				<?php
			}
		);

		return;
	}

	if ( ! defined( 'ACTIVITYPUB_PLUGIN_VERSION' ) ) {
		add_action(
			'admin_notices',
			static function (): void {
				?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'ActivityPub is not installed.', 'gatherpress-activitypub' ); ?></p>
				</div>
				<?php
			}
		);

		return;
	}

	if ( ! class_exists( 'GatherPress_ActivityPub\Setup' ) ) {
		add_action(
			'admin_notices',
			static function (): void {
				?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'The GatherPress ActivityPub autoloader did not register to the GatherPress plugin or the GatherPress plugin did not load.', 'gatherpress-activitypub' ); ?></p>
				</div>
				<?php
			}
		);

		return;
	}

	GatherPress_ActivityPub\Setup::get_instance();

	if ( 'local' === wp_get_environment_type() ) {
		$loader_file = __DIR__ . '/local/load.php';
		if ( \file_exists( $loader_file ) && \is_readable( $loader_file ) ) {
			require_once $loader_file;
		}
	}
}

add_action( 'plugins_loaded', 'gatherpress_activitypub_setup' );

/**
 * Announce this plugin to GatherPress's coexistence guard.
 *
 * Fired on `plugins_loaded` so the registration runs after every active
 * plugin has loaded — GatherPress's listener is then guaranteed to be in
 * place regardless of plugin order in the `active_plugins` option. When
 * GatherPress is not active, the action fires into the void — no fatal,
 * no side effect.
 *
 * @return void
 */
function gatherpress_activitypub_register_coexistence_guard(): void {
	// phpcs:ignore
	do_action( 'gatherpress_register_coexistence_guard', 'gatherpress-activitypub', 'GatherPress ActivityPub', __FILE__ );
}
add_action( 'plugins_loaded', 'gatherpress_activitypub_register_coexistence_guard' );

