<?php

namespace App\Controller;

use App\Entity\Attendance;
use App\Entity\Discipline;
use App\Entity\GradeModule;
use App\Entity\LessonMark;
use App\Entity\ModuleMark;
use App\Security\LessonVoter;
use App\Service\Gradebook;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class GradebookController extends AbstractController
{
    #[Route('/teacher/disciplines/{id}/attendance', name: 'app_discipline_attendance', requirements: ['id' => '\d+'], defaults: ['view' => 'attendance'], methods: ['GET'])]
    #[Route('/teacher/disciplines/{id}/grades', name: 'app_discipline_grades', requirements: ['id' => '\d+'], defaults: ['view' => 'grades'], methods: ['GET'])]
    public function index(int $id, string $view, EntityManagerInterface $manager, Gradebook $gradebook): Response
    {
        $discipline = $manager->find(Discipline::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $discipline);

        return $this->render('gradebook/index.html.twig', $gradebook->view($discipline) + ['view' => $view]);
    }

    #[Route('/teacher/disciplines/{id}/journal', name: 'app_discipline_journal_save', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function save(int $id, Request $request, EntityManagerInterface $manager, Gradebook $gradebook): Response
    {
        $discipline = $manager->find(Discipline::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $discipline);
        if (!$this->isCsrfTokenValid('journal_'.$id, $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Сеанс форми закінчився. Оновіть сторінку.'], 403);
        }

        $data = $request->getPayload();
        try {
            $kind = $data->getString('kind');
            if ('create_module' === $kind) {
                $module = new GradeModule($discipline, $data->getString('title'),
                    $gradebook->lesson($discipline, $data->getInt('start')), $gradebook->lesson($discipline, $data->getInt('end')));
                $manager->persist($module);
            } elseif ('delete_module' === $kind) {
                $manager->remove($gradebook->module($discipline, $data->getInt('module')));
            } elseif (in_array($kind, ['attendance', 'lesson', 'module'], true)) {
                $student = $gradebook->student($discipline, $data->getInt('student'));
                $target = 'module' === $kind ? $gradebook->module($discipline, $data->getInt('target')) : $gradebook->lesson($discipline, $data->getInt('target'));
                $class = match ($kind) { 'attendance' => Attendance::class, 'lesson' => LessonMark::class, 'module' => ModuleMark::class };
                $entry = $manager->getRepository($class)->findOneBy(['student' => $student, ('module' === $kind ? 'module' : 'lesson') => $target]);
                $value = $data->get('value');
                if (null === $value || '' === $value) {
                    if ($entry) $manager->remove($entry);
                } elseif ('attendance' === $kind) {
                    if (!is_bool($value)) throw new \InvalidArgumentException('Некоректна відмітка відвідуваності.');
                    if ($entry) $entry->setPresent($value);
                    else $manager->persist(new Attendance($target, $student, $value));
                } else {
                    $maximum = $student->getStudentGroup()->getGradingScale();
                    if (false === filter_var($value, FILTER_VALIDATE_INT) || (int) $value < 1 || (int) $value > $maximum) throw new \InvalidArgumentException('Оцінка має бути цілим числом від 1 до '.$maximum.'.');
                    if ($entry) $entry->setGrade((int) $value);
                    else $manager->persist(new $class($target, $student, (int) $value));
                }
            } else {
                throw new \InvalidArgumentException('Невідома дія журналу.');
            }
            $manager->flush();
        } catch (\InvalidArgumentException $error) {
            return $this->json(['error' => $error->getMessage()], 422);
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Запис уже змінено або модуль на цій позиції існує. Оновіть сторінку.'], 409);
        }

        return $this->json(['saved' => true, 'averages' => 'lesson' === $kind ? $gradebook->view($discipline)['averages'] : []]);
    }
}
