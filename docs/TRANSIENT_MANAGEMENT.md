# Transient Management

## Storage model

| Location | Value row | Timeout row |
| --- | --- | --- |
| Options table (all sites) | `_transient_{key}` | `_transient_timeout_{key}` |
| Options table (single site) | `_site_transient_{key}` | `_site_transient_timeout_{key}` |
| Sitemeta (multisite network) | `_site_transient_{key}` (meta_key) | `_site_transient_timeout_{key}` |

A logical transient is one value row. Timeout rows are metadata and never counted as transients. A transient set without expiration has no timeout row and never expires.

## Scan

- Selects only `id`, `name` and `LENGTH(value)` — payloads are never read into PHP.
- Paged by primary-key cursor, 500 rows per request, stops at the configured row limit (default 5,000) → **Partial results** when reached.
- For each page, timeout values for the page's value rows are fetched in one `IN (...)` query; orphan detection uses one more.
- Network sitemeta is scanned only for users with `manage_network_options` on the main site.
- With a persistent object cache, WordPress stores transients in the cache; the scan then shows only leftover rows and says so.
- States: Not scanned, Scanning, Completed, Partial results, Failed (DB error or abandoned > 2 min), Cancelled, Results outdated (> 24 h or a cleanup removed rows since).

## Classification

| Condition | Result |
| --- | --- |
| Timeout numeric and `< now` | Eligible |
| Timeout numeric and `>= now` | Preserved |
| No timeout row | Uncertain — no expiration |
| Timeout not `^\d{1,20}$` | Uncertain — malformed |
| Expired and key matches a protected pattern | Uncertain — possible operational use |
| Timeout row without value row | Orphan (eligible if expired) |

Default protected patterns: `doing_cron`, `*lock*`, `*_queue*`, `*session*`, `*_sync_*`, `*mutex*`, `*semaphore*` (filter `thguard_protected_transient_patterns`). These are heuristics; expired coordination entries are kept to avoid interfering with plugins that read expiry themselves.

Ownership hints ("Core · feeds", "WooCommerce", …) come from key prefixes and are informational only.

### Why expiry alone is sufficient for ordinary entries

WordPress itself treats expired transients as deletable: `get_transient()` deletes an expired value on read and core's daily `delete_expired_transients` event removes expired pairs. This plugin applies the same rule, adds preview/confirmation, covers orphans and site transients, and still excludes protected patterns.

## Cleanup

1. Select expired timeout rows by cursor: `name LIKE '_transient_timeout_%' AND value REGEXP '^[0-9]{1,20}$' AND CAST(value AS UNSIGNED) < now`, `LIMIT batch_size`.
2. Skip protected keys (recorded with reason).
3. For each pair, delete the timeout row with a **conditional** `DELETE … WHERE name = %s AND <still numeric and expired>`. If 0 rows match, the transient was renewed (skipped: *renewed*) or already gone.
4. Only then delete the value row with `delete_option()` / `delete_network_option()` so object and alloptions caches stay consistent. If the value row survives, it is reported as failed.
5. Counters, bytes freed and bounded skipped/failed lists are saved after every batch.

Guarantees: no TRUNCATE, no deletion of valid or non-expiring transients, no deletion of non-transient options, single job at a time, cancel at batch boundaries, idempotent retry. Deleted cache data cannot be restored — there is no rollback, and the UI says so.

Selected mode deletes explicitly chosen value rows (≤ 500) after the same re-checks. Protected entries can be selected only when "Uncertain-entry handling" is set to "Flag for manual review".
