<?php
namespace local_completionfix;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Logique de correction. Route selon le type d'incohérence (champ incoherence_type sur la row).
 *
 * TYPE 1 — completionstate=1 sur quiz pass-grade :
 *   - update_state(COMPLETION_COMPLETE_PASS, override=true) → fallback SQL UPDATE state=2
 *   - reaggregate=time() → cron finalise crit_compl + course_completions
 *
 * TYPE 2 — course_completions absent ou timecompleted NULL :
 *   - completion_completion::mark_enrolled() + mark_inprogress() + mark_complete()
 *     → fallback SQL INSERT/UPDATE direct sur course_completions
 *   - timeenrolled depuis user_enrolments
 *   - timestarted = MIN(crit_compl.timecompleted)
 *   - timecompleted = MAX(crit_compl.timecompleted)
 */
class completion_fixer {

    private inconsistency_detector $detector;

    public function __construct() {
        $this->detector = new inconsistency_detector();
    }

    public function build_diff(\stdClass $row): array {
        $type = (int) ($row->incoherence_type ?? 1);
        return $type === 2 ? $this->build_diff_type2($row) : $this->build_diff_type1($row);
    }

    public function apply(\stdClass $row, string $batchid): array {
        $type = (int) ($row->incoherence_type ?? 1);
        return $type === 2 ? $this->apply_type2($row, $batchid) : $this->apply_type1($row, $batchid);
    }

    // ---------------------------------------------------------------- TYPE 1

    public function build_diff_type1(\stdClass $row): array {
        return [
            'incoherence_type' => 1,
            'userid'         => (int) $row->userid,
            'courseid'       => (int) $row->courseid,
            'coursemoduleid' => (int) $row->coursemoduleid,
            'criteriaid'     => (int) $row->criteriaid,
            'current_state' => [
                'completionstate'      => (int) $row->completionstate,
                'crit_timecompleted'   => $row->crit_timecompleted ? (int) $row->crit_timecompleted : null,
                'course_timecompleted' => $row->course_timecompleted ? (int) $row->course_timecompleted : null,
                'reaggregate'          => (int) ($row->reaggregate ?? 0),
            ],
            'would_change_to' => [
                'completionstate'      => COMPLETION_COMPLETE_PASS,
                'crit_timecompleted'   => 'time() (now)',
                'course_timecompleted' => 'time() (now) - course validé immédiatement',
            ],
            'fix_method_planned' => 'API first, SQL fallback + cascade complète vers crit_compl + course_completions',
            'warnings'           => [],
        ];
    }

