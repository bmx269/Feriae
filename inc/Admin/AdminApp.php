<?php
/**
 * Admin screens.
 *
 * @package Feriae
 */

namespace Feriae\Admin;

use Feriae\Content\PostTypes;
use Feriae\Modules\Registry;
use Feriae\Settings;

use const Feriae\PLUGIN_DIR;
use const Feriae\PLUGIN_FILE;
use const Feriae\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and the first-run setup wizard, rendered by one React app built on
 * the WordPress Design System (@wordpress/ui, @wordpress/admin-ui). Both save
 * through the core /wp/v2/settings endpoint, so options are registered here
 * with REST schemas and the same sanitisers as before.
 */
final class AdminApp {

	public const SETTINGS_SLUG   = 'feriae-settings';
	public const SETUP_SLUG      = 'feriae-setup';

	/**
	 * Holds the id of the admin who just activated the plugin, briefly, so that
	 * admin alone is sent to the wizard on their next screen.
	 */
	public const REDIRECT_TRANSIENT = 'feriae_activation_redirect';

	/**
	 * Permanent flag earlier versions used for the same purpose. Deleted on
	 * upgrade: it could send whichever admin came along next to the wizard.
	 */
	public const REDIRECT_OPTION = 'feriae_setup_redirect';

	/**
	 * Per-site user option (see update_user_option()) set when an admin
	 * dismisses the setup notice.
	 */
	public const NOTICE_DISMISSED = 'feriae_setup_notice_dismissed';
	public const DISMISS_ACTION   = 'feriae_dismiss_setup_notice';

	private string $hook_settings = '';
	private string $hook_setup    = '';

	public function __construct( private Settings $settings, private Registry $modules ) {}

