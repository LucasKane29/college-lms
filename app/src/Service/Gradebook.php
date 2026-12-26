<?php

namespace App\Service;

use App\Entity\Attendance;
use App\Entity\Discipline;
use App\Entity\GradeModule;
use App\Entity\LessonMark;
use App\Entity\LessonTopic;
use App\Entity\ModuleMark;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;

final class Gradebook
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function view(Discipline $discipline): array
    {
        $students = $this->manager->createQueryBuilder()->select('u', 'g')->from(User::class, 'u')
            ->join('u.studentGroup', 'g')->where(':discipline MEMBER OF g.disciplines')
            ->andWhere("u.roles LIKE :role ESCAPE '!'")
            ->setParameter('role', '%"ROLE!_STUDENT"%')->setParameter('discipline', $discipline)
            ->orderBy('g.name', 'ASC')->addOrderBy('u.fullName', 'ASC')->getQuery()->getResult();
        $lessons = $this->manager->getRepository(LessonTopic::class)->findBy(['discipline' => $discipline], ['id' => 'ASC']);
        $modules = $this->manager->getRepository(GradeModule::class)->findBy(['discipline' => $discipline], ['id' => 'ASC']);
        $attendance = $marks = $moduleMarks = $averages = [];
        foreach ([Attendance::class, LessonMark::class] as $class) {
            $entries = $this->manager->createQueryBuilder()->select('e', 's', 'l')->from($class, 'e')
                ->join('e.lesson', 'l')->join('e.student', 's')->where('l.discipline = :discipline')
                ->setParameter('discipline', $discipline)->getQuery()->getResult();
            foreach ($entries as $entry) {
                $key = $entry->getStudent()->getId().':'.$entry->getLesson()->getId();
                if ($entry instanceof Attendance) $attendance[$key] = $entry->isPresent();
                else $marks[$key] = $entry->getGrade();
            }
        }
        foreach ($this->manager->createQueryBuilder()->select('e', 'm', 's')->from(ModuleMark::class, 'e')
            ->join('e.module', 'm')->join('e.student', 's')->where('m.discipline = :discipline')
            ->setParameter('discipline', $discipline)->getQuery()->getResult() as $entry) {
            $moduleMarks[$entry->getStudent()->getId().':'.$entry->getModule()->getId()] = $entry->getGrade();
        }
        foreach ($students as $student) foreach ($modules as $module) {
            $values = [];
            foreach ($lessons as $lesson) {
                $key = $student->getId().':'.$lesson->getId();
                if ($lesson->getId() >= $module->getStartLesson()->getId() && $lesson->getId() <= $module->getEndLesson()->getId() && isset($marks[$key])) $values[] = $marks[$key];
            }
            $averages[$student->getId().':'.$module->getId()] = $values ? (int) round(array_sum($values) / count($values)) : null;
        }

        return compact('discipline', 'students', 'lessons', 'modules', 'attendance', 'marks', 'moduleMarks', 'averages');
    }

    public function student(Discipline $discipline, int $id): User
    {
        $student = $this->manager->find(User::class, $id);
        if (!$student || UserRole::Student !== $student->getRole() || !$student->getStudentGroup() || !$discipline->getGroups()->contains($student->getStudentGroup())) {
            throw new \InvalidArgumentException('Студент не належить до груп цієї дисципліни.');
        }

        return $student;
    }

    public function lesson(Discipline $discipline, int $id): LessonTopic
    {
        $lesson = $this->manager->find(LessonTopic::class, $id);
        if (!$lesson || $lesson->getDiscipline() !== $discipline) throw new \InvalidArgumentException('Заняття не належить до цієї дисципліни.');

        return $lesson;
    }

    public function module(Discipline $discipline, int $id): GradeModule
    {
        $module = $this->manager->find(GradeModule::class, $id);
        if (!$module || $module->getDiscipline() !== $discipline) throw new \InvalidArgumentException('Модуль не належить до цієї дисципліни.');

        return $module;
    }
}
