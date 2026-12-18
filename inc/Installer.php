<?php
/**
 * Schema and lifecycle.
 *
 * @package Feriae
 */

namespace Feriae;

use Feriae\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades custom tables, and handles activation side effects.
 *
 * The schema check runs on every request (one autoloaded option read) so that
 * plugin updates, multisite sub-sites, and restored databases self-heal without
 * relying on the activation hook.
 */
final class Installer {

	public const DB_VERSION        = '4';
	public const DB_VERSION_OPTION = 'feriae_db_version';
	public const FLUSH_OPTION      = 'feriae_flush_rewrite';
	public const ERROR_OPTION      = 'feriae_schema_error';

	public static function register(): void {
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 1 );
		add_action( 'init', array( self::class, 'maybe_flush_rewrite_rules' ), 99 );
		add_action( 'admin_notices', array( self::class, 'schema_notice' ) );
	}

	/**
	 * Schema problems are reported here instead of fataling the site. Queries
	 * against a missing table return no rows, so the front end degrades to
	 * "no events" rather than an error page.
	 */
	public static function schema_notice(): void {
		$error = get_option( self::ERROR_OPTION );
		if ( $error && current_user_can( 'manage_options' ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p><p><code>%s</code></p></div>',
				esc_html__( 'Feriae could not create its database table.', 'feriae' ),
				esc_html__( 'Events will not appear on calendars until this is fixed. It will retry automatically on the next page load.', 'feriae' ),
				esc_html( (string) $error )
			);
		}
	}

	/**
	 * @param bool $network_wide Whether the plugin is being network activated.
	 */
	public static function activate( bool $network_wide = false ): void {
		self::install_schema();
		self::request_flush();
		// Only an admin activating on one site in wp-admin gets the wizard. A
		// network activation, WP-CLI, or code with no user has nobody to send.
		$user_id = get_current_user_id();
		if ( ! $network_wide && $user_id && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			set_transient( Admin\AdminApp::REDIRECT_TRANSIENT, $user_id, 5 * MINUTE_IN_SECONDS );
		}
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		$installed = get_option( self::DB_VERSION_OPTION );
		if ( $installed !== self::DB_VERSION ) {
			self::install_schema();
			// v2 added denormalised status/post_type columns; existing rows need filling.
			if ( $installed && version_compare( (string) $installed, '2', '<' ) ) {
				add_action( 'wp_loaded', static fn() => Occurrences\Sync::instance()->rebuild_all() );
			}
			// v4 replaced the permanent redirect flag with a short-lived transient.
			if ( $installed && version_compare( (string) $installed, '4', '<' ) ) {
				delete_option( Admin\AdminApp::REDIRECT_OPTION );
			}
		}
	}

	/**
	 * Flushes after post types are registered (priority 99), never during activation,
	 * because the CPTs do not exist yet when the activation hook runs.
	 */
	/**
	 * Flushes rewrite rules on the next request's init, once rules from every
	 * module are registered.
	 */
	public static function request_flush(): void {
		update_option( self::FLUSH_OPTION, '1', true );
	}

	public static function maybe_flush_rewrite_rules(): void {
		// Kept as an autoloaded '0' rather than deleted: WordPress queries the
		// database for a missing option on every request.
		$flag = get_option( self::FLUSH_OPTION, null );
		if ( null === $flag ) {
			add_option( self::FLUSH_OPTION, '0', '', true );
		} elseif ( $flag ) {
			update_option( self::FLUSH_OPTION, '0', true );
			flush_rewrite_rules();
		}
	}

	public static function occurrences_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'feriae_occurrences';
	}

	public static function install_schema(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::occurrences_table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta is whitespace-sensitive: two spaces after PRIMARY KEY, one field per line.
		//
		// Indexes match the three read patterns, all filtered to published rows:
		// - month/week grids: start_local range (bounded by the longest duration), status_start_local
		// - "upcoming": end_utc >= now, status_end_utc
		// - "past" and feeds ordered by start: status_start_utc
		// post_type/status are copied from wp_posts so listings never join it.
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  sequence int(10) unsigned NOT NULL DEFAULT 0,
  start_local datetime NOT NULL,
  end_local datetime NOT NULL,
  start_utc datetime NOT NULL,
  end_utc datetime NOT NULL,
  timezone varchar(64) NOT NULL DEFAULT '',
  all_day tinyint(1) NOT NULL DEFAULT 0,
  hide_from_listings tinyint(1) NOT NULL DEFAULT 0,
  post_type varchar(20) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT '',
  event_status varchar(20) NOT NULL DEFAULT 'scheduled',
  PRIMARY KEY  (id),
  UNIQUE KEY event_sequence (event_id,sequence),
  KEY status_start_local (status,start_local),
  KEY status_end_utc (status,end_utc),
  KEY status_start_utc (status,start_utc)
) {$charset};"
		);

		// Only record the version once the table really exists, so a failed install retries.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
			delete_option( self::ERROR_OPTION );
		} else {
			update_option( self::ERROR_OPTION, $wpdb->last_error ?: 'CREATE TABLE ' . $table . ' failed.', false );
		}
	}

	/**
	 * Removes everything the plugin created. Called from uninstall.php only when
	 * the site owner opted in.
	 */
	public static function uninstall(): void {
		global $wpdb;

		foreach ( array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ) as $post_type ) {
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				wp_delete_post( $id, true );
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::CATEGORY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term_id ) {
				wp_delete_term( $term_id, PostTypes::CATEGORY );
			}
		}

		// Event data on existing post types: the posts stay, our meta goes.
		foreach ( array_keys( Content\Meta::event_fields() ) as $key ) {
			delete_post_meta_by_key( $key );
		}

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::occurrences_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$options = array(
			Settings::OPTION,
			Settings::MODULES_OPTION,
			Settings::SETUP_OPTION,
			self::DB_VERSION_OPTION,
			self::FLUSH_OPTION,
			self::ERROR_OPTION,
			Occurrences\Sync::MAX_DURATION_OPTION,
			Admin\AdminApp::REDIRECT_OPTION,
			'feriae_module_versions',
			Occurrences\Repository::VERSION_OPTION,
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}
		// Per-site user option: update_user_option() prefixes the key with the blog prefix.
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . Admin\AdminApp::NOTICE_DISMISSED, '', true );
		delete_transient( Admin\AdminApp::REDIRECT_TRANSIENT );
		// Cached calendars (CalendarView, sites without an object cache).
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_feriae\\_cal\\_%' OR option_name LIKE '\\_transient\\_timeout\\_feriae\\_cal\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Bundled module data, removed directly: uninstall.php runs after
		// plugins_loaded with the plugin inactive, so Plugin::boot() never ran and
		// no module listener is attached. Removed whether or not a module was on.
		Attendance\Schema::uninstall(); // Attendees, orders, waitlist, ticket types.
		Modules\Tickets\Module::uninstall(); // Gateway credentials.
		Modules\Feeds\Module::uninstall();
		Modules\Recurrence\Module::unschedule_cron();
		wp_clear_scheduled_hook( Attendance\WaitlistService::CRON_HOOK );
		delete_option( Attendance\FieldSets::OPTION );
		foreach ( array( '_feriae_rsvp', '_feriae_tickets' ) as $key ) {
			delete_post_meta_by_key( $key ); // Also set on posts of existing types.
		}

		/**
		 * Lets extensions remove their own tables and options.
		 */
		do_action( 'feriae/uninstall' );
	}
}
