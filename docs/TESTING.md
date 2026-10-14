# Testing

## Automated

```bash
composer install
docker run -d --name thg-db -p 3306:3306 -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wp_tests mysql:8.0
vendor/bin/phpunit      # WordPress test library from wp-phpunit, core from roots/wordpress-no-content
vendor/bin/phpcs        # WPCS 3 + PHPCompatibilityWP (PHP 7.4+)
```

| File | Covers |
| --- | --- |
| `test-transient-scanner.php` | Classification, name parsing, logical counts, orphans, site transients, scope, page boundaries, row limit/partial, cancel, stale scan, outdated after cleanup, payloads never stored, disabled features |
| `test-transient-cleanup.php` | Only expired deleted, valid/no-expiry/protected/malformed preserved, cache consistency, orphans, scope, renewed-after-scan, atomic re-verification, batch boundaries, idempotency, lock, stale lock, cancel, selected mode, flag setting, invalid names, SQL-injection names, sanitized logs |
| `test-heartbeat-policy.php` | Default inactive, admin interval re-application script, presets, valid custom, invalid rejection, reset, per-context intervals, frontend dequeue (not deregister), management switches, editor ≤ post-lock window, corrupted stored policy |
| `test-settings-and-log.php` | Defaults, clamping, unknown keys, log sanitization/retention/cap/filters/debug, diagnostics report content, CSV safety, uninstall scope |
| `test-authorization.php` | Missing/invalid nonce, insufficient capability, unauthorized cleanup, missing confirmation, admin success, capability filter |

Last local run: 62 tests, 210 assertions, all passing — WordPress 6.9.10, PHP 8.1.2, MySQL 8.0.46. PHPCS: 0 errors, 0 warnings.

## Manual (browser) checklist

1. Fresh install: Overview shows the welcome state; Scanner/Cleanup show empty states.
2. Seed expired, valid, non-expiring, lock-like and orphan transients (see README dev notes); scan; verify counts and filters; export CSV.
3. Cleanup: confirm dialog (Esc/Cancel closes, focus trapped), progress, result card, skipped list, scan marked outdated, log entries.
4. Heartbeat: presets update selects, custom switch, editor ≥ 60 s warning, save, reset; check `heartbeatSettings.interval` in page source of an admin screen.
5. Settings: out-of-range numbers clamp with a warning notice; restore defaults.
6. Diagnostics: run checks, export report.

## Not covered

Multisite, persistent object cache (Redis/Memcached), admin-post handlers (manual only), PHP 7.4 locally (covered by the CI matrix).
