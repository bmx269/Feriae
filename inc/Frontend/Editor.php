<?php
/**
 * Editing events: block editor sidebar, or the classic editor with a box.
 *
 * @package Feriae
 */

namespace Feriae\Frontend;

use Feriae\Content\PostTypes;

use const Feriae\PLUGIN_DIR;
use const Feriae\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the event, venue, and organizer panels: in the block editor's
 * sidebar, or, when Settings → Event content → "Edit events with" is the
 * classic editor, in an "Event details" box under the classic editor. Both
 * use the same panels and save the same registered meta the same way (the
 * REST meta handler), so nothing differs but the screen.
 */
final class Editor {

	public const CLASSIC_FIELD = 'feriae_event_meta';
	private const NONCE        = 'feriae_classic_event';

	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );

		// Late, so the choice here wins over editor-switching plugins.
		add_filter( 'use_block_editor_for_post_type', array( $this, 'use_block_editor' ), PHP_INT_MAX, 2 );
		add_filter( 'use_block_editor_for_post', static fn( $use, $post ) => $post instanceof \WP_Post && self::classic( $post->post_type ) ? false : $use, PHP_INT_MAX, 2 );
		add_action( 'add_meta_boxes_' . PostTypes::EVENT, array( $this, 'meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ) );
		add_action( 'save_post_' . PostTypes::EVENT, array( $this, 'save_classic' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'classic_notice' ) );
	}

	/**
	 * Whether this post type's events are edited in the classic editor.
	 */
	public static function classic( string $post_type ): bool {
		return PostTypes::EVENT === $post_type && 'classic' === feriae()->settings()->get( 'event_editor' );
	}

	public function use_block_editor( bool $use, string $post_type ): bool {
		return self::classic( $post_type ) ? false : $use;
	}

	/**
	 * Data the panels need, shared by both editors.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(): array {
		$settings = feriae()->settings();
		return array(
			'eventPostTypes' => $settings->event_post_types(),
			// Posts in the dedicated type are always events; existing types opt in per post.
			'dedicatedType'  => $settings->registers_event_type() ? PostTypes::EVENT : null,
			'siteTimezone'   => wp_timezone_string(),
			'timezones'      => timezone_identifiers_list(),
			'timeFormat12h'  => (bool) preg_match( '/[aAgh]/', (string) get_option( 'time_format' ) ),
			'modules'        => feriae()->modules()->enabled_ids(),
			'attendeesUrl'   => admin_url( 'admin.php?page=feriae-attendees' ),
			'checkInUrl'     => admin_url( 'admin.php?page=' . \Feriae\Attendance\CheckIn::SLUG ),
			'ordersUrl'      => admin_url( 'admin.php?page=feriae-orders' ),
			'currency'       => strtoupper( (string) ( $settings->get( 'currency' ) ?: 'USD' ) ),
		);
	}

	/**
	 * Whether the current user may create posts of this type. The Repeat panel
	 * offers to make a date its own event only then.
	 */
	private static function can_create( string $post_type ): bool {
		$type = get_post_type_object( $post_type );
		return $type && current_user_can( $type->cap->create_posts );
	}

	public function enqueue(): void {
		$this->enqueue_bindings();

		$screen = get_current_screen();
		if ( ! $screen || ! $screen->post_type ) {
			return;
		}
		$event_types = feriae()->settings()->event_post_types();
		if ( ! in_array( $screen->post_type, array_merge( $event_types, array( PostTypes::VENUE, PostTypes::ORGANIZER, \Feriae\Modules\Series\Module::POST_TYPE ) ), true ) ) {
			return;
		}
		$this->enqueue_bundle( 'index', self::config() + array( 'canCreate' => self::can_create( $screen->post_type ) ) );
		self::enqueue_addons( 'block', $screen->post_type );
	}

	/**
	 * Lets add-ons load their panel scripts wherever Feriae's panels load.
	 */
	private static function enqueue_addons( string $editor, string $post_type ): void {
		/**
		 * Fires after Feriae's editor script is enqueued, in the block editor
		 * (events, venues, organizers, series) and in the classic editor's
		 * Event details box. Enqueue scripts that add controls to the panels
		 * with registerPlugin( name, { scope: 'feriae', render } ).
		 *
		 * @param string $editor    'block' or 'classic'.
		 * @param string $post_type Post type being edited.
		 */
		do_action( 'feriae/editor/enqueue', $editor, $post_type );
	}

	/**
	 * @param array<string, mixed> $config window.feriae.
	 */
	private function enqueue_bundle( string $name, array $config ): void {
		$asset_file = PLUGIN_DIR . "/build/editor/{$name}.asset.php";
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset  = require $asset_file;
		$handle = 'index' === $name ? 'feriae-editor' : 'feriae-editor-' . $name;
		wp_enqueue_script( $handle, plugins_url( "build/editor/{$name}.js", PLUGIN_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( $handle, 'feriae' );
		// Each bundle carries the panel styles it imports.
		if ( is_readable( PLUGIN_DIR . "/build/editor/{$name}.css" ) ) {
			wp_enqueue_style( $handle, plugins_url( "build/editor/{$name}.css", PLUGIN_FILE ), array( 'wp-components' ), $asset['version'] );
		}
		wp_add_inline_script( $handle, 'window.feriae = ' . wp_json_encode( $config, JSON_HEX_TAG ) . ';', 'before' );
	}

	public function meta_box( \WP_Post $post ): void {
		if ( ! self::classic( $post->post_type ) ) {
			return;
		}
		add_meta_box(
			'feriae-event-details',
			__( 'Event details', 'feriae' ),
			static function (): void {
				wp_nonce_field( self::NONCE, self::NONCE );
				printf(
					'<div id="feriae-classic-event"><p>%s</p></div><input type="hidden" name="%s" id="%s" value="">',
					esc_html__( 'Loading event details…', 'feriae' ),
					esc_attr( self::CLASSIC_FIELD ),
					esc_attr( self::CLASSIC_FIELD )
				);
			},
			$post->post_type,
			'normal',
			'high'
		);
	}

	public function enqueue_classic( string $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || ! self::classic( (string) $screen->post_type ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		// The meta exactly as the block editor gets it.
		$object  = get_post_type_object( $post->post_type );
		$request = new \WP_REST_Request( 'GET', '/wp/v2/' . ( $object->rest_base ?: $post->post_type ) . '/' . $post->ID );
		$request->set_param( 'context', 'edit' );
		$data = rest_get_server()->response_to_data( rest_do_request( $request ), false );

		$this->enqueue_bundle(
			'classic',
			self::config() + array(
				'postId'     => $post->ID,
				'postType'   => $post->post_type,
				'postStatus' => $post->post_status,
				'canCreate'  => self::can_create( $post->post_type ),
				'meta'       => (object) ( $data['meta'] ?? array() ),
				'field'      => self::CLASSIC_FIELD,
			)
		);
		self::enqueue_addons( 'classic', $post->post_type );
	}

	/**
	 * Saves the box's changes through the REST meta handler: the same
	 * validation and sanitizing as the block editor.
	 */
	public function save_classic( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::CLASSIC_FIELD ] ) ) {
			return;
		}
		$changes = self::sanitize_classic( $post->post_type, (string) wp_unslash( $_POST[ self::CLASSIC_FIELD ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, sanitized key by key in sanitize_classic().
		if ( ! $changes ) {
			return;
		}
		// The REST meta handler validates each value against its schema again and saves it.
		$result = ( new \WP_REST_Post_Meta_Fields( $post->post_type ) )->update_value( $changes, $post_id );
		if ( is_wp_error( $result ) ) {
			set_transient( 'feriae_classic_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
	}

	/**
	 * The box's JSON, reduced to the meta registered for this post type with
	 * REST access, each value run through its registered sanitize callback.
	 * Unknown keys are dropped. A null value stays null: it deletes the meta.
	 *
	 * @return array<string, mixed> REST meta name => sanitized value.
	 */
	public static function sanitize_classic( string $post_type, string $json ): array {
		$changes = json_decode( $json, true );
		if ( ! is_array( $changes ) ) {
			return array();
		}

		$fields = array();
		foreach ( get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' ) as $key => $args ) {
			if ( ! empty( $args['show_in_rest'] ) ) {
				$fields[ (string) ( $args['show_in_rest']['name'] ?? $key ) ] = (string) $key;
			}
		}

		$clean = array();
		foreach ( $changes as $name => $value ) {
			$key = $fields[ (string) $name ] ?? null;
			if ( null !== $key ) {
				$clean[ (string) $name ] = null === $value ? null : sanitize_meta( $key, $value, 'post', $post_type );
			}
		}
		return $clean;
	}

	public function classic_notice(): void {
		$key   = 'feriae_classic_error_' . get_current_user_id();
		$error = get_transient( $key );
		if ( $error ) {
			delete_transient( $key );
			printf( '<div class="notice notice-error"><p>%s %s</p></div>', esc_html__( 'Some event details were not saved:', 'feriae' ), esc_html( (string) $error ) );
		}
	}

	/**
	 * The bindings source is needed in every block editor (posts, pages, and the
	 * Site Editor), not only on event screens.
	 */
	private function enqueue_bindings(): void {
		$asset_file = PLUGIN_DIR . '/build/editor/bindings.asset.php';
		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;
			wp_enqueue_script( 'feriae-bindings', plugins_url( 'build/editor/bindings.js', PLUGIN_FILE ), $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( 'feriae-bindings', 'feriae' );
		}
	}
}
