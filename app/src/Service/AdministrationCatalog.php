<?php

namespace App\Service;

use App\Entity\Attendance;
use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\LessonMark;
use App\Entity\Schedule;
use App\Entity\User;
use App\Repository\GroupRepository;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;

final class AdministrationCatalog
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly GroupRepository $groups) {}

    public function students(bool $withoutGroup = false): array
    {
        $query = $this->manager->createQueryBuilder()->select('u', 'g')->from(User::class, 'u')->leftJoin('u.studentGroup', 'g')
            ->where("u.roles LIKE :role ESCAPE '!'")->setParameter('role', '%"ROLE!_STUDENT"%');
        if ($withoutGroup) $query->andWhere('u.studentGroup IS NULL');

        return $query->orderBy('u.fullName', 'ASC')->addOrderBy('u.id', 'ASC')->getQuery()->getResult();
    }

    public function teachers(): array
    {
        return $this->manager->createQueryBuilder()->select('u', 'COUNT(DISTINCT d.id) AS disciplinesCount', 'COUNT(DISTINCT g.id) AS groupsCount')
            ->from(User::class, 'u')->leftJoin(Discipline::class, 'd', 'WITH', 'u MEMBER OF d.teachers')->leftJoin('d.groups', 'g')
            ->where("u.roles LIKE :role ESCAPE '!'")->setParameter('role', '%"ROLE!_TEACHER"%')
            ->groupBy('u.id')->orderBy('u.fullName', 'ASC')->addOrderBy('u.id', 'ASC')->getQuery()->getResult();
    }

    public function disciplines(User $actor, bool $all): array
    {
        $query = $this->manager->createQueryBuilder()->select('d', 't', 'g')->from(Discipline::class, 'd')
            ->leftJoin('d.teachers', 't')->leftJoin('d.groups', 'g')->orderBy('d.name', 'ASC')->addOrderBy('g.name', 'ASC');
        if (!$all) $query->andWhere(':actor MEMBER OF d.teachers')->setParameter('actor', $actor);
        $disciplines = $query->getQuery()->getResult();
        $counts = array_column($this->manager->createQueryBuilder()->select('g.id', 'COUNT(u.id) AS total')->from(Group::class, 'g')
            ->leftJoin('g.students', 'u')->groupBy('g.id')->getQuery()->getArrayResult(), 'total', 'id');
        $averages = [];
        foreach ($this->manager->createQueryBuilder()->select('IDENTITY(l.discipline) AS id', 'AVG(m.grade * 100.0 / g.gradingScale) AS average')
            ->from(LessonMark::class, 'm')->join('m.lesson', 'l')->join('m.student', 's')->join('s.studentGroup', 'g')
            ->groupBy('l.discipline')->getQuery()->getArrayResult() as $row) $averages[$row['id']] = round((float) $row['average']);
        $rows = [];
        foreach ($disciplines as $discipline) {
            $rows[] = ['discipline' => $discipline,
                'studentsCount' => array_sum(array_map(static fn (Group $group) => (int) ($counts[$group->getId()] ?? 0), $discipline->getGroups()->toArray())),
                'average' => $averages[$discipline->getId()] ?? $discipline->getAverageScore()];
        }

        return $rows;
    }

    public function dashboard(User $actor): array
    {
        $groups = $this->groups->findManagedCatalog($actor, true);
        $teachers = $this->teachers();
        $grades = array_column($this->manager->createQueryBuilder()->select('g.id', 'AVG(m.grade) AS average')->from(LessonMark::class, 'm')
            ->join('m.student', 's')->join('s.studentGroup', 'g')->groupBy('g.id')->getQuery()->getArrayResult(), 'average', 'id');
        $attendance = array_column($this->manager->createQueryBuilder()->select('g.id', 'AVG(CASE WHEN a.present = true THEN 100.0 ELSE 0.0 END) AS percentage')
            ->from(Attendance::class, 'a')->join('a.student', 's')->join('s.studentGroup', 'g')->groupBy('g.id')->getQuery()->getArrayResult(), 'percentage', 'id');
        $years = $performance = [];
        foreach ($groups as $group) {
            $year = $group['year'] ?? 0;
            $years[$year] ??= ['year' => $year, 'students' => 0, 'groups' => 0];
            $years[$year]['students'] += (int) $group['studentsCount'];
            $years[$year]['groups']++;
            $performance[] = $group + ['average' => isset($grades[$group['id']]) ? round((float) $grades[$group['id']], 1) : null,
                'attendance' => isset($attendance[$group['id']]) ? round((float) $attendance[$group['id']]) : null];
        }
        ksort($years);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Kyiv'));
        $start = $today->modify('monday this week');
        $lessons = $this->manager->createQueryBuilder()->select('COUNT(s.id)')->from(Schedule::class, 's')
            ->where('s.lessonDate >= :start AND s.lessonDate <= :end')
            ->setParameter('start', $start, 'date_immutable')->setParameter('end', $start->modify('+6 days'), 'date_immutable')->getQuery()->getSingleScalarResult();

        $date = new \IntlDateFormatter('uk_UA', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'Europe/Kyiv', \IntlDateFormatter::GREGORIAN, 'EEEE, d MMMM y');
        $todayLabel = $date->format($today);

        return ['groups' => $groups, 'studentsByYear' => $years, 'performance' => $performance, 'todayLabel' => mb_strtoupper(mb_substr($todayLabel, 0, 1)).mb_substr($todayLabel, 1),
            'totals' => ['students' => count($this->students()), 'groups' => count($groups), 'teachers' => count($teachers),
                'disciplines' => $this->manager->getRepository(Discipline::class)->count([]), 'lessons' => (int) $lessons]];
    }
}
