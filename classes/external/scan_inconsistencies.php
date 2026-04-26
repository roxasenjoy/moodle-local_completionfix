<?php
namespace local_completionfix\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use core_external\external_multiple_structure;

class scan_inconsistencies extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'type'           => new external_value(PARAM_ALPHANUMEXT, '"all" | "1" | "2"', VALUE_DEFAULT, 'all'),
            'courseids'      => new external_value(PARAM_RAW, 'Comma-separated course IDs', VALUE_DEFAULT, ''),
            'userids'        => new external_value(PARAM_RAW, 'Comma-separated user IDs', VALUE_DEFAULT, ''),
            'coursemoduleid' => new external_value(PARAM_INT, 'Course module ID (type 1 only)', VALUE_DEFAULT, 0),
            'limit'          => new external_value(PARAM_INT, 'Result limit', VALUE_DEFAULT, 500),
        ]);
    }

    public static function execute($type, $courseids, $userids, $coursemoduleid, $limit): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'type'           => $type,
            'courseids'      => $courseids,
            'userids'        => $userids,
            'coursemoduleid' => $coursemoduleid,
            'limit'          => $limit,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/completionfix:manage', $context);

        $filters = ['type' => $params['type']];
        if (!empty($params['courseids'])) {
            $filters['courseids'] = array_values(array_filter(array_map('intval', explode(',', $params['courseids']))));
        }
        if (!empty($params['userids'])) {
            $filters['userids'] = array_values(array_filter(array_map('intval', explode(',', $params['userids']))));
        }
        if (!empty($params['coursemoduleid'])) {
            $filters['coursemoduleid'] = (int) $params['coursemoduleid'];
        }
        $filters['limit'] = (int) $params['limit'];

        $detector = new \local_completionfix\inconsistency_detector();
        $rows = $detector->detect($filters);

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'pairkey'              => (string) $row->pairkey,
                'incoherence_type'     => (int) ($row->incoherence_type ?? 1),
                'courseid'             => (int) $row->courseid,
                'coursename'           => (string) $row->coursename,
                'userid'               => (int) $row->userid,
                'username'             => (string) $row->username,
                'firstname'            => (string) $row->firstname,
                'lastname'             => (string) $row->lastname,
                'useremail'            => (string) $row->useremail,
                'criteriaid'           => (int) ($row->criteriaid ?? 0),
                'coursemoduleid'       => (int) ($row->coursemoduleid ?? 0),
                'quizid'               => (int) ($row->quizid ?? 0),
                'quizname'             => (string) ($row->quizname ?? ''),
                'completionstate'      => (int) ($row->completionstate ?? 0),
                'overrideby'           => (int) ($row->overrideby ?? 0),
                'overrideby_name'      => trim(($row->overrideby_firstname ?? '') . ' ' . ($row->overrideby_lastname ?? '')),
                'timemodified'         => (int) ($row->timemodified ?? 0),
                'crit_timecompleted'   => (int) ($row->crit_timecompleted ?? 0),
                'first_crit_completed' => (int) ($row->first_crit_completed ?? 0),
                'last_crit_completed'  => (int) ($row->last_crit_completed ?? 0),
                'validated_count'      => (int) ($row->validated_count ?? 0),
                'total_count'          => (int) ($row->total_count ?? 0),
                'course_completion_id' => (int) ($row->course_completion_id ?? 0),
                'course_timecompleted' => (int) ($row->course_timecompleted ?? 0),
                'course_timeenrolled'  => (int) ($row->course_timeenrolled ?? 0),
                'course_timestarted'   => (int) ($row->course_timestarted ?? 0),
                'reaggregate'          => (int) ($row->reaggregate ?? 0),
            ];
        }

        return [
            'count'           => count($items),
            'inconsistencies' => $items,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Number of inconsistencies'),
            'inconsistencies' => new external_multiple_structure(
                new external_single_structure([
                    'pairkey'              => new external_value(PARAM_RAW),
                    'incoherence_type'     => new external_value(PARAM_INT, '1 or 2'),
                    'courseid'             => new external_value(PARAM_INT),
                    'coursename'           => new external_value(PARAM_RAW),
                    'userid'               => new external_value(PARAM_INT),
                    'username'             => new external_value(PARAM_RAW),
                    'firstname'            => new external_value(PARAM_RAW),
                    'lastname'             => new external_value(PARAM_RAW),
                    'useremail'            => new external_value(PARAM_RAW),
                    'criteriaid'           => new external_value(PARAM_INT, '0 for type 2'),
                    'coursemoduleid'       => new external_value(PARAM_INT, '0 for type 2'),
                    'quizid'               => new external_value(PARAM_INT, '0 for type 2'),
                    'quizname'             => new external_value(PARAM_RAW, 'empty for type 2'),
                    'completionstate'      => new external_value(PARAM_INT, '0 for type 2'),
                    'overrideby'           => new external_value(PARAM_INT, '0 for type 2'),
                    'overrideby_name'      => new external_value(PARAM_RAW),
                    'timemodified'         => new external_value(PARAM_INT, '0 for type 2'),
                    'crit_timecompleted'   => new external_value(PARAM_INT, '0 for type 2'),
                    'first_crit_completed' => new external_value(PARAM_INT, '0 for type 1'),
                    'last_crit_completed'  => new external_value(PARAM_INT, '0 for type 1'),
                    'validated_count'      => new external_value(PARAM_INT, '0 for type 1'),
                    'total_count'          => new external_value(PARAM_INT, '0 for type 1'),
                    'course_completion_id' => new external_value(PARAM_INT, '0 if missing'),
                    'course_timecompleted' => new external_value(PARAM_INT),
                    'course_timeenrolled'  => new external_value(PARAM_INT, '0 for type 1'),
                    'course_timestarted'   => new external_value(PARAM_INT, '0 for type 1'),
                    'reaggregate'          => new external_value(PARAM_INT),
                ])
            ),
        ]);
    }
}
