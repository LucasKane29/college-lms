<?php

namespace App\Security;

final class StudentInterface
{
    public const ROUTES = [
        'app_student_dashboard', 'app_student_disciplines', 'app_student_course',
        'app_student_conference_join',
        'app_student_group', 'app_student_teachers', 'app_student_assignments',
        'app_student_assignment', 'app_student_submission_download',
        'app_student_grades', 'app_student_notifications', 'app_student_search',
        'app_schedule', 'app_settings', 'app_student_photo', 'app_lesson_show', 'app_lesson_material_view',
        'app_lesson_material_download', 'app_lesson_quiz_show', 'app_lesson_quiz_take', 'app_lesson_quiz_result',
    ];
}
