<p align="center">
  <img src=".github/assets/banner.svg" alt="Transient &amp; Heartbeat Guard — Local transient cleanup, database diagnostics and Heartbeat optimisation for WordPress." width="100%">
</p>

<h1 align="center">Transient &amp; Heartbeat Guard</h1>

<p align="center">
  <b>Local transient cleanup, database diagnostics and Heartbeat optimisation for WordPress.</b>
</p>

<p align="center">
  <a href="https://github.com/Mostafijemon24/transient-heartbeat-guard/actions/workflows/tests.yml"><img src="https://github.com/Mostafijemon24/transient-heartbeat-guard/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/version-1.0.0-0B63F6" alt="Version 1.0.0">
  <img src="https://img.shields.io/badge/WordPress-6.0%2B-21759B?logo=wordpress&logoColor=white" alt="Requires WordPress 6.0 or newer">
  <img src="https://img.shields.io/badge/tested%20up%20to-6.9-21759B" alt="Tested up to 6.9">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white" alt="Requires PHP 7.4 or newer">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-green" alt="GPL-2.0-or-later"></a>
</p>

<p align="center">
  <a href="#screens">Screens</a> ·
  <a href="#how-cleanup-decides-what-is-safe">Safety rules</a> ·
  <a href="#requirements">Requirements</a> ·
  <a href="#installation">Installation</a> ·
  <a href="#hooks">Hooks</a>
</p>

<p align="center">
  <img src=".github/assets/screenshot-overview.png" alt="T&H Guard overview: expired candidates, verified cleanup, Heartbeat policy, database hygiene and recent activity (interactive prototype)" width="100%">
</p>

---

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

---

<div align="center">

### Author

**Md Mostafijur Rahman (Mostafij Emon)**<br>
Lead Website Designer &amp; full-stack developer · Dhaka, Bangladesh

[![Portfolio](https://img.shields.io/badge/Portfolio-mostafijemon.com-0D152C?style=flat-square)](https://mostafijemon.com)
[![GitHub](https://img.shields.io/badge/GitHub-Mostafijemon24-181717?style=flat-square&logo=github)](https://github.com/Mostafijemon24)
[![Email](https://img.shields.io/badge/Email-hello%40mostafijemon.com-EA4335?style=flat-square&logo=gmail&logoColor=white)](mailto:hello@mostafijemon.com)

If this project is useful to you, please give it a ⭐. It helps other people find it.

</div>
