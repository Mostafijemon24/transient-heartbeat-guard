# Transient & Heartbeat Guard

Local transient cleanup, database diagnostics and Heartbeat optimization for WordPress.

Transient & Heartbeat Guard inventories transient storage, previews exactly what would be removed, deletes **only verified-expired** transients (re-checking expiry at delete time), and lets administrators slow down the WordPress Heartbeat API per context without breaking autosave or post locking.

- No external services, no telemetry, no subscriptions.
- Never truncates tables, never deletes valid or non-expiring transients, never edits core, plugin or theme files.
- Configured Heartbeat frequency is presented as configuration, not as a measured speed improvement.

## Screens

| Screen | Purpose |
| --- | --- |
| Overview | Status tiles, database hygiene, active Heartbeat policy, attention items, recent activity |
| Transient Scanner | Bounded, read-only, resumable scan with real progress; filterable inventory; CSV export |
| Cleanup Center | Preview, explicit confirmation, batched deletion with progress/cancel, skipped/failed reasons, selected-entry cleanup |
| Heartbeat Control | Presets and per-context frequencies (dashboard, editor, frontend), validation, reset to WordPress default |
| Activity Logs | Sanitized history with severity filter and search |
| Settings | Master switch, notices, auto-scan, batch size, scan limit, uncertain-entry handling, retention, debug logging |
| Diagnostics | Live environment checks and a sanitized downloadable report |

## How cleanup decides what is safe

| Entry | Classification | Bulk cleanup |
| --- | --- | --- |
| Timeout row exists, numeric, in the past | Eligible (expired) | Deleted after atomic re-check |
| Timeout row exists, in the future | Preserved | Never |
| No timeout row (no expiration) | Uncertain | Never |
| Timeout not numeric | Uncertain | Never |
| Expired, key matches lock/queue/session patterns | Uncertain (protected) | Never (optional explicit selection) |
| Timeout row without value row, expired | Orphaned timeout | Deleted |

Details: [docs/TRANSIENT_MANAGEMENT.md](docs/TRANSIENT_MANAGEMENT.md). Heartbeat behavior: [docs/HEARTBEAT_POLICY.md](docs/HEARTBEAT_POLICY.md).

## Requirements

- WordPress 6.0+ (tested on 6.9.10)
- PHP 7.4+ (tested on 8.1)
- MySQL 5.7+/MariaDB 10.3+ (tested on MySQL 8.0)

## Installation

1. Build a zip with `composer build` (or copy the folder without dev files) and upload it via **Plugins → Add New → Upload**.
2. Activate. A **T&H Guard** menu appears for users with `manage_options`.
3. Run a scan from **Transient Scanner**, then review **Cleanup Center**.

## Development

```bash
composer install
# Tests need a MySQL database (defaults: root/root@127.0.0.1, database wp_tests).
docker run -d --name thg-db -p 3306:3306 -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wp_tests mysql:8.0
composer test        # PHPUnit against the real WordPress test library
composer lint        # PHPCS (WordPress Coding Standards + PHPCompatibilityWP)
composer build       # build/transient-heartbeat-guard-<version>.zip
```

Override DB settings with `WP_TESTS_DB_HOST`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD`, `WP_TESTS_DB_NAME`.

## Hooks

| Hook | Type | Purpose |
| --- | --- | --- |
| `thguard_required_capability` | filter | Capability required to use the plugin (default `manage_options`) |
| `thguard_protected_transient_patterns` | filter | Shell-wildcard key patterns excluded from bulk cleanup when expired |

## Documentation

See [`docs/`](docs/): blueprint and status, requirements, architecture, security, UX/UI spec, design system, component library, wireframes, transient management, Heartbeat policy, testing, compatibility and release checklist.

## Contributing & security

See [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities privately as described in [docs/SECURITY.md](docs/SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
