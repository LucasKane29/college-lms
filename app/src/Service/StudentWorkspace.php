<?php

namespace App\Service;

use App\Entity\{Assignment, AssignmentSubmission, Attendance, Discipline, LessonMark, LessonQuiz, ModuleMark, QuizAttempt, Schedule, User};
use Doctrine\ORM\EntityManagerInterface;

final class StudentWorkspace
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly ScheduleManager $schedule) {}

    public function courses(User $student): array
    {
        if (!$group = $student->getStudentGroup()) return [];

        return $this->manager->getRepository(Discipline::class)->createQueryBuilder('d')
            ->leftJoin('d.teachers', 't')->addSelect('t')
            ->andWhere(':group MEMBER OF d.groups')->setParameter('group', $group)
            ->orderBy('d.name', 'ASC')->getQuery()->getResult();
    }

    public function lessons(User $student, Discipline $course): array
    {
        return $this->manager->getRepository(Schedule::class)->findBy(
            ['group' => $student->getStudentGroup(), 'discipline' => $course],
            ['lessonDate' => 'ASC', 'pair' => 'ASC'],
        );
    }

    public function tasks(User $student, ?Discipline $course = null): array
    {
        if (!$group = $student->getStudentGroup()) return [];

        $rows = [];
        $now = new \DateTimeImmutable();
        foreach ([Assignment::class, LessonQuiz::class] as $class) {
            $query = $this->manager->getRepository($class)->createQueryBuilder('a')->addSelect('l', 'd')
                ->join('a.lesson', 'l')->join('l.discipline', 'd')
                ->where(':group MEMBER OF d.groups')
                ->andWhere('l.published = true')
                ->setParameter('group', $group);
            if ($course) $query->andWhere('d = :course')->setParameter('course', $course);
            if ($class === LessonQuiz::class) $query->andWhere('a.published = true');
            $items = $query->orderBy('a.id', 'DESC')->getQuery()->getResult();
            if (!$items) continue;

            $history = $class === Assignment::class
                ? $this->manager->getRepository(AssignmentSubmission::class)->findBy(['assignment' => $items, 'student' => $student])
                : $this->manager->getRepository(QuizAttempt::class)->findBy(['quiz' => $items, 'student' => $student], ['number' => 'DESC']);
            $latest = [];
            foreach ($history as $entry) {
                $id = $entry instanceof AssignmentSubmission ? $entry->getAssignment()->getId() : $entry->getQuiz()->getId();
                $latest[$id] ??= $entry;
            }
            foreach ($items as $task) {
                $quiz = $task instanceof LessonQuiz;
                $entry = $latest[$task->getId()] ?? null;
                $score = $entry instanceof QuizAttempt ? $entry->getScore() : $entry?->getGrade();
                $status = match (true) {
                    $score !== null => 'graded',
                    $entry !== null => 'submitted',
                    $task->getDeadline() !== null && $task->getDeadline() <= $now => 'overdue',
                    default => 'todo',
                };
                $rows[] = ['task' => $task, 'quiz' => $quiz, 'entry' => $entry, 'status' => $status,
                    'score' => $score, 'max' => $entry instanceof QuizAttempt ? $entry->getMaxScore() : ($quiz ? null : $group->getGradingScale())];
            }
        }
        usort($rows, static fn (array $a, array $b): int =>
            ($a['task']->getDeadline()?->getTimestamp() ?? PHP_INT_MAX) <=> ($b['task']->getDeadline()?->getTimestamp() ?? PHP_INT_MAX));

        return $rows;
    }

    public function performance(User $student, array $courses): array
    {
        $courseIds = array_fill_keys(array_map(static fn (Discipline $course) => $course->getId(), $courses), true);
        $grades = $byCourse = $modules = [];
        $present = $recorded = 0;
        foreach ($this->manager->getRepository(LessonMark::class)->findBy(['student' => $student]) as $mark) {
            $id = $mark->getLesson()->getDiscipline()->getId();
            if (!isset($courseIds[$id])) continue;
            $grades[] = $byCourse[$id][] = $mark->getGrade();
        }
        foreach ($this->manager->getRepository(ModuleMark::class)->findBy(['student' => $student]) as $mark) {
            if (isset($courseIds[$mark->getModule()->getDiscipline()->getId()])) $modules[] = $mark;
        }
        foreach ($this->manager->getRepository(Attendance::class)->findBy(['student' => $student]) as $attendance) {
            if (!isset($courseIds[$attendance->getLesson()->getDiscipline()->getId()])) continue;
            ++$recorded;
            if ($attendance->isPresent()) ++$present;
        }
        $average = self::average($grades);
        $courseAverages = array_map(self::average(...), $byCourse);
        $attendanceRate = $recorded ? round(100 * $present / $recorded) : null;

        return compact('average', 'courseAverages', 'modules', 'attendanceRate');
    }

    public function today(User $student): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Kyiv'));
        $lessons = $this->schedule->lessons($today, $today, $this->schedule->visibleGroups($student));
        $formatter = new \IntlDateFormatter('uk_UA', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'Europe/Kyiv');

        return ['todayLabel' => $formatter->format($today), 'todayLessons' => array_filter($lessons,
            static fn (Schedule $lesson) => $lesson->getDiscipline()->getGroups()->contains($student->getStudentGroup()))];
    }

    private static function average(array $grades): ?float
    {
        return $grades ? round(array_sum($grades) / count($grades), 1) : null;
    }
}
