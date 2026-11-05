<?php
/**
 * PHPUnit bootstrap file.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @subpackage Tests
 * @since 1.0.0
 */

// phpcs:disable Squiz.Commenting.FileComment.Missing

$gatherpress_activitypub_bootstrap_instance = PMC\Unit_Test\Bootstrap::get_instance();

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		// Manually load our plugin without having to setup the development folder in the correct plugin folder.
		require_once __DIR__ . '/../../gatherpress-activitypub.php';
	},
	PHP_INT_MAX
);

tests_add_filter(
	'gatherpress_autoloader',
	static function ( array $namespaces ): array {
		$namespaces['GatherPress_ActivityPub\Tests'] = __DIR__;

		return $namespaces;
	}
);

tests_add_filter(
	'plugins_loaded',
	static function (): void {
		// Manually run the activation hooks of the GatherPress plugin to create necessary database tables.
		\GatherPress\Core\Setup::get_instance()->activate_gatherpress_plugin( false );
	},
	1
);

$gatherpress_activitypub_bootstrap_instance->start(
	array(
		'activate_plugins' => array(
			'activitypub/activitypub.php',
			'gatherpress/gatherpress.php',
		),
	)
);
