<?php

namespace App\Controller;

use App\Security\UserRole;
use App\Service\TeacherWorkspace;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_TEACHER')]
final class TeacherWorkspaceController extends AbstractController
{
    #[Route('/teacher/dashboard', name: 'app_teacher_dashboard', methods: ['GET'])]
    public function dashboard(TeacherWorkspace $workspace): Response
    {
        if ($this->getUser()->getRole() !== UserRole::Teacher) return $this->redirectToRoute('app_dashboard');
        return $this->render('teacher/dashboard.html.twig', $workspace->dashboard($this->getUser()));
    }
}
