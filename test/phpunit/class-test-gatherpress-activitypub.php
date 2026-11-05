<?php
/**
 * Class handles unit tests for gatherpress-activitypub.php
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @subpackage Tests
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub\Tests;

use GatherPress_ActivityPub\Tests\Base;

/**
 * Class Test_GatherPress_ActivityPub.
 */
class Test_GatherPress_ActivityPub extends Base {
	/**
	 * Check plugin version.
	 *
	 * @return void
	 */
	public function test_plugin_version(): void {
		$package_json = json_decode(
			file_get_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				sprintf( '%s/package.json', GATHERPRESS_ACTIVITYPUB_PATH )
			),
			true
		);

		$this->assertSame(
			$package_json['version'],
			GATHERPRESS_ACTIVITYPUB_VERSION,
			'Failed to assert version in gatherpress-activitypub.php matches version in package.json.'
		);
	}
}
