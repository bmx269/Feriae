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

	/**
	 * Stops Feriae's cron jobs and drops its rewrite rules.
	 *
	 * Flushing here would rebuild the rules while Feriae's post types are still
	 * registered in this request, keeping them. Deleting the stored rules makes
	 * WordPress rebuild them without Feriae on the next request. Activation
	 * flushes again, and modules schedule their jobs again when they boot.
	 *
	 * @param bool $network_wide Whether the plugin is being network deactivated.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		self::for_each_site(
			$network_wide,
			static function (): void {
				self::unschedule_cron();
				delete_option( 'rewrite_rules' );
			}
		);
	}

	/**
	 * Clears every cron hook Feriae and its modules schedule.
	 */
	public static function unschedule_cron(): void {
		foreach ( feriae()->modules()->cron_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/**
	 * Runs $callback on every site of the network when $all_sites is true on
	 * multisite, otherwise on the current site only.
	 */
	private static function for_each_site( bool $all_sites, callable $callback ): void {
		if ( ! $all_sites || ! is_multisite() ) {
			$callback();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$callback();
			restore_current_blog();
		}
	}

	public static function maybe_upgrade(): void {
		$installed = get_option( self::DB_VERSION_OPTION );
		if ( $installed !== self::DB_VERSION ) {
			self::install_schema();
			// v2 added denormalised status/post_type columns; existing rows need filling.
			if ( $installed && version_compare( (string) $installed, '2', '<' ) ) {
				add_action(
					'wp_loaded',
					static function (): void {
						Occurrences\Sync::instance()->rebuild_all();
					}
				);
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
	 * Runs from uninstall.php. Every site loses Feriae's cron jobs; sites whose
	 * owner turned on "Remove all data on uninstall" lose its data too, each
	 * site deciding for itself on multisite.
	 */
	public static function uninstall(): void {
		self::for_each_site(
			true,
			static function (): void {
				self::unschedule_cron();
				$settings = get_option( Settings::OPTION, array() );
				if ( is_array( $settings ) && ! empty( $settings['remove_data_on_uninstall'] ) ) {
					self::remove_data();
				}
			}
		);
	}

	/**
	 * Permanently deletes every post of a type, whatever its status. A query for
	 * the "any" status leaves out the trash and auto-drafts.
	 */
	public static function delete_posts( string $post_type ): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s', $wpdb->posts, $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * Removes everything the plugin created on the current site.
	 *
	 * uninstall.php runs after plugins_loaded with the plugin inactive, so
	 * Plugin::boot() never ran: no module booted and no post type, taxonomy, or
	 * module listener is registered. Everything is removed directly, and each
	 * module removes its own data through remove_data(), whether or not it is
	 * switched on.
	 */
	public static function remove_data(): void {
		global $wpdb;

		// Post types and taxonomies must exist for wp_delete_post() and
		// wp_delete_term() to clean up meta, terms, and relationships.
		( new PostTypes( feriae()->settings() ) )->register_types();
		Content\Attributes::register_taxonomies();

		foreach ( feriae()->modules()->all() as $module ) {
			if ( $module instanceof Modules\AbstractModule ) {
				$module->remove_data();
			}
		}

		foreach ( array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ) as $post_type ) {
			self::delete_posts( $post_type );
		}

		// Categories, and the site's attribute lists (Audiences, Format...).
		foreach ( array( PostTypes::CATEGORY, ...array_keys( Content\Attributes::all() ) ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term_id ) {
					wp_delete_term( $term_id, $taxonomy );
				}
			}
		}

		// Event data on existing post types: the posts stay, our meta goes.
		foreach ( array_keys( Content\Meta::event_fields() ) as $key ) {
			delete_post_meta_by_key( $key );
		}
		delete_post_meta_by_key( Import\Redirects::META_KEY );

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::occurrences_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Attendees, orders, waitlist, and ticket types, shared by RSVP and Tickets.
		Attendance\Schema::uninstall();
		delete_option( Attendance\FieldSets::OPTION );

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

		// Every Feriae transient (cached calendars, rate limits, previews), for
		// sites without an object cache, where they are stored as options.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( '_transient_feriae_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_feriae_' ) . '%'
			)
		);

		/**
		 * Lets extensions remove their own tables and options. Modules can
		 * implement AbstractModule::remove_data() instead.
		 */
		do_action( 'feriae/uninstall' );
	}
}