    public function apply_type1(\stdClass $row, string $batchid): array {
        global $DB, $USER;

        $userid         = (int) $row->userid;
        $courseid       = (int) $row->courseid;
        $coursemoduleid = (int) $row->coursemoduleid;
        $criteriaid     = (int) $row->criteriaid;

        $oldstate     = (int) $row->completionstate;
        $newstate     = COMPLETION_COMPLETE_PASS;
        $fixmethod    = 'api';
        $success      = false;
        $errormessage = null;

        try {
            $course   = get_course($courseid);
            $modinfo  = get_fast_modinfo($course, $userid);
            $cminfo   = $modinfo->get_cm($coursemoduleid);

            $completion = new \completion_info($course);
            $completion->update_state($cminfo, COMPLETION_COMPLETE_PASS, $userid, true);

            $current = $DB->get_field('course_modules_completion', 'completionstate', [
                'coursemoduleid' => $coursemoduleid,
                'userid'         => $userid,
            ]);

            if ((int) $current === COMPLETION_COMPLETE_PASS) {
                $success = true;
            } else {
                throw new \moodle_exception('error', 'local_completionfix', '', null,
                    'API call did not produce completionstate=2 (got ' . var_export($current, true) . ')');
            }
        } catch (\Throwable $e) {
            $fixmethod = 'sql';
            $errormessage = 'API failed: ' . $e->getMessage();
            try {
                $existing = $DB->get_record('course_modules_completion', [
                    'coursemoduleid' => $coursemoduleid,
                    'userid'         => $userid,
                ]);
                if ($existing) {
                    $existing->completionstate = COMPLETION_COMPLETE_PASS;
                    $existing->timemodified = time();
                    $DB->update_record('course_modules_completion', $existing);
                    $success = true;
                    $errormessage = null;
                } else {
                    $errormessage .= ' || SQL: no course_modules_completion row to update';
                }
            } catch (\Throwable $e2) {
                $errormessage .= ' || SQL also failed: ' . $e2->getMessage();
            }
        }

        // Cascade complète vers crit_compl + course_completions.
        // On ne se fie PAS au cron : si course_completions est absent, le cron ne fait rien
        // (il ne crée jamais une ligne ex nihilo). Donc on écrit tout directement.
        $newCritTimecompleted = null;
        $newCourseTimecompleted = null;
        if ($success) {
            $now = time();
            try {
                // crit_compl : créer ou mettre à jour timecompleted.
                $cccc = $DB->get_record('course_completion_crit_compl', [
                    'userid'     => $userid,
                    'course'     => $courseid,
                    'criteriaid' => $criteriaid,
                ]);
                if ($cccc) {
                    if (empty($cccc->timecompleted)) {
                        $cccc->timecompleted = $now;
                        $DB->update_record('course_completion_crit_compl', $cccc);
                        $newCritTimecompleted = $now;
                    } else {
                        $newCritTimecompleted = (int) $cccc->timecompleted;
                    }
                } else {
                    $newCccc = (object) [
                        'userid'        => $userid,
                        'course'        => $courseid,
                        'criteriaid'    => $criteriaid,
                        'timecompleted' => $now,
                    ];
                    $DB->insert_record('course_completion_crit_compl', $newCccc);
                    $newCritTimecompleted = $now;
                }

                // course_completions : créer ou mettre à jour timecompleted.
                $cc = $DB->get_record('course_completions', [
                    'userid' => $userid,
                    'course' => $courseid,
                ]);
                if ($cc) {
                    $cc->timecompleted = $now;
                    if (empty($cc->timestarted)) {
                        $cc->timestarted = $now;
                    }
                    $cc->reaggregate = 0;
                    $DB->update_record('course_completions', $cc);
                } else {
                    $timeenrolled = $this->detector->get_user_enrolment_time($userid, $courseid) ?: $now;
                    $newCc = (object) [
                        'userid'        => $userid,
                        'course'        => $courseid,
                        'timeenrolled'  => $timeenrolled,
                        'timestarted'   => $now,
                        'timecompleted' => $now,
                        'reaggregate'   => 0,
                    ];
                    $DB->insert_record('course_completions', $newCc);
                }
                $newCourseTimecompleted = $now;
            } catch (\Throwable $e) {
                $errormessage = ($errormessage ? "$errormessage; " : '')
                    . 'cascade fix failed: ' . $e->getMessage();
                $success = false;
            }

            try {
                \cache_helper::purge_by_event('changesincoursecompletion');
            } catch (\Throwable $e) {
                // Non-blocking.
            }
        }

        audit_logger::log([
            'batchid'                => $batchid,
            'userid'                 => $userid,
            'courseid'               => $courseid,
            'coursemoduleid'         => $coursemoduleid,
            'criteriaid'             => $criteriaid,
            'oldcompletionstate'     => $oldstate,
            'newcompletionstate'     => $success ? $newstate : null,
            'oldcrittimecompleted'   => $row->crit_timecompleted,
            'newcrittimecompleted'   => $newCritTimecompleted,
            'oldcoursetimecompleted' => $row->course_timecompleted,
            'newcoursetimecompleted' => $newCourseTimecompleted,
            'fixmethod'              => 'type1_' . $fixmethod,
            'appliedby'              => $USER->id,
            'success'                => $success,
            'errormessage'           => $errormessage,
        ]);

        return [
            'success'      => $success,
            'fixmethod'    => 'type1_' . $fixmethod,
            'errormessage' => $errormessage,
            'newstate'     => $success ? $newstate : null,
        ];
    }

    // ---------------------------------------------------------------- TYPE 2

