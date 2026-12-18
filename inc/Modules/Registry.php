<?php
/**
 * Module registry.
 *
 * @package Feriae
 */

namespace Feriae\Modules;

use Feriae\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Discovers modules, resolves dependencies, runs installs, and boots enabled ones.
 */
final class Registry {

	private const VERSIONS_OPTION = 'feriae_module_versions';

	/** @var array<string, Module>|null */
	private ?array $modules = null;

	/** @var string[] */
	private array $booted = array();

	public function __construct( private Settings $settings ) {}

	/**
	 * @return array<string, Module> Keyed by id.
	 */
	public function all(): array {
		if ( null === $this->modules ) {
			$bundled = array( new ICal\Module(), new Recurrence\Module(), new Series\Module(), new Rsvp\Module(), new Tickets\Module(), new Feeds\Module() );

			/**
			 * Filters the available modules. Append your Module instance to add a feature
			 * that site owners can toggle in Events → Settings → Modules.
			 *
			 * @param Module[] $modules Modules.
			 */
			$modules = apply_filters( 'feriae/modules', $bundled );

			$this->modules = array();
			foreach ( $modules as $module ) {
				if ( $module instanceof Module ) {
					$this->modules[ $module->id() ] = $module;
				}
			}
		}
		return $this->modules;
	}

	public function get( string $id ): ?Module {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * @return string[] Ids of modules that booted this request.
	 */
	public function enabled_ids(): array {
		return $this->booted;
	}

	public function is_enabled( string $id ): bool {
		return in_array( $id, $this->booted, true );
	}

	/**
	 * Adds every transitive requirement of the given ids and drops unknown ids.
	 *
	 * @param string[] $ids Requested module ids.
	 * @return string[]
	 */
	public function resolve( array $ids ): array {
		$all      = $this->all();
		$resolved = array();
		$queue    = array_values( $ids );
		while ( $queue ) {
			$id = array_shift( $queue );
			if ( isset( $all[ $id ] ) && ! in_array( $id, $resolved, true ) ) {
				$resolved[] = $id;
				array_push( $queue, ...$all[ $id ]->requires() );
			}
		}
		return $resolved;
	}

	/**
	 * Cron hooks of the given modules, or of every module.
	 *
	 * @param string[]|null $ids Module ids; null for all.
	 * @return string[]
	 */
	public function cron_hooks( ?array $ids = null ): array {
		$hooks = array();
		foreach ( $this->all() as $id => $module ) {
			if ( $module instanceof AbstractModule && ( null === $ids || in_array( $id, $ids, true ) ) ) {
				array_push( $hooks, ...$module->cron_hooks() );
			}
		}
		return array_values( array_unique( $hooks ) );
	}

	/**
	 * Clears the cron events of modules that are switched off, keeping any hook
	 * an enabled module shares (RSVP and Tickets share the waitlist sweep).
	 * Checked on every boot rather than when the setting is saved, so a module
	 * turned off any way (settings screen, WP-CLI, a restored database) stops
	 * running its jobs. wp_unschedule_hook() reads the autoloaded cron option
	 * and writes only when it removes something, so this costs no queries.
	 */
	public function unschedule_disabled(): void {
		$off = array_diff( $this->cron_hooks( array_diff( array_keys( $this->all() ), $this->booted ) ), $this->cron_hooks( $this->booted ) );
		foreach ( $off as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	public function boot(): void {
		// Third-party modules may be registered by plugins that load after us.
		add_action( 'plugins_loaded', array( $this, 'boot_enabled' ), 20 );
	}

	public function boot_enabled(): void {
		$versions = get_option( self::VERSIONS_OPTION, array() );
		$versions = is_array( $versions ) ? $versions : array();
		$changed  = false;

		foreach ( $this->resolve( $this->settings->enabled_modules() ) as $id ) {
			$module = $this->get( $id );
			if ( ( $versions[ $id ] ?? null ) !== $module->version() ) {
				$module->install();
				$versions[ $id ] = $module->version();
				$changed         = true;
			}
			$module->boot();
			$this->booted[] = $id;
		}

		if ( $changed ) {
			update_option( self::VERSIONS_OPTION, $versions );
		}

		$this->unschedule_disabled();

		/**
		 * Fires after enabled modules have booted.
		 *
		 * @param string[] $booted Booted module ids.
		 */
		do_action( 'feriae/modules_booted', $this->booted );
	}
}
