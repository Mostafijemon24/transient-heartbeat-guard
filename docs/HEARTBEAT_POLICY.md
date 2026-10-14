# Heartbeat Policy

## Background

Heartbeat (`wp-includes/js/heartbeat.js`) sends periodic `admin-ajax.php` requests. Core default interval is 60 s; the classic editor raises it to 10 s for post-lock dialogs and core temporarily switches to 5 s ("fast") after certain events. Post locks expire after 150 s without a Heartbeat tick.

## Contexts

| Context | Detection | Allowed values |
| --- | --- | --- |
| Dashboard / admin | `is_admin()` and not an editor screen | 15, 30, 60, 120, 300 s |
| Post & page editor | `$pagenow` is `post.php` / `post-new.php`, or the screen is a block editor | 15, 30, 60, 120 s (≤ 120 keeps post locks alive) |
| Frontend | `! is_admin()` | 15, 30, 60, 120, 300 s or Disabled |

Presets: WordPress default (no changes), Conservative (60/30/off), Balanced (120/30/off), Aggressive (300/60/off). Editing any frequency switches to Custom. Invalid input is **rejected** (nothing is saved), not silently adjusted.

## Integration points

- `heartbeat_settings` filter, priority 20: sets `interval` for the current context.
- Admin screens (dashboard and editor contexts): an inline script on `heartbeat` calls `wp.heartbeat.interval( N )` after `window.load`. This is needed because core scripts set 10 s on DOM ready on some screens — `post.js` (post-lock dialogs in the editor) and `inline-edit-post.js` (lock indicators on post lists). With a policy active, lock indicators on lists and post-lock takeover notices therefore update at the configured interval instead of every 10 s. Post locks stay valid because the editor value is capped at 120 s (< 150 s lock expiry). Core's temporary fast mode still works.
- Frontend "Disabled": `wp_dequeue_script( 'heartbeat' )` at priority 9999. Never deregistered, so scripts that depend on Heartbeat still load it.

## When the policy applies

Only when Settings → Enable plugin features, Settings → Manage Heartbeat policy, and the policy's Enabled switch are all on and the preset is not "WordPress default". Reset restores the default policy (inactive).

## What it does not claim

Fewer requests per minute is a configuration fact. Server load or speed improvement is not measured by this plugin and is not displayed.

## Conflicts

Diagnostics counts other `heartbeat_settings` callbacks (excluding core) and warns when another plugin may also control Heartbeat.
