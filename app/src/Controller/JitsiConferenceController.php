<?php

namespace App\Controller;

use App\Repository\DisciplineRepository;
use App\Security\LessonVoter;
use App\Security\UserRole;
use App\Service\JitsiConference;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class JitsiConferenceController extends AbstractController
{
    #[Route('/teacher/disciplines/{id}/conference/start', name: 'app_teacher_conference_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_TEACHER')]
    public function start(int $id, Request $request, DisciplineRepository $disciplines, JitsiConference $conference): Response
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::CREATE, $discipline);
        if (!$this->isCsrfTokenValid('start_conference_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$conference->isConfigured()) {
            $this->addFlash('error', 'Відеоконференції Jitsi ще не налаштовано. Зверніться до адміністратора.');

            return $this->redirectToRoute('app_teacher_discipline_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->conferenceRedirect($conference->start($discipline, $this->getUser()));
    }

    #[Route('/student/disciplines/{id}/conference', name: 'app_student_conference_join', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_STUDENT')]
    public function join(int $id, DisciplineRepository $disciplines, JitsiConference $conference): Response
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::VIEW, $discipline);
        if ($this->getUser()->getRole() !== UserRole::Student) {
            throw $this->createAccessDeniedException();
        }
        if (null === $discipline->getJitsiRoom()) {
            throw $this->createNotFoundException();
        }
        if (!$conference->isConfigured()) {
            throw new ServiceUnavailableHttpException(message: 'Відеоконференції Jitsi ще не налаштовано.');
        }

        return $this->conferenceRedirect($conference->join($discipline, $this->getUser()));
    }

    private function conferenceRedirect(string $url): Response
    {
        $response = $this->redirect($url, Response::HTTP_SEE_OTHER);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
