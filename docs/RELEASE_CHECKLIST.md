# Release Checklist

- [ ] `vendor/bin/phpunit` passes locally and in CI (PHP 7.4 / 8.1 / 8.3).
- [ ] `vendor/bin/phpcs` reports 0 errors.
- [ ] Version bumped in `transient-heartbeat-guard.php` (header + `THGUARD_VERSION`), `readme.txt` (Stable tag), `CHANGELOG.md`.
- [ ] `Tested up to` in `readme.txt` matches the latest tested WordPress.
- [ ] POT regenerated: `wp i18n make-pot . languages/transient-heartbeat-guard.pot --exclude=vendor,tests,build`.
- [ ] `composer build`; unzip and confirm no `vendor/`, `tests/`, `docs/`, dotfiles.
- [ ] Install the zip on a clean site: activate, scan, cleanup, heartbeat save/reset, deactivate, uninstall (only `thguard_*` options removed).
- [ ] Run the Plugin Check plugin (`wp plugin check transient-heartbeat-guard`) and resolve findings.
- [ ] `docs/PROJECT_BLUEPRINT.md` status table reflects reality.

## WordPress.org submission (separate step)

- [ ] Add Contributors username and real Plugin URI/Author in the header and `readme.txt`.
- [ ] Add screenshots `assets/screenshot-1.png …` matching the readme list.
- [ ] Submit at https://wordpress.org/plugins/developers/add/ — not submitted yet.
