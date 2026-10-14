# Architecture

```
transient-heartbeat-guard.php      Bootstrap: constants, autoloader, activation hooks, Plugin::instance()
uninstall.php                      Deletes only thguard_* options and the cron hook
includes/
  class-autoloader.php             Namespace TransientHeartbeatGuard → includes/ and admin/ (class-*.php)
  class-plugin.php                 Hook wiring
  class-activator.php / class-deactivator.php
  class-settings.php               thguard_settings: defaults, sanitize (clamp + report), save/reset
  class-capabilities.php           manage_options (filterable), network capability for sitemeta
  class-transient-repository.php   ALL SQL. Prepared, bounded queries on options / sitemeta
  class-transient-classifier.php   Pure classification rules, protected patterns, ownership hints
  class-transient-scanner.php      Resumable scan state machine (thguard_scan option)
  class-cleanup-manager.php        Job state, lock, batching, cancel, reporting (thguard_cleanup_job)
  class-cleanup-worker.php         Deletes validated pairs with atomic re-verification
  class-heartbeat-policy.php       thguard_heartbeat: presets, validation, hooks
  class-activity-log.php           thguard_activity_log: bounded, sanitized entries
  class-diagnostics.php            Live checks + sanitized text report
admin/
  class-admin.php                  Menu, conditional assets, Dashboard notice
  class-admin-actions.php          AJAX (scan/cleanup steps) + admin-post (settings, heartbeat, exports)
  class-admin-pages.php            Routes to views, formatting helpers
  views/*.php                      One template per screen + header + modal
  css/admin.css, js/admin.js       No build step; vanilla JS, wp-i18n for strings
```

## Data storage

All state lives in non-autoloaded options — no custom tables, no migrations.

| Option | Contents |
| --- | --- |
| `thguard_settings` | General settings |
| `thguard_heartbeat` | Heartbeat policy |
| `thguard_scan` | Last/current scan: status, cursor, counts, ≤ 1,000 compact records (names, sizes, expiry — never payloads) |
| `thguard_cleanup_job` | Last/current job: cursor, counters, ≤ 100 skipped and failed items |
| `thguard_cleanup_lock` | `{id, expires}`; created with `add_option()` (atomic via unique `option_name`) |
| `thguard_activity_log` | ≤ 500 entries, pruned by retention |

## Request flow

Scan: `thguard_scan_start` → repeated `thguard_scan_step` (one page of ≤ 500 rows each) → page reload renders results. Cleanup: modal confirmation → `thguard_cleanup_start` (`confirm=1`) → repeated `thguard_cleanup_step` (one batch each, lock refreshed) → reload. Progress shown in the UI is computed from real counters.

## Hooks used

`heartbeat_settings` (priority 20), `admin_enqueue_scripts`, `wp_enqueue_scripts` (9999, dequeue only), `admin_menu`, `admin_notices`, `wp_ajax_*`, `admin_post_*`, `thguard_daily_maintenance` (log pruning).
