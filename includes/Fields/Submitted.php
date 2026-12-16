<?php
/**
 * Submitted field values.
 *
 * @package WPCMB
 */

declare( strict_types=1 );

namespace WPCMB\Fields;

use WPCMB\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a request's field values into sanitized ones, in one step.
 *
 * Every screen that saves fields hands the request straight to sanitize() and
 * works only with what comes back, so an unsanitized value has no way to reach
 * a hook, a registered field type's own rules, or storage. Each value is
 * cleaned by its own field type rather than by one text sanitizer, because a
 * rich text, HTML or code field holds markup on purpose.
 *
 * The errors are worked out here too, for one reason: a sanitizer discards
 * what it cannot make safe, so a malformed email judged afterwards is just an
 * empty field and nobody is told. Only the Validator's built-in rules read
 * what was typed; see Validator::filter().
 */
final class Submitted {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>  $values Sanitized values, keyed by field name.
	 * @param array<string, string> $errors Validation errors, keyed by field name.
	 */
	private function __construct(
		public readonly array $values,
		public readonly array $errors
	) {
	}

	/**
	 * Sanitize a submission against the fields that were on the form.
	 *
	 * Anything the fields do not declare is dropped, and so is a value for a
	 * field conditional logic had hidden: it was added to the request rather
	 * than typed into the form.
	 *
	 * @param mixed                               $raw       Unslashed request data.
	 * @param array<string, array<string, mixed>> $fields    Field definitions, keyed by name.
	 * @param Container                           $container Service container.
	 * @param bool                                $complete  Whether the form always carries every field, so that one
	 *                                                       missing from the request was left empty. Otherwise a missing
	 *                                                       field was not on the form, and is left out of the result.
	 */
	public static function sanitize( mixed $raw, array $fields, Container $container, bool $complete = false ): self {
		$renderer = $container->get( Renderer::class );
		$fields   = array_filter( $fields, array( $renderer, 'stores_value' ) );
		$raw      = wpcmb_clean_input( $raw );
		$raw      = array_intersect_key( is_array( $raw ) ? $raw : array(), $fields );

		if ( $complete ) {
			$raw += array_fill_keys( array_keys( $fields ), null );
		}

		$raw    = Conditional::visible_values( $fields, $raw );
		$fields = array_intersect_key( $fields, $raw );
		$values = array();

		foreach ( $raw as $name => $value ) {
			$values[ $name ] = $renderer->sanitize( $value, $fields[ $name ] );
		}

		return new self( $values, $container->get( Validator::class )->validate( $fields, $raw ) );
	}
}
