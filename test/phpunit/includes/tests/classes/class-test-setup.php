<?php
/**
 * Class handles unit tests for GatherPress_ActivityPub\Setup.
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

use GatherPress_ActivityPub\Event_Transformer;
use GatherPress_ActivityPub\Setup;
use GatherPress_ActivityPub\Tests\Base;
use GatherPress_ActivityPub\Venue_Transformer;

/**
 * Class Test_Setup.
 *
 * @coversDefaultClass \GatherPress_ActivityPub\Setup
 */
class Test_Setup extends Base {
	/**
	 * Coverage for setup_hooks.
	 *
	 * @covers ::__construct
	 * @covers ::instantiate_classes
	 * @covers ::setup_hooks
	 *
	 * @return void
	 */
	public function test_setup_hooks(): void {
		$instance = Setup::get_instance();
		$hooks    = array(
			array(
				'type'     => 'action',
				'name'     => 'init',
				'priority' => 5,
				'callback' => array( $instance, 'add_post_type_support' ),
			),
			array(
				'type'     => 'filter',
				'name'     => 'gatherpress_sub_pages',
				'priority' => 10,
				'callback' => array( $instance, 'setup_sub_page' ),
			),
			array(
				'type'     => 'filter',
				'name'     => 'activitypub_transformer',
				'priority' => 10,
				'callback' => array( $instance, 'register_activitypub_transformer' ),
			),
			array(
				'type'     => 'filter',
				'name'     => \sprintf( 'plugin_action_links_%s/%s', basename( GATHERPRESS_ACTIVITYPUB_PATH ), basename( GATHERPRESS_ACTIVITYPUB_FILE ) ),
				'priority' => 10,
				'callback' => array( $instance, 'filter_plugin_action_links' ),
			),
			array(
				'type'     => 'action',
				'name'     => 'gatherpress_register_rsvp_types',
				'priority' => 10,
				'callback' => array( $instance, 'register_activitypub_rsvp_provider' ),
			),
			array(
				'type'     => 'action',
				'name'     => 'init',
				'priority' => 10,
				'callback' => array( $instance, 'setup_features' ),
			),
		);

		$this->assert_hooks( $hooks, $instance );
	}

	/**
	 * Test whether the custom event transformer gets registered and called correctly.
	 *
	 * @covers ::register_activitypub_transformer
	 *
	 * @return void
	 */
	public function register_activitypub_transformer(): void {
		$event       = $this->mock_event();
		$transformer = \Activitypub\Transformer\Factory::get_transformer( $event->post );
		$this->assertInstanceOf( Event_Transformer::class, $transformer, 'The transformer must be the custom GatherPress event transformer when the post is a GatherPress event.' );

		$venue_post  = $this->mock_venue();
		$transformer = \Activitypub\Transformer\Factory::get_transformer( $venue_post );
		$this->assertInstanceOf( Venue_Transformer::class, $transformer, 'The transformer must be the custom GatherPress venue transformer when the post is a GatherPress venue.' );
	}
}
