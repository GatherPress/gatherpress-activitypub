<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\ActivityPub\Transformer\Event_Transformer.
 *
 * @package    GatherPress_ActivityPub
 * @subpackage Tests
 * @since      1.0.0
 * @license    AGPL-3.0-or-later
 */

namespace GatherPress_ActivityPub\Tests;

use DateTime;
use DateTimeZone;
use GatherPress\Core\Event;
use GatherPress\Core\Venue;
use GatherPress_ActivityPub\Event_Transformer;
use GatherPress_ActivityPub\Tests\Base;

/**
 * Class Test_Event.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\ActivityPub\Transformer\Event_Transformer
 */
class Test_Event_Transformer extends Base {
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
	public function test_transform_of_basic_event() {
		$timezone_string   = 'Europe/Vienna';
		$start_time_string = '+10 days 15:00:00';
		$end_time_string   = '+10 days 16:00:00';

		$timezone   = new DateTimeZone( $timezone_string );
		$start_time = new DateTime( $start_time_string, $timezone );
		$end_time   = new DateTime( $end_time_string, $timezone );

		update_option( 'timezone_string', $timezone_string );

		$post   = $this->mock->post(
			array(
				'post_title'   => 'Unit Test Event',
				'post_type'    => Event::POST_TYPE,
				'post_content' => 'Unit Test description.',
				'post_status'  => 'publish',
			)
		)->get();
		$event  = new Event( $post->ID );
		$params = array(
			'datetime_start' => $start_time_string,
			'datetime_end'   => $end_time_string,
			'timezone'       => $timezone_string,
		);
		$event->save_datetimes( $params );

		$event_array = ( new Event_Transformer( $event->event ) )->to_object()->to_array();

		// Check that the event ActivityStreams representation contains everything as expected.
		$this->assertEquals( 'Event', $event_array['type'], 'The type of the ActivityPub object must be `Event`' );
		$this->assertEquals( 'Unit Test Event', $event_array['name'], 'The title of the event must be in the objects `name`' );
		$this->assertEquals( 'Unit Test description.', wp_strip_all_tags( $event_array['content'] ), 'The events raw content is the content in ActivityPub' );
		$this->assertEquals( $start_time->format( 'Y-m-d\TH:i:sP' ), $event_array['startTime'], 'The start time should be correct including the right offset' );
		$this->assertEquals( $end_time->format( 'Y-m-d\TH:i:sP' ), $event_array['endTime'], 'The end time should be correct including the right offset' );
		$this->assertEquals( $timezone_string, $event_array['timezone'], 'The Event should have the correct timezone' );
		$this->assertArrayNotHasKey( 'location', $event_array );
	}

	/**
	 * Test transformation to ActivityPub for a minimal GatherPress event.
	 *
	 * @covers ::get_location
	 */
	public function test_transform_of_event_with_locations() {
		$event = $this->mock_event();

		// Generate mock venue and set it for the event.
		$venue = $this->mock_venue();
		$this->set_venue( $event, $venue );

		$event_array = ( new Event_Transformer( $event->event ) )->to_object()->to_array();

		// Check that the event ActivityStreams representation contains everything as expected.
		$this->assertEquals( 'Event', $event_array['type'], 'The type of the ActivityPub object must be `Event`' );
		$this->assertArrayHasKey( 'location', $event_array );
		$this->assertEquals( $event_array['location']['type'], 'Place', 'The type of the location should be Place' );
		$this->assertEquals( $event_array['location']['name'], $this->default_venue_args['name'], 'The name of the location should be the default unit test venues\'s name' );
		$this->assertEquals( $event_array['location']['address'], $this->default_venue_args['fullAddress'], 'The address of the place should be the default unit test venues\'s address' );
		$this->assertEquals( $event_array['location']['latitude'], $this->default_venue_args['latitude'], 'The latitude of the location should be the default unit test venues\'s\'s latitude' );
		$this->assertEquals( $event_array['location']['longitude'], $this->default_venue_args['longitude'], 'The longitude of the location should be the default unit test venues\'s\'s longitude' );
	}
}
