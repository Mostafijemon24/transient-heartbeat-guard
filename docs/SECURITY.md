# Security

## Reporting a vulnerability

Please report privately through GitHub Security Advisories ("Report a vulnerability" on the repository's Security tab). Do not open public issues for security problems. We aim to acknowledge reports within 5 business days.

## Controls

| Threat | Control |
| --- | --- |
| Unauthorized actions | Every AJAX and admin-post handler checks `current_user_can( thguard_required_capability )` (default `manage_options`). Network site transients additionally require `manage_network_options` on the main site. |
| CSRF | AJAX: `check_ajax_referer( 'thguard_ajax' )`. Forms: `wp_nonce_field()` + `check_admin_referer()` per action. |
| Accidental destruction | Cleanup start requires `confirm=1`, sent only from the confirmation dialog. Bulk mode can only target expired rows; deletion is conditional on expiry at delete time. |
| SQL injection | All dynamic SQL uses `$wpdb->prepare()`. Table/column names come from `$wpdb` and fixed strings. Selected names are validated (transient value prefix, ≤ 191 chars, no control chars, ≤ 500 items). |
| XSS | All output escaped (`esc_html`, `esc_attr`, `esc_url`); JS writes text with `textContent`. |
| Data exposure | Payloads are never read or stored; logs strip HTML/control chars and contain counts only; diagnostics report contains versions, settings and counts — no names, paths or URLs. |
| CSV injection | Cells starting with `= + - @` are prefixed with `'`. |
| Concurrency | Single-job lock via atomic `add_option()`, 5-minute TTL refreshed per batch, stale-lock takeover marks the old job interrupted. |
| Resource exhaustion | Scan pages ≤ 500 rows, row limit ≤ 50,000, batch ≤ 1,000, bounded stored records and logs. |
