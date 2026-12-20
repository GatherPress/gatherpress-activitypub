<?php
/**
 * ActivityPub Transformer for the GatherPress events.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Activitypub\Activity\Base_Object;
use Activitypub\Collection\Remote_Actors;
use Activitypub\Model\User;
use Activitypub\Transformer\Post;
use DateTimeZone;
use GatherPress\Core\Event\Event;
use GatherPress\Core\Rsvp\Rsvp;
use GatherPress\Core\Topic;
use GatherPress\Core\Venue\Setup as Venue_Setup;
use GatherPress\Core\Venue\Venue;
use GatherPress_ActivityPub\Event_Object;
use GatherPress_ActivityPub\Place_Object;
use WP_Error;

use function Activitypub\get_content_warning;
use function Activitypub\user_can_activitypub;

/**
 * Class GatherPress Event Transformer.
 *
 * Manages the transformation of a GatherPress event post to ActivityStreams.
 */
class Event_Transformer extends Post {
	private const JSON_LD_CONTEXT = array(
		'https://w3id.org/fep/8a8e',
		'https://www.w3.org/ns/activitystreams',
	);

	/**
	 * The current GatherPress Event object.
	 *
	 * @var Event
	 */
	protected $gp_event;

	/**
	 * The current GatherPress Rsvp object if Rsvp is enabled for this event.
	 *
	 * @var Rsvp|null
	 */
	protected $gp_rsvp;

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

