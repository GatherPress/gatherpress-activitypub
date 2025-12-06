<?php
/**
 * ActivityStreams AttendeesCollection
 *
 * @package GatherPress_ActivityPub
 * @since   1.0.0
 * @license AGPL-3.0-or-later
 */

namespace GatherPress_ActivityPub;

use Activitypub\Activity\Base_Object;

/**
 * Event is an implementation of Activity Streams Event object type.
 *
 * This class contains extensions from FEP-8a8e: A common approach to using the Event object type.
 *
 * @see https://w3id.org/fep/8a8e/AttendeesCollection
 */
class Attendees_Collection extends Base_Object {
	/**
	 * The JSON-LD Context.
	 *
	 * @var array
	 */
	const JSON_LD_CONTEXT = array(
		'https://schema.org/',                   // The base context is schema.org, because it is used a lot.
		'https://w3id.org/fep/8a8e',             // FEP-8a8e context.
		'https://www.w3.org/ns/activitystreams', // The ActivityStreams context overrides everything also defined in schema.org.
	);

	/**
	 * Event is an implementation of one of the Activity Streams.
	 *
	 * @var string
	 */
	protected $type = 'AttendeesCollection';

	/**
	 * The total number of individual of accepted attendance requests.
	 *
	 * @var int
	 */
	protected $total_items = 0;

	/**
	 * The attendee count, i.e. the number of persons are accepted as attending the event.
	 *
	 * @var int
	 */
	protected $total_attendee_count = 0;
}
