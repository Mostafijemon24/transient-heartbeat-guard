# Component Library

All classes are prefixed `thg-` and live in `admin/css/admin.css`.

| Component | Markup | Notes |
| --- | --- | --- |
| Card | `.thg-card > .thg-card__head + .thg-card__body + .thg-card__foot` | Header holds an `h2` and optional action |
| Metric tile | `.thg-metrics > .thg-metric > __label, __value, __sub` | 4-up grid |
| Stats grid | `.thg-stats > .thg-stat` | Dense 4-column counters |
| Key/value list | `dl.thg-kv > div > dt + dd` | |
| Badge | `.thg-badge.thg-badge--{eligible,preserved,uncertain,success,warning,error,info,passed,failed,na}` | Always contains text |
| Callout | `.thg-callout.thg-callout--{info,warning,error}` | Inline guidance; WP `.notice` for redirect results |
| Table | `.thg-table-wrap > table.thg-table` | Horizontal scroll on small screens, `.thg-num` right-aligned |
| Tabs | `nav.thg-tabs > a.thg-tab.is-active` | Server-side filters, `aria-current` |
| Pagination | `.thg-pagination > a.thg-page.is-current` | |
| Progress | `.thg-progress-wrap > .thg-progress[role=progressbar] > .thg-progress__bar` | `aria-valuenow` updated from real counters |
| Toggle | `label.thg-toggle > input[type=checkbox] + .thg-toggle__track` | Native checkbox, visible focus ring |
| Segmented control | `.thg-segmented > button.thg-segment[aria-pressed]` | Heartbeat presets |
| Modal | `#thg-modal [role=alertdialog]` | Focus trap, Esc closes, focus returns to trigger |
| Empty state | `.thg-card.thg-empty` | Icon, title, explanation, one action |
| Live region | `.thg-live[role=status]` | Announces scan/cleanup progress |
