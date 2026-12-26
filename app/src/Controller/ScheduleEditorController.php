<?php

namespace App\Controller;

use App\Entity\Pair;
use App\Entity\Schedule;
use App\Form\ScheduleEditorType;
use App\Service\ScheduleCalendar;
use App\Service\ScheduleManager;
use App\Service\ScheduleWorkspace;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_HEAD_TEACHER')]
final class ScheduleEditorController extends AbstractController
{
    #[Route('/schedule/editor/{date}/{pairId}/{id}', name: 'app_schedule_editor_form', requirements: ['date' => '\d{4}-\d{2}-\d{2}', 'pairId' => '\d+', 'id' => '\d+'], defaults: ['id' => 0], methods: ['GET', 'POST'])]
    public function form(string $date, int $pairId, int $id, Request $request, EntityManagerInterface $manager, ScheduleCalendar $calendar, ScheduleManager $schedule, ScheduleWorkspace $workspace): Response
    {
        $day = $calendar->date($date);
        $pair = $manager->find(Pair::class, $pairId) ?? throw $this->createNotFoundException();
        $lesson = $id ? ($manager->find(Schedule::class, $id) ?? throw $this->createNotFoundException()) : new Schedule();
        $lesson->setLessonDate($day)->setPair($pair);
        $original = $lesson->getDiscipline();
        $form = $this->createForm(ScheduleEditorType::class, $lesson, ['action' => $this->generateUrl('app_schedule_editor_form', ['date' => $date, 'pairId' => $pairId, 'id' => $id, 'return' => $request->query->getString('return')])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($original !== $lesson->getDiscipline()) $lesson->setTopic(null);
            if ($error = $schedule->lessonError($lesson)) $form->addError(new FormError($error));
            else {
                try {
                    $manager->persist($lesson);
                    $manager->flush();
                    $message = $id ? 'Заняття оновлено.' : 'Заняття додано до розкладу.';
                    if ($this->wantsStream($request)) return $this->updatedWorkspace($request, $workspace, $message);
                    $this->addFlash('success', $message);

                    return $this->redirect($this->returnUrl($request), Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) { $form->addError(new FormError('У цієї групи вже є заняття на цю пару. Оновіть розклад.')); }
            }
        }

        return $this->render('schedule/editor_form.html.twig', ['scheduleForm' => $form, 'lesson' => $lesson, 'editing' => $id > 0]);
    }

    #[Route('/schedule/editor/action', name: 'app_schedule_editor_action', methods: ['POST'], priority: 10)]
    public function action(Request $request, EntityManagerInterface $manager, ScheduleCalendar $calendar, ScheduleManager $schedule, ScheduleWorkspace $workspace): Response
    {
        if (!$this->isCsrfTokenValid('schedule_editor', $request->headers->get('X-CSRF-Token'))) return $this->json(['error' => 'Сеанс форми закінчився. Оновіть сторінку.'], 403);
        $payload = $request->getPayload();
        $lesson = $manager->find(Schedule::class, $payload->getInt('id')) ?? throw $this->createNotFoundException();
        if ('delete' === $payload->getString('kind')) $manager->remove($lesson);
        elseif ('move' === $payload->getString('kind')) {
            $pair = $manager->find(Pair::class, $payload->getInt('pair')) ?? throw $this->createNotFoundException();
            $lesson->setLessonDate($calendar->date($payload->getString('date')))->setPair($pair);
            if ($error = $schedule->lessonError($lesson)) return $this->json(['error' => $error], 422);
        } else return $this->json(['error' => 'Невідома дія.'], 422);
        try { $manager->flush(); }
        catch (UniqueConstraintViolationException) { return $this->json(['error' => 'Комірку вже зайнято. Оновіть розклад.'], 409); }

        if ($this->wantsStream($request)) return $this->updatedWorkspace($request, $workspace, 'delete' === $payload->getString('kind') ? 'Заняття видалено.' : 'Заняття перенесено.');

        return $this->json(['saved' => true]);
    }

    private function wantsStream(Request $request): bool
    {
        return str_contains($request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html');
    }

    private function updatedWorkspace(Request $request, ScheduleWorkspace $workspace, string $message): Response
    {
        $input = Request::create($this->returnUrl($request))->query->all();
        $input = array_intersect_key($input, array_flip(['from', 'to', 'cursor', 'group', 'discipline']));
        foreach ($input as $value) {
            if (!is_string($value)) throw new BadRequestHttpException('Некоректний фільтр розкладу.');
        }
        $input = array_filter($input, static fn (string $value): bool => '' !== $value);
        foreach (['group', 'discipline'] as $field) {
            if (isset($input[$field]) && !preg_match('/^[1-9][0-9]{0,9}$/D', $input[$field])) throw new BadRequestHttpException('Некоректний фільтр розкладу.');
        }

        return $this->render('schedule/update.stream.html.twig', $workspace->view($input, $this->getUser()) + ['updateMessage' => $message, 'workspaceUrl' => $this->returnUrl($request)],
            new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    private function returnUrl(Request $request): string
    {
        $return = $request->query->getString('return');
        return preg_match('~^/schedule(?:\?[^\r\n]*)?$~D', $return) ? $return : $this->generateUrl('app_schedule');
    }
}
