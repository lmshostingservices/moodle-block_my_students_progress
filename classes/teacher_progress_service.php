<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Teacher progress service for fetching course and student progress data.
 *
 * Performance notes (v1.x.x rewrite):
 *
 * Original code made ~4,100 DB queries for 3 courses × 30 students × 20 activities because:
 *  - get_fast_modinfo($course, $userid) called TWICE per student (progress + activities method).
 *  - completion->get_data($cm, true, $userid) called once per activity per student, TWICE over.
 *  - get_student_enrol_date() and get_completion_date() made separate DB calls per student.
 *  - has_capability() checked per enrolled user to filter out teachers.
 *
 * Rewrite reduces this to ~6 queries per course:
 *  1. get_enrolled_users (students)
 *  2. get_enrolled_users (teachers, for exclusion set)
 *  3. get_bulk_enrol_dates (all students, one query)
 *  4. get_bulk_completion_dates (all students, one query)
 *  5. get_fast_modinfo (once per course, no userid)
 *  6. get_bulk_completion_states (one query over course_modules_completion for all students × CMs)
 *
 * @package    block_my_students_progress
 * @copyright  2025 AI Grader <support@lmshostingservices.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_my_students_progress;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');

/**
 * Builds the course and student progress data shown in the block.
 */
class teacher_progress_service {
    /**
     * Get all courses a teacher can view student progress for.
     *
     * @param int $userid The teacher's user ID
     * @return array Template-ready data
     */
    public function get_teacher_courses($userid) {

        $courses = $this->get_teaching_courses($userid);

        if (empty($courses)) {
            return [
                'hascourses'    => false,
                'categories'    => [],
                'totalcourses'  => 0,
                'totalstudents' => 0,
            ];
        }

        $categories = $this->get_categories($courses);
        $grouped    = [];
        // Unique learners across every course, so a student in three courses counts once.
        $uniquestudents = [];

        foreach ($courses as $course) {
            $catid = $course->category;
            if (!isset($grouped[$catid])) {
                $grouped[$catid] = [
                    'categoryid'    => $catid,
                    'categoryname'  => $categories[$catid] ?? 'Uncategorized',
                    'courses'       => [],
                    'catcompleted'  => 0,
                    'catinprogress' => 0,
                    'catnotstarted' => 0,
                ];
            }

            $coursedata = $this->build_course_data($course);
            $grouped[$catid]['courses'][] = $coursedata;
            foreach ($coursedata['students'] as $student) {
                $uniquestudents[$student['studentid']] = true;
            }

            if ($coursedata['avgprogress'] >= 100) {
                $grouped[$catid]['catcompleted']++;
            } else if ($coursedata['avgprogress'] > 0) {
                $grouped[$catid]['catinprogress']++;
            } else {
                $grouped[$catid]['catnotstarted']++;
            }
        }

        foreach ($grouped as $catid => &$catdata) {
            $total    = count($catdata['courses']);
            $remaining = $total - $catdata['catcompleted'];
            $catdata['catremaining'] = $remaining;
            $catdata['coursecount']  = $total;

            if ($catdata['catcompleted'] == $total && $total > 0) {
                $catdata['catstatus']      = 'complete';
                $catdata['catstatusclass'] = 'msp-cat-complete';
                $catdata['catallcomplete'] = true;
            } else if ($catdata['catinprogress'] > 0 || $catdata['catcompleted'] > 0) {
                $catdata['catstatus']      = 'inprogress';
                $catdata['catstatusclass'] = 'msp-cat-in-progress';
                $catdata['catallcomplete'] = false;
            } else {
                $catdata['catstatus']      = 'notstarted';
                $catdata['catstatusclass'] = 'msp-cat-not-started';
                $catdata['catallcomplete'] = false;
            }
        }
        unset($catdata);

        return [
            'hascourses'    => true,
            'categories'    => array_values($grouped),
            'totalcourses'  => count($courses),
            'totalstudents' => count($uniquestudents),
        ];
    }

