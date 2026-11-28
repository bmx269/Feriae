<?php
/**
 * WP-CLI commands.
 *
 * @package Feriae
 */

namespace Feriae\Cli;

use Feriae\Content\PostTypes;
use Feriae\Installer;
use Feriae\Occurrences\Repository;
use Feriae\Occurrences\Sync;
use WP_CLI;

/**
 * Manage Feriae data.
 */
final class Command {

	/**
	 * Rebuilds the occurrences table from event data, in batches.
	 *
	 * Run after bulk imports done with syncing suspended, or to repair the table.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<size>]
	 * : Events per batch.
	 * ---
	 * default: 500
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae rebuild --batch=1000
	 *
	 * @param string[]             $args       Positional args.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function rebuild( array $args, array $assoc_args ): void {
		$start = microtime( true );
		$done  = Sync::instance()->rebuild_all(
			max( 1, (int) ( $assoc_args['batch'] ?? 500 ) ),
			static fn( int $done, int $total ) => WP_CLI::log( sprintf( '%d / %d', $done, $total ) )
		);
		WP_CLI::success( sprintf( 'Rebuilt %d events in %.1fs.', $done, microtime( true ) - $start ) );
	}

	/**
	 * Shows table size and how the main listing queries use indexes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae stats
	 */
	public function stats(): void {
		global $wpdb;
		$table = Installer::occurrences_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		WP_CLI::log( sprintf( 'Occurrences: %d', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) ) );
		WP_CLI::log( sprintf( 'Published:   %d', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'publish'" ) ) );
		WP_CLI::log( sprintf( 'Longest occurrence: %.1f days', Repository::max_duration() / DAY_IN_SECONDS ) );

		$now     = Repository::now();
		$month   = current_datetime()->modify( 'first day of this month' )->format( 'Y-m-d 00:00:00' );
		$floor   = gmdate( 'Y-m-d H:i:s', strtotime( $month . ' UTC' ) - Repository::max_duration() - DAY_IN_SECONDS );
		$queries = array(
			'upcoming' => "SELECT id FROM {$table} WHERE status = 'publish' AND end_utc >= '{$now}' AND hide_from_listings = 0 ORDER BY start_utc LIMIT 10",
			'month'    => "SELECT id FROM {$table} WHERE status = 'publish' AND start_local BETWEEN '{$floor}' AND DATE_ADD('{$month}', INTERVAL 42 DAY) AND end_local >= '{$month}'",
		);
		foreach ( $queries as $label => $sql ) {
			$plan = $wpdb->get_results( "EXPLAIN {$sql}", ARRAY_A );
			WP_CLI::log( "\n{$label}:" );
			if ( $plan ) {
				WP_CLI\Utils\format_items( 'table', $plan, array_keys( $plan[0] ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Generates sample events for load testing. Never run on production.
	 *
	 * ## OPTIONS
	 *
	 * [--count=<n>]
	 * : Number of events.
	 * ---
	 * default: 5000
	 * ---
	 *
	 * [--days=<n>]
	 * : Spread events over this many days, centred on today.
	 * ---
	 * default: 1460
	 * ---
	 *
	 * @param string[]             $args       Positional args.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function generate( array $args, array $assoc_args ): void {
		$count = max( 1, (int) ( $assoc_args['count'] ?? 5000 ) );
		$start = microtime( true );
		self::generate_events( $count, max( 1, (int) ( $assoc_args['days'] ?? 1460 ) ) );
		WP_CLI::success( sprintf( 'Generated %d events in %.1fs.', $count, microtime( true ) - $start ) );
	}

	/**
	 * Inserts events with syncing suspended, then rebuilds occurrences in batches.
	 * Public so test environments without WP-CLI (Playground) can call it.
	 */
	public static function generate_events( int $count, int $days ): void {
		wp_defer_term_counting( true );
		wp_suspend_cache_invalidation( true );
		Sync::instance()->suspend();

		$type  = PostTypes::EVENT;
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::CATEGORY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$terms = is_array( $terms ) ? $terms : array();
		$today = current_datetime()->setTime( 0, 0 );

		for ( $i = 0; $i < $count; $i++ ) {
			$offset = wp_rand( -intdiv( $days, 2 ), intdiv( $days, 2 ) );
			$start  = $today->modify( "{$offset} days" )->setTime( wp_rand( 9, 20 ), 0 === wp_rand( 0, 1 ) ? 0 : 30 );
			$end    = $start->modify( '+' . wp_rand( 1, 3 ) . ' hours' );
			$id     = wp_insert_post(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => sprintf( 'Generated event %d', $i + 1 ),
					'post_excerpt' => 'Load-test event.',
					'meta_input'   => array(
						'_feriae_start' => $start->format( 'Y-m-d H:i:s' ),
						'_feriae_end'   => $end->format( 'Y-m-d H:i:s' ),
					),
				)
			);
			if ( $terms && ! is_wp_error( $id ) ) {
				wp_set_object_terms( $id, array( (int) $terms[ array_rand( $terms ) ] ), PostTypes::CATEGORY );
			}
			if ( 0 === $i % 500 ) {
				wp_cache_flush_runtime();
			}
		}

		Sync::instance()->resume();
		wp_suspend_cache_invalidation( false );
		wp_defer_term_counting( false );
		Sync::instance()->rebuild_all();
	}

	/**
	 * Imports The Events Calendar (and Pro), Event Tickets (and Plus) data.
	 *
	 * Converts events, venues, organizers, series, and event categories in
	 * place (ids and URLs stay), and copies tickets, orders, and attendees
	 * with their check-in codes and answers. TEC's own data is left in place.
	 * Back up the database first.
	 *
	 * ## OPTIONS
	 *
	 * [--preview]
	 * : Show what would be imported, and change nothing.
	 *
	 * [--verify]
	 * : Compare TEC's data with what Feriae has now.
	 *
	 * [--rollback]
	 * : Undo the conversion and remove imported rows, and turn back on the
	 * plugins an import turned off.
	 *
	 * [--deactivate]
	 * : After importing, turn off The Events Calendar, Event Tickets, and their
	 * add-ons (as the admin screen does by default).
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae import-tec --preview
	 *     wp feriae import-tec --deactivate
	 *     wp feriae import-tec --verify
	 *     wp feriae import-tec --rollback
	 *
	 * @subcommand import-tec
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function import_tec( array $args, array $assoc_args ): void {
		self::run_import( \Feriae\Import\Tec::ID, $assoc_args );
	}

	/**
	 * Imports Event Espresso data.
	 *
	 * Converts events, venues, and event categories in place (ids and URLs
	 * stay; dates move from UTC to local time), and copies tickets,
	 * transactions (as orders), registrations (as attendees) with their
	 * answers, and wait-listed registrations. Event Espresso's own data is
	 * left in place. Back up the database first.
	 *
	 * ## OPTIONS
	 *
	 * [--preview]
	 * : Show what would be imported, and change nothing.
	 *
	 * [--verify]
	 * : Compare Event Espresso's data with what Feriae has now.
	 *
	 * [--rollback]
	 * : Undo the conversion and remove imported rows, and turn back on the
	 * plugins an import turned off.
	 *
	 * [--deactivate]
	 * : After importing, turn off Event Espresso and its add-ons (as the admin
	 * screen does by default).
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae import-ee --preview
	 *     wp feriae import-ee --deactivate
	 *     wp feriae import-ee --verify
	 *     wp feriae import-ee --rollback
	 *
	 * @subcommand import-ee
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function import_ee( array $args, array $assoc_args ): void {
		self::run_import( \Feriae\Import\EventEspresso::ID, $assoc_args );
	}

	/**
	 * The same preview, import, check, and undo as Events → Import events.
	 *
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	private static function run_import( string $id, array $assoc_args ): void {
		$class = \Feriae\Import\ImportAdmin::source( $id );
		$label = $class::label();
		if ( ! empty( $assoc_args['preview'] ) ) {
			\WP_CLI::print_value( ( new $class() )->preview(), array( 'format' => 'yaml' ) );
			return;
		}
		if ( ! empty( $assoc_args['verify'] ) ) {
			\WP_CLI::print_value( ( new $class() )->verify(), array( 'format' => 'yaml' ) );
			return;
		}
		if ( ! empty( $assoc_args['rollback'] ) ) {
			\WP_CLI::confirm( "Switch converted posts back to {$label} and delete imported rows?", $assoc_args );
			$undo = \Feriae\Import\ImportAdmin::undo( $id );
			\WP_CLI::print_value( $undo, array( 'format' => 'yaml' ) );
			if ( $undo['failed'] ) {
				\WP_CLI::warning( 'Turn these back on under Plugins: ' . implode( ', ', $undo['failed'] ) );
			}
			\WP_CLI::success( $undo['reactivated'] ? 'Rolled back. Turned back on: ' . implode( ', ', $undo['reactivated'] ) . '.' : "Rolled back. Reactivate {$label} to use it again." );
			return;
		}
		\WP_CLI::confirm( "Convert {$label} data to Feriae? Back up the database first.", $assoc_args );
		$start = microtime( true );
		$last  = \Feriae\Import\ImportAdmin::import( $id, ! empty( $assoc_args['deactivate'] ), static fn( string $step ) => \WP_CLI::log( $step ) );
		if ( isset( $last['error'] ) ) {
			\WP_CLI::error( $last['error'] );
		}
		\WP_CLI::print_value( $last['report'], array( 'format' => 'yaml' ) );
		\WP_CLI::success(
			sprintf( 'Imported in %.1fs. ', microtime( true ) - $start )
			. ( $last['deactivated'] ? 'Turned off: ' . implode( ', ', $last['deactivated'] ) . '.' : "Turn off {$label} and its add-ons (or run with --deactivate), then check the site." )
		);
	}

	/**
	 * Imports an iCal (.ics) file once.
	 *
	 * Events are matched by UID, so importing the same file again updates them
	 * rather than adding copies. Past and private events are skipped.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the .ics file.
	 *
	 * [--category=<id>]
	 * : Event category id to put every event in.
	 *
	 * [--status=<status>]
	 * : Status of new events.
	 * ---
	 * default: publish
	 * options:
	 *   - publish
	 *   - draft
	 * ---
	 *
	 * [--post-type=<type>]
	 * : Event post type for new events.
	 *
	 * [--author=<id>]
	 * : Author of new events.
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae import-ics calendar.ics --category=12 --status=draft
	 *
	 * @subcommand import-ics
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function import_ics( array $args, array $assoc_args ): void {
		self::require_module( 'feeds' );
		$file = (string) $args[0];
		if ( ! is_readable( $file ) || filesize( $file ) > \Feriae\Modules\Feeds\Rest::MAX_FILE ) {
			\WP_CLI::error( 'The file can’t be read, or is larger than 5 MB.' );
		}
		$ics = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( ! \Feriae\Modules\Feeds\Parser::is_calendar( $ics ) ) {
			\WP_CLI::error( 'That file isn’t an iCal (.ics) calendar.' );
		}
		$options = \Feriae\Modules\Feeds\Feed::options(
			array(
				'category'    => $assoc_args['category'] ?? 0,
				'post_status' => $assoc_args['status'] ?? 'publish',
				'post_type'   => $assoc_args['post-type'] ?? '',
			)
		);
		$parser   = new \Feriae\Modules\Feeds\Parser();
		$importer = new \Feriae\Modules\Feeds\Importer( 0, $options['post_type'], $options['post_status'], $options['category'], absint( $assoc_args['author'] ?? get_current_user_id() ) );
		$report   = \Feriae\Modules\Feeds\Importer::report( array( 'skipped' => $parser->skipped ) + $importer->import( $parser->parse( $ics ), false ) );
		\WP_CLI::success( $report['message'] );
	}

	/**
	 * Syncs calendar feeds now (all of them, or the ones given).
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Feed ids. Default: every feed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp feriae sync-feeds
	 *     wp feriae sync-feeds 42
	 *
	 * @subcommand sync-feeds
	 *
	 * @param string[] $args Feed ids.
	 */
	public function sync_feeds( array $args ): void {
		self::require_module( 'feeds' );
		$feeds = $args
			? array_filter( array_map( static fn( $id ) => \Feriae\Modules\Feeds\Feed::get( (int) $id ), $args ) )
			: \Feriae\Modules\Feeds\Feed::all();
		if ( ! $feeds ) {
			\WP_CLI::error( 'No calendar feeds found. Add one under Events → Calendar import.' );
		}
		$failed = 0;
		foreach ( $feeds as $feed ) {
			$report = $feed->sync();
			$failed += $report['ok'] ? 0 : 1;
			\WP_CLI::log( sprintf( '%s (#%d): %s', $feed->name(), $feed->id(), $report['message'] ) );
		}
		if ( $failed ) {
			\WP_CLI::error( sprintf( '%d of %d feeds failed.', $failed, count( $feeds ) ) );
		}
		\WP_CLI::success( 'Synced.' );
	}

	private static function require_module( string $id ): void {
		if ( ! feriae()->modules()->is_enabled( $id ) ) {
			\WP_CLI::error( sprintf( 'Turn on the "%s" module first (Events → Settings → Modules).', feriae()->modules()->get( $id )?->label() ?? $id ) );
		}
	}
}
