---
title: Writing a module
description: Add a feature that site owners can switch on and off under Events → Settings → Modules.
sidebar:
  order: 4
---

A module is a feature that site owners switch on and off under **Events → Settings → Modules**. Feriae's own recurrence, series, RSVP, tickets, iCal export, and calendar import features are modules, built on the same contract an add-on uses. Core never references a module class, and a module that is switched off registers no hooks.

## The contract

Every module implements `Feriae\Modules\Module`:

```php
interface Module {
	public function id(): string;          // Unique, stable id, e.g. "acme-zoom"
	public function label(): string;
	public function description(): string;
	public function requires(): array;     // Ids of modules this one needs
	public function boot(): void;          // Registers hooks; called only when enabled
	public function install(): void;       // Creates or upgrades storage
	public function version(): string;     // Bump to run install() again
}
```

Extend `Feriae\Modules\AbstractModule` instead of implementing the interface directly. It supplies defaults for the optional methods (`requires()` returns no dependencies, `install()` does nothing, `version()` returns `'1'`), so new optional methods added later won't break your class.

## A minimal module

```php
use Feriae\Modules\AbstractModule;

final class Acme_Zoom_Module extends AbstractModule {

	public function id(): string {
		return 'acme-zoom';
	}

	public function label(): string {
		return __( 'Zoom links', 'acme' );
	}

	public function description(): string {
		return __( 'Adds a Zoom meeting link to event pages.', 'acme' );
	}

	public function requires(): array {
		return array( 'recurrence' ); // Optional.
	}

	public function boot(): void {
		add_filter( 'feriae/meta_fields', array( $this, 'meta_fields' ), 10, 2 );
		add_filter( 'feriae/event_details/rows', array( $this, 'row' ), 10, 3 );
	}

	public function meta_fields( array $fields, string $post_type ): array {
		if ( in_array( $post_type, feriae_event_post_types(), true ) ) {
			$fields['_acme_zoom_url'] = array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'esc_url_raw',
			);
		}
		return $fields;
	}

	public function row( array $rows, $event, $occurrence ): array {
		$url = get_post_meta( $event->id(), '_acme_zoom_url', true );
		if ( $url ) {
			$rows['zoom'] = array(
				'label' => __( 'Online', 'acme' ),
				'html'  => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Join on Zoom', 'acme' ) ),
			);
		}
		return $rows;
	}
}
```

For a complete, tested add-on to copy, see the [sample add-on](/Feriae/docs/developers/sample-plugin/).

## Registering it

Append an instance to the `feriae/modules` filter:

```php
add_filter( 'feriae/modules', function ( array $modules ) {
	// Load the class here: AbstractModule only exists when Feriae is active.
	require_once __DIR__ . '/class-acme-zoom-module.php';
	$modules[] = new Acme_Zoom_Module();
	return $modules;
} );
```

The module now appears in the module settings with its label and description. The registry ignores anything in the filtered list that doesn't implement `Module`, and keys modules by `id()`, so a second module with the same ID replaces the first.

## How modules boot

- Enabled module IDs are stored in the `feriae_modules` option.
- The registry boots enabled modules on `plugins_loaded` at priority 20, so an add-on that loads after Feriae can still register through the filter.
- Dependencies are resolved transitively. If your module lists `recurrence` in `requires()`, enabling yours boots recurrence too. Unknown IDs are dropped.
- Before `boot()`, the registry compares `version()` with the version stored in the `feriae_module_versions` option. When they differ (including the first time a module is enabled), it calls `install()` and stores the new version. Bump `version()` whenever your schema changes, and keep `install()` safe to run again, for example with `dbDelta()`.
- After all enabled modules have booted, `feriae/modules_booted` fires with their IDs.

To check from elsewhere whether a module is running, call `feriae_is_module_enabled( 'acme-zoom' )` after `plugins_loaded` priority 20. The block editor gets the enabled IDs in `window.feriae.modules`, which is how Feriae's own editor panels decide what to show.

## Useful hooks for modules

Most modules combine a few of these:

- `feriae/meta_fields` to register event meta with REST exposure and sanitising
- `feriae/event_details/rows`, `feriae/event_details/sections`, and `feriae/calendar_entry/links` to show things on event pages, in the popup, and in calendar feeds
- `feriae/occurrences/generate` to change which dates an event has
- `feriae/calendar/views` to add a calendar view
- `feriae/admin/screens` to load the admin app on your own screen

Editor controls go into the event, venue, and organizer panels through SlotFill; see [Abilities and bindings](/Feriae/docs/developers/abilities-and-bindings/#editor-slotfills). The full hook list is on [Hooks](/Feriae/docs/developers/hooks/).

## Cleaning up

Two optional `AbstractModule` methods keep a site clean:

- `cron_hooks()` returns the WP-Cron hooks your module schedules. Feriae clears them when the module is switched off and when Feriae is deactivated or deleted, so schedule them in `boot()` whenever `wp_next_scheduled()` finds none.
- `remove_data()` runs when a site owner deletes Feriae with the "Remove all data on uninstall" setting on, whether or not your module is switched on. Drop your tables, options, and meta there. Feriae is not booted during uninstall, so hooks added in `boot()` never run then; on multisite it runs once per site that chose to remove its data.

The `feriae/uninstall` action also fires at that point, for code that isn't a module.
