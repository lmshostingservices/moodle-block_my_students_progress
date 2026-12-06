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

namespace block_my_students_progress;

#[\PHPUnit\Framework\Attributes\CoversClass(teacher_progress_service::class)]
/**
 * Tests for the teacher progress service.
 *
 * @package    block_my_students_progress
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_my_students_progress\teacher_progress_service
 */
final class teacher_progress_service_test extends \advanced_testcase {
    /**
     * Learners never get a course, teachers get the courses they teach.
     */
    public function test_only_teachers_see_courses(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $classmate = $gen->create_user();
        $assessor = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($student->id, $course->id, 'student');
        $gen->enrol_user($classmate->id, $course->id, 'student');
        $gen->enrol_user($assessor->id, $course->id, 'teacher');

        $service = new teacher_progress_service();

        $learnerview = $service->get_teacher_courses($student->id);
        $this->assertFalse($learnerview['hascourses']);
        $this->assertSame(0, $learnerview['totalstudents']);

        $teacherview = $service->get_teacher_courses($teacher->id);
        $this->assertTrue($teacherview['hascourses']);
        $this->assertSame(1, $teacherview['totalcourses']);
        $this->assertSame(2, $teacherview['totalstudents']);
    }
}
