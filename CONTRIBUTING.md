# Contributing

## Reporting issues

Please include:

- Moodle version, DB engine, plugin version
- Sanitized SQL output of the problematic state (no real user emails)
- Audit log batch ID if a fix produced unexpected results

## Pull requests

- Open an issue first for non-trivial changes
- Match the existing code style (4-space indent, snake_case)
- All write operations must go through the audit log
- Add language strings in both `lang/en/` and `lang/fr/`
- Update `CHANGELOG.md`

## Adding a new detection type

1. Add `detect_typeN()` to `classes/inconsistency_detector.php`
2. Add `apply_typeN()` and `build_diff_typeN()` to `classes/completion_fixer.php`
3. Update the routers in `detect()` and `apply()`
4. Update `index.php` and `apply.php` to handle the new pairkey format

## License

By contributing, you agree your contribution is GNU GPL v3 or later.