    /**
     * Get courses where user has teacher capabilities.
     *
     * @param int $userid The user ID
     * @return array Array of course objects
     */
    private function get_teaching_courses($userid) {

        $courses = enrol_get_users_courses(
            $userid,
            true,
            'id, fullname, shortname, category, enddate, startdate, visible'
        );
        $teachingcourses = [];

        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            // Only the block's own capability counts. Students hold moodle/course:viewparticipants
            // by default, so checking it here showed learners their classmates' progress.
            if (has_capability('block/my_students_progress:viewstudentprogress', $context, $userid)) {
                $teachingcourses[$course->id] = $course;
            }
        }

        return $teachingcourses;
    }

    /**
     * Get category names for the supplied courses (single bulk query).
     *
     * @param array $courses Array of course objects
     * @return array Category ID => name mapping
     */
    private function get_categories($courses) {
        global $DB;

        $catids = array_unique(array_column($courses, 'category'));
        if (empty($catids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($catids);
        $cats = $DB->get_records_sql(
            "SELECT id, name FROM {course_categories} WHERE id $insql",
            $params
        );

        $result = [];
        foreach ($cats as $cat) {
            $result[$cat->id] = format_string($cat->name);
        }
        return $result;
    }

    /**
     * Build course data for one course.
     *
     * RC1-RC6 fixes applied here:
     *  - get_fast_modinfo called ONCE per course (no userid) instead of twice per student.
     *  - All completion states loaded in ONE SQL query via get_bulk_completion_states().
     *  - Enrol dates loaded in ONE SQL query via get_bulk_enrol_dates().
     *  - Course completion dates loaded in ONE SQL query via get_bulk_completion_dates().
     *  - Teacher exclusion done with 2 get_enrolled_users() calls, not N has_capability() calls.
     *
     * @param object $course Course object
     * @return array Course data for template
     */
    private function build_course_data($course) {
        $students     = $this->get_enrolled_students($course->id);
        $studentcount = count($students);

        $courseurl = new \moodle_url('/course/view.php', ['id' => $course->id]);
        $startdate = $course->startdate > 0
            ? userdate($course->startdate, get_string('strftimedateshort')) : '';
        $enddate   = $course->enddate > 0
            ? userdate($course->enddate, get_string('strftimedateshort')) : '';

        $base = [
            'courseid'         => $course->id,
            'coursename'       => format_string($course->fullname),
            'courseurl'        => $courseurl->out(false),
            'studentcount'     => $studentcount,
            'hasstudents'      => $studentcount > 0,
            'completedcount'   => 0,
            'inprogresscount'  => 0,
            'notstartedcount'  => 0,
            'avgprogress'      => 0,
            'avgprogresswidth' => 0,
            'startdate'        => $startdate,
            'hasstartdate'     => !empty($startdate),
            'enddate'          => $enddate,
            'hasenddate'       => !empty($enddate),
            'enddatesort'      => $course->enddate > 0
                ? date('Y-m-d', $course->enddate) : '9999-12-31',
            'students'         => [],
        ];

        if ($studentcount === 0) {
            return $base;
        }

        $studentids = array_column(array_values($students), 'id');

        // RC4 fix: bulk-load enrol dates — one query for all students.
        $enrolldates = $this->get_bulk_enrol_dates($course->id, $studentids);

        // RC5 fix: bulk-load course completion dates — one query for all students.
        $completiondates = $this->get_bulk_completion_dates($course->id, $studentids);

        // RC1+RC2+RC3 fix: load activity structure ONCE (course-level modinfo, no userid),
        // then fetch all completion states for all students in one SQL query.
        $completion     = new \completion_info($course);
        $trackablecmids = [];
        $cminfomap      = [];

        if ($completion->is_enabled()) {
            // The get_fast_modinfo call without a userid returns course-level structure — called once,
            // not once-per-student as the original code did.
            $modinfo = get_fast_modinfo($course);
            foreach ($modinfo->get_cms() as $cm) {
                if ($cm->completion == COMPLETION_TRACKING_NONE) {
                    continue;
                }
                if (!$cm->visible) {
                    continue;
                }
                $trackablecmids[]   = $cm->id;
                $cminfomap[$cm->id] = $cm;
            }
        }

        $trackablecount = count($trackablecmids);

        // One SQL query covering all students × all trackable CMs — replaces the
        // N×M×2 completion->get_data() calls that ran in the original code.
        $bulkcompletions = $this->get_bulk_completion_states($trackablecmids, $studentids);

        $completedcount  = 0;
        $inprogresscount = 0;
        $notstartedcount = 0;
        $totalprogress   = 0;
        $studentlist     = [];

        foreach ($students as $student) {
            $usercompletions = $bulkcompletions[$student->id] ?? [];

            $usercompleted = 0;
            foreach ($trackablecmids as $cmid) {
                $state = $usercompletions[$cmid] ?? COMPLETION_INCOMPLETE;
                if ($state == COMPLETION_COMPLETE || $state == COMPLETION_COMPLETE_PASS) {
                    $usercompleted++;
                }
            }

            $progress     = $trackablecount > 0
                ? (int)round(($usercompleted / $trackablecount) * 100) : 0;
            $iscompleted  = $progress >= 100;
            $isinprogress = $progress > 0 && $progress < 100;
            $isnotstarted = $progress == 0;

            if ($iscompleted) {
                $completedcount++;
            } else if ($isinprogress) {
                $inprogresscount++;
            } else {
                $notstartedcount++;
            }

            $totalprogress += $progress;

            // Build activity list from pre-loaded in-memory data — zero extra DB queries.
            $activities = [];
            foreach ($cminfomap as $cmid => $cm) {
                $state      = $usercompletions[$cmid] ?? COMPLETION_INCOMPLETE;
                $iscomplete = ($state == COMPLETION_COMPLETE || $state == COMPLETION_COMPLETE_PASS);
                $isfailed   = ($state == COMPLETION_COMPLETE_FAIL);
                $ispending  = !$iscomplete && !$isfailed;
                $url = new \moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);

                $activities[] = [
                    'cmid'       => $cm->id,
                    'name'       => format_string($cm->name),
                    'modname'    => $cm->modname,
                    'iscomplete' => $iscomplete,
                    'isfailed'   => $isfailed,
                    'ispending'  => $ispending,
                    'url'        => $url->out(false),
                ];
            }

            $activitycount = count($activities);

            $studentlist[] = [
                'studentid'     => $student->id,
                'studentname'   => fullname($student),
                'email'         => $student->email,
                'progress'      => $progress,
                'progresswidth' => min(100, max(0, $progress)),
                'iscompleted'   => $iscompleted,
                'isinprogress'  => $isinprogress,
                'isnotstarted'  => $isnotstarted,
                'status'        => $iscompleted ? 'completed' : ($isinprogress ? 'inprogress' : 'notstarted'),
                'statusclass'   => $iscompleted ? 'msp-complete' : ($isinprogress ? 'msp-in-progress' : 'msp-not-started'),
                'enroldate'     => $enrolldates[$student->id] ?? '',
                'completeddate' => $iscompleted ? ($completiondates[$student->id] ?? '') : '',
                'activities'    => array_slice($activities, 0, 8),
                'hasactivities' => $activitycount > 0,
                'activitycount' => $activitycount,
                'hasmore'       => $activitycount > 8,
                'morecount'     => max(0, $activitycount - 8),
            ];
        }

        $avgprogress = $studentcount > 0 ? round($totalprogress / $studentcount) : 0;

        return array_merge($base, [
            'completedcount'   => $completedcount,
            'inprogresscount'  => $inprogresscount,
            'notstartedcount'  => $notstartedcount,
            'avgprogress'      => $avgprogress,
            'avgprogresswidth' => min(100, max(0, $avgprogress)),
            'students'         => $studentlist,
        ]);
    }

    /**
     * Get enrolled students for a course.
     *
     * RC6 fix: the original code called has_capability() per user to exclude teachers,
     * creating an N+1 pattern. Now uses two get_enrolled_users() calls: one for all
     * enrolled users and one to identify teachers, then excludes by set lookup.
     *
     * @param int $courseid The course ID
     * @return array Array of student user objects, keyed by user ID
     */
    private function get_enrolled_students($courseid) {
        $context  = \context_course::instance($courseid);
        $allusers = get_enrolled_users(
            $context,
            '',
            0,
            'u.id, u.firstname, u.lastname, u.email, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
            'u.lastname, u.firstname'
        );

        // Identify users with course-update capability (teachers/managers) in one call
        // rather than one has_capability() check per enrolled user.
        $teachers   = get_enrolled_users($context, 'moodle/course:update', 0, 'u.id');
        $teacherids = array_fill_keys(array_keys($teachers), true);

        return array_filter($allusers, fn($u) => !isset($teacherids[$u->id]));
    }

    /**
     * Bulk-load all activity completion states for the given CMs and users.
     *
     * Returns a nested map: $result[$userid][$cmid] = completionstate (int).
     * Missing entries mean COMPLETION_INCOMPLETE (0).
     *
     * Replaces the N×M×2 completion->get_data() calls from the original code.
     *
     * @param int[] $cmids   Course-module IDs to check (must be non-empty)
     * @param int[] $userids Student user IDs to check (must be non-empty)
     * @return array Nested [userid][cmid] => completionstate map
     */
    private function get_bulk_completion_states(array $cmids, array $userids): array {
        global $DB;

        if (empty($cmids) || empty($userids)) {
            return [];
        }

        [$cmsql, $cmparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        [$usql, $uparams]  = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');

        $rows = $DB->get_records_sql(
            "SELECT id, userid, coursemoduleid, completionstate
               FROM {course_modules_completion}
              WHERE coursemoduleid $cmsql AND userid $usql",
            array_merge($cmparams, $uparams)
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row->userid][(int)$row->coursemoduleid] = (int)$row->completionstate;
        }
        return $result;
    }

    /**
     * Bulk-load enrolment dates for all students in a course.
     *
     * RC4 fix: replaces per-student get_student_enrol_date() DB calls.
     *
     * @param int   $courseid The course ID
     * @param int[] $userids  Student user IDs
     * @return array userid => formatted date string
     */
    private function get_bulk_enrol_dates(int $courseid, array $userids): array {
        global $DB;

        if (empty($userids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['courseid'] = $courseid;

        $rows = $DB->get_records_sql(
            "SELECT ue.userid, MIN(ue.timecreated) AS enroldate
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid $insql AND e.courseid = :courseid
              GROUP BY ue.userid",
            $params
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row->userid] = $row->enroldate > 0
                ? userdate($row->enroldate, get_string('strftimedateshort'))
                : '';
        }
        return $result;
    }

    /**
     * Bulk-load course completion dates for all students in a course.
     *
     * RC5 fix: replaces per-student get_completion_date() DB calls.
     *
     * @param int   $courseid The course ID
     * @param int[] $userids  Student user IDs
     * @return array userid => formatted date string (only entries where completed)
     */
    private function get_bulk_completion_dates(int $courseid, array $userids): array {
        global $DB;

        if (empty($userids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['courseid'] = $courseid;

        $rows = $DB->get_records_sql(
            "SELECT userid, timecompleted
               FROM {course_completions}
              WHERE course = :courseid AND userid $insql AND timecompleted IS NOT NULL",
            $params
        );

        $result = [];
        foreach ($rows as $row) {
            if (!empty($row->timecompleted)) {
                $result[(int)$row->userid] =
                    userdate($row->timecompleted, get_string('strftimedateshort'));
            }
        }
        return $result;
    }
}
