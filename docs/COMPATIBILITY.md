# Compatibility

| Component | Supported | Actually tested |
| --- | --- | --- |
| WordPress | 6.0+ | 6.9.10 |
| PHP | 7.4+ | 8.1.2 (CI matrix: 7.4, 8.1, 8.3) |
| Database | MySQL 5.7+, MariaDB 10.3+ (needs `REGEXP` and `CAST … AS UNSIGNED`) | MySQL 8.0.46 |
| Multisite | Per-site options transients; network site transients for network admins on the main site | Not tested |
| Object cache | Detected; DB-only inventory with warning | Not tested with Redis/Memcached |

## Known risks

- Plugins that read an expired transient's raw value directly from the database (bypassing the API) could be affected by cleanup. Mitigation: protected patterns and the `thguard_protected_transient_patterns` filter.
- Other Heartbeat plugins also filtering `heartbeat_settings` may override or be overridden (this plugin uses priority 20). Diagnostics warns about extra callbacks.
- Very large options tables: scanning is bounded by the row limit; counts are lower bounds when partial.
- Core's daily `delete_expired_transients` event removes many expired pairs on its own; the plugin's value is preview, visibility, orphan and protected-entry handling, and control over timing.
