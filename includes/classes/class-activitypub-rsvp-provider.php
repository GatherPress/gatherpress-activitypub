<?php
/**
 * ActivityPub RSVP Type handler - REVISED to use ap_actor post IDs.
 *
 * Handles RSVP logic for Fediverse actors via ActivityPub.
 * Uses ap_actor post IDs as identifiers instead of URLs for better integration
 * with the ActivityPub plugin's remote actor storage.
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

use Activitypub\Collection\Remote_Actors;
use GatherPress\Core\Rsvp\Response\Provider\Base as Base_Rsvp_Provider;
use GatherPress\Core\Rsvp\Response\Identity_Type as Rsvp_Identity_Type;
use GatherPress\Core\Rsvp\Response\Identity as Rsvp_Identity;

/**
 * Class Activitypub_Rsvp_Type.
 *
 * Handles RSVP logic for remote ActivityPub actors (Fediverse users).
 * Uses ap_actor post IDs as identifiers for direct integration with
 * the ActivityPub plugin's Remote_Actors storage.
 *
 * @since 1.0.0
 */
class ActivityPub_Rsvp_Provider extends Base_Rsvp_Provider {
	/**
	 * Get the unique slug for this RSVP type.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 *
	 * @psalm-pure
	 */
	#[\Override]
	public static function get_slug(): string {
		return 'activitypub';
	}

	/**
	 * Get identity type.
	 *
	 * Defines the format of an ID of an ActivityPub RSVP response.
	 *
	 * @since 1.0.0
	 *
	 * @return Rsvp_Identity_Type The identity type of this provider.
	 *
	 * @psalm-pure
	 */
	#[\Override]
	public static function get_identity_type(): Rsvp_Identity_Type {
		return Rsvp_Identity_Type::URL;
	}

	/**
	 * Get the human-readable label for this RSVP type.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	#[\Override]
	public static function get_label(): string {
		return __( 'ActivityPub', 'gatherpress-activitypub' );
	}

	/**
	 * Get the description for this RSVP type.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Fediverse RSVP via ActivityPub', 'gatherpress-activitypub' );
	}

	/**
	 * Get the icon for this RSVP type.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 *
	 * @psalm-pure
	 */
	public function get_icon(): string {
		return '⁂';
	}

	/**
	 * Get the display name for an ActivityPub actor.
	 *
	 * Fetches the actor data from the ap_actor post and returns their display name.
	 *
	 * @since 1.0.0
	 *
	 * @param Rsvp_Identity $identity The Rsvp Identity where it's value is the ap_actor post ID.
	 *
	 * @return string The actor's display name or empty string if not found.
	 */
	#[\Override]
	public function get_display_name( Rsvp_Identity $identity ): string {
		$post = Remote_Actors::get_by_uri( (string) $identity->value );

		if ( \is_wp_error( $post ) ) {
			return '';
		}

		$actor = Remote_Actors::get_actor( $post );

		if ( \is_wp_error( $actor ) ) {
			return '';
		}

		// Prefer name, fallback to preferredUsername.
		$display_name = $actor->get_name() ?? $actor->get_preferred_username() ?? $actor->get_id();

		return \sanitize_text_field( (string) $display_name );
	}

	/**
	 * Get the avatar URL for an ActivityPub actor.
	 *
	 * Retrieves cached avatar from ap_actor postmeta.
	 *
	 * @since 1.0.0
	 *
	 * @param Rsvp_Identity $identity The RSVP Identity.
	 *
	 * @return string|null The avatar URL, or null if unavailable.
	 */
	#[\Override]
	public function get_avatar_url( Rsvp_Identity $identity ): ?string {
		$post = Remote_Actors::get_by_uri( (string) $identity->value );

		if ( \is_wp_error( $post ) ) {
			return null;
		}

		return Remote_Actors::get_avatar_url( $post->ID );
	}

	/**
	 * Get the profile URL for an ActivityPub actor.
	 *
	 * Returns the actor's URL field from their stored data.
	 *
	 * @since 1.0. 0
	 *
	 * @param Rsvp_Identity $identity The ap_actor post ID.
	 *
	 * @return string|null The profile URL, or null if unavailable.
	 */
	public function get_profile_url( Rsvp_Identity $identity ): ?string {
		$post = Remote_Actors::fetch_by_uri( (string) $identity->value );

		if ( \is_wp_error( $post ) ) {
			return null;
		}

		$actor = Remote_Actors::get_actor( $post );

		if ( \is_wp_error( $actor ) ) {
			return null;
		}

		// Return the actor's URL field.
		$profile_url = $actor->get_url() ?? $actor->get_id();

		return filter_var( $profile_url, FILTER_VALIDATE_URL ) ? $profile_url : null;
	}
}
