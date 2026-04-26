<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Completion Fix';
$string['completionfix:manage'] = 'Detect and fix course completion inconsistencies';

$string['scan'] = 'Scan';
$string['simulate'] = 'Simulate fixes';
$string['apply'] = 'Apply fixes';
$string['exportcsv'] = 'Export CSV';
$string['back'] = 'Back to scan';
$string['cancel'] = 'Cancel';

$string['filter_courseid'] = 'Course ID(s) (comma-separated, optional)';
$string['filter_userid'] = 'User ID(s) (comma-separated, optional)';
$string['filter_coursemoduleid'] = 'Course module ID (optional)';
$string['filter_limit'] = 'Result limit';

$string['inconsistencies_found'] = '{$a} inconsistency(ies) detected';
$string['no_inconsistencies'] = 'No inconsistency detected with these filters.';
$string['no_rows_selected'] = 'No row selected.';

$string['simulation_summary'] = 'Simulation summary';
$string['simulation_required'] = 'You must simulate the fixes before applying them.';
$string['simulation_corrections'] = '{$a} corrections would be applied';
$string['simulation_users'] = '{$a} user(s) affected';
$string['simulation_courses'] = '{$a} course(s) affected';

$string['confirm_apply'] = 'You are about to apply {$a} corrections. Continue?';
$string['fixes_applied'] = '{$a->count} correction(s) applied (batch: {$a->batchid})';
$string['fixes_failed'] = '{$a} failure(s)';

$string['col_user'] = 'User';
$string['col_course'] = 'Course';
$string['col_quiz'] = 'Quiz';
$string['col_state_now'] = 'Current state';
$string['col_state_future'] = 'Future state';
$string['col_method'] = 'Method';
$string['col_result'] = 'Result';
$string['col_error'] = 'Error';
$string['col_crit_timecompleted'] = 'Crit timecompleted';
$string['col_course_timecompleted'] = 'Course timecompleted';
$string['col_criteriaid'] = 'Criteria ID';

$string['settings_section'] = 'Completion Fix';
