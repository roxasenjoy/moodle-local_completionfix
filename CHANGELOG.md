# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] — 2026-04-26

### Fixed
- **Type 1 cascade fix.** When `course_completions` row was missing, the
  previous version only set `completionstate = 2` and flagged `reaggregate`,
  expecting the cron to cascade. The cron does not create `course_completions`
  rows from scratch, so courses stayed un-validated. The fix now writes
  `crit_compl.timecompleted` and creates/updates `course_completions.timecompleted`
  directly. Course validation is immediate, no cron wait.

## [1.0.0] — 2026-04-26

### Added
- Initial release.
- Detection of two course completion inconsistency patterns (Type 1: pass-grade
  quiz misset, Type 2: orphan validated criteria).
- Admin UI under **Site administration → Reports → Completion Fix** with
  filters (course/user/cmid/limit), CSV export, and `Scan → Simulate → Apply`
  workflow enforced via session token.
- Two Web Services functions: `local_completionfix_scan_inconsistencies`
  (read) and `local_completionfix_apply_fixes` (write, with `dryrun` param).
- API-first repair using `completion_info::update_state()` and
  `completion_completion::mark_complete()`, with automatic SQL fallback if the
  API call does not produce the expected database state.
- Audit log table `mdl_local_completionfix_log` with batch IDs, before/after
  values, fix method (api/sql), success flag, and error message.
- Custom capability `local/completionfix:manage` (system context, manager
  archetype by default).
- English and French language packs.
