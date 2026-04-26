<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

require_login();
require_sesskey();
$context = context_system::instance();
require_capability('local/completionfix:manage', $context);

admin_externalpage_setup('local_completionfix');

global $SESSION;

$mode = required_param('mode', PARAM_ALPHA); // 'simulate' or 'apply'
$selectedRows = optional_param_array('rows', [], PARAM_RAW);

echo $OUTPUT->header();

if (empty($selectedRows)) {
    echo $OUTPUT->notification(get_string('no_rows_selected', 'local_completionfix'), 'error');
    echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
    echo $OUTPUT->footer();
    exit;
}

// Parse pairkeys :
//   Type 1 : "1_<criteriaid>_<userid>"
//   Type 2 : "2_<userid>_<courseid>"
$pairs = ['type1' => [], 'type2' => []];
$userids = [];
$courseids = [];
foreach ($selectedRows as $r) {
    if (preg_match('/^1_(\d+)_(\d+)$/', $r, $m)) {
        $pairs['type1'][] = ['criteriaid' => (int) $m[1], 'userid' => (int) $m[2]];
        $userids[] = (int) $m[2];
    } elseif (preg_match('/^2_(\d+)_(\d+)$/', $r, $m)) {
        $pairs['type2'][] = ['userid' => (int) $m[1], 'courseid' => (int) $m[2]];
        $userids[] = (int) $m[1];
        $courseids[] = (int) $m[2];
    }
}
$userids = array_values(array_unique($userids));
$courseids = array_values(array_unique($courseids));

if (empty($pairs['type1']) && empty($pairs['type2'])) {
    echo $OUTPUT->notification(get_string('no_rows_selected', 'local_completionfix'), 'error');
    echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
    echo $OUTPUT->footer();
    exit;
}

// Re-fetch rows from DB (defense in depth).
$detector = new \local_completionfix\inconsistency_detector();
$allRows = [];

if (!empty($pairs['type1'])) {
    $r1 = $detector->detect_type1(['userids' => $userids, 'limit' => 5000]);
    foreach ($r1 as $row) {
        $allRows[$row->pairkey] = $row;
    }
}
if (!empty($pairs['type2'])) {
    $r2 = $detector->detect_type2([
        'userids' => $userids,
        'courseids' => $courseids ?: null,
        'limit' => 5000,
    ]);
    foreach ($r2 as $row) {
        $allRows[$row->pairkey] = $row;
    }
}

// Filter to selected pairs.
$selectedKeys = array_flip($selectedRows);
$rows = array_values(array_filter($allRows, function ($r) use ($selectedKeys) {
    return isset($selectedKeys[$r->pairkey]);
}));

$fixer = new \local_completionfix\completion_fixer();

