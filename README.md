# Completion Fix for Moodle

Detect and repair course completion inconsistencies — admin UI with mandatory dry-run, full audit log, and Web Services for batch automation.

[![Moodle](https://img.shields.io/badge/Moodle-4.5%20%7C%205.x-orange)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.x-blue)](https://php.net)
[![License](https://img.shields.io/badge/license-GPL--3.0-green)](LICENSE)

---

## What it fixes

After data migrations or partial purges, course completion data can desync.
This plugin detects two patterns and repairs them safely:

| Type | Symptom |
|---|---|
| **1** | Activity manually validated but course never completes (pass-grade quizzes need `state = 2`, manual override sets `1`) |
| **2** | All criteria validated but `course_completions` row missing — cron never recreates it |

The fix sets the activity to `COMPLETION_COMPLETE_PASS`, writes
`crit_compl.timecompleted`, and creates/updates `course_completions.timecompleted`
in one pass. Course validation is immediate, no cron wait.

---

## Install

```bash
cd /path/to/moodle/local/
git clone https://github.com/<you>/moodle-local_completionfix.git completionfix
```

Then in Moodle: **Site administration → Notifications → Upgrade Moodle database now**.

The Manager role gets the `local/completionfix:manage` capability by default.
For another role, grant it via **Define roles** in admin.

---

## Use

### Admin UI

**Site administration → Reports → Completion Fix**

1. **🔍 Scan** with optional filters (course IDs, user IDs, type)
2. **🧪 Simulate** the selected fixes (no DB write)
3. **✅ Apply** — confirmed via session token, logged in `mdl_local_completionfix_log`

`Scan → Simulate → Apply` is enforced server-side. You cannot skip Simulate.

### Web Services

Two functions exposed:

- `local_completionfix_scan_inconsistencies` (read)
- `local_completionfix_apply_fixes` (write, with `dryrun` param)

Quick test:
```bash
curl -s "https://your-moodle.tld/webservice/rest/server.php" \
  -d "wstoken=YOUR_TOKEN" \
  -d "wsfunction=local_completionfix_scan_inconsistencies" \
  -d "limit=10" \
  -d "moodlewsrestformat=json"
```

For backend integration, see the [`examples/`](examples/) folder — a Symfony
command and HTTP client are ready to drop into your project.

---

## Audit

Every applied fix is logged:

```sql
SELECT batchid, userid, courseid, fixmethod, success, errormessage,
       FROM_UNIXTIME(timeapplied) AS applied_at
FROM mdl_local_completionfix_log
ORDER BY id DESC
LIMIT 20;
```

The log is append-only from the plugin UI.

---

## Troubleshooting

**"Access control exception" when calling the WS** — your token's user lacks
the `local/completionfix:manage` capability at system context. Assign the
Manager role at system level, or grant the capability to a custom role.

**Apply succeeds but the course still shows incomplete** — Moodle MUC cache.
**Site administration → Development → Purge caches**.

**Audit log shows `success = 0`** — read the `errormessage` column. Most often
a row was changed between scan and apply; just re-run the scan.

---

## Limitations

- Detects two specific patterns. Other completion patterns (multi-criteria
  partial validation, manual completion modules, workshop activities) require
  extending `inconsistency_detector` and `completion_fixer`.
- Tested on Moodle 5.x with MariaDB. PostgreSQL untested.
- No built-in rollback. The audit log holds the pre-fix state for manual reversal.
- Does not modify enrolment data — assumes the user is already enrolled.

---

## License

GNU GPL v3 or later — same as Moodle. See [LICENSE](LICENSE).

## Author

Built by [Andrew Mahé](mailto:andrew.mahe14@gmail.com) (CTO) and Timothée Laisne at [Bubul](https://bubul.app).
