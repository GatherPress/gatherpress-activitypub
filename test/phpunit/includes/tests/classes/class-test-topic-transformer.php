<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Topic_Transformer.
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

use Activitypub\Activity\Extended_Object\Category;
use GatherPress\Core\Topic;
use GatherPress_ActivityPub\Topic_Transformer;

/**
 * Class Test_Topic_Transformer.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Topic_Transformer
 */
class Test_Topic_Transformer extends Base {
	/**
	 * Test that the Topic transformer returns a `Category` object.
	 */
	public function test_get_type_returns_category(): void {
		$topic_term = self::factory()->term->create_and_get(
			array(
				'taxonomy' => Topic::TAXONOMY,
			)
		);

		$transformer = new Topic_Transformer( $topic_term );

		$this->assertSame( 'Category', $transformer->get_type() );
	}

	/**
	 * Test that the Topic transformer has the correct inScheme set.
	 *
	 * @return void
	 */
	public function test_to_object_returns_category_with_in_scheme(): void {
		$topic_term = self::factory()->term->create_and_get(
			array(
				'taxonomy' => 'category',
			)
		);

		$transformer = new Topic_Transformer( $topic_term );

		$object = $transformer->to_object();

		$this->assertInstanceOf( Category::class, $object );
		$this->assertSame(
			'https://w3id.org/fep/2fa1#Topic',
			$object->get_in_scheme()
		);
	}
}
