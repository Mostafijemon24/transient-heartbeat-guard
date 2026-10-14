# Product Requirements

## Problem

Transient rows accumulate in `wp_options` (expired entries that were never read again, orphaned timeout rows, entries left behind after enabling an object cache). Heartbeat polls `admin-ajax.php` every 15–60 seconds per open admin tab. Existing tools often offer blunt "delete all transients" or "disable Heartbeat" switches that can break caching, autosave or post locking.

## Users

Site administrators and agencies maintaining WordPress sites; developers who want visibility into transient storage.

## Goals

1. Show what transient storage contains, measured — not estimated beyond what the database reports.
2. Remove only data that is provably expired, after preview and explicit confirmation.
3. Let administrators reduce Heartbeat frequency per context while keeping core editor features working.
4. Be honest: no fabricated metrics, no performance claims.

## Non-goals

Generic database optimization (revisions, OPTIMIZE TABLE, autoload tuning), deleting non-expired cache, disabling Heartbeat in the editor, external reporting.

## Functional requirements

| ID | Requirement | Implemented in |
| --- | --- | --- |
| T1 | Scan transient rows in bounded pages with a configurable row limit | `Transient_Scanner`, `Transient_Repository::fetch_page()` |
| T2 | Classify logical transients; never count timeout rows as transients | `Transient_Classifier`, scanner |
| T3 | Scan states: not scanned, scanning, completed, partial, failed, cancelled, outdated | `Transient_Scanner::status()` |
| T4 | Preview candidates with counts, rows affected, approximate bytes | Cleanup Center |
| T5 | Explicit confirmation before deletion | modal + `confirm=1` server check |
| T6 | Re-verify expiry at deletion time | `Transient_Repository::delete_timeout_if_expired()` |
| T7 | Batches, single-job lock, cancel, safe retry, partial-failure reporting | `Cleanup_Manager` |
| T8 | Uncertain entries excluded; skipped/failed lists with reasons | manager + Cleanup Center |
| T9 | Object-cache awareness | scanner warnings, diagnostics |
| H1 | Presets + per-context intervals with validation | `Heartbeat_Policy::validate()` |
| H2 | Preserve autosave/post locking (editor ≤ 120 s; never deregister) | `Heartbeat_Policy` |
| H3 | Reset to WordPress default | `Heartbeat_Policy::reset()` |
| G1 | Sanitized activity log with retention | `Activity_Log` |
| G2 | Diagnostics and sanitized report | `Diagnostics` |
| G3 | Capability + nonce on every action | `Admin_Actions` |
