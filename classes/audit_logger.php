<?php
namespace local_completionfix;

defined('MOODLE_INTERNAL') || die();

/**
 * Écrit dans la table d'audit mdl_local_completionfix_log.
 * Une entrée par tentative de correction (succès OU échec).
 * Les simulations (dry-run) ne génèrent aucune entrée.
 */
class audit_logger {

    public static function generate_batch_id(): string {
        return bin2hex(random_bytes(16));
    }

    public static function log(array $entry): int {
        global $DB, $USER;

        $required = ['batchid', 'userid', 'courseid', 'coursemoduleid', 'criteriaid'];
        foreach ($required as $field) {
            if (!isset($entry[$field])) {
                throw new \coding_exception("Audit log missing required field: $field");
            }
        }

        $record = (object) [
            'batchid'                  => (string) $entry['batchid'],
            'userid'                   => (int) $entry['userid'],
            'courseid'                 => (int) $entry['courseid'],
            'coursemoduleid'           => (int) $entry['coursemoduleid'],
            'criteriaid'               => (int) $entry['criteriaid'],
            'oldcompletionstate'       => isset($entry['oldcompletionstate']) ? (int) $entry['oldcompletionstate'] : null,
            'newcompletionstate'       => isset($entry['newcompletionstate']) ? (int) $entry['newcompletionstate'] : null,
            'oldcrittimecompleted'     => isset($entry['oldcrittimecompleted']) ? (int) $entry['oldcrittimecompleted'] : null,
            'newcrittimecompleted'     => isset($entry['newcrittimecompleted']) ? (int) $entry['newcrittimecompleted'] : null,
            'oldcoursetimecompleted'   => isset($entry['oldcoursetimecompleted']) ? (int) $entry['oldcoursetimecompleted'] : null,
            'newcoursetimecompleted'   => isset($entry['newcoursetimecompleted']) ? (int) $entry['newcoursetimecompleted'] : null,
            'fixmethod'                => (string) ($entry['fixmethod'] ?? 'api'),
            'appliedby'                => (int) ($entry['appliedby'] ?? $USER->id),
            'timeapplied'              => time(),
            'success'                  => isset($entry['success']) && $entry['success'] ? 1 : 0,
            'errormessage'             => $entry['errormessage'] ?? null,
        ];

        return $DB->insert_record('local_completionfix_log', $record);
    }
}
