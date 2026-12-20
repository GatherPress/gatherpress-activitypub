<?php
/**
 * Manages plugin setup for GatherPress ActivityPub.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub;

use GatherPress\Core\Rsvp\Rsvp;
use GatherPress\Core\Utility;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use GatherPress\Core\Event\Event;
use GatherPress\Core\Rsvp\Response\Provider_Registry;
use GatherPress\Core\Settings;
use GatherPress\Core\Traits\Singleton;
use GatherPress\Core\Venue\Venue;

/**
 * Class Setup.
 *
 * Manages plugin setup and initialization.
 */
class Setup {
	/**
	 * Enforces a single instance of this class.
	 */
	use Singleton;

	/**
	 * Constructor for the Setup class.
	 *
	 * Initializes and sets up various components of the plugin.
	 */
	protected function __construct() {
		$this->setup_hooks();
	}

	/**
	 * Set up hooks for various purposes.
	 *
	 * This method adds hooks for different purposes as needed.
	 *
	 * @return void
	 */
	protected function setup_hooks(): void {
		\add_action( 'init', array( $this, 'add_post_type_support' ), 5 );
		\add_action( 'gatherpress_register_rsvp_types', array( $this, 'register_activitypub_rsvp_provider' ), 10 );
		\add_filter( 'gatherpress_sub_pages', array( $this, 'setup_sub_page' ), 10, 1 );
		\add_filter( 'activitypub_transformer', array( $this, 'register_activitypub_transformer' ), 10, 3 );
		\add_filter( \sprintf( 'plugin_action_links_%s/%s', basename( GATHERPRESS_ACTIVITYPUB_PATH ), basename( GATHERPRESS_ACTIVITYPUB_FILE ) ), array( $this, 'filter_plugin_action_links' ), 10, 1 );
		\add_action( 'init', array( $this, 'setup_features' ), 10 );
	}

	/**
	 * Add ActivityPub support for the default GatherPress post types.
	 *
	 * @return void
	 */
	public function add_post_type_support(): void {
		\add_post_type_support( Event::POST_TYPE, 'activitypub' );
		\add_post_type_support( Venue::POST_TYPE, 'activitypub' );
	}


	/**
	 * Register the handlers of the enabled features.
	 */
	public function setup_features(): void {
		$settings = Settings::get_instance();

		\add_filter( 'get_avatar_comment_types', array( $this, 'allow_rsvp_avatars' ) );

		if ( $settings->get( 'activitypub_rsvp_enabled' ) ) {
			Join_Handler::init();
			Cancel_Attendance_Handler::init();
			\add_action( 'admin_notices', array( $this, 'check_default_anonymous_rsvp_setting' ) );
		}
	}

	/**
	 * Allow avatars for RSVP comments, so the ActivityPub avatar filter applies to them.
	 *
	 * @param string[] $types Comment types that get avatars.
	 *
	 * @return string[] The comment types, including RSVPs.
	 */
	public function allow_rsvp_avatars( array $types ): array {
		$types[] = Rsvp::COMMENT_TYPE;

		return \array_values( \array_unique( $types ) );
	}

	/**
	 * Register the ActivityPub RSVP provider.
	 *
	 * @param Provider_Registry $registry The RSVP provider registry.
	 * @return void
	 */
	public function register_activitypub_rsvp_provider( Provider_Registry $registry ) {
		$registry->register( new ActivityPub_Rsvp_Provider() );
	}

