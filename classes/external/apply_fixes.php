<?php
namespace local_completionfix\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use core_external\external_multiple_structure;

/**
 * WS pour appliquer (ou simuler) les corrections.
 * Accepte une liste de pairkeys au format :
 *   "1_<criteriaid>_<userid>"  (incohérence type 1)
 *   "2_<userid>_<courseid>"    (incohérence type 2)
 */
class apply_fixes extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pairkeys' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Pairkey "1_<criteriaid>_<userid>" or "2_<userid>_<courseid>"'),
                'List of pairkeys to fix'
            ),
            'dryrun' => new external_value(PARAM_BOOL, 'If true, simulate without writing', VALUE_DEFAULT, true),
        ]);
    }

    public static function execute($pairkeys, $dryrun): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'pairkeys' => $pairkeys,
            'dryrun'   => $dryrun,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/completionfix:manage', $context);

        if (empty($params['pairkeys'])) {
            return [
                'dryrun' => (bool) $params['dryrun'],
                'batchid' => '',
                'total' => 0,
                'applied' => 0,
                'failed' => 0,
                'results_json' => '[]',
            ];
        }

        // Parse pairkeys.
        $userids = [];
        $courseids = [];
        $hasType1 = false;
        $hasType2 = false;
        foreach ($params['pairkeys'] as $pk) {
            if (preg_match('/^1_(\d+)_(\d+)$/', $pk, $m)) {
                $userids[] = (int) $m[2];
                $hasType1 = true;
            } elseif (preg_match('/^2_(\d+)_(\d+)$/', $pk, $m)) {
                $userids[] = (int) $m[1];
                $courseids[] = (int) $m[2];
                $hasType2 = true;
            }
        }
        $userids = array_values(array_unique($userids));
        $courseids = array_values(array_unique($courseids));

        // Re-fetch from DB.
        $detector = new \local_completionfix\inconsistency_detector();
        $allRows = [];
        if ($hasType1) {
            foreach ($detector->detect_type1(['userids' => $userids, 'limit' => 5000]) as $row) {
                $allRows[$row->pairkey] = $row;
            }
        }
        if ($hasType2) {
            foreach ($detector->detect_type2([
                'userids' => $userids,
                'courseids' => $courseids ?: null,
                'limit' => 5000,
            ]) as $row) {
                $allRows[$row->pairkey] = $row;
            }
        }

        $selected = array_flip($params['pairkeys']);
        $rows = array_values(array_filter($allRows, function ($r) use ($selected) {
            return isset($selected[$r->pairkey]);
        }));

        $fixer = new \local_completionfix\completion_fixer();
        $batchid = '';
        $applied = 0;
        $failed = 0;
        $results = [];

        if ($params['dryrun']) {
            foreach ($rows as $row) {
                $results[] = $fixer->build_diff($row);
            }
        } else {
            $batchid = \local_completionfix\audit_logger::generate_batch_id();
            foreach ($rows as $row) {
                $r = $fixer->apply($row, $batchid);
                $results[] = [
                    'pairkey'         => (string) $row->pairkey,
                    'incoherence_type' => (int) ($row->incoherence_type ?? 1),
                    'userid'          => (int) $row->userid,
                    'courseid'        => (int) $row->courseid,
                    'success'         => $r['success'],
                    'fix_method'      => $r['fixmethod'],
                    'error_message'   => $r['errormessage'] ?? '',
                ];
                if ($r['success']) {
                    $applied++;
                } else {
                    $failed++;
                }
            }
        }

        return [
            'dryrun' => (bool) $params['dryrun'],
            'batchid' => $batchid,
            'total' => count($results),
            'applied' => $applied,
            'failed' => $failed,
            'results_json' => json_encode($results),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'dryrun' => new external_value(PARAM_BOOL),
            'batchid' => new external_value(PARAM_RAW),
            'total' => new external_value(PARAM_INT),
            'applied' => new external_value(PARAM_INT),
            'failed' => new external_value(PARAM_INT),
            'results_json' => new external_value(PARAM_RAW, 'JSON-encoded per-row results'),
        ]);
    }
}
