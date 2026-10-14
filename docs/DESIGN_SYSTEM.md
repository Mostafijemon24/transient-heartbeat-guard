# Design System

WordPress-native and minimal: it should look like part of wp-admin, not a separate app.

## Tokens

| Token | Value | Use |
| --- | --- | --- |
| Text | `#1d2327` | Body |
| Muted text | `#646970` / `#50575e` | Hints, labels |
| Accent | `#2271b1` (hover `#135e96`) | Primary buttons, active tabs, toggles |
| Border | `#dcdcde`, dividers `#f0f0f1` | Cards, tables |
| Success | `#008a20` text, `#edfaef` bg | Eligible, passed |
| Warning | `#996800` text, `#fcf9e8` bg, `#dba617` border | Uncertain, warnings |
| Danger | `#d63638` | Destructive buttons, expired |
| Radius | 4 px cards, 3 px controls, 9 px badges | |
| Type | WordPress admin system stack, 13 px base; 23 px page title; 26 px metric values | |
| Spacing | 4 / 8 / 12 / 16 / 20 px | |

## Principles

- Status is never conveyed by color alone: badges always carry text.
- One primary action per area; destructive actions use the red primary button and always open a confirmation dialog.
- Numbers shown are measured; approximations are prefixed with `~` and labeled "approximate".
- No gradients, decorative charts or oversized cards.
- Responsive breakpoints at 1100 px (4→2 columns) and 600 px (single column). Motion respects `prefers-reduced-motion`.
