<?php

namespace App\Security;

final class TeacherInterface
{
    public const ROUTES = [
        'app_teacher_dashboard', 'app_teacher_disciplines', 'app_teacher_discipline_show', 'app_teacher_discipline_edit',
        'app_teacher_discipline_topic_new', 'app_teacher_discipline_materials', 'app_teacher_resource_edit',
        'app_teacher_conference_start',
        'app_schedule', 'app_settings', 'app_lesson_show', 'app_lesson_edit',
        'app_lesson_material_new', 'app_lesson_material_edit', 'app_lesson_material_delete', 'app_lesson_material_download', 'app_lesson_material_view',
        'app_lesson_quiz_new', 'app_lesson_quiz_edit', 'app_lesson_quiz_show', 'app_lesson_quiz_result', 'app_lesson_quiz_preview',
        'app_discipline_grades', 'app_discipline_attendance', 'app_discipline_journal_save',
        'app_lesson_assignments', 'app_lesson_assignment_new', 'app_assignment_show', 'app_assignment_edit', 'app_assignment_delete',
        'app_assignment_reviews', 'app_submission_review', 'app_submission_download',
    ];
}
