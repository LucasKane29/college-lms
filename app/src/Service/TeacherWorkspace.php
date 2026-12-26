<?php

namespace App\Service;

use App\Entity\{AssignmentSubmission, Discipline, Group, LessonMark, Schedule, User};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class TeacherWorkspace
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly AdministrationCatalog $catalog, private readonly ScheduleManager $schedule) {}
    public function courses(User $teacher): array
    {
        $rows = $this->catalog->disciplines($teacher, false);
        $groups = [];
        foreach ($rows as $row) foreach ($row['discipline']->getGroups() as $group) $groups[$group->getId()] = $group;
        $students = (int) $this->manager->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u')->where('u.studentGroup IN (:groups)')->setParameter('groups', array_keys($groups) ?: [0])->getQuery()->getSingleScalarResult();
        return ['rows' => $rows, 'groupsCount' => count($groups), 'studentsCount' => $students];
    }
    public function submissions(User $teacher, bool $pending = false): QueryBuilder
    {
        $query = $this->manager->createQueryBuilder()->select('s', 'a', 'l', 'd', 'u', 'g')->from(AssignmentSubmission::class, 's')
            ->join('s.assignment', 'a')->join('a.lesson', 'l')->join('l.discipline', 'd')->join('s.student', 'u')->join('u.studentGroup', 'g')
            ->where(':teacher MEMBER OF d.teachers')->andWhere('g MEMBER OF d.groups')->setParameter('teacher', $teacher)->orderBy('s.submittedAt', 'ASC');
        if ($pending) $query->andWhere('s.grade IS NULL');
        return $query;
    }
    public function dashboard(User $teacher): array
    {
        $data = $this->courses($teacher);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Kyiv'));
        $groups = $this->schedule->visibleGroups($teacher);
        $average = $this->manager->createQueryBuilder()->select('AVG(m.grade * 100.0 / g.gradingScale)')->from(LessonMark::class, 'm')
            ->join('m.lesson', 'l')->join('l.discipline', 'd')->join('m.student', 'u')->join('u.studentGroup', 'g')
            ->where(':teacher MEMBER OF d.teachers')->andWhere('g MEMBER OF d.groups')->setParameter('teacher', $teacher)->getQuery()->getSingleScalarResult();
        $formatter = new \IntlDateFormatter('uk_UA', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'Europe/Kyiv', \IntlDateFormatter::GREGORIAN, 'EEEE, d MMMM y');
        return $data + ['today' => $today, 'todayLabel' => $formatter->format($today), 'todayLessons' => $this->schedule->lessons($today, $today, $groups, $teacher),
            'average' => $average === null ? null : round((float) $average), 'pendingCount' => (int) (clone $this->submissions($teacher, true))->select('COUNT(s.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult(),
            'pendingReviews' => $this->submissions($teacher, true)->setMaxResults(12)->getQuery()->getResult()];
    }
}
