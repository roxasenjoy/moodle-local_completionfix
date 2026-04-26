<?php
namespace local_completionfix;

defined('MOODLE_INTERNAL') || die();

/**
 * Détecte 2 types d'incohérences d'achèvement post-purge :
 *
 * TYPE 1 : forçage manuel d'une activité quiz pass-grade → completionstate=1 au lieu de 2
 *   - Critère cours = quiz, completionpassgrade=1
 *   - course_modules_completion.completionstate=1, overrideby NOT NULL
 *   - crit_compl absent ou timecompleted NULL
 *   - course_completions.timecompleted NULL
 *
 * TYPE 2 : critères validés en crit_compl mais course_completions absent ou timecompleted NULL
 *   - Tous les critères du cours ont une crit_compl avec timecompleted NOT NULL
 *   - course_completions absent OU course_completions.timecompleted IS NULL
 */
class inconsistency_detector {

    /**
     * Routeur : détecte selon le type demandé.
     * @param array $filters ['type' => 1|2|'all', 'courseids' => int[], 'userids' => int[], 'coursemoduleid' => int, 'limit' => int]
     */
    public function detect(array $filters = []): array {
        $type = $filters['type'] ?? 'all';

        if ($type == 1 || $type === '1') {
            return $this->detect_type1($filters);
        }
        if ($type == 2 || $type === '2') {
            return $this->detect_type2($filters);
        }
        // all
        $type1 = $this->detect_type1($filters);
        $type2 = $this->detect_type2($filters);
        return array_merge($type1, $type2);
    }

    public function detect_type1(array $filters = []): array {
        global $DB;

        $where = [
            'ccc.criteriatype = :criteriatype',
            'ccc.module = :module',
            'm.name = :modulename',
            'cm.completionpassgrade = 1',
            'cmc.completionstate = 1',
            'cmc.overrideby IS NOT NULL',
            '(cccc.id IS NULL OR cccc.timecompleted IS NULL)',
            '(cc.timecompleted IS NULL)',
        ];
        $params = [
            'criteriatype' => 4,
            'module'       => 'quiz',
            'modulename'   => 'quiz',
        ];

        if (!empty($filters['courseids'])) {
            [$insql, $inparams] = $DB->get_in_or_equal($filters['courseids'], SQL_PARAMS_NAMED, 'cid1');
            $where[] = "ccc.course $insql";
            $params = array_merge($params, $inparams);
        }
        if (!empty($filters['userids'])) {
            [$insql, $inparams] = $DB->get_in_or_equal($filters['userids'], SQL_PARAMS_NAMED, 'uid1');
            $where[] = "cmc.userid $insql";
            $params = array_merge($params, $inparams);
        }
        if (!empty($filters['coursemoduleid'])) {
            $where[] = 'cm.id = :cmid1';
            $params['cmid1'] = (int) $filters['coursemoduleid'];
        }

        $limit = !empty($filters['limit']) ? (int) $filters['limit'] : 500;

        $sql = "SELECT
                    1 AS incoherence_type,
                    " . $DB->sql_concat("'1_'", 'ccc.id', "'_'", 'cmc.userid') . " AS pairkey,
                    ccc.course AS courseid,
                    c.fullname AS coursename,
                    ccc.id AS criteriaid,
                    ccc.moduleinstance AS coursemoduleid,
                    q.id AS quizid,
                    q.name AS quizname,
                    cmc.userid,
                    u.username,
                    u.firstname,
                    u.lastname,
                    u.email AS useremail,
                    cmc.completionstate,
                    cmc.overrideby,
                    overrider.firstname AS overrideby_firstname,
                    overrider.lastname AS overrideby_lastname,
                    cmc.timemodified,
                    cccc.id AS critcomplid,
                    cccc.timecompleted AS crit_timecompleted,
                    cc.timecompleted AS course_timecompleted,
                    cc.reaggregate
                FROM {course_completion_criteria} ccc
                JOIN {course_modules} cm ON cm.id = ccc.moduleinstance
                JOIN {modules} m ON m.id = cm.module
                JOIN {quiz} q ON q.id = cm.instance
                JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id
                JOIN {user} u ON u.id = cmc.userid
                JOIN {course} c ON c.id = ccc.course
                LEFT JOIN {user} overrider ON overrider.id = cmc.overrideby
                LEFT JOIN {course_completion_crit_compl} cccc
                    ON cccc.criteriaid = ccc.id
                    AND cccc.userid = cmc.userid
                    AND cccc.course = ccc.course
                LEFT JOIN {course_completions} cc
                    ON cc.userid = cmc.userid
                    AND cc.course = ccc.course
                WHERE " . implode(' AND ', $where) . "
                ORDER BY ccc.course ASC, cmc.userid ASC";

        $records = $DB->get_records_sql($sql, $params, 0, $limit);
        return array_values($records);
    }

