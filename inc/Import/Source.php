<?php
/**
 * An events plugin Feriae can import from.
 *
 * @package Feriae
 */

namespace Feriae\Import;

/**
 * What the import screen, the setup wizard, and WP-CLI need from an
 * importer: whether the site has its data, a preview, the import itself,
 * a check, and an undo. Imports convert in place and can run again.
 */
interface Source {

	/** Short id, used in URLs and options ("tec", "ee"). */
	public static function id(): string;

	/** The plugin's name, without querying anything (shown on every admin screen). */
	public static function name(): string;

	/** The plugin's name and edition as this site has it, for the import screen. */
	public static function label(): string;

	/** Whether the site has data from this plugin to import. */
	public static function detected(): bool;

	/** Events still in the plugin's own post type. */
	public static function remaining(): int;

	/** Whether an active plugin's folder belongs to this plugin or its add-ons. */
	public static function owns_plugin( string $dir ): bool;

	/**
	 * @param callable(string): void|null $log Receives each step's name.
	 */
	public function __construct( ?callable $log = null );

	/** @return array<string, mixed> What would be imported; ['error' => …] if nothing can be. */
	public function preview(): array;

	/** @return array<string, mixed> The import's report; ['error' => …] on failure. */
	public function run(): array;

	/** @return array<string, mixed> The plugin's data compared with Feriae's. */
	public function verify(): array;

	/** @return array<string, int> What was switched back or removed. */
	public function rollback(): array;
}
