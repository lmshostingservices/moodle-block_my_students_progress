# Changelog - My Students Progress Block

All notable changes to this plugin will be documented in this file.

## [1.0.12] - 2026-12-06

### Changed
- Rewrote the README with a proper description, requirements and installation steps. No change to
  how the block works.

## [1.0.11] - 2026-12-06

### Security
- **Learners could see their classmates' progress.** A course counted as "taught" when the user
  had `moodle/course:viewparticipants`, which students hold by default. On a dashboard that shows
  the block to everyone, every learner saw each classmate's name and completion. Only
  `block/my_students_progress:viewstudentprogress` (teacher, non-editing teacher, manager) now counts.
- People who teach no courses no longer see the block (the empty state still shows in editing mode).
- The Students counter counted a learner once per course (6 courses of 12 showed 72). It now counts each learner once.
- Non-editing teachers were listed as students. Only users Moodle tracks for completion are listed now.

### Changed
- Declared support for Moodle 4.1 to 5.3 (checked on 5.3.2).
- Added PHPUnit coverage and Moodle plugin CI.

## [1.0.8] - 2026-04-23

### Fixed
- **sectionerror on admin/settings.php?section=blocksettingmy_students_progress**: Block had no
  settings.php file, so Moodle never registered the blocksettingmy_students_progress section in
  the admin tree. Visiting the settings URL from the Quick Links block threw a moodle_exception
  (sectionerror). Added a minimal settings.php with a $hassiteconfig guard and informational
  heading. No DB schema changes.

## [1.0.6] - 2026-03-11

### Performance
- PERF: Eliminated ~4,100 DB queries per page load for a typical teacher (3 courses, 30 students, 20 activities).
- PERF: `get_fast_modinfo()` now called once per course instead of twice per student (was called in both `get_student_course_progress()` and `get_student_activity_completions()` per student).
- PERF: All activity completion states now fetched in a single bulk SQL query against `course_modules_completion` instead of one `completion->get_data()` call per activity per student (previously called twice over — once for progress, once for activity list).
- PERF: Enrolment dates now loaded with a single GROUP-BY query for all students instead of one query per student.
- PERF: Course completion dates now loaded with a single query for all students instead of one query per student.
- PERF: Teacher exclusion in `get_enrolled_students()` replaced per-user `has_capability()` loop with two `get_enrolled_users()` calls and a set-based exclusion.
- Result: page load for a teacher with 3 courses and 30 students reduces from approximately 4,100 queries to approximately 18 queries (230x reduction).

## [1.0.2] - 2025-12-24

### Fixed
- Rebuilt AMD minified JavaScript for working filter/sort buttons
- Ensured all event handlers are properly compiled in my_students_progress.min.js

## [1.0.1] - 2025-12-24

### Fixed
- Rebuilt AMD minified JavaScript with esbuild

## [1.0.0] - 2025-12-24

### Added
- Initial release: Teacher view of student progress across courses
- Course search box with debounced filtering
- Student search box to filter by student name
- Pill-style filter labels (All, Completed, In Progress, Not Started)
- Sort by course name, progress, or student count
- Category-based course grouping with collapse/expand
- Per-course student dropdown with progress display
- Inline dates (Start, Completion, Expiry) for each course
- Student statistics pills showing completed/in-progress/not-started counts
- Circular progress indicator with average course progress
- Premium SaaS styling matching AI Grader design system
- Full Moodle 4.1 - 5.0 compatibility