if ($mode === 'simulate') {
    $token = bin2hex(random_bytes(16));
    $SESSION->local_completionfix_sim_token = $token;
    $SESSION->local_completionfix_sim_keys  = array_values($selectedRows);

    echo $OUTPUT->heading(get_string('simulation_summary', 'local_completionfix'), 3);

    if (empty($rows)) {
        echo $OUTPUT->notification(get_string('no_inconsistencies', 'local_completionfix'), 'info');
        echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
        echo $OUTPUT->footer();
        exit;
    }

    $usersAffected = count(array_unique(array_map(function ($r) { return $r->userid; }, $rows)));
    $coursesAffected = count(array_unique(array_map(function ($r) { return $r->courseid; }, $rows)));
    $byType = ['1' => 0, '2' => 0];
    foreach ($rows as $r) {
        $byType[(string) ($r->incoherence_type ?? '1')]++;
    }

    echo '<div class="alert alert-info">';
    echo '<strong>' . get_string('simulation_corrections', 'local_completionfix', count($rows)) . '</strong><br>';
    echo get_string('simulation_users', 'local_completionfix', $usersAffected) . '<br>';
    echo get_string('simulation_courses', 'local_completionfix', $coursesAffected) . '<br>';
    echo 'Type 1 (quiz pass-grade) : ' . $byType['1'] . '<br>';
    echo 'Type 2 (course_completions manquant) : ' . $byType['2'];
    echo '</div>';

    echo '<table class="generaltable table table-sm">';
    echo '<thead><tr>';
    echo '<th>Type</th><th>' . get_string('col_user', 'local_completionfix') . '</th>';
    echo '<th>' . get_string('col_course', 'local_completionfix') . '</th>';
    echo '<th>État actuel</th><th>État futur</th><th>' . get_string('col_method', 'local_completionfix') . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $diff = $fixer->build_diff($row);
        $rt = (int) ($row->incoherence_type ?? 1);
        echo '<tr>';
        echo '<td><span class="badge badge-' . ($rt === 2 ? 'info' : 'warning') . '">Type ' . $rt . '</span></td>';
        echo '<td>' . s($row->firstname . ' ' . $row->lastname) . '</td>';
        echo '<td>' . s($row->coursename) . '</td>';
        if ($rt === 1) {
            echo '<td>completionstate=' . $diff['current_state']['completionstate'] . '</td>';
            echo '<td><strong>completionstate=2 (PASS)</strong></td>';
        } else {
            $cur = $diff['current_state'];
            $fut = $diff['would_change_to'];
            echo '<td>course_completions: ' . ($cur['course_completion_id'] ? 'row exists (timecompleted=null)' : 'missing') . '<br>';
            echo $cur['validated_criteria'] . '/' . $cur['total_criteria'] . ' critères validés</td>';
            echo '<td><strong>timecompleted=' . userdate($fut['course_timecompleted']) . '</strong></td>';
        }
        echo '<td>' . $diff['fix_method_planned'] . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';

    $applyurl = new moodle_url('/local/completionfix/apply.php');
    $confirmMsg = get_string('confirm_apply', 'local_completionfix', count($rows));
    $confirmJsSafe = addslashes($confirmMsg);

    echo '<form method="post" action="' . $applyurl->out(false) . '" onsubmit="return confirm(\'' . $confirmJsSafe . '\');" class="mt-3">';
    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
    echo '<input type="hidden" name="mode" value="apply">';
    echo '<input type="hidden" name="simulation_token" value="' . s($token) . '">';
    foreach ($selectedRows as $key) {
        echo '<input type="hidden" name="rows[]" value="' . s($key) . '">';
    }
    echo '<button type="submit" class="btn btn-danger">✅ ' . get_string('apply', 'local_completionfix') . '</button> ';
    echo '<a href="' . (new moodle_url('/local/completionfix/index.php'))->out(false) . '" class="btn btn-secondary">'
        . get_string('cancel', 'local_completionfix') . '</a>';
    echo '</form>';

} elseif ($mode === 'apply') {
    $providedToken = required_param('simulation_token', PARAM_RAW);
    $sessionToken = $SESSION->local_completionfix_sim_token ?? null;
    $sessionKeys = $SESSION->local_completionfix_sim_keys ?? null;

    if (!$sessionToken || $providedToken !== $sessionToken) {
        echo $OUTPUT->notification(get_string('simulation_required', 'local_completionfix'), 'error');
        echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
        echo $OUTPUT->footer();
        exit;
    }

    unset($SESSION->local_completionfix_sim_token);
    unset($SESSION->local_completionfix_sim_keys);

    $submitted = $selectedRows;
    sort($submitted);
    $expected = $sessionKeys ?: [];
    sort($expected);
    if ($submitted !== $expected) {
        echo $OUTPUT->notification('Mismatch between simulated keys and submitted keys', 'error');
        echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
        echo $OUTPUT->footer();
        exit;
    }

    $batchid = \local_completionfix\audit_logger::generate_batch_id();
    $applied = 0;
    $failed = 0;
    $details = [];

    foreach ($rows as $row) {
        $r = $fixer->apply($row, $batchid);
        $details[] = ['row' => $row, 'result' => $r];
        if ($r['success']) {
            $applied++;
        } else {
            $failed++;
        }
    }

    echo $OUTPUT->notification(
        get_string('fixes_applied', 'local_completionfix', ['count' => $applied, 'batchid' => $batchid]),
        'success'
    );
    if ($failed > 0) {
        echo $OUTPUT->notification(
            get_string('fixes_failed', 'local_completionfix', $failed),
            'warning'
        );
    }

    echo '<table class="generaltable table table-sm">';
    echo '<thead><tr>';
    echo '<th>Type</th>';
    echo '<th>' . get_string('col_user', 'local_completionfix') . '</th>';
    echo '<th>' . get_string('col_course', 'local_completionfix') . '</th>';
    echo '<th>' . get_string('col_method', 'local_completionfix') . '</th>';
    echo '<th>' . get_string('col_result', 'local_completionfix') . '</th>';
    echo '<th>' . get_string('col_error', 'local_completionfix') . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($details as $d) {
        $rt = (int) ($d['row']->incoherence_type ?? 1);
        echo '<tr>';
        echo '<td><span class="badge badge-' . ($rt === 2 ? 'info' : 'warning') . '">Type ' . $rt . '</span></td>';
        echo '<td>' . s($d['row']->firstname . ' ' . $d['row']->lastname) . '</td>';
        echo '<td>' . s($d['row']->coursename) . '</td>';
        echo '<td>' . s($d['result']['fixmethod']) . '</td>';
        echo '<td>' . ($d['result']['success'] ? '✅' : '❌') . '</td>';
        echo '<td>' . s($d['result']['errormessage'] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';

    echo $OUTPUT->continue_button(new moodle_url('/local/completionfix/index.php'));
}

echo $OUTPUT->footer();