    public function build_diff_type2(\stdClass $row): array {
        $timeenrolled = $this->detector->get_user_enrolment_time((int) $row->userid, (int) $row->courseid);
        $timestarted  = (int) ($row->first_crit_completed ?? $timeenrolled ?? time());
        $timecompleted = (int) $row->last_crit_completed;

        return [
            'incoherence_type' => 2,
            'userid'   => (int) $row->userid,
            'courseid' => (int) $row->courseid,
            'current_state' => [
                'course_completion_id'   => $row->course_completion_id ? (int) $row->course_completion_id : null,
                'course_timeenrolled'    => $row->course_timeenrolled ? (int) $row->course_timeenrolled : null,
                'course_timestarted'     => $row->course_timestarted ? (int) $row->course_timestarted : null,
                'course_timecompleted'   => $row->course_timecompleted ? (int) $row->course_timecompleted : null,
                'validated_criteria'     => (int) $row->validated_count,
                'total_criteria'         => (int) $row->total_count,
            ],
            'would_change_to' => [
                'course_timeenrolled'  => $timeenrolled ?: '(none, fallback to timestarted)',
                'course_timestarted'   => $timestarted,
                'course_timecompleted' => $timecompleted,
                'reaggregate'          => 0,
            ],
            'fix_method_planned' => 'API completion_completion::mark_complete (SQL INSERT/UPDATE fallback)',
            'warnings'           => [],
        ];
    }

    public function apply_type2(\stdClass $row, string $batchid): array {
        global $DB, $USER, $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $userid   = (int) $row->userid;
        $courseid = (int) $row->courseid;

        $timeenrolled  = $this->detector->get_user_enrolment_time($userid, $courseid);
        $timecompleted = (int) $row->last_crit_completed;
        $timestarted   = (int) ($row->first_crit_completed ?? 0);

        if (!$timestarted) {
            $timestarted = $timeenrolled ?: $timecompleted;
        }
        if (!$timeenrolled) {
            $timeenrolled = $timestarted;
        }

        $oldcoursetimecompleted = $row->course_timecompleted ? (int) $row->course_timecompleted : null;
        $fixmethod    = 'api';
        $success      = false;
        $errormessage = null;

        try {
            $completion = new \completion_completion([
                'userid' => $userid,
                'course' => $courseid,
            ]);

            if (!$completion->id) {
                $completion->mark_enrolled($timeenrolled);
                $completion->mark_inprogress($timestarted);
            }
            $completion->mark_complete($timecompleted);

            $cc = $DB->get_record('course_completions', [
                'userid' => $userid,
                'course' => $courseid,
            ]);

            if ($cc && (int) $cc->timecompleted === $timecompleted) {
                $success = true;
            } else {
                throw new \moodle_exception('error', 'local_completionfix', '', null,
                    'API call did not produce expected course_completions row');
            }
        } catch (\Throwable $e) {
            $fixmethod = 'sql';
            $errormessage = 'API failed: ' . $e->getMessage();
            try {
                $existing = $DB->get_record('course_completions', [
                    'userid' => $userid,
                    'course' => $courseid,
                ]);
                if ($existing) {
                    $existing->timeenrolled  = $existing->timeenrolled ?: $timeenrolled;
                    $existing->timestarted   = $existing->timestarted ?: $timestarted;
                    $existing->timecompleted = $timecompleted;
                    $existing->reaggregate   = 0;
                    $DB->update_record('course_completions', $existing);
                } else {
                    $rec = (object) [
                        'userid'        => $userid,
                        'course'        => $courseid,
                        'timeenrolled'  => $timeenrolled,
                        'timestarted'   => $timestarted,
                        'timecompleted' => $timecompleted,
                        'reaggregate'   => 0,
                    ];
                    $DB->insert_record('course_completions', $rec);
                }
                $success = true;
                $errormessage = null;
            } catch (\Throwable $e2) {
                $errormessage .= ' || SQL also failed: ' . $e2->getMessage();
            }
        }

        if ($success) {
            try {
                \cache_helper::purge_by_event('changesincoursecompletion');
            } catch (\Throwable $e) {
                // Non-blocking.
            }
        }

        audit_logger::log([
            'batchid'                => $batchid,
            'userid'                 => $userid,
            'courseid'               => $courseid,
            'coursemoduleid'         => 0,
            'criteriaid'             => 0,
            'oldcompletionstate'     => null,
            'newcompletionstate'     => null,
            'oldcrittimecompleted'   => null,
            'newcrittimecompleted'   => null,
            'oldcoursetimecompleted' => $oldcoursetimecompleted,
            'newcoursetimecompleted' => $success ? $timecompleted : null,
            'fixmethod'              => 'type2_' . $fixmethod,
            'appliedby'              => $USER->id,
            'success'                => $success,
            'errormessage'           => $errormessage,
        ]);

        return [
            'success'      => $success,
            'fixmethod'    => 'type2_' . $fixmethod,
            'errormessage' => $errormessage,
            'newcoursetimecompleted' => $success ? $timecompleted : null,
        ];
    }
}
