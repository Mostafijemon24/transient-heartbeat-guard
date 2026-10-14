# Wireframes

```
OVERVIEW
[breadcrumb] Transient & Heartbeat Guard / subtitle
[Scan transients] [Configure Heartbeat] [Open Cleanup Center]
[Expired candidates][Verified for cleanup][Heartbeat policy][Object cache]
[ Database hygiene (kv + Review →) ][ Heartbeat policy (kv + Adjust / Reset) ]
[ Attention required (list)        ][ Recent activity (list + View all)    ]

TRANSIENT SCANNER
[ Transient scan: description | Scope ▾ | Start/Re-scan | Cancel ]
[ progress bar (while scanning) ]
(status badge) scanned at · duration · scope      [callouts: partial / outdated / network]
[ 8 counters grid ]
[ object-cache callout ]
[ Inventory  (Export CSV) | tabs: All · Eligible · Preserved · Uncertain ]
[ table: key | type | expiration | size | owner hint | eligibility + reason ]
[ footer: showing n of N · pagination ]          [Preview cleanup (N eligible) →]

CLEANUP CENTER
[ progress card (while running) + Cancel ]
[ last result card: counts, skipped/failed details, Re-scan, View in logs ]
[Verified][Excluded][Rows affected][Storage freed]
[ destructive-action callout ]
[ candidates table with checkboxes ]  [Clean selected…] [Clean N expired transients…]
[ excluded: possible operational use (optional selection) ]
 → modal: Confirm transient cleanup [Cancel] [Delete expired transients]

HEARTBEAT CONTROL
[ info callout: configuration, not measured speed ]
[ Policy configuration: Enabled toggle | presets | 3 context selects | editor warning | Save / Reset ]  [ Active policy kv ]

ACTIVITY LOGS     [ severity ▾ | search | Filter ]  table time/event/severity/message, pagination
SETTINGS          4 cards (General, Transient Cleanup, Heartbeat, Diagnostics) · Save / Restore defaults
DIAGNOSTICS       [Run checks] [Export sanitized report] n of N passed · list of checks with status badges
```
