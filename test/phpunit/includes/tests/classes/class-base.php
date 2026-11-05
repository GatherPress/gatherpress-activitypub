<?php
/**
 * Base test class for GatherPress ActivityPub.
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

use DateTime;
use DateTimeZone;
use GatherPress\Core\Event\Event;
use GatherPress\Core\Venue\Setup as Venue_Setup;
use GatherPress\Core\Venue\Venue;
use PMC\Unit_Test\Base as PMC_Base;
use ReflectionException;
use ReflectionMethod;

/**
 * Define as abstract class to prevent test suite from scanning for test methods.
 */
abstract class Base extends PMC_Base {
	/**
	 * Default arguments for a mockup event.
	 *
	 * @var array
	 */
	protected $default_event_args = array(
		'timezone'       => 'Europe/Vienna',
		'datetime_start' => '+10 days 15:00:00',
		'datetime_end'   => '+10 days 16:00:00',
		'post_title'     => 'Unit Test Event',
		'post_content'   => 'Unit Test description.',
		'post_status'    => 'publish',
	);

	/**
	 * Default arguments for mock venues.
	 *
	 * @var array
	 */
	protected $default_venue_args = array(
		'name'         => 'Unit test venue',
		'fullAddress'  => 'Unit test venue',
		'phone_number' => '+1337',
		'website'      => 'https://unit-test.venue',
		'longitude'    => '47.11923',
		'latitude'     => '15.45825',
	);

	/**
	 * Asserts hooks are registered correctly and counts them.
	 *
	 * This method extends the parent assert_hooks functionality by also verifying
	 * that the number of action and filter hooks found in the setup_hooks method
	 * matches what is expected based on the hooks array.
	 *
	 * @since 1.0.0
	 *
	 * @param array      $hooks                Array of hooks to assert with structure:
	 *                                         [
	 *                                             'type'     => (string) 'action' or 'filter',
	 *                                             'name'     => (string) Hook name,
	 *                                             'priority' => (int) Priority,
	 *                                             'callback' => (callable) Callback,
	 *                                         ].
	 * @param object     $class_instance_closure Instance of the class being tested.
	 * @param array|null $maybe_invoke_methods   Optional. Methods to invoke.
	 *
	 * @return void
	 */
	public function assert_hooks( array $hooks, $class_instance_closure = null, array $maybe_invoke_methods = array() ): void {
		parent::assert_hooks( $hooks, $class_instance_closure, $maybe_invoke_methods );

		// Get class name from instance.
		$class_name = \get_class( $class_instance_closure );

		// Count actions and filters from hooks array.
		$expected_counts = array(
			'actions' => \count(
				array_filter(
					$hooks,
					function ( $hook ) {
						return 'action' === $hook['type'];
					}
				)
			),
			'filters' => \count(
				array_filter(
					$hooks,
					function ( $hook ) {
						return 'filter' === $hook['type'];
					}
				)
			),
		);

		// Get actual counts from setup_hooks method.
		$actual_counts = $this->count_hook_registrations(
			\get_class( $class_instance_closure ),
			'setup_hooks'
		);

		$this->assertEquals(
			$expected_counts['actions'],
			$actual_counts['actions'],
			\sprintf(
				'Expected %d actions but found %d in setup_hooks()',
				$expected_counts['actions'],
				$actual_counts['actions']
			)
		);

		$this->assertEquals(
			$expected_counts['filters'],
			$actual_counts['filters'],
			\sprintf(
				'Expected %d filters but found %d in setup_hooks()',
				$expected_counts['filters'],
				$actual_counts['filters']
			)
		);
	}

