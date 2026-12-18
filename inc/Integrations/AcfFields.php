<?php
/**
 * Advanced Custom Fields: event fields that calendars can filter by.
 *
 * @package Feriae
 */

namespace Feriae\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the ACF fields on event post types that hold a choice (select,
 * radio, checkbox, button group) or a yes/no (true/false). Those are the
 * ones a visitor can pick values from. Nothing here runs without ACF.
 */
final class AcfFields {

	/** Field types with a fixed list of choices. */
	private const CHOICE_TYPES = array( 'select', 'radio', 'checkbox', 'button_group' );

	/**
	 * Filterable fields by name.
	 *
	 * @return array<string, array{label: string, type: string, choices: array<string, string>, multiple: bool}>
	 */
	public static function fields(): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array();
		}
		$out = array();
		foreach ( feriae()->settings()->event_post_types() as $post_type ) {
			foreach ( (array) acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				foreach ( (array) acf_get_fields( $group ) as $field ) {
					$name = (string) ( $field['name'] ?? '' );
					$type = (string) ( $field['type'] ?? '' );
					// Names become URL parameters and option keys.
					if ( '' === $name || sanitize_key( $name ) !== $name || isset( $out[ $name ] ) ) {
						continue;
					}
					if ( 'true_false' === $type ) {
						$choices = array( '1' => (string) ( $field['label'] ?? $name ) );
					} elseif ( in_array( $type, self::CHOICE_TYPES, true ) && ! empty( $field['choices'] ) ) {
						$choices = array();
						foreach ( (array) $field['choices'] as $value => $label ) {
							$choices[ (string) $value ] = wp_strip_all_tags( (string) $label );
						}
					} else {
						continue;
					}
					$out[ $name ] = array(
						'label'    => wp_strip_all_tags( (string) ( $field['label'] ?? $name ) ),
						'type'     => $type,
						'choices'  => $choices,
						// Checkbox fields and multi-selects store a serialized array.
						'multiple' => 'checkbox' === $type || ( 'select' === $type && ! empty( $field['multiple'] ) ),
					);
				}
			}
		}
		return $out;
	}
}
