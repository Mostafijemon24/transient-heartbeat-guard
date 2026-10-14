# Project Blueprint & Implementation Status

Source of truth for scope and **actual** status. Update it whenever behavior changes.

## Product

Transient & Heartbeat Guard — local transient cleanup, database diagnostics and Heartbeat optimization for WordPress. Lightweight, no external services.

## Status legend

Verified = implemented and covered by automated tests or checked in a running site. Partial = implemented with known limits. Not implemented = out of scope for 1.0.0.

| Area | Status | Evidence |
| --- | --- | --- |
| Plugin bootstrap, activation/deactivation, uninstall | Verified | `tests/test-settings-and-log.php` (uninstall), manual activation on WP 6.9.10 |
| Seven admin screens | Verified | Rendered and exercised on a local WP 6.9.10 / PHP 8.1 site (screenshots in PR) |
| Bounded, resumable scanner | Verified | `tests/test-transient-scanner.php` |
| Classification rules (eligible / preserved / uncertain / orphan) | Verified | scanner + cleanup tests |
| Cleanup with atomic re-verification, batching, lock, cancel, stale-lock takeover | Verified | `tests/test-transient-cleanup.php` |
| Selected-entry cleanup | Verified | cleanup tests |
| Heartbeat policy (presets, custom, validation, reset, contexts, frontend dequeue) | Verified | `tests/test-heartbeat-policy.php` |
| Admin interval re-application (`wp.heartbeat.interval`) | Verified | Unit test for inline script; browser check of `wp.heartbeat.interval()` on Dashboard, Posts list and block editor |
| AJAX authorization (nonce, capability, confirmation) | Verified | `tests/test-authorization.php` |
| Admin-post handlers (settings, heartbeat, exports) | Partial | Exercised manually in the browser; no automated tests (they redirect/exit) |
| Activity log, retention, sanitization | Verified | `tests/test-settings-and-log.php` |
| Diagnostics + sanitized report | Verified | `tests/test-settings-and-log.php` |
| Multisite (network sitemeta site transients) | Partial | Implemented; not tested on a multisite install |
| Persistent object cache behavior | Partial | Detection + messaging implemented; not tested against Redis/Memcached |
| Translations | Verified | All strings wrapped; `languages/transient-heartbeat-guard.pot` generated with WP-CLI |
| WP-CLI commands | Not implemented | — |
| Automatic scheduled cleanup | Not implemented (by design) | Core already deletes expired transients daily |

## Next steps

1. Run the suite in CI on PHP 7.4/8.1/8.3 (workflow included) and on a multisite matrix.
2. Test against a Redis object cache.
3. Generate the POT file and screenshots for WordPress.org.
