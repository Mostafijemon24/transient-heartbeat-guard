=== Transient & Heartbeat Guard ===
Contributors: (add your WordPress.org username)
Tags: transients, heartbeat, database, cleanup, performance
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Preview and safely remove expired transients, inspect transient storage, and tune Heartbeat frequency per context.

== Description ==

Transient & Heartbeat Guard helps administrators keep transient storage tidy and control WordPress Heartbeat request frequency — without risky "delete everything" buttons.

* Bounded, read-only transient scanner with real progress and a filterable inventory.
* Cleanup preview, explicit confirmation, and batched deletion that only removes verified-expired transients. Expiry is re-checked atomically at delete time, so a transient renewed after the scan is never deleted.
* Non-expiring transients, malformed timeouts and expired entries that look like locks, queues or sessions are excluded.
* Orphaned timeout records are detected and removed.
* Heartbeat presets and per-context frequencies (dashboard, editor, frontend) using the documented `heartbeat_settings` filter. Heartbeat is never deregistered; the editor interval is capped so post locking keeps working.
* Sanitized activity log, live diagnostics and a downloadable sanitized report.
* No external services, tracking or accounts.

Reducing Heartbeat frequency is a configuration change. This plugin does not claim or measure performance improvements.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip via Plugins → Add New → Upload.
2. Activate the plugin.
3. Open T&H Guard → Transient Scanner and run a scan.

== Frequently Asked Questions ==

= Does it delete transients that have not expired? =

No. Bulk cleanup only deletes transients whose timeout is numeric and in the past at the moment of deletion. Valid transients and transients without an expiration are never bulk-deleted.

= I use Redis or Memcached. Does it work? =

With a persistent object cache WordPress stores transients in the cache, not the database. The scanner then only sees leftover database rows and says so. Cleanup removes database rows through the options API so caches stay consistent.

= Can I undo a cleanup? =

No. Deleted transient data cannot be restored; WordPress and plugins regenerate cache entries when needed. That is why the plugin previews and asks for confirmation first.

= Does disabling Heartbeat on the frontend break anything? =

The frontend "Disabled" option dequeues the script but never deregisters it, so any script that declares Heartbeat as a dependency still loads it.

== Screenshots ==

1. Overview
2. Transient Scanner inventory
3. Cleanup confirmation
4. Heartbeat Control

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
