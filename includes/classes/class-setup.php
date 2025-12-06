<?php
/**
 * Manages plugin setup for GatherPress ActivityPub.
 *
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 * @license AGPL-3.0-or-later
 */

namespace GatherPress_ActivityPub;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use GatherPress\Core\Event;
use GatherPress\Core\Venue;
use GatherPress\Core\Traits\Singleton;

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
		register_activation_hook( GATHERPRESS_ACTIVITYPUB_FILE, array( $this, 'activate_gatherpress_activitypub_plugin' ) );

		add_filter( 'gatherpress_sub_pages', array( $this, 'setup_sub_page' ) );
		add_filter( 'activitypub_transformer', array( $this, 'register_activitypub_transformer' ), 10, 3 );
		add_filter(
			sprintf(
				'plugin_action_links_%s/%s',
				basename( GATHERPRESS_ACTIVITYPUB_PATH ),
				basename( GATHERPRESS_ACTIVITYPUB_FILE )
			),
			array( $this, 'filter_plugin_action_links' )
		);
	}

	/**
	 * Activates the GatherPress ActivityPub plugin.
	 *
	 * @return void
	 */
	public function activate_gatherpress_activitypub_plugin(): void {
		$this->activate_activitypub_support_for_gatherpress_post_types();
		$this->add_post_types_support_for_activitypub();
	}

	/**
	 * Register and activate ActivityPub support for GatherPress post types.
	 *
	 * @since 1.0.0
	 * @see register_activation_hook()
	 * @return void
	 */
	public function activate_activitypub_support_for_gatherpress_post_types(): void {
		$activitypub_supported_post_types = get_option( 'activitypub_support_post_types', array() );

		if ( ! in_array( Event::POST_TYPE, $activitypub_supported_post_types, true ) ) {
			$activitypub_supported_post_types[] = Event::POST_TYPE;
		}

		if ( ! in_array( Venue::POST_TYPE, $activitypub_supported_post_types, true ) ) {
			$activitypub_supported_post_types[] = Venue::POST_TYPE;
		}

		\update_option( 'activitypub_support_post_types', $activitypub_supported_post_types );
	}

	/**
	 * Add ActivityPub support for GatherPress post types.
	 *
	 * @return void
	 */
	public function add_post_types_support_for_activitypub(): void {
		add_post_type_support( Event::POST_TYPE, 'activitypub' );
		add_post_type_support( Venue::POST_TYPE, 'activitypub' );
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
				'awesome_it_works' => array(
					'name'        => __( 'ActivityPub', 'gatherpress-activitypub' ),
					'description' => __( 'GatherPress ActivityPub works!', 'gatherpress-activitypub' ),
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
		if ( Event::POST_TYPE === $data->post_type ) {
			return new Event_Transformer( $data );
		}

		// If the current data object is a GatherPress WordPress event post.
		if ( Venue::POST_TYPE === $data->post_type ) {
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
}