    public function detect_type2(array $filters = []): array {
        global $DB;

        // Filtres optionnels (appliqués dans la sous-requête pour perf).
        $userCourseFilters = ['cccc.timecompleted IS NOT NULL'];
        $params = [];

        if (!empty($filters['courseids'])) {
            [$insql, $inparams] = $DB->get_in_or_equal($filters['courseids'], SQL_PARAMS_NAMED, 'cid2');
            $userCourseFilters[] = "cccc.course $insql";
            $params = array_merge($params, $inparams);
        }
        if (!empty($filters['userids'])) {
            [$insql, $inparams] = $DB->get_in_or_equal($filters['userids'], SQL_PARAMS_NAMED, 'uid2');
            $userCourseFilters[] = "cccc.userid $insql";
            $params = array_merge($params, $inparams);
        }

        $limit = !empty($filters['limit']) ? (int) $filters['limit'] : 500;

        $sql = "SELECT
                    2 AS incoherence_type,
                    " . $DB->sql_concat("'2_'", 'sub.userid', "'_'", 'sub.courseid') . " AS pairkey,
                    sub.userid,
                    sub.courseid,
                    u.username, u.firstname, u.lastname, u.email AS useremail,
                    c.fullname AS coursename,
                    sub.first_crit_completed,
                    sub.last_crit_completed,
                    sub.validated_count,
                    course_total.total_count,
                    cc.id AS course_completion_id,
                    cc.timecompleted AS course_timecompleted,
                    cc.timeenrolled AS course_timeenrolled,
                    cc.timestarted AS course_timestarted,
                    cc.reaggregate
                FROM (
                    SELECT
                        cccc.userid,
                        cccc.course AS courseid,
                        MIN(cccc.timecompleted) AS first_crit_completed,
                        MAX(cccc.timecompleted) AS last_crit_completed,
                        COUNT(DISTINCT cccc.criteriaid) AS validated_count
                    FROM {course_completion_crit_compl} cccc
                    WHERE " . implode(' AND ', $userCourseFilters) . "
                    GROUP BY cccc.userid, cccc.course
                ) sub
                JOIN (
                    SELECT course AS courseid, COUNT(*) AS total_count
                    FROM {course_completion_criteria}
                    GROUP BY course
                ) course_total ON course_total.courseid = sub.courseid
                JOIN {user} u ON u.id = sub.userid
                JOIN {course} c ON c.id = sub.courseid
                LEFT JOIN {course_completions} cc
                    ON cc.userid = sub.userid AND cc.course = sub.courseid
                WHERE sub.validated_count = course_total.total_count
                  AND (cc.id IS NULL OR cc.timecompleted IS NULL)
                ORDER BY sub.courseid ASC, sub.userid ASC";

        $records = $DB->get_records_sql($sql, $params, 0, $limit);
        return array_values($records);
    }

    /**
     * Récupère timeenrolled depuis user_enrolments pour un (user, course).
     */
    public function get_user_enrolment_time(int $userid, int $courseid): int {
        global $DB;
        $sql = "SELECT MAX(ue.timecreated) AS t
                FROM {user_enrolments} ue
                JOIN {enrol} e ON e.id = ue.enrolid
                WHERE ue.userid = :uid AND e.courseid = :cid";
        $t = $DB->get_field_sql($sql, ['uid' => $userid, 'cid' => $courseid]);
        return $t ? (int) $t : 0;
    }
}
