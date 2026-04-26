<?php
require_once(__DIR__ . '/../../config.php');

require_login();
require_sesskey();
$context = context_system::instance();
require_capability('local/completionfix:manage', $context);

$type           = optional_param('type', 'all', PARAM_ALPHANUMEXT);
$courseids      = optional_param('courseids', '', PARAM_RAW);
$userids        = optional_param('userids', '', PARAM_RAW);
$coursemoduleid = optional_param('coursemoduleid', 0, PARAM_INT);
$limit          = optional_param('limit', 5000, PARAM_INT);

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

$filename = 'completionfix_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM

fputcsv($out, [
    'incoherence_type',
    'courseid', 'coursename',
    'userid', 'username', 'firstname', 'lastname', 'useremail',
    'criteriaid', 'coursemoduleid', 'quizid', 'quizname',
    'completionstate', 'overrideby', 'overrideby_name', 'timemodified',
    'crit_timecompleted',
    'first_crit_completed', 'last_crit_completed',
    'validated_count', 'total_count',
    'course_completion_id',
    'course_timeenrolled', 'course_timestarted', 'course_timecompleted',
    'reaggregate',
    'action_recommandee',
]);

foreach ($rows as $row) {
    $rt = (int) ($row->incoherence_type ?? 1);
    $action = $rt === 2
        ? 'Créer course_completions (timecompleted = MAX(crit_compl.timecompleted))'
        : 'Set completionstate=2 (COMPLETION_COMPLETE_PASS) + flag reaggregate';
    fputcsv($out, [
        $rt,
        $row->courseid ?? '',
        $row->coursename ?? '',
        $row->userid ?? '',
        $row->username ?? '',
        $row->firstname ?? '',
        $row->lastname ?? '',
        $row->useremail ?? '',
        $row->criteriaid ?? '',
        $row->coursemoduleid ?? '',
        $row->quizid ?? '',
        $row->quizname ?? '',
        $row->completionstate ?? '',
        $row->overrideby ?? '',
        trim(($row->overrideby_firstname ?? '') . ' ' . ($row->overrideby_lastname ?? '')),
        $row->timemodified ?? '',
        $row->crit_timecompleted ?? '',
        $row->first_crit_completed ?? '',
        $row->last_crit_completed ?? '',
        $row->validated_count ?? '',
        $row->total_count ?? '',
        $row->course_completion_id ?? '',
        $row->course_timeenrolled ?? '',
        $row->course_timestarted ?? '',
        $row->course_timecompleted ?? '',
        $row->reaggregate ?? '',
        $action,
    ]);
}

fclose($out);
exit;
