<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Repository\LessonTopicRepository;
use App\Entity\AssignmentSubmission;
use App\Entity\Discipline;
use App\Security\LessonVoter;
use App\Security\UserRole;
use App\Service\StudentWorkspace;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class LearningController extends AbstractController
{
    #[Route('/student/dashboard', name: 'app_student_dashboard', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function dashboard(StudentWorkspace $workspace): Response
    {
        $student = $this->getUser();
        $courses = $workspace->courses($student);
        $tasks = $workspace->tasks($student);

        return $this->render('student/dashboard.html.twig', [
            'group' => $student->getStudentGroup(), 'tasks' => $tasks,
        ] + $workspace->performance($student, $courses) + $workspace->today($student));
    }

    #[Route('/student/disciplines', name: 'app_student_disciplines', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function disciplines(StudentWorkspace $workspace): Response
    {
        $student = $this->getUser();
        $courses = $workspace->courses($student);

        return $this->render('student/courses.html.twig', ['courses' => $courses, 'group' => $student->getStudentGroup()]
            + $workspace->performance($student, $courses));
    }

    #[Route('/student/disciplines/{id}', name: 'app_student_course', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function course(int $id, EntityManagerInterface $manager, StudentWorkspace $workspace, LessonTopicRepository $topics): Response
    {
        $course = $manager->find(Discipline::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::VIEW, $course);
        $student = $this->getUser();
        $lessons = $workspace->lessons($student, $course);
        $scheduledTopicIds = [];
        foreach ($lessons as $slot) {
            if ($topic = $slot->getTopic()) $scheduledTopicIds[$topic->getId()] = true;
        }

        return $this->render('student/course.html.twig', [
            'course' => $course, 'lessons' => $lessons,
            'sharedTopics' => array_filter($topics->publishedForCourse($course), static fn ($topic) => !isset($scheduledTopicIds[$topic->getId()])),
            'tasks' => $workspace->tasks($student, $course),
        ] + $workspace->performance($student, [$course]));
    }

    #[Route('/student/assignments', name: 'app_student_assignments', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function assignments(Request $request, StudentWorkspace $workspace): Response
    {
        $tasks = $workspace->tasks($this->getUser());
        $filter = $request->query->getString('filter', 'all');
        $active = array_filter($tasks, static fn ($row) => in_array($row['status'], ['todo', 'overdue'], true));
        $done = array_filter($tasks, static fn ($row) => in_array($row['status'], ['submitted', 'graded'], true));

        return $this->render('student/assignments.html.twig', [
            'tasks' => match ($filter) { 'active' => $active, 'done' => $done, default => $tasks },
            'filter' => $filter, 'counts' => ['all' => count($tasks), 'active' => count($active), 'done' => count($done)],
        ]);
    }

    #[Route('/student/grades', name: 'app_student_grades', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function grades(StudentWorkspace $workspace): Response
    {
        $student = $this->getUser();
        $courses = $workspace->courses($student);

        return $this->render('student/grades.html.twig', ['courses' => $courses, 'scale' => $student->getStudentGroup()?->getGradingScale()]
            + $workspace->performance($student, $courses));
    }

    #[Route('/student/notifications', name: 'app_student_notifications', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function notifications(StudentWorkspace $workspace): Response
    {
        $notifications = [];
        foreach ($workspace->tasks($this->getUser()) as $row) {
            if ($date = $row['task']->getCreatedAt()) {
                $notifications[] = ['row' => $row, 'date' => $date, 'title' => $row['quiz'] ? 'Опубліковано тест' : 'Додано завдання'];
            }
            $submission = $row['entry'];
            if ($submission instanceof AssignmentSubmission && $submission->getReviewedAt()) {
                $notifications[] = ['row' => $row, 'date' => $submission->getReviewedAt(), 'title' => 'Роботу перевірено'];
            }
        }
        usort($notifications, static fn ($a, $b) => $b['date'] <=> $a['date']);

        return $this->render('student/notifications.html.twig', ['notifications' => $notifications]);
    }

    #[Route('/student/search', name: 'app_student_search', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function search(Request $request, StudentWorkspace $workspace, LessonTopicRepository $topics): Response
    {
        $student = $this->getUser();
        $query = mb_substr(trim($request->query->getString('q')), 0, 150);
        $results = [];
        if ($query !== '') {
            $matches = static fn (string $text): bool => mb_stripos($text, $query) !== false;
            foreach ($workspace->courses($student) as $course) {
                $url = $this->generateUrl('app_student_course', ['id' => $course->getId()]);
                if ($matches($course->getName())) $results['Дисципліни'][] = ['title' => $course->getName(), 'url' => $url];
                foreach ($course->getTeachers() as $teacher) {
                    if ($matches($teacher->getFullName())) $results['Викладачі'][$teacher->getId()] = [
                        'title' => $teacher->getFullName(), 'url' => $this->generateUrl('app_student_teachers'),
                    ];
                }
                foreach ($topics->publishedForCourse($course) as $lesson) {
                    if ($matches($lesson->getName())) $results['Заняття'][$lesson->getId()] = [
                        'title' => $lesson->getName(), 'url' => $this->generateUrl('app_lesson_show', ['id' => $lesson->getId()]),
                    ];
                }
            }
            foreach ($workspace->tasks($student) as $row) {
                $task = $row['task'];
                if ($matches($task->getTitle())) $results['Завдання'][] = ['title' => $task->getTitle(), 'url' => $this->generateUrl(
                    $row['quiz'] ? 'app_lesson_quiz_show' : 'app_student_assignment', ['id' => $task->getId()],
                )];
            }
            foreach ($student->getStudentGroup()?->getStudents() ?? [] as $peer) {
                if ($matches($peer->getFullName())) $results['Студенти групи'][] = [
                    'title' => $peer->getFullName(), 'url' => $this->generateUrl('app_student_group'),
                ];
            }
        }

        return $this->render('student/search.html.twig', compact('query', 'results'));
    }

    #[Route('/student/teachers', name: 'app_student_teachers', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function teachers(Request $request, UserRepository $users): Response
    {
        $group = $this->getUser()->getStudentGroup();

        return $this->render('learning/teachers.html.twig', $users->findTeachersForGroupPage(
            $group, $request->query->getInt('page', 1),
        ) + ['group' => $group]);
    }

    #[Route('/student/group', name: 'app_student_group', methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function group(Request $request, UserRepository $users): Response
    {
        $group = $this->getUser()->getStudentGroup();
        $result = null === $group
            ? ['users' => [], 'total' => 0, 'page' => 1, 'pages' => 1]
            : $users->findFilteredPage(['studentGroup' => $group, 'role' => UserRole::Student], $request->query->getInt('page', 1), 20);

        return $this->render('learning/group.html.twig', $result + ['group' => $group]);
    }

}
