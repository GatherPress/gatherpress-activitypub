<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package    GatherPress_ActivityPub
 * @subpackage Tests
 * @since      1.0.0
 * @license    AGPL-3.0-or-later
 */

// phpcs:disable Squiz.Commenting.FileComment.Missing

$gatherpress_activitypub_bootstrap_instance = PMC\Unit_Test\Bootstrap::get_instance();

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		// Manually load needed plugins this plugins depends on, so that we can access their classes.
		require_once ABSPATH . '/wp-content/plugins/gatherpress/gatherpress.php';
		require_once ABSPATH . '/wp-content/plugins/activitypub/activitypub.php';
		// Manually load our plugin without having to setup the development folder in the correct plugin folder.
		require_once __DIR__ . '/../../../gatherpress-activitypub.php';
	}
);

tests_add_filter(
	'plugins_loaded',
	static function (): void {
		// Manually run the activation hooks of the plugins.
		\GatherPress\Core\Setup::get_instance()->activate_gatherpress_plugin( false );
		\GatherPress_ActivityPub\Setup::get_instance()->activate_gatherpress_activitypub_plugin();
	}
);

tests_add_filter(
	'gatherpress_autoloader',
	static function ( array $namespaces ): array {
		$namespaces['GatherPress_ActivityPub\Tests'] = __DIR__;

		return $namespaces;
	}
);

$gatherpress_activitypub_bootstrap_instance->start();
