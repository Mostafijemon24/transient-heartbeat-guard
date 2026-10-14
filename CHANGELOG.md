# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.0.0] - Unreleased

### Added
- Seven admin screens: Overview, Transient Scanner, Cleanup Center, Heartbeat Control, Activity Logs, Settings, Diagnostics.
- Bounded, resumable, read-only transient scanner (options table; network sitemeta on multisite for network admins).
- Expired-transient cleanup with atomic expiry re-verification, batching, single-job locking, cancellation, stale-lock recovery and selected-entry mode.
- Orphaned timeout detection and removal.
- Heartbeat presets and per-context intervals via `heartbeat_settings` and `wp.heartbeat.interval()`.
- Sanitized activity log with retention, diagnostics checks and sanitized report export, CSV export of scan inventory.
- PHPUnit suite against the WordPress test library, PHPCS (WPCS 3), GitHub Actions CI.
