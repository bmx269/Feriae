<?php
/**
 * REST argument definitions shared by the public form routes.
 *
 * @package Feriae
 */

namespace Feriae\Rest;

use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Each helper checks the value against its schema (a wrong type is a 400)
 * and cleans it before the route's callback sees it. The services clean
 * again, since the no-JS forms reach them without the REST API.
 *
 * A custom sanitize_callback replaces the schema check WordPress would
 * otherwise run, so each one names rest_validate_request_arg as well.
 */
final class Args {

	/**
	 * One line of plain text.
	 *
	 * @param array<string, mixed> $extra More schema (description, enum...).
	 * @return array<string, mixed>
	 */
	public static function text( array $extra = array() ): array {
		return array_merge(
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
			$extra
		);
	}

	/**
	 * An email address, reduced to the characters an address can hold. Not
	 * `format: email`: a bad address is answered by the service with a
	 * message the form shows next to the field, not a generic REST error.
	 *
	 * @return array<string, mixed>
	 */
	public static function email(): array {
		return array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_email',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * A key such as a gateway id: lowercase letters, digits, "-" and "_".
	 *
	 * @return array<string, mixed>
	 */
	public static function key(): array {
		return array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * Structured input (lists and objects of strings): checked against
	 * $schema, then every string in it is cleaned as plain text that may
	 * keep line breaks (answers can come from a textarea), as the no-JS
	 * forms clean the same input.
	 *
	 * @param array<string, mixed> $schema Schema for the whole value.
	 * @return array<string, mixed>
	 */
	public static function structured( array $schema ): array {
		return array_merge(
			$schema,
			array(
				'sanitize_callback' => static function ( mixed $value, WP_REST_Request $request, string $param ): mixed {
					$value = rest_sanitize_request_arg( $value, $request, $param );
					return is_wp_error( $value ) ? $value : map_deep( $value, 'sanitize_textarea_field' );
				},
				'validate_callback' => 'rest_validate_request_arg',
			)
		);
	}
}
