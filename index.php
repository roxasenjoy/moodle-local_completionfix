<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

require_login();
$context = context_system::instance();
require_capability('local/completionfix:manage', $context);

admin_externalpage_setup('local_completionfix');

$courseids      = optional_param('courseids', '', PARAM_RAW);
$userids        = optional_param('userids', '', PARAM_RAW);
$coursemoduleid = optional_param('coursemoduleid', 0, PARAM_INT);
$limit          = optional_param('limit', 500, PARAM_INT);
$type           = optional_param('type', 'all', PARAM_ALPHANUMEXT);
$action         = optional_param('action', '', PARAM_ALPHA);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_completionfix'));

// Filter form.
$formurl = new moodle_url('/local/completionfix/index.php');
echo '<form method="get" action="' . $formurl->out(false) . '" class="mb-4">';
echo '<input type="hidden" name="action" value="scan">';
echo '<div class="row">';
echo '  <div class="col-md-2"><label>Type d\'incohérence<select name="type" class="form-control">';
foreach (['all' => 'Tous', '1' => 'Type 1 (quiz pass-grade misset)', '2' => 'Type 2 (course_completions manquant)'] as $val => $lbl) {
    $sel = ($type == $val) ? ' selected' : '';
    echo '<option value="' . $val . '"' . $sel . '>' . $lbl . '</option>';
}
echo '</select></label></div>';
echo '  <div class="col-md-3"><label>' . get_string('filter_courseid', 'local_completionfix') . '<input type="text" class="form-control" name="courseids" value="' . s($courseids) . '" placeholder="716,717"></label></div>';
echo '  <div class="col-md-3"><label>' . get_string('filter_userid', 'local_completionfix') . '<input type="text" class="form-control" name="userids" value="' . s($userids) . '" placeholder="4702"></label></div>';
echo '  <div class="col-md-2"><label>' . get_string('filter_coursemoduleid', 'local_completionfix') . '<input type="number" class="form-control" name="coursemoduleid" value="' . $coursemoduleid . '"></label></div>';
echo '  <div class="col-md-2"><label>' . get_string('filter_limit', 'local_completionfix') . '<input type="number" class="form-control" name="limit" value="' . $limit . '"></label></div>';
echo '</div>';
echo '<button type="submit" class="btn btn-primary mt-3">🔍 ' . get_string('scan', 'local_completionfix') . '</button>';
echo '</form>';

if ($action === 'scan') {
    $filters = ['type' => $type];
    if (!empty($courseids)) {
        $filters['courseids'] = array_values(array_filter(array_map('intval', explode(',', $courseids))));
    }
    if (!empty($userids)) {
        $filters['userids'] = array_values(array_filter(array_map('intval', explode(',', $userids))));
    }
    if (!empty($coursemoduleid)) {
        $filters['coursemoduleid'] = $coursemoduleid;
    }
    $filters['limit'] = $limit;

    $detector = new \local_completionfix\inconsistency_detector();
    $rows = $detector->detect($filters);

    if (empty($rows)) {
        echo $OUTPUT->notification(get_string('no_inconsistencies', 'local_completionfix'), 'info');
    } else {
        $byType = ['1' => 0, '2' => 0];
        foreach ($rows as $r) {
            $byType[(string) ($r->incoherence_type ?? '1')]++;
        }
        echo $OUTPUT->notification(
            get_string('inconsistencies_found', 'local_completionfix', count($rows))
                . ' (Type 1: ' . $byType['1'] . ', Type 2: ' . $byType['2'] . ')',
            'warning'
        );

        $csvurl = new moodle_url('/local/completionfix/export_csv.php', [
            'type'           => $type,
            'courseids'      => $courseids,
            'userids'        => $userids,
            'coursemoduleid' => $coursemoduleid,
            'limit'          => $limit,
            'sesskey'        => sesskey(),
        ]);
        echo '<a href="' . $csvurl->out(false) . '" class="btn btn-secondary mb-3">📥 '
            . get_string('exportcsv', 'local_completionfix') . '</a>';

        $applyurl = new moodle_url('/local/completionfix/apply.php');
        echo '<form method="post" action="' . $applyurl->out(false) . '">';
        echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
        echo '<input type="hidden" name="mode" value="simulate">';

        echo '<table class="generaltable table table-sm table-hover">';
        echo '<thead><tr>';
        echo '<th><input type="checkbox" id="cf-selectall"></th>';
        echo '<th>Type</th>';
        echo '<th>' . get_string('col_course', 'local_completionfix') . '</th>';
        echo '<th>' . get_string('col_user', 'local_completionfix') . '</th>';
        echo '<th>Détails</th>';
        echo '<th>État actuel</th>';
        echo '<th>Action prévue</th>';
        echo '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $rt = (int) ($row->incoherence_type ?? 1);
            echo '<tr>';
            echo '<td><input type="checkbox" name="rows[]" value="' . s($row->pairkey) . '" checked></td>';
            echo '<td><span class="badge badge-' . ($rt === 2 ? 'info' : 'warning') . '">Type ' . $rt . '</span></td>';
            echo '<td>' . s($row->coursename) . '<br><small class="text-muted">#' . $row->courseid . '</small></td>';
            echo '<td>' . s($row->firstname . ' ' . $row->lastname) . '<br><small class="text-muted">' . s($row->useremail) . '</small></td>';

            if ($rt === 1) {
                echo '<td>Quiz: ' . s($row->quizname ?? '?') . '<br><small class="text-muted">cmid #' . ($row->coursemoduleid ?? '?') . ' / crit #' . ($row->criteriaid ?? '?') . '</small></td>';
                echo '<td>completionstate=<strong>' . $row->completionstate . '</strong><br><small>crit_compl: ' . ($row->crit_timecompleted ? userdate($row->crit_timecompleted) : '<em>null</em>') . '</small></td>';
                echo '<td>completionstate → <strong>2</strong> (PASS)<br>+ flag reaggregate</td>';
            } else {
                echo '<td>Critères: ' . $row->validated_count . '/' . $row->total_count . ' validés<br><small class="text-muted">Dernier crit: ' . userdate($row->last_crit_completed) . '</small></td>';
                echo '<td>course_completions: ' . ($row->course_completion_id ? '<em>row exists, timecompleted=null</em>' : '<strong>row missing</strong>') . '</td>';
                echo '<td>Créer/MAJ course_completions<br>timecompleted = MAX(crit_compl)</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';

        echo '<button type="submit" class="btn btn-warning">🧪 ' . get_string('simulate', 'local_completionfix') . '</button>';
        echo '</form>';

        echo '<script>
            document.getElementById("cf-selectall").addEventListener("change", function(e) {
                document.querySelectorAll("input[name=\'rows[]\']").forEach(function(cb) {
                    cb.checked = e.target.checked;
                });
            });
        </script>';
    }
}

echo $OUTPUT->footer();
