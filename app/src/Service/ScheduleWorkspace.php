<?php

namespace App\Service;

use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\Pair;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ScheduleWorkspace
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly ScheduleManager $schedule, private readonly ScheduleCalendar $calendar) {}

    public function view(array $input, User $actor): array
    {
        $legacy = $this->calendar->buildEditor($input);
        $allGroups = $this->schedule->visibleGroups($actor);
        $selectedGroup = isset($input['group']) ? ($this->manager->find(Group::class, $input['group']) ?? throw new NotFoundHttpException()) : null;
        $selectedDiscipline = isset($input['discipline']) ? ($this->manager->find(Discipline::class, $input['discipline']) ?? throw new NotFoundHttpException()) : null;
        $teacher = UserRole::Teacher === $actor->getRole() ? $actor : null;
        if ($teacher && (($selectedGroup && !in_array($selectedGroup, $allGroups, true)) || ($selectedDiscipline && !$selectedDiscipline->hasTeacher($teacher)))) throw new AccessDeniedHttpException();
        $student = $actor->getRole() === UserRole::Student;
        if ($student && (($selectedGroup && $selectedGroup !== $actor->getStudentGroup())
            || ($selectedDiscipline && !$selectedDiscipline->getGroups()->contains($actor->getStudentGroup())))) {
            throw new AccessDeniedHttpException();
        }
        $days = [];
        for ($day = $legacy['from']; $day <= $legacy['to']; $day = $day->modify('+1 day')) $days[] = $day;
        $mode = count($days) <= 7 ? 'week' : (count($days) <= 31 ? 'month' : 'year');
        $groups = $selectedGroup ? [$selectedGroup] : $allGroups;
        $lessons = $this->schedule->lessons($legacy['from'], $legacy['to'], $groups, $teacher);
        $grid = $daily = [];
        foreach ($lessons as $lesson) {
            if ($student && (!$lesson->getDiscipline()->getGroups()->contains($actor->getStudentGroup())
                || ($selectedDiscipline && $lesson->getDiscipline() !== $selectedDiscipline))) continue;
            $date = $lesson->getLessonDate()->format('Y-m-d');
            $grid[$date][$lesson->getPair()->getId()][] = $lesson;
            $daily[$date][] = $lesson;
        }
        $query = $this->manager->getRepository(Discipline::class)->createQueryBuilder('d')->leftJoin('d.teachers', 't')->addSelect('t')->orderBy('d.name', 'ASC');
        if ($teacher) $query->andWhere(':teacher MEMBER OF d.teachers')->setParameter('teacher', $teacher);
        if ($student) $query->andWhere(':group MEMBER OF d.groups')->setParameter('group', $actor->getStudentGroup()?->getId() ?? 0);
        $months = [];
        $first = $mode === 'year' ? $legacy['from']->modify('first day of January') : $legacy['from']->modify('first day of this month');
        $last = $mode === 'year' ? $legacy['to']->modify('first day of December') : $legacy['to']->modify('first day of this month');
        $names = ['Січень', 'Лютий', 'Березень', 'Квітень', 'Травень', 'Червень', 'Липень', 'Серпень', 'Вересень', 'Жовтень', 'Листопад', 'Грудень'];
        for ($month = $first; $month <= $last; $month = $month->modify('first day of next month')) {
            $cells = array_fill(0, (int) $month->format('N') - 1, null);
            for ($number = 1; $number <= (int) $month->format('t'); $number++) $cells[] = $month->setDate((int) $month->format('Y'), (int) $month->format('m'), $number);
            while (count($cells) % 7) $cells[] = null;
            $months[] = ['label' => $names[(int) $month->format('n') - 1].' '.$month->format('Y'), 'days' => $cells, 'year' => $month->format('Y')];
        }

        return ['from' => $legacy['from'], 'to' => $legacy['to'], 'days' => $days, 'mode' => $mode, 'months' => $months,
            'grid' => $grid, 'daily' => $daily, 'allGroups' => $allGroups, 'selectedGroup' => $selectedGroup, 'selectedDiscipline' => $selectedDiscipline,
            'disciplines' => $query->getQuery()->getResult(), 'pairs' => $this->manager->getRepository(Pair::class)->findBy([], ['number' => 'ASC']),
            'previous' => !isset($input['from']) && !isset($input['to']) ? $legacy['from']->modify('-7 days')->format('Y-m-d') : null,
            'next' => !isset($input['from']) && !isset($input['to']) ? $legacy['from']->modify('+7 days')->format('Y-m-d') : null,
            'query' => array_intersect_key($input, array_flip(['from', 'to', 'cursor', 'group', 'discipline']))];
    }
}
