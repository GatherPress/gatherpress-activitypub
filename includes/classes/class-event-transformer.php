<?php
/**
 * ActivityPub Transformer for the GatherPress events.
 *
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 * @license AGPL-3.0-or-later
 */

namespace GatherPress_ActivityPub;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Activitypub\Activity\Base_Object;
use Activitypub\Model\User;
use Activitypub\Transformer\Post;
use DateTimeZone;
use GatherPress\Core\Event;
use GatherPress\Core\Venue;
use WP_Error;

use function Activitypub\get_content_warning;

/**
 * Class GatherPress Event Transformer.
 *
 * Manages the transformation of a GatherPress event post to ActivityStreams.
 */
class Event_Transformer extends Post {
	/**
	 * The current GatherPress Event object.
	 *
	 * @var Event
	 */
	protected $gp_event;

	/**
	 * The current GatherPress Venue.
	 *
	 * @var array
	 */
	protected $gp_venue;

	/**
	 * A valid timezone string.
	 *
	 * @var ?string
	 */
	protected $timezone_string = null;

	/**
	 * Bool that stores whether timezone is indeed not known = null.
	 *
	 * @var bool
	 */
	protected $no_valid_timezone_known = false;

	/**
	 * Extend the constructor to also set the GatherPress objects.
	 *
	 * @param \WP_Post $item The WordPress object.
	 */
	public function __construct( $item ) {
		parent::__construct( $item );
		$this->gp_event = new Event( $item->ID );
		$this->gp_venue = $this->gp_event->get_venue_information();
	}

	/**
	 * Return the correct type of an Event.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'Event';
	}

	/**
	 * Get the event location.
	 *
	 * @return Place|array|null A Place object or VirtualLocation.
	 */
	public function get_location(): mixed {
		$event_link = $this->gp_event->maybe_get_online_event_link();
		if ( $event_link ) {
			return array(
				'type' => 'VirtualLocation',
				'url'  => $event_link,
			);
		}

		$term = current( (array) get_the_terms( $this->gp_event->event, Venue::TAXONOMY ) );

		if ( ! empty( $term ) && is_a( $term, 'WP_Term' ) ) {
			$venue_post = Venue::get_instance()->get_venue_post_from_term_slug( $term->slug );

			if ( ! $venue_post ) {
				return null;
			}
		} else {
			return null;
		}

		$venue_transformer    = new Venue_Transformer( $venue_post );
		$full_location_object = false;
		$location             = $venue_transformer->to_object( $full_location_object );
		return $location;
	}

	/**
	 * Get the end time from the event object.
	 */
	public function get_end_time(): string {
		return $this->gp_event->get_datetime_end( 'Y-m-d\TH:i:sP' );
	}

	/**
	 * Get the end time from the event object.
	 */
	public function get_start_time(): string {
		return $this->gp_event->get_datetime_start( 'Y-m-d\TH:i:sP' );
	}

	/**
	 * Get the timezone of the event if known.
	 *
	 * By default gets the timezone of the WordPress site.
	 * This is not to be overwritten by the event transformers. Instead override get_timezone_string.
	 * This function does also cache and sanitize the timezone string.
	 *
	 * @return string|null The timezone string of the event. Or no null if timezone information.
	 */
	public function get_timezone(): ?string {
		// Return cached timezone, if a valid one is known.
		if ( $this->timezone_string ) {
			return $this->timezone_string;
		}

		// Return cached failure.
		if ( $this->no_valid_timezone_known ) {
			return null;
		}

		// Get site timezone string.
		$timezone_string = \wp_timezone_string();

		// Validate against known timezone identifiers.
		if ( \in_array( $timezone_string, DateTimeZone::listIdentifiers(), true ) ) {
			// Cache and return valid timezone identifier string.
			$this->timezone_string = $timezone_string;
			return $this->timezone_string;
		}

		// Cache failure.
		$this->no_valid_timezone_known = true;
		return null;
	}

	/**
	 * Compose a html only representation of the event.
	 *
	 * @return string
	 */
	public function get_summary(): string {
		return get_the_excerpt( $this->item->ID );
	}

	/**
	 * The attendees collection.
	 *
	 * @see https://w3id.org/fep/8a8e/AttendeesCollection
	 *
	 * @return array|Attendees_Collection
	 */
	public function get_attendees(): array|Attendees_Collection {
		$attendees = $this->gp_event->rsvp->responses();

		$attending = $attendees['attending']['records'];

		$can_see_non_public_attendees = false;

		// Remove non-visible attendees.

		// @phpstan-ignore-next-line
		if ( $can_see_non_public_attendees ) {
			$attending = array_filter(
				$attending,
				function ( $item ) {
					return empty( $item['anonymous'] );  // keeps only where anonymous != 1.
				}
			);
		}

		// Convert to JSON-LD.
		$attending = array_map(
			function ( $item ): array|null {
				$actor = User::from_wp_user( $item['userId'] );

				if ( is_wp_error( $actor ) ) {
					return null;
				}

				return array(
					'type'  => 'Person',
					'id'    => User::from_wp_user( $item['userId'] )->get_id(),
					'name'  => $item['name'] ?? null,
					'image' => $item['photo'] ?? null,
				);
			},
			$attending
		);

		return array(
			'type'          => 'AttendeesCollection',
			'id'            => $this->get_id() . '/attendees',
			'totalItems'    => count( $attendees['attending']['records'] ),
			'attendeeCount' => $attendees['attending']['count'],
			'items'         => $attending,
			'context'       => $this->get_id(),
		);
	}

	/**
	 * Prevents gatherpress blocks from being rendered for the content.
	 *
	 * @param mixed $block_content The blocks content.
	 * @param mixed $block         The block.
	 */
	public static function filter_gatherpress_blocks( $block_content, $block ) {
		// Check if the block name starts with 'gatherpress'.
		if ( isset( $block['blockName'] ) && 0 === strpos( $block['blockName'], 'gatherpress/' ) ) {
			return ''; // Skip rendering this block.
		}

		return str_replace( '<p></p>', '', $block_content ); // Return the content for other blocks.
	}

	/**
	 * Transform to an the Event object.
	 *
	 * @return Base_Object|WP_Error
	 */
	public function to_object(): Base_Object|WP_Error {
		// Apply the filter for preventing the rendering off gatherpress blocks just in time.
		add_filter( 'render_block', array( self::class, 'filter_gatherpress_blocks' ), 10, 2 );

		// Transform all properties via getter functions.
		$object = new Event_FEP_8a8e();
		$object = $this->transform_object_properties( $object );

		if ( \is_wp_error( $object ) ) {
			return $object;
		}

		$this->set_audience( $object );

		remove_filter( 'render_block', array( self::class, 'filter_gatherpress_blocks' ) );

		// Maybe modify object for content warning.
		$content_warning = get_content_warning( $this->item );
		if ( ! empty( $content_warning ) ) {
			$object->set_sensitive( true );
			$object->set_summary( $content_warning );
			$object->set_summary_map( null );
			$object->set_dcterms( array( 'subject' => $content_warning ) );
		}

		return $object;
	}
}