		$rsvp = new Rsvp( $item->ID );
		if ( $rsvp->is_enabled() ) {
			$this->gp_rsvp = $rsvp;
		}
	}

	/**
	 * Return the correct type of an Event.
	 *
	 * @return string
	 *
	 * @psalm-pure
	 */
	#[\Override]
	public function get_type(): string {
		return 'Event';
	}

	/**
	 * Get the event location.
	 *
	 * @return Place_Object|array|null A Place object or VirtualLocation.
	 */
	#[\Override]
	public function get_location(): mixed {
		$event_link = $this->gp_event->maybe_get_online_event_link();
		if ( $event_link ) {
			return array(
				'type' => 'VirtualLocation',
				'url'  => $event_link,
			);
		}

		$term = current( (array) get_the_terms( $this->gp_event->post, Venue::TAXONOMY ) );

		if ( ! empty( $term ) && is_a( $term, 'WP_Term' ) ) {
			$venue_post = Venue_Setup::get_instance()->get_venue_post_from_term_slug( $term->slug );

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
		if ( null !== $this->timezone_string ) {
			return $this->timezone_string;
		}

		// Return cached failure.
		if ( $this->no_valid_timezone_known ) {
			return null;
		}

		// Get the events timezone string. Might also return UTC offsets.
		$timezone_string = $this->gp_event->get_timezone();

		// Validate against known timezone identifiers to remove potential values that are just UTC offsets.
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
	#[\Override]
	public function get_summary(): string {
		return get_the_excerpt( $this->item->ID );
	}

	/**
	 * The attendees collection.
	 *
	 * @link https://w3id.org/fep/8a8e/AttendeesCollection
	 *
	 * @return array|null
	 */
	public function get_attendees(): array|null {
		if ( null === $this->gp_rsvp ) {
			return null;
		}

		// Get the public RSVP responses.
		$responses = $this->gp_rsvp->responses();

		$attending = \array_map(
			array( $this, 'rsvp_to_actor' ),
			$responses['attending']['records']
		);

		$attendees = array(
			'id'            => $this->get_id() . '/attendees',
			'totalItems'    => \count( $responses['attending']['records'] ),
			'attendeeCount' => $responses['attending']['count'],
			'items'         => $attending,
			'context'       => $this->get_id(),
		);

		return $attendees;
	}

	/**
	 * Get the Interaction Policy.
	 *
	 * @see https://docs.gotosocial.org/en/latest/federation/interaction_policy/
	 *
	 * @return array The interaction policy.
	 */
	public function get_interaction_policy(): array {
		$interaction_policy = parent::get_interaction_policy();

		$enable_anonymous_rsvp = \get_post_meta( $this->item->ID, 'gatherpress_enable_anonymous_rsvp', true );
		$rsvp_enabled          = \get_post_meta( $this->item->ID, 'gatherpress_enable_rsvp', true );

		if ( ! $rsvp_enabled ) {
			return $interaction_policy;
		}

		$public = 'https://www.w3.org/ns/activitystreams#Public';

		$interaction_policy['canAttend'] = array(
			'automaticApproval' => array( $public ),
			'requiredAudience'  => array( $enable_anonymous_rsvp ? $this->get_attributed_to() : $public ),
		);

		return $interaction_policy;
	}

	/**
	 * Get Hashtags, Mentions and Categories.
	 *
	 * Calls the Default get_tag of the ActivityPub plugin an adds GatherPress Topics.
	 *
	 * @return array The list of tags.
	 */
	protected function get_tag(): array {
		$tags = parent::get_tag();

		$topic_terms = \get_the_terms( $this->item->ID, Topic::TAXONOMY );

		if ( false === $topic_terms || \is_wp_error( $topic_terms ) ) {
			return $tags;
		}

		foreach ( $topic_terms as $topic_term ) {
			$tags[] = ( new Topic_Transformer( $topic_term ) )->to_object()->to_array( false );
		}

		return $tags;
	}

	/**
	 * Get the {@link https://w3id.org/fep/8a8e/joinMode joinMode} property.
	 *
	 * @return string
	 */
	public function get_join_mode(): string {
		$rsvp_enabled = \get_post_meta( $this->item->ID, 'gatherpress_enable_rsvp', true );

		if ( ! $rsvp_enabled ) {
			return 'none';
		}

		return 'free';
	}

	/**
	 * Get whether this is an all day event.
	 *
	 * @link https://w3id.org/fep/8a8e/isAllDayEvent
	 * @return bool
	 */
	public function get_is_all_day_event(): bool {
		return $this->gp_event->is_all_day();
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
		\add_filter( 'render_block', array( self::class, 'filter_gatherpress_blocks' ), 10, 2 );

		// Transform all properties via getter functions.
		$object = new Event_Object();
		$object = $this->transform_object_properties( $object );

		if ( \is_wp_error( $object ) ) {
			return $object;
		}

		$this->set_audience( $object );

		\remove_filter( 'render_block', array( self::class, 'filter_gatherpress_blocks' ) );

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

	/**
	 * Returns the JSON-LD context of this object.
	 *
	 * @return array $context A compacted JSON-LD context for the ActivityPub object.
	 */
	public function get_json_ld_context() {
		return self::JSON_LD_CONTEXT;
	}

	/**
	 * Convert an RSVP record to a JSON-LD actor.
	 *
	 * @param array $item RSVP record (see RsvpRecord).
	 *
	 * @return array
	 */
	private function rsvp_to_actor( array $item ): array {
		$name  = $item['name'] ?? '';
		$photo = $item['photo'] ?? null;

		switch ( $item['provider'] ?? '' ) {
			case 'activitypub':
				// "profile" should hold the actor URI; fall back to identifier if it is a URL.
				$uri = $item['profile'] ?? ( \is_string( $item['identifier'] ) ? $item['identifier'] : null );

				if ( $uri && \filter_var( $uri, FILTER_VALIDATE_URL ) ) {
					$id = $uri;

					// Try to canonicalize via the remote actor (cached or fetched).
					$post_id = Remote_Actors::fetch_by_uri( $uri );
					if ( ! \is_wp_error( $post_id ) ) {
						$remote = Remote_Actors::get_actor( $post_id );
						if ( ! \is_wp_error( $remote ) ) {
							$id = $remote->get_id() ? $remote->get_id() : $uri;
						}
					}

					return $this->filter_actor(
						array(
							'type'  => 'Person',
							'id'    => $id,
							'name'  => $name,
							'image' => $photo,
						)
					);
				}
				break; // No usable URI: fall through to the schema.org fallback.

			case 'user':
				$user_id = (int) ( $item['userId'] ?? 0 );

				if ( $user_id && user_can_activitypub( $user_id ) ) {
					$actor = User::from_wp_user( $user_id );

					if ( ! \is_wp_error( $actor ) ) {
						return $this->filter_actor(
							array(
								'type'  => 'Person',
								'id'    => $actor->get_id(),
								'name'  => $name,
								'image' => $photo,
							)
						);
					}
				}
				break; // Local user without an ActivityPub profile: fallback.
		}

		// Fallback for provider=email, provider=user without ActivityPub profile.
		return $this->filter_actor(
			array(
				'type'  => 'https://schema.org/Person', // Full IRI so it doesn't conflict with the ActivityStreams context.
				'id'    => ! empty( $item['profile'] ) ? $item['profile'] : null,
				'name'  => $name,
				'image' => $photo,
			)
		);
	}

	/**
	 * Remove empty values (keeps the output free of null ids and images).
	 *
	 * @param array $actor The actor to filter.
	 * @return array
	 */
	private function filter_actor( array $actor ): array {
		return \array_filter( $actor, static fn( $v ) => null !== $v && '' !== $v );
	}
}
