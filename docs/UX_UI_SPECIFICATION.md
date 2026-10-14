# UX / UI Specification

## Navigation

Top-level **T&H Guard** menu (shield icon) with seven submenu screens. Cleanup Center shows a count badge when the latest non-outdated scan has candidates. Every screen has a breadcrumb, title and one-line subtitle.

## States

| Screen | Fresh install | Populated | Busy | Error |
| --- | --- | --- | --- | --- |
| Overview | Welcome card, "—" metrics | Metrics, attention items, activity | — | Attention items for failed/cancelled/partial scans and interrupted cleanups |
| Scanner | Empty state | Counters, inventory, filters | Progress bar with rows scanned, Cancel | Inline error notice; failed/cancelled/partial callouts |
| Cleanup | Empty state + Scan button | Preview tiles, candidates, actions | Progress with batch counters, Cancel (resumes after reload) | Lock conflict / lost lock messages; failed items listed |
| Heartbeat | Defaults (inactive) | Active policy | — | Invalid policy rejected with notice |
| Logs | "No activity" | Table | — | "No events match" |
| Settings | Defaults | Saved values | — | Adjusted-values warning |
| Diagnostics | Live checks | Live checks | — | Warning/failed badges |

## Destructive actions

Only cleanup deletes data. It requires a scan preview, a confirmation dialog stating counts and irreversibility, and a server-side `confirm` flag. Resets (Heartbeat, Settings) are reversible and use a native confirm.

## Accessibility

Labels on every control, `aria-describedby` hints in Settings, `role=progressbar` with live values, `role=status` live region announcements, modal focus trap/Escape/focus return, `aria-pressed` on presets, `aria-current` on tabs and pagination, text on all status badges, keyboard-operable toggles with visible focus.

## Honesty rules

- "~" and "approximate" on byte estimates; counts from a partial scan are labeled lower bounds.
- Heartbeat screen states that frequency is configuration, not measured performance.
- Object-cache limitations shown on Scanner, Overview and Diagnostics.
