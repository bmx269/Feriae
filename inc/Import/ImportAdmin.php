<?php
/**
 * Events → Import: moving from other events plugins.
 *
 * @package Feriae
 */

namespace Feriae\Import;

use Feriae\Content\PostTypes;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The admin side of the importers (The Events Calendar, Event Espresso), so
 * a site can move over without WP-CLI. WP-CLI runs the same import() and
 * undo() (wp feriae import-tec, wp feriae import-ee).
 *
 * GET  /feriae/v1/import/{source}           What the plugin has, and the last run.
 * POST /feriae/v1/import/{source}           Import; deactivate=true also turns the
 *                                           plugin and its add-ons off afterwards.
 * GET  /feriae/v1/import/{source}/verify    The plugin's data compared with Feriae's.
 * POST /feriae/v1/import/{source}/rollback  Undo, turning back on what it turned off.
 */
final class ImportAdmin {

	public const SLUG = 'feriae-import';

	/**
	 * The importers, by id.
	 *
	 * @return array<string, class-string<Source>>
	 */
	public static function sources(): array {
		/**
		 * Filters the events plugins Feriae can import from.
		 *
		 * @param array<string, class-string<Source>> $sources Importer classes by id.
		 */
		return (array) apply_filters(
			'feriae/import_sources',
			array(
				Tec::ID           => Tec::class,
				EventEspresso::ID => EventEspresso::class,
			)
		);
	}

	/**
	 * @return class-string<Source>|null
	 */
	public static function source( string $id ): ?string {
		return self::sources()[ $id ] ?? null;
	}

	/** Where Feriae's settings from before a source's first import are kept. */
	public static function settings_option( string $id ): string {
		return 'feriae_' . $id . '_settings_before';
	}

	/** Where a source's last run is kept ("feriae_tec_import" predates the others). */
	public static function report_option( string $id ): string {
		return 'feriae_' . $id . '_import';
	}

