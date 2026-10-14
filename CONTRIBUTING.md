# Contributing

1. Fork and create a feature branch.
2. `composer install`, start a MySQL instance (see README) and run `composer test` and `composer lint`. Both must pass.
3. Keep changes focused. Follow WordPress Coding Standards, prefix globals with `thguard_`/`THGUARD_`, and make every user-facing string translatable with the `transient-heartbeat-guard` text domain.
4. Any change that deletes data must keep the safety rules in `docs/TRANSIENT_MANAGEMENT.md` and come with tests.
5. Update `CHANGELOG.md` and the relevant document in `docs/`.

Security issues: do not open a public issue — see `docs/SECURITY.md`.