	public function register(): void {
		// Settings must be registered for REST requests too, not only in wp-admin.
		add_action( 'init', array( $this, 'register_settings' ) );
		// The screens get settings as the plugin reads them: options added in later
		// versions arrive with their defaults rather than missing.
		add_filter(
			'rest_pre_get_setting',
			static fn( $value, string $name ) => Settings::OPTION === $name ? Settings::sanitize( feriae()->settings()->all() ) : $value,
			10,
			2
		);

		if ( ! is_admin() ) {
			return;
		}
		// Priority 9: the top-level page must exist before post types attach their submenus.
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
		add_action( 'wp_ajax_' . self::DISMISS_ACTION, array( $this, 'dismiss_setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'action_links' ) );
	}

	public static function settings_url(): string {
		$parent = PostTypes::menu_parent( feriae()->settings() );
		$base   = str_starts_with( $parent, 'edit.php' ) ? admin_url( $parent ) : admin_url( 'admin.php' );
		return add_query_arg( 'page', self::SETTINGS_SLUG, $base );
	}

	public static function setup_url(): string {
		return add_query_arg( 'page', self::SETUP_SLUG, admin_url( 'admin.php' ) );
	}

	public function register_settings(): void {
		register_setting(
			'feriae',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'default'           => Settings::defaults(),
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'register_event_type'      => array( 'type' => 'boolean' ),
							'event_editor'             => array(
								'type' => 'string',
								'enum' => array( 'block', 'classic' ),
							),
							'event_post_types'         => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'events_slug'              => array( 'type' => 'string' ),
							'single_slug'              => array( 'type' => 'string' ),
							'attributes'               => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'slug'  => array( 'type' => 'string' ),
										'label' => array( 'type' => 'string' ),
									),
								),
							),
							'append_details'           => array( 'type' => 'boolean' ),
							'event_template'           => array( 'type' => 'boolean' ),
							'calendar_page'            => array( 'type' => 'integer' ),
							'per_page'                 => array( 'type' => 'integer' ),
							'default_view'             => array(
								'type' => 'string',
								'enum' => array( 'month', 'week', 'day', 'list' ),
							),
							'click_action'             => array(
								'type' => 'string',
								'enum' => array( 'page', 'popup' ),
							),
							'currency'                 => array( 'type' => 'string' ),
							'waitlist_offer_hours'     => array( 'type' => 'integer' ),
							'date_format'              => array( 'type' => 'string' ),
							'time_format'              => array( 'type' => 'string' ),
							'remove_data_on_uninstall' => array( 'type' => 'boolean' ),
							'appearance'               => \Feriae\Frontend\Appearance::schema(),
							'filters'                  => \Feriae\Frontend\Appearance::filters_schema(),
							'popup'                    => \Feriae\Frontend\Appearance::popup_schema(),
						),
					),
				),
			)
		);

		register_setting(
			'feriae',
			Settings::MODULES_OPTION,
			array(
				'type'              => 'array',
				'default'           => array( 'ical', 'recurrence' ),
				'sanitize_callback' => fn( $value ) => $this->modules->resolve( array_map( 'sanitize_key', (array) $value ) ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_setting(
			'feriae',
			Settings::SETUP_OPTION,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);
	}

	public function menu(): void {
		$parent = PostTypes::menu_parent( $this->settings );

		// Without the Events post type there is no Events menu to hang off, so add one.
		if ( ! $this->settings->registers_event_type() ) {
			add_menu_page( __( 'Events', 'feriae' ), __( 'Events', 'feriae' ), 'edit_posts', $parent, array( $this, 'render_overview' ), 'dashicons-calendar-alt', PostTypes::MENU_POSITION );
			add_submenu_page( $parent, __( 'Events', 'feriae' ), __( 'Overview', 'feriae' ), 'edit_posts', $parent, array( $this, 'render_overview' ) );
			add_submenu_page( $parent, __( 'Event Categories', 'feriae' ), __( 'Event Categories', 'feriae' ), 'manage_categories', 'edit-tags.php?taxonomy=' . PostTypes::CATEGORY );
		}

		$this->hook_settings = (string) add_submenu_page( $parent, __( 'Feriae Settings', 'feriae' ), __( 'Settings', 'feriae' ), 'manage_options', self::SETTINGS_SLUG, array( $this, 'render_app' ) );
		// Registered under options.php so it has a screen but no menu entry.
		$this->hook_setup = (string) add_submenu_page( 'options.php', __( 'Feriae setup', 'feriae' ), __( 'Feriae setup', 'feriae' ), 'manage_options', self::SETUP_SLUG, array( $this, 'render_app' ) );
	}

	public function render_app(): void {
		$screen = self::SETUP_SLUG === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ? 'setup' : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<div id="feriae-admin" class="feriae-admin" data-screen="%s"><noscript>%s</noscript></div>',
			esc_attr( $screen ),
			esc_html__( 'Event settings need JavaScript.', 'feriae' )
		);
	}

	/**
	 * Landing page when events live on existing post types only.
	 */
	public function render_overview(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Events', 'feriae' ) . '</h1>';
		echo '<p>' . esc_html__( 'Events are added to these post types. Open an item and set a date in the Event panel of the editor sidebar.', 'feriae' ) . '</p><ul class="ul-disc">';
		foreach ( $this->settings->event_post_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( $object ) {
				printf( '<li><a href="%s">%s</a></li>', esc_url( admin_url( 'edit.php?post_type=' . $type ) ), esc_html( $object->labels->name ) );
			}
		}
		echo '</ul><p><a class="button" href="' . esc_url( feriae_calendar_url() ) . '">' . esc_html__( 'View calendar', 'feriae' ) . '</a></p></div>';
	}

	public function enqueue( string $hook ): void {
		/**
		 * Admin pages that load the admin app (page slug => app screen). Modules
		 * add their own screens here, e.g. the RSVP attendee list.
		 *
		 * @param array<string, string> $screens Page slug => screen.
		 */
		$screens = apply_filters(
			'feriae/admin/screens',
			array(
				self::SETTINGS_SLUG => 'settings',
				self::SETUP_SLUG    => 'setup',
			)
		);
		$page    = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $screens[ $page ] ) ) {
			return;
		}
		$asset_file = PLUGIN_DIR . '/build/admin/index.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script( 'feriae-admin', plugins_url( 'build/admin/index.js', PLUGIN_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'wp-components' ); // Color pickers.
		wp_set_script_translations( 'feriae-admin', 'feriae' );
		if ( is_readable( PLUGIN_DIR . '/build/admin/index.css' ) ) {
			wp_enqueue_style( 'feriae-admin', plugins_url( 'build/admin/index.css', PLUGIN_FILE ), array(), $asset['version'] );
		}

		wp_add_inline_script( 'feriae-admin', 'window.feriaeAdmin = ' . wp_json_encode( $this->app_config(), JSON_HEX_TAG ) . ';', 'before' );
	}

	/**
	 * Data the app needs that is not available from REST in a single request.
	 *
	 * @return array<string, mixed>
	 */
	private function app_config(): array {
		$post_types = array();
		foreach ( Settings::eligible_post_types() as $type ) {
			$post_types[] = array(
				'name'  => $type->name,
				'label' => $type->labels->name,
				'count' => (int) ( wp_count_posts( $type->name )->publish ?? 0 ),
			);
		}

		$modules = array();
		foreach ( $this->modules->all() as $id => $module ) {
			$modules[] = array(
				'id'          => $id,
				'label'       => $module->label(),
				'description' => $module->description(),
				'requires'    => $module->requires(),
			);
		}

		$pages = array();
		foreach ( get_pages( array( 'number' => 200, 'sort_column' => 'post_title' ) ) as $page ) {
			$pages[] = array(
				'id'    => $page->ID,
				'title' => $page->post_title ?: sprintf( '#%d', $page->ID ),
			);
		}

		return array(
			'postTypes'    => $post_types,
			'modules'      => $modules,
			'pages'        => $pages,
			// Other events plugins with data to move over, when an importer is active (setup wizard).
			'import'       => \Feriae\Import\OtherPlugins::offer(),
			'palette'      => self::palette(),
			'attributeTaxonomies' => array_map(
				static fn( $taxonomy, $label ) => array(
					'value' => $taxonomy,
					'label' => $label,
				),
				array_keys( \Feriae\Content\Attributes::all() ),
				\Feriae\Content\Attributes::all()
			),
			'filterCatalog' => \Feriae\Frontend\Filters::catalog_for_js(),
			'homeUrl'      => home_url( '/' ),
			'adminUrl'     => admin_url( '/' ),
			'settingsUrl'  => self::settings_url(),
			'calendarUrl'  => feriae_calendar_url(),
			'siteFormats'  => array(
				'date' => (string) get_option( 'date_format' ),
				'time' => (string) get_option( 'time_format' ),
			),
		);
	}

	/**
	 * The theme's color palette (then core's), for the appearance color pickers.
	 *
	 * @return array<int, array{name: string, slug: string, color: string}>
	 */
	private static function palette(): array {
		$palette = (array) wp_get_global_settings( array( 'color', 'palette' ) );
		$out     = array();
		foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
			foreach ( (array) ( $palette[ $origin ] ?? array() ) as $entry ) {
				$color = sanitize_hex_color( (string) ( $entry['color'] ?? '' ) );
				if ( $color && ! in_array( $color, array_column( $out, 'color' ), true ) ) {
					$out[] = array(
						'name'  => (string) ( $entry['name'] ?? $color ),
						'slug'  => sanitize_key( (string) ( $entry['slug'] ?? '' ) ),
						'color' => $color,
					);
				}
			}
			if ( $out ) {
				break; // The theme's palette alone, when it has one.
			}
		}
		return $out;
	}

	/**
	 * Sends the activating admin to the wizard once, on their next normal admin
	 * screen. Requests that cannot or should not redirect leave the flag for
	 * that screen; it expires on its own if the admin never gets there.
	 */
	public function maybe_redirect(): void {
		$user_id = (int) get_transient( self::REDIRECT_TRANSIENT );
		if ( ! $user_id ) {
			return;
		}
		if ( wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() || is_network_admin() || get_current_user_id() !== $user_id ) {
			return;
		}
		delete_transient( self::REDIRECT_TRANSIENT );
		if ( ! current_user_can( 'manage_options' ) || isset( $_GET['activate-multi'] ) || $this->settings->is_setup_complete() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_safe_redirect( self::setup_url() );
		exit;
	}

	/**
	 * Reminds admins to run setup, on the Dashboard and Plugins screens only
	 * (plugin directory guidelines: notices limited in scope and dismissible).
	 * Dismissing it is remembered per user and per site.
	 */
	public function setup_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( $this->settings->is_setup_complete() || ! current_user_can( 'manage_options' ) || get_user_option( self::NOTICE_DISMISSED ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible feriae-setup-notice"><p>%s <a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'Feriae is active. Answer a few questions to set it up for your site.', 'feriae' ),
			esc_url( self::setup_url() ),
			esc_html__( 'Run setup', 'feriae' )
		);

		// Core's dismiss button only hides the notice; this tells the server too.
		wp_register_script( 'feriae-setup-notice', false, array(), VERSION, true );
		wp_add_inline_script(
			'feriae-setup-notice',
			sprintf(
				'document.addEventListener( "click", function ( event ) { if ( event.target.closest( ".feriae-setup-notice .notice-dismiss" ) ) { window.fetch( %s, { method: "POST", credentials: "same-origin", body: new URLSearchParams( %s ) } ); } } );',
				wp_json_encode( admin_url( 'admin-ajax.php' ) ),
				wp_json_encode(
					array(
						'action'      => self::DISMISS_ACTION,
						'_ajax_nonce' => wp_create_nonce( self::DISMISS_ACTION ),
					)
				)
			)
		);
		wp_enqueue_script( 'feriae-setup-notice' );
	}

	/**
	 * AJAX: remembers that the current admin dismissed the setup notice.
	 */
	public function dismiss_setup_notice(): void {
		check_ajax_referer( self::DISMISS_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_option( get_current_user_id(), self::NOTICE_DISMISSED, 1 );
		wp_send_json_success();
	}

	/**
	 * @param string[] $links Plugin row links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'feriae' ) ) );
		return $links;
	}
}