	/**
	 * Count the number of hook registrations in a method.
	 *
	 * Analyzes the method's code to count add_filter and add_action calls.
	 *
	 * @since 1.0.0
	 *
	 * @param string $class_name  The name of the class containing the method.
	 * @param string $method_name The name of the method to analyze.
	 *
	 * @return array{actions: int, filters: int} Array with counts of actions and filters.
	 */
	public function count_hook_registrations( string $class_name, string $method_name ): array {
		$empty = array(
			'actions' => 0,
			'filters' => 0,
		);

		try {
			$reflection = new ReflectionMethod( $class_name, $method_name );
		} catch ( ReflectionException $e ) {
			return $empty;
		}

		$start_line = $reflection->getStartLine();
		$end_line   = $reflection->getEndLine();
		$file       = $reflection->getFileName();

		if ( false === $file ) {
			return $empty;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$source = file_get_contents( $file );

		if ( false === $source ) {
			return $empty;
		}

		// Collect significant tokens inside the method, normalized to [ id, text ].
		$skip   = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$tokens = array();

		foreach ( token_get_all( $source ) as $token ) {
			$is_array = \is_array( $token );
			$line     = $is_array ? $token[2] : null;

			if ( null !== $line ) {
				if ( $line > $end_line ) {
					break;
				}
				if ( $line < $start_line ) {
					continue;
				}
			} elseif ( empty( $tokens ) ) {
				// Single-char token before we've seen anything in range.
				continue;
			}

			if ( $is_array && \in_array( $token[0], $skip, true ) ) {
				continue;
			}

			$tokens[] = $is_array ? array( $token[0], $token[1] ) : array( null, $token );
		}

		// PHP 8+ name tokens (constants don't exist on PHP 7).
		$name_ids = array( T_STRING );
		if ( \defined( 'T_NAME_FULLY_QUALIFIED' ) ) {
			$name_ids[] = T_NAME_FULLY_QUALIFIED;
		}

		$counts = array(
			'add_action' => 0,
			'add_filter' => 0,
		);

		$total = \count( $tokens );

		for ( $i = 0; $i < $total; $i++ ) {
			list( $id, $text ) = $tokens[ $i ];

			if ( ! \in_array( $id, $name_ids, true ) ) {
				continue;
			}

			$name = ltrim( $text, '\\' );

			if ( ! isset( $counts[ $name ] ) ) {
				continue;
			}

			// Must be a call: next token is "(".
			if ( ! isset( $tokens[ $i + 1 ] ) || '(' !== $tokens[ $i + 1 ][1] ) {
				continue;
			}

			$prev = $tokens[ $i - 1 ] ?? array( null, '' );

			// Skip method calls, static calls, and "new add_action(".
			if ( \in_array( $prev[1], array( '->', '?->', '::' ), true ) || T_NEW === $prev[0] || T_FUNCTION === $prev[0] ) {
				continue;
			}

			// PHP 7: "\add_filter" is T_NS_SEPARATOR + T_STRING. Reject "Foo\add_filter".
			if ( T_NS_SEPARATOR === $prev[0] ) {
				$prev2 = $tokens[ $i - 2 ] ?? array( null, '' );
				if ( T_STRING === $prev2[0] || T_NAMESPACE === $prev2[0] ) {
					continue;
				}
			}

			++$counts[ $name ];
		}

		return array(
			'actions' => $counts['add_action'],
			'filters' => $counts['add_filter'],
		);
	}

	/**
	 * Mock a function's return value for testing.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $function_name The name of the function to mock.
	 * @param callable $callback      The callback to use as the mock.
	 *
	 * @return void
	 */
	public function set_fn_return( string $function_name, callable $callback ): void {
		// Store the mock callback in a global variable for the namespaced function to use.
		$GLOBALS[ 'gatherpress_activitypub_test_' . $function_name . '_mock' ] = $callback;
	}

	/**
	 * Remove function mock.
	 *
	 * @since 1.0.0
	 *
	 * @param string $function_name The name of the function to unmock.
	 *
	 * @return void
	 */
	public function unset_fn_return( string $function_name ): void {
		unset( $GLOBALS[ 'gatherpress__activitypub_test_' . $function_name . '_mock' ] );
	}

	/**
	 * Create a mock event object for testing.
	 *
	 * @param array $params {
	 *     Optional. Parameters for overriding defaults.
	 *
	 *     @type string $timezone          PHP timezone string. Default 'Europe/Vienna'.
	 *     @type string $datetime_start    Relative or absolute datetime for event start.
	 *                                     Default '+10 days 15:00:00'.
	 *     @type string $datetime_end      Relative or absolute datetime for event end.
	 *                                     Default '+10 days 16:00:00'.
	 *     @type string $post_title        Event title. Default 'Unit Test Event'.
	 *     @type string $post_content      Event content. Default 'Unit Test description.'.
	 *     @type string $post_status       WP post status. Default 'publish'.
	 * }
	 *
	 * @return Event The created mock Event object.
	 */
	protected function mock_event( $params = array() ): Event {
		// Merge user params.
		$args = wp_parse_args( $params, $this->default_event_args );

		// Build DateTime objects.
		$timezone   = new DateTimeZone( $args['timezone'] );
		$start_time = new DateTime( $args['datetime_start'], $timezone );
		$end_time   = new DateTime( $args['datetime_end'], $timezone );

		// Create post.
		$post = $this->mock->post(
			array(
				'post_title'   => $args['post_title'],
				'post_type'    => 'gatherpress_event',
				'post_content' => $args['post_content'],
				'post_status'  => $args['post_status'],
			)
		)->get();

		// Create event.
		$event = new Event( $post->ID );

		// Set datetimes.
		$event->save_datetimes(
			array(
				'datetime_start' => $args['datetime_start'],
				'datetime_end'   => $args['datetime_end'],
				'timezone'       => $args['timezone'],
			)
		);

		return $event;
	}

	/**
	 * Set the venue for a GatherPress event.
	 *
	 * @param Event  $event The GatherPress Event object.
	 * @param string $venue The venue slug of the venue.
	 * @return void
	 */
	protected function set_venue( Event $event, string $venue ): void {
		wp_set_post_terms( $event->post->ID, $venue, Venue::TAXONOMY );
	}

	/**
	 * Generate a mock venue. A venue is both a WP_Post and a WP_Term at the same time.
	 *
	 * @param array $args {
	 *     Optional. Arguments to customize the venue.
	 *
	 *     @type string $name    The name of the venue.
	 *     @type string $address The full address of the venue.
	 *     @type string $phone   The phone number of the venue.
	 *     @type string $website The website of the venue (URL).
	 * }
	 * @return string The mock venue's slug.
	 */
	protected function mock_venue( array $args = array() ): string {
		$args = wp_parse_args( $args, $this->default_venue_args );

		$venue      = Venue_Setup::get_instance();
		$venue_name = \sanitize_title( $args['name'] );
		$venue_slug = $venue->term_slug_from_post_name( $venue_name );

		$venue_post = $this->mock->post(
			array(
				'post_title'   => sanitize_text_field( $args['name'] ),
				'post_type'    => 'gatherpress_venue',
				'post_status'  => 'publish',
				'post_content' => 'Venue description for PHPUnit test',
			)
		)->get();

		update_post_meta( $venue_post->ID, 'gatherpress_venue_information', wp_json_encode( $args ) );
		wp_set_object_terms( $venue_post->ID, $venue_slug, Venue::TAXONOMY, false );

		return $venue_slug;
	}
}
