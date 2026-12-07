<?php
/**
 * ActivityPub Transformer for the GatherPress Topics.
 *
 * SPDX-FileCopyrightText: 2026 André Menrath <andre.menrath@posteo.de>
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.html
 * @package GatherPress_ActivityPub
 * @since 1.0.0
 */

namespace GatherPress_ActivityPub;

use Activitypub\Activity\Extended_Object\Category;
use Activitypub\Transformer\Term;

// Exit if accessed directly.
\defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Class GatherPress Event Transformer.
 *
 * Manages the transformation of a GatherPress event post to ActivityStreams.
 */
class Topic_Transformer extends Term {
	/**
	 * Always return as a Category object.
	 *
	 * See ({@link https://fediverse.codeberg.page/fep/fep/2fa1/ FEP-2fa1}).
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'Category';
	}

	/**
	 * Transforms the Topic to a Category (FEP-2fa1).
	 *
	 * A Topic represents a SKOS:concept. Its stable ID identifies the concept,
	 * while its URL points to the readable archive page.
	 *
	 * @return Category The Category.
	 */
	protected function to_category() {
		$category_object = parent::to_category();

		$category_object->set_in_scheme( 'https://w3id.org/fep/2fa1#Topic' );

		return $category_object;
	}
}