	/**
	 * Adds a sub-page for GatherPress Alpha to the existing sub-pages array.
	 *
	 * This function modifies the provided sub-pages array to include a new sub-page
	 * for GatherPress Alpha with specified details such as name, priority, and sections.
	 *
	 * @param array $sub_pages An associative array of existing sub-pages.
	 * @return array Modified array of sub-pages including the GatherPress Alpha sub-page.
	 */
	public function setup_sub_page( array $sub_pages ): array {
		$sub_pages['activitypub'] = array(
			'name'     => __( 'ActivityPub', 'gatherpress-activitypub' ),
			'priority' => 10,
			'sections' => array(
				'general' => array(
					'name'    => __( 'General settings for ActivityPub', 'gatherpress-activitypub' ),
					'options' => array(
						'activitypub_rsvp_enabled' => array(
							'labels' => array(
								'name' => __( 'Enable RSVP via ActivityPub', 'gatherpress-activitypub' ),
							),
							'field'  => array(
								'label'   => sprintf(
									/* translators: %s: Plural post type label, e.g. "Events". */
									__(
										'If enabled RSVP responses from the Fediverse can be received for %s.',
										'gatherpress-activitypub'
									),
									Utility::post_type_label( 'name', Event::POST_TYPE )
								),
								'type'    => 'checkbox',
								'options' => array(
									'default' => true,
								),
							),
						),
					),
				),
			),
		);

		return $sub_pages;
	}

	/**
	 * Add the custom transformers for the events and locations of several WordPress event plugins.
	 *
	 * @param \Activitypub\Transformer\Base $transformer  The transformer to use.
	 * @param mixed                         $data         The data to transform.
	 * @param string                        $object_class The class of the object to transform.
	 *
	 * @return \Activitypub\Transformer\Base|null|\WP_Error
	 */
	public function register_activitypub_transformer( $transformer, $data, $object_class ) {
		if ( 'WP_Post' !== $object_class ) {
			return $transformer;
		}

		// If the current data object is a GatherPress WordPress event post.
		if ( \post_type_supports( $data->post_type, Event::SUPPORT ) ) {
			return new Event_Transformer( $data );
		}

		// If the current data object is a GatherPress WordPress event post.
		if ( \post_type_supports( $data->post_type, Venue::SUPPORT ) ) {
			return new Venue_Transformer( $data );
		}

		// Return the default transformer.
		return $transformer;
	}

	/**
	 * Add custom links to the plugin action links in the WordPress plugins list.
	 *
	 * This method adds a 'Settings' link to the plugin's action links in the WordPress plugins list.
	 *
	 * @since 1.0.0
	 *
	 * @param array $actions An array of existing action links.
	 * @return array An updated array of action links, including the 'Settings' link.
	 */
	public function filter_plugin_action_links( array $actions ): array {
		return array_merge(
			array(
				'settings' => '<a href="' . esc_url( admin_url( 'edit.php?post_type=gatherpress_event&page=gatherpress_activitypub' ) ) . '">'
					. esc_html__( 'Settings', 'gatherpress-activitypub' ) . '</a>',
			),
			$actions
		);
	}

	/**
	 * Check whether anonymous RSVP is the default.
	 *
	 * This is risky when ActivityPub RSVP is enabled because currently all ActivityPub
	 * implementations only use anonymous RSVP, and that will fail.
	 *
	 * @return void
	 */
	public function check_default_anonymous_rsvp_setting(): void {
		$settings = Settings::get_instance();

		if ( $settings->get( 'gatherpress_anonymous_rsvp' ) || ! $settings->get( 'activitypub_rsvp_enabled' ) ) {
			return;
		}

		$settings_url = \admin_url(
			\sprintf(
				'edit.php?post_type=%s&page=%s',
				Event::POST_TYPE,
				Utility::prefix_key( 'gatherpress_rsvp_settings' )
			)
		);

		\wp_admin_notice(
			\sprintf(
				/* translators: %s: URL of the GatherPress settings page (RSVP tab). */
				__( 'Anonymous RSVP is currently the default. With ActivityPub RSVP enabled, this can cause problems: ActivityPub platforms mostly only send anonymous RSVPs, and these will be rejected. You can change this in the <a href="%s">GatherPress settings (RSVP tab)</a>.', 'gatherpress-activitypub' ),
				esc_url( $settings_url )
			),
			array(
				'type'        => 'warning',
				'dismissible' => true,
			)
		);
	}
}
