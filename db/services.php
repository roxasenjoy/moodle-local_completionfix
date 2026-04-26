<?php
defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_completionfix_scan_inconsistencies' => [
        'classname'    => 'local_completionfix\\external\\scan_inconsistencies',
        'methodname'   => 'execute',
        'description'  => 'Scan course completion inconsistencies (read-only)',
        'type'         => 'read',
        'capabilities' => 'local/completionfix:manage',
        'services'     => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_completionfix_apply_fixes' => [
        'classname'    => 'local_completionfix\\external\\apply_fixes',
        'methodname'   => 'execute',
        'description'  => 'Apply or simulate completion fixes (param dryrun)',
        'type'         => 'write',
        'capabilities' => 'local/completionfix:manage',
        'services'     => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
];
