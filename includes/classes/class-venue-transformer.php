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

use GatherPress_ActivityPub\Place_Object;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Activitypub\Activity\Base_Object;
use Activitypub\Transformer\Post;
use stdClass;
use WP_Error;
use WP_Post;

/**
 * Class GatherPress Venue Transformer.
 *
 * Manages the transformation of a GatherPress event post to ActivityStreams.
 */
class Venue_Transformer extends Post {
	/**
	 * The current GatherPress Venue WP_Post.
	 *
	 * @var stdClass
	 */
	protected $venue_meta;

	/**
	 * Extend the constructor to also set the GatherPress objects.
	 *
	 * @param WP_Post $item The WordPress object.
	 */
	public function __construct( WP_Post $item ) {
		parent::__construct( $item );
		$this->venue_meta = json_decode( get_post_meta( $this->item->ID, 'gatherpress_venue_information', true ) );
	}

	/**
	 * Return the correct type of an Event.
	 *
	 * @return string
	 *
	 * @psalm-pure
	 */
	public function get_type(): string {
		return 'Place';
	}

	/**
	 * Get the event location.
	 *
	 * @return string The name of the venue.
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_name(): string {
		return $this->item->post_title;
	}

	/**
	 * The full address of the venue.
	 *
	 * @return string|null
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_address(): ?string {
		return $this->venue_meta->fullAddress ?? null;
	}

	/**
	 * Latitude of the venue.
	 *
	 * @return float|null
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_latitude(): ?float {
		return $this->venue_meta->latitude ?? null;
	}

	/**
	 * Longitude of the venue.
	 *
	 * @return float|null
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_longitude(): ?float {
		return $this->venue_meta->longitude ?? null;
	}

	/**
	 * The telephone number of the venue.
	 *
	 * @return string|null
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_telephone(): ?string {
		return $this->venue_meta->phone_number ?? null;
	}

	/**
	 * The website of the venue.
	 *
	 * @return string|null
	 *
	 * @psalm-capabilities read-props
	 */
	public function get_same_as(): ?string {
		return $this->venue_meta->website ?? null;
	}

	/**
	 * Generic function that converts an WordPress location object to an ActivityPub-Place object.
	 *
	 * @param bool $full_object bool Return an object with all properties set, or a minimal one as used within an `as:Event`s location.
	 * @return Place_Object|WP_Error
	 */
	public function to_object( bool $full_object = true ): Base_Object|WP_Error {
		$activitypub_object = new Place_Object();
		$activitypub_object = $this->transform_object_properties( $activitypub_object );

		if ( \is_wp_error( $activitypub_object ) ) {
			return $activitypub_object;
		}

		if ( ! empty( $activitypub_object->get_content() ) ) {
			$activitypub_object->set_content_map(
				array(
					$this->get_locale() => $this->get_content(),
				)
			);
		}

		$updated = \strtotime( $this->item->post_modified_gmt );

		$activitypub_object->set_updated( \gmdate( 'Y-m-d\TH:i:s\Z', $updated ) );

		if ( $full_object ) {
			$published = \strtotime( $this->item->post_date_gmt );

			$activitypub_object->set_published( \gmdate( 'Y-m-d\TH:i:s\Z', $published ) );

			$activitypub_object->set_to(
				array(
					'https://www.w3.org/ns/activitystreams#Public',
					$this->get_actor_object()->get_followers(),
				)
			);
		}

		// @phpstan-ignore-next-line
		return $activitypub_object;
	}
}
