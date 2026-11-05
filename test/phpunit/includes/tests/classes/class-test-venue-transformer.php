<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Transformer\Event_Transformer.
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

use GatherPress\Core\Venue\Setup as Venue_Setup;
use GatherPress_ActivityPub\Venue_Transformer;
use GatherPress_ActivityPub\Tests\Base;

/**
 * Class Test_Event.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Transformer\Event_Transformer
 */
class Test_Venue_Transformer extends Base {
	/**
	 * Test transformation to ActivityPub for a minimal GatherPress event.
	 *
	 * @covers ::get_starttime
	 * @covers ::get_endtime
	 * @covers ::get_timezone
	 * @covers ::get_name
	 * @covers ::get_content
	 * @covers ::get_type
	 */
	public function test_transform_of_venue() {
		$venue_slug  = $this->mock_venue();
		$venue_post  = Venue_Setup::get_instance()->get_venue_post_from_term_slug( $venue_slug );
		$place_array = ( new Venue_Transformer( $venue_post ) )->to_object()->to_array();

		// Check that the event ActivityStreams representation contains everything as expected.
		$this->assertEquals( 'Place', $place_array['type'], 'The type of the ActivityPub object must be `Place`' );
		$this->assertEquals( $this->default_venue_args['name'], $place_array['name'], 'The name of the location should be the default unit test venues\'s name' );
		$this->assertEquals( $this->default_venue_args['fullAddress'], $place_array['address'], 'The address of the place should be the default unit test venues\'s address' );
		$this->assertEquals( $this->default_venue_args['latitude'], $place_array['latitude'], 'The latitude of the location should be the default unit test venues\'s\'s latitude' );
		$this->assertEquals( $this->default_venue_args['longitude'], $place_array['longitude'], 'The longitude of the location should be the default unit test venues\'s\'s longitude' );
		$this->assertEquals( $this->default_venue_args['website'], $place_array['sameAs'], 'The sameAs of the location should be the default unit test venues\'s\'s website' );
		$this->assertEquals( $this->default_venue_args['phone_number'], $place_array['telephone'], 'The telephone of the location should be the default unit test venues\'s\'s phone number' );
	}
}