	/**
	 * Sources with something to import, or an import to look back on.
	 *
	 * @return array<int, array{id: string, label: string, detected: bool, remaining: int, imported: bool}>
	 */
	public static function relevant(): array {
		$out = array();
		foreach ( self::sources() as $id => $class ) {
			$detected = $class::detected();
			$imported = (bool) get_option( self::report_option( $id ) );
			if ( $detected || $imported ) {
				$out[] = array(
					'id'        => $id,
					'label'     => $class::label(),
					'detected'  => $detected,
					'remaining' => $detected ? $class::remaining() : 0,
					'imported'  => $imported,
				);
			}
		}
		return $out;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'menu' ), 24 );
		add_filter( 'feriae/admin/screens', static fn( array $screens ) => $screens + array( self::SLUG => 'import', 'feriae-import-tec' => 'import' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	public static function url( string $source = '' ): string {
		$parent = PostTypes::menu_parent( feriae()->settings() );
		$base   = str_starts_with( $parent, 'edit.php' ) ? admin_url( $parent ) : admin_url( 'admin.php' );
		return add_query_arg( array_filter( array( 'page' => self::SLUG, 'source' => $source ) ), $base );
	}

	/**
	 * Sources with data waiting or an import to look back on, cheaply: every
	 * admin screen asks (menu, notice), so this never profiles a source.
	 *
	 * @param bool $waiting_only Only sources with data not yet imported.
	 * @return array<string, class-string<Source>>
	 */
	private static function present( bool $waiting_only = false ): array {
		$out = array();
		foreach ( self::sources() as $id => $class ) {
			$imported = (bool) get_option( self::report_option( $id ) );
			if ( $waiting_only ? ! $imported && $class::detected() : $imported || $class::detected() ) {
				$out[ $id ] = $class;
			}
		}
		return $out;
	}

	public function menu(): void {
		if ( ! self::present() ) {
			return;
		}
		$parent = PostTypes::menu_parent( feriae()->settings() );
		add_submenu_page( $parent, __( 'Import events', 'feriae' ), __( 'Import events', 'feriae' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
		// The earlier address of the TEC import, for bookmarks: same screen, no menu entry.
		add_submenu_page( 'options.php', __( 'Import events', 'feriae' ), '', 'manage_options', 'feriae-import-tec', array( $this, 'render' ) );
	}

	public function render(): void {
		printf(
			'<div id="feriae-admin" class="feriae-admin" data-screen="import"><noscript>%s</noscript></div>',
			esc_html__( 'The importer needs JavaScript. You can also use WP-CLI: wp feriae import-tec, wp feriae import-ee.', 'feriae' )
		);
	}

	/**
	 * Points admins with another plugin's events at the importer, until they've used it.
	 */
	public function notice(): void {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ( $screen && str_contains( (string) $screen->id, 'feriae' ) ) ) {
			return;
		}
		$waiting = self::present( true );
		if ( ! $waiting ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a class="button" href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: plugin names, e.g. "The Events Calendar and Event Espresso" */
					__( 'This site has events from %s. Feriae can convert them, keeping their links.', 'feriae' ),
					wp_sprintf( '%l', array_map( static fn( $class ) => $class::name(), array_values( $waiting ) ) )
				)
			),
			esc_url( self::url() ),
			esc_html__( 'Review the import', 'feriae' )
		);
	}

	public function routes(): void {
		$source = array(
			'source' => array(
				'type'     => 'string',
				'enum'     => array_keys( self::sources() ),
				'required' => true,
			),
		);
		register_rest_route(
			'feriae/v1',
			'/import/(?P<source>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'status' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => $source,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'run' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => $source + array(
						'deactivate' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			'feriae/v1',
			'/import/(?P<source>[a-z0-9_-]+)/verify',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'verify' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => $source,
			)
		);
		register_rest_route(
			'feriae/v1',
			'/import/(?P<source>[a-z0-9_-]+)/rollback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rollback' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => $source,
			)
		);
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	public function status( WP_REST_Request $request ): WP_REST_Response {
		$id    = (string) $request['source'];
		$class = self::source( $id );
		return new WP_REST_Response(
			array(
				'source'    => $id,
				'label'     => $class::label(),
				'preview'   => ( new $class() )->preview(),
				'remaining' => $class::remaining(),
				'last'      => get_option( self::report_option( $id ) ) ?: null,
				'plugins'   => array_values( array_map( static fn( string $file ) => self::plugin_name( $file ), self::plugins( $id ) ) ),
			)
		);
	}

	public function run( WP_REST_Request $request ): WP_REST_Response {
		// Turning plugins off needs the same capability as the Plugins screen:
		// on multisite a site admin has manage_options but not this.
		$last = self::import( (string) $request['source'], (bool) $request['deactivate'] && current_user_can( 'deactivate_plugins' ) );
		return isset( $last['error'] )
			? new WP_REST_Response( array( 'message' => $last['error'] ), 400 )
			: new WP_REST_Response( $last );
	}

	public function verify( WP_REST_Request $request ): WP_REST_Response {
		$class = self::source( (string) $request['source'] );
		return new WP_REST_Response( ( new $class() )->verify() );
	}

	public function rollback( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( self::undo( (string) $request['source'], current_user_can( 'activate_plugins' ) ) + array( 'plugins_url' => admin_url( 'plugins.php' ) ) );
	}

	/**
	 * Runs an import and records it; with $deactivate, turns the plugin and
	 * its add-ons off afterwards. Shared by the screen and WP-CLI.
	 *
	 * @param callable(string): void|null $log Receives each step's name.
	 * @return array<string, mixed> The recorded run, or ['error' => message].
	 */
	public static function import( string $id, bool $deactivate, ?callable $log = null ): array {
		$class = self::source( $id );
		if ( ! $class ) {
			return array( 'error' => sprintf( 'Unknown import source "%s".', $id ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- large sites.
		}
		// REST runs under WP_MEMORY_LIMIT (often 40M); give the import wp-admin's allowance.
		wp_raise_memory_limit( 'admin' );
		// The settings before this source's first import, for an undo to put back
		// (imports set URL bases, the default view, currency, and modules).
		if ( false === get_option( self::settings_option( $id ) ) ) {
			add_option(
				self::settings_option( $id ),
				array(
					\Feriae\Settings::OPTION         => get_option( \Feriae\Settings::OPTION ),
					\Feriae\Settings::MODULES_OPTION => get_option( \Feriae\Settings::MODULES_OPTION ),
					\Feriae\Settings::SETUP_OPTION   => get_option( \Feriae\Settings::SETUP_OPTION ),
				),
				'',
				false
			);
		}
		$report = ( new $class( $log ) )->run();
		if ( isset( $report['error'] ) ) {
			return $report;
		}
		$files = array();
		if ( $deactivate ) {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$files = self::plugins( $id );
			deactivate_plugins( $files );
		}
		return self::record( $id, $report, $files );
	}

	/**
	 * Saves a run's report for the screen.
	 *
	 * @param array<string, mixed> $report Import report.
	 * @param string[]             $files  Plugin files this run turned off.
	 * @return array<string, mixed>
	 */
	public static function record( string $id, array $report, array $files = array() ): array {
		$previous = (array) get_option( self::report_option( $id ), array() );
		$last     = array(
			'time'              => gmdate( 'Y-m-d H:i:s' ),
			'report'            => $report,
			'deactivated'       => array_values( array_map( static fn( string $file ) => self::plugin_name( $file ), $files ) ),
			// Every plugin any run turned off, so an undo can turn them all back on.
			'deactivated_files' => array_values( array_unique( array_merge( (array) ( $previous['deactivated_files'] ?? array() ), $files ) ) ),
		);
		update_option( self::report_option( $id ), $last, false );
		return $last;
	}

	/**
	 * Undoes an import and turns back on what it turned off. Shared by the
	 * screen and WP-CLI. Without $reactivate (a user who can't activate
	 * plugins), the plugins are listed under "failed" for someone who can.
	 *
	 * @return array{rolled_back: array<string, int>, reactivated: string[], failed: string[]}
	 */
	public static function undo( string $id, bool $reactivate = true ): array {
		$class = self::source( $id );
		$last  = (array) get_option( self::report_option( $id ), array() );
		$out   = ( new $class() )->rollback();
		delete_option( self::report_option( $id ) );
		// Settings as they were before the import.
		$before = get_option( self::settings_option( $id ) );
		if ( is_array( $before ) ) {
			foreach ( $before as $option => $value ) {
				false === $value ? delete_option( $option ) : update_option( $option, $value );
			}
			delete_option( self::settings_option( $id ) );
			$out['settings restored'] = 1;
			update_option( \Feriae\Installer::FLUSH_OPTION, 1 );
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( empty( $last['deactivated_files'] ) && ! empty( $last['deactivated'] ) ) {
			// Imports from before files were recorded kept only the names.
			$last['deactivated_files'] = array_keys( array_filter( get_plugins(), static fn( $data ) => in_array( $data['Name'], (array) $last['deactivated'], true ) ) );
		}
		$files = array_values(
			array_filter(
				(array) ( $last['deactivated_files'] ?? array() ),
				static fn( $file ) => is_string( $file ) && is_readable( WP_PLUGIN_DIR . '/' . $file )
			)
		);
		// The main plugins before their add-ons, which check for them when they activate.
		$main = static function ( string $file ): bool {
			$dir = (string) strtok( $file, '/' );
			return in_array( $dir, array( 'the-events-calendar', 'event-tickets' ), true ) || str_starts_with( $dir, 'event-espresso-core' );
		};
		usort( $files, static fn( $a, $b ) => $main( $b ) <=> $main( $a ) );
		$reactivated = array();
		$failed      = array();
		foreach ( $files as $file ) {
			if ( ! $reactivate ) {
				$failed[] = self::plugin_name( $file );
				continue;
			}
			$result = activate_plugin( $file );
			if ( is_wp_error( $result ) ) {
				$failed[] = self::plugin_name( $file );
			} else {
				$reactivated[] = self::plugin_name( $file );
			}
		}
		return array(
			'rolled_back' => $out,
			'reactivated' => $reactivated,
			'failed'      => $failed,
		);
	}

	/**
	 * Active plugin files of a source's plugin and its add-ons.
	 *
	 * @return string[]
	 */
	public static function plugins( string $id ): array {
		$class = self::source( $id );
		if ( ! $class ) {
			return array();
		}
		return array_values(
			array_filter(
				(array) get_option( 'active_plugins', array() ),
				static fn( $file ) => $class::owns_plugin( (string) strtok( (string) $file, '/' ) )
			)
		);
	}

	private static function plugin_name( string $file ): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		$data = is_readable( $path ) ? get_plugin_data( $path, false, false ) : array();
		return (string) ( $data['Name'] ?? '' ) ?: $file;
	}
}
