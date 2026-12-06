/**
 * My Students Progress block JavaScript.
 *
 * @module     block_my_students_progress/my_students_progress
 * @copyright  2025 AI Grader <support@aigrader.io>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([], function() {
    'use strict';

    var pageState = {};

    /**
     * Init.
     */
    function init() {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function() {
                initBlock();
            });
        } else {
            initBlock();
        }
    }

    /**
     * Init block.
     */
    function initBlock() {
        var containers = document.querySelectorAll('[data-region="my-students-progress"]');

        if (containers.length === 0) {
            return;
        }

        containers.forEach(function(container) {
            initCategoryToggles(container);
            initBulkControls(container);
            initFilterSort(container);
            initPagination(container);
        });
    }

    /**
     * Init category toggles.
     *
     * @param {*} container container
     */
    function initCategoryToggles(container) {
        var categoryHeaders = container.querySelectorAll('.msp-category-header[data-action="toggle-category"]');

        categoryHeaders.forEach(function(header) {
            header.addEventListener('click', function(e) {
                e.preventDefault();
                toggleCategory(header);
            });

            header.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggleCategory(header);
                }
            });
        });
    }

    /**
     * Toggle category.
     *
     * @param {*} header header
     */
    function toggleCategory(header) {
        var category = header.closest('.msp-category');
        if (!category) {
            return;
        }

        var isExpanded = header.getAttribute('aria-expanded') === 'true';

        if (isExpanded) {
            header.setAttribute('aria-expanded', 'false');
            category.classList.add('msp-collapsed');
        } else {
            header.setAttribute('aria-expanded', 'true');
            category.classList.remove('msp-collapsed');
        }
    }

    /**
     * Init bulk controls.
     *
     * @param {*} container container
     */
    function initBulkControls(container) {
        var collapseAllBtn = container.querySelector('[data-action="collapse-all"]');
        var expandAllBtn = container.querySelector('[data-action="expand-all"]');

        if (collapseAllBtn) {
            collapseAllBtn.addEventListener('click', function(e) {
                e.preventDefault();
                collapseAllCategories(container);
            });
        }

        if (expandAllBtn) {
            expandAllBtn.addEventListener('click', function(e) {
                e.preventDefault();
                expandAllCategories(container);
            });
        }
    }

    /**
     * Collapse all categories.
     *
     * @param {*} container container
     */
    function collapseAllCategories(container) {
        var categories = container.querySelectorAll('.msp-category');

        categories.forEach(function(category) {
            var header = category.querySelector('.msp-category-header');
            if (header) {
                header.setAttribute('aria-expanded', 'false');
            }
            category.classList.add('msp-collapsed');
        });
    }

    /**
     * Expand all categories.
     *
     * @param {*} container container
     */
    function expandAllCategories(container) {
        var categories = container.querySelectorAll('.msp-category');

        categories.forEach(function(category) {
            var header = category.querySelector('.msp-category-header');
            if (header) {
                header.setAttribute('aria-expanded', 'true');
            }
            category.classList.remove('msp-collapsed');
        });
    }

    /**
     * Init filter sort.
     *
     * @param {*} container container
     */
    function initFilterSort(container) {
        var filterLabels = container.querySelectorAll('.msp-filter-label[data-filter]');
        filterLabels.forEach(function(label) {
            label.addEventListener('click', function(e) {
                e.preventDefault();
                filterLabels.forEach(function(l) {
                    l.classList.remove('msp-filter-active');
                });
                label.classList.add('msp-filter-active');
                var filterValue = label.getAttribute('data-filter');
                filterStudents(container, filterValue);
            });
        });

        var sortLabels = container.querySelectorAll('.msp-sort-label[data-sort]');
        sortLabels.forEach(function(label) {
            label.addEventListener('click', function(e) {
                e.preventDefault();
                sortLabels.forEach(function(l) {
                    l.classList.remove('msp-sort-active');
                });
                label.classList.add('msp-sort-active');
                var sortValue = label.getAttribute('data-sort');
                sortCourses(container, sortValue);
            });
        });

        var courseSearch = container.querySelector('[data-action="search-course"]');
        if (courseSearch) {
            var courseSearchTimeout = null;
            courseSearch.addEventListener('input', function() {
                clearTimeout(courseSearchTimeout);
                courseSearchTimeout = setTimeout(function() {
                    searchCourses(container, courseSearch.value);
                }, 200);
            });
        }

        var studentSearch = container.querySelector('[data-action="search-student"]');
        if (studentSearch) {
            var studentSearchTimeout = null;
            studentSearch.addEventListener('input', function() {
                clearTimeout(studentSearchTimeout);
                studentSearchTimeout = setTimeout(function() {
                    searchStudents(container, studentSearch.value);
                }, 200);
            });
        }
    }

    /**
     * Filter students.
     *
     * @param {*} container container
     * @param {*} filter filter
     */
    function filterStudents(container, filter) {
        var studentRows = container.querySelectorAll('.msp-student-row');

        studentRows.forEach(function(row) {
            var status = row.getAttribute('data-status');
            var show = false;

            switch (filter) {
                case 'all':
                    show = true;
                    break;
                case 'completed':
                    show = (status === 'completed');
                    break;
                case 'inprogress':
                    show = (status === 'inprogress');
                    break;
                case 'notstarted':
                    show = (status === 'notstarted');
                    break;
                default:
                    show = true;
            }

            // Use class instead of inline style for more reliable visibility detection
            if (show) {
                row.classList.remove('msp-filter-hidden');
            } else {
                row.classList.add('msp-filter-hidden');
            }
        });

        container.querySelectorAll('.msp-student-section').forEach(function(section) {
            var courseid = section.getAttribute('data-courseid');
            if (courseid && pageState[courseid]) {
                pageState[courseid].currentPage = 1;
                updatePagination(section, courseid);
            }
        });
    }

    /**
     * Sort courses.
     *
     * @param {*} container container
     * @param {*} sortBy sortBy
     */
    function sortCourses(container, sortBy) {
        var courseLists = container.querySelectorAll('.msp-courses');

        courseLists.forEach(function(list) {
            var courses = Array.from(list.querySelectorAll('.msp-course'));

            courses.sort(function(a, b) {
                if (sortBy === 'progress') {
                    var progressA = parseInt(a.getAttribute('data-progress') || '0', 10);
                    var progressB = parseInt(b.getAttribute('data-progress') || '0', 10);
                    return progressB - progressA;
                } else if (sortBy === 'name') {
                    var nameA = a.querySelector('.msp-course-name');
                    var nameB = b.querySelector('.msp-course-name');
                    var textA = nameA ? nameA.textContent.toLowerCase().trim() : '';
                    var textB = nameB ? nameB.textContent.toLowerCase().trim() : '';
                    return textA.localeCompare(textB);
                } else if (sortBy === 'students') {
                    var studentsA = parseInt(a.getAttribute('data-students') || '0', 10);
                    var studentsB = parseInt(b.getAttribute('data-students') || '0', 10);
                    return studentsB - studentsA;
                }
                return 0;
            });

            courses.forEach(function(course) {
                list.appendChild(course);
            });
        });
    }

    /**
     * Search courses.
     *
     * @param {*} container container
     * @param {*} query query
     */
    function searchCourses(container, query) {
        var courses = container.querySelectorAll('.msp-course');
        var normalizedQuery = query.toLowerCase().trim();

        courses.forEach(function(course) {
            var courseName = course.querySelector('.msp-course-name');
            var name = courseName ? courseName.textContent.toLowerCase().trim() : '';

            if (normalizedQuery === '' || name.indexOf(normalizedQuery) !== -1) {
                course.style.display = '';
            } else {
                course.style.display = 'none';
            }
        });

        updateCategoryCounts(container);
    }

    /**
     * Search students.
     *
     * @param {*} container container
     * @param {*} query query
     */
    function searchStudents(container, query) {
        var normalizedQuery = query.toLowerCase().trim();
        var studentRows = container.querySelectorAll('.msp-student-row');

        studentRows.forEach(function(row) {
            var studentName = row.querySelector('.msp-student-name');
            var name = studentName ? studentName.textContent.toLowerCase().trim() : '';

            if (normalizedQuery === '' || name.indexOf(normalizedQuery) !== -1) {
                row.classList.remove('msp-search-hidden');
            } else {
                row.classList.add('msp-search-hidden');
            }
        });

        container.querySelectorAll('.msp-student-section').forEach(function(section) {
            var courseid = section.getAttribute('data-courseid');
            if (courseid && pageState[courseid]) {
                pageState[courseid].currentPage = 1;
                updatePagination(section, courseid);
            }
        });
    }

    /**
     * Init pagination.
     *
     * @param {*} container container
     */
    function initPagination(container) {
        var studentSections = container.querySelectorAll('.msp-student-section');

        studentSections.forEach(function(section) {
            var courseid = section.getAttribute('data-courseid');
            if (!courseid) {
                return;
            }

            var studentList = section.querySelector('.msp-student-list');
            var allRows = studentList ? studentList.querySelectorAll('.msp-student-row') : [];

            pageState[courseid] = {
                currentPage: 1,
                pageSize: 20,
                totalStudents: allRows.length
            };

            updatePagination(section, courseid);

            var pageSizeBtns = section.querySelectorAll('.msp-page-size-btn');
            pageSizeBtns.forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var newSize = parseInt(btn.getAttribute('data-pagesize'), 10);

                    pageSizeBtns.forEach(function(b) {
                        b.classList.remove('msp-page-active');
                    });
                    btn.classList.add('msp-page-active');

                    pageState[courseid].pageSize = newSize;
                    pageState[courseid].currentPage = 1;
                    updatePagination(section, courseid);
                });
            });

            var prevBtn = section.querySelector('[data-action="prev-page"]');
            var nextBtn = section.querySelector('[data-action="next-page"]');

            if (prevBtn) {
                prevBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (pageState[courseid].currentPage > 1) {
                        pageState[courseid].currentPage--;
                        updatePagination(section, courseid);
                    }
                });
            }

            if (nextBtn) {
                nextBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var totalPages = getTotalPages(section, courseid);
                    if (pageState[courseid].currentPage < totalPages) {
                        pageState[courseid].currentPage++;
                        updatePagination(section, courseid);
                    }
                });
            }
        });
    }

    /**
     * Get visible rows.
     *
     * @param {*} section section
     */
    function getVisibleRows(section) {
        var studentList = section.querySelector('.msp-student-list');
        if (!studentList) {
            return [];
        }

        var allRows = studentList.querySelectorAll('.msp-student-row');
        return Array.from(allRows).filter(function(row) {
            // Check for filter-hidden and search-hidden classes (not inline styles)
            return !row.classList.contains('msp-filter-hidden') && !row.classList.contains('msp-search-hidden');
        });
    }

    /**
     * Get total pages.
     *
     * @param {*} section section
     * @param {*} courseid courseid
     */
    function getTotalPages(section, courseid) {
        var visibleRows = getVisibleRows(section);
        var pageSize = pageState[courseid].pageSize;
        return Math.max(1, Math.ceil(visibleRows.length / pageSize));
    }

    /**
     * Update pagination.
     *
     * @param {*} section section
     * @param {*} courseid courseid
     */
    function updatePagination(section, courseid) {
        var state = pageState[courseid];
        if (!state) {
            return;
        }

        var studentList = section.querySelector('.msp-student-list');
        if (!studentList) {
            return;
        }

        var allRows = studentList.querySelectorAll('.msp-student-row');
        var visibleRows = getVisibleRows(section);
        var totalPages = getTotalPages(section, courseid);

        if (state.currentPage > totalPages) {
            state.currentPage = totalPages;
        }

        var startIndex = (state.currentPage - 1) * state.pageSize;
        var endIndex = startIndex + state.pageSize;

        var visibleIndex = 0;
        allRows.forEach(function(row) {
            // Check for filter-hidden and search-hidden classes (not inline styles)
            if (row.classList.contains('msp-filter-hidden') || row.classList.contains('msp-search-hidden')) {
                row.classList.add('msp-page-hidden');
                return;
            }

            if (visibleIndex >= startIndex && visibleIndex < endIndex) {
                row.classList.remove('msp-page-hidden');
            } else {
                row.classList.add('msp-page-hidden');
            }
            visibleIndex++;
        });


        var showingEl = section.querySelector('.msp-page-showing');
        if (showingEl) {
            var start = visibleRows.length > 0 ? startIndex + 1 : 0;
            var end = Math.min(endIndex, visibleRows.length);
            showingEl.textContent = start + '-' + end;
        }

        var currentPageEl = section.querySelector('.msp-current-page');
        var totalPagesEl = section.querySelector('.msp-total-pages');
        if (currentPageEl) {
            currentPageEl.textContent = state.currentPage;
        }
        if (totalPagesEl) {
            totalPagesEl.textContent = totalPages;
        }

        var prevBtn = section.querySelector('[data-action="prev-page"]');
        var nextBtn = section.querySelector('[data-action="next-page"]');

        if (prevBtn) {
            prevBtn.disabled = state.currentPage <= 1;
        }
        if (nextBtn) {
            nextBtn.disabled = state.currentPage >= totalPages;
        }
    }

    /**
     * Update category counts.
     *
     * @param {*} container container
     */
    function updateCategoryCounts(container) {
        var categories = container.querySelectorAll('.msp-category');

        categories.forEach(function(category) {
            var allCourses = category.querySelectorAll('.msp-course');
            var visibleCourses = Array.from(allCourses).filter(function(c) {
                return c.style.display !== 'none';
            });

            if (visibleCourses.length === 0) {
                category.style.display = 'none';
            } else {
                category.style.display = '';
            }
        });
    }

    return {
        init: init
    };
});
