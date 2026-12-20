<?php
/**
 * Description: Serves a fake remote ActivityPub actor for local testing.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub;

const ACTOR_ID = 'https://localhost-test/@linos';

/**
 * Mock a remote actor object.
 *
 * @return array{"@context": string[], followers: string, icon: array{type: string, url: string, id: string, inbox: string, name: string, outbox: string, preferredUsername: string, publicKey: array{id: string, owner: string, publicKeyPem: string}, type: string, url: string}}
 */
function mock_actor_object(): array {
	return array(
		'@context'          => array(
			'https://www.w3.org/ns/activitystreams',
			'https://w3id.org/security/v1',
		),
		'id'                => ACTOR_ID,
		'type'              => 'Person',
		'preferredUsername' => 'linos',
		'name'              => 'André',
		'url'               => ACTOR_ID,
		'inbox'             => ACTOR_ID . '/inbox',
		'outbox'            => ACTOR_ID . '/outbox',
		'followers'         => ACTOR_ID . '/followers',
		'icon'              => array(
			'mediaType' => 'image/jpeg',
			'type'      => 'Image',
			'url'       => 'https://events.graz.social/media/d7b9b57d7e60b3cbcf2f5fce1babcd512655f55aa9aa60492b3aa741e1252cc5.jpg?name=thumbnail.jpg',
		),
	);
}

\add_filter(
	'activitypub_pre_http_get_remote_object',
	static function ( $pre, $id ) {
		$uri = \is_string( $id ) ? $id : \Activitypub\object_to_uri( $id );

		// Also serves the key ID, which points at the actor with a fragment.
		if ( ACTOR_ID === $uri ) {
			return mock_actor_object();
		}

		return $pre;
	},
	10,
	2
);

/*
 * Defer signature verification on local development to better test API requests.
 *
 * @see includes/rest/trait-verification.php :: verify_signature()
 */
\add_filter( 'activitypub_defer_signature_verification', '__return_true', 20 );

/**
 * Allow unsafe HTTP request URLs (localhost, private IPs, etc.) in local development.
 *
 * Disables WordPress SSRF protection (`reject_unsafe_urls`) so that
 * HTTP requests to localhost, private IPs, etc. are permitted during
 * local development. Must NOT run in production.
 *
 * @param array $parsed_args HTTP request arguments.
 *
 * @return array Filtered HTTP request arguments.
 *
 * @see wp_http_validate_url()
 */
function allow_unsafe_http_request_urls( $parsed_args ) {
	$parsed_args['reject_unsafe_urls'] = false;

	return $parsed_args;
}
\add_filter( 'http_request_args', __NAMESPACE__ . '\allow_unsafe_http_request_urls' );

/*
 * Allow http redirect URIs for OAuth clients in local development.
 * In production, only https and custom URI schemes are accepted.
 *
 * @see includes/oauth/class-client.php :: validate_uri_format()
 */
\add_filter( 'activitypub_oauth_allow_http_redirect_uri', '__return_true' );

/*
 * Enable incoming post creation from federated sources without requiring
 * the setting to be toggled in Settings → ActivityPub → General.
 *
 * @see includes/class-activitypub.php :: init()
 */
\add_filter( 'option_activitypub_create_posts', '__return_true' );
