<?php

namespace App\Controller;

use App\Entity\{Assignment, AssignmentSubmission};
use App\Security\{LessonVoter, UserRole};
use App\Service\LessonFileStorage;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{FileType, TextareaType};
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_STUDENT')]
final class StudentAssignmentController extends AbstractController
{
    #[Route('/student/assignments/{id}', name: 'app_student_assignment', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request, EntityManagerInterface $manager, LessonFileStorage $files): Response
    {
        $assignment = $this->assignment($id, $manager);
        $student = $this->getUser();
        $existing = $manager->getRepository(AssignmentSubmission::class)->findOneBy(['assignment' => $assignment, 'student' => $student]);
        $form = null;
        if (!$existing) {
            $file = $assignment->getKind() === 'file';
            $form = $this->createFormBuilder(null, ['csrf_token_id' => 'student_assignment_'.$id,
                'action' => $this->generateUrl('app_student_assignment', ['id' => $id])])
                ->add('answer', $file ? FileType::class : TextareaType::class, [
                    'label' => $file ? 'Файл роботи' : 'Ваша відповідь',
                    'constraints' => [$file ? new Assert\NotNull() : new Assert\NotBlank(),
                        $file ? new Assert\File(maxSize: '16M') : new Assert\Length(max: 100000)],
                ])->getForm();
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $answer = $form->get('answer')->getData();
                $submission = new AssignmentSubmission($assignment, $student);
                $storageName = null;
                if ($file) {
                    $original = basename(str_replace('\\', '/', $answer->getClientOriginalName()));
                    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
                    $allowed = array_map('trim', explode(',', strtolower($assignment->getAllowedFormats())));
                    if (!in_array($extension, $allowed, true)) {
                        $form->get('answer')->addError(new FormError('Оберіть файл одного з дозволених форматів.'));
                    } else {
                        $storageName = $files->store($answer);
                        $submission->setStorageName($storageName)->setOriginalName(mb_substr($original, 0, 255));
                    }
                } else {
                    $submission->setContent($answer);
                }
                if ($form->isValid()) {
                    try {
                        $manager->persist($submission);
                        $manager->flush();
                    } catch (UniqueConstraintViolationException) {
                        $files->remove($storageName);

                        return $this->redirectToRoute('app_student_assignment', ['id' => $id], Response::HTTP_SEE_OTHER);
                    } catch (\Throwable $error) {
                        $files->remove($storageName);
                        throw $error;
                    }
                    $this->addFlash('success', 'Роботу надіслано на перевірку.');

                    return $this->redirectToRoute('app_student_assignment', ['id' => $id], Response::HTTP_SEE_OTHER);
                }
            }
        } elseif ($request->isMethod('POST')) {
            return $this->redirectToRoute('app_student_assignment', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('student/assignment.html.twig', [
            'assignment' => $assignment, 'submission' => $existing, 'submissionForm' => $form,
        ], new Response(status: $request->isMethod('POST') ? 422 : 200));
    }

    #[Route('/student/assignments/{id}/download', name: 'app_student_submission_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, EntityManagerInterface $manager, LessonFileStorage $files): Response
    {
        $assignment = $this->assignment($id, $manager);
        $submission = $manager->getRepository(AssignmentSubmission::class)->findOneBy(['assignment' => $assignment, 'student' => $this->getUser()]);
        $name = $submission?->getStorageName();
        if (!$name || !is_file($path = $files->path($name))) throw $this->createNotFoundException();

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $submission->getOriginalName() ?: 'submission', 'submission');

        return $response;
    }

    private function assignment(int $id, EntityManagerInterface $manager): Assignment
    {
        if ($this->getUser()->getRole() !== UserRole::Student) throw $this->createAccessDeniedException();
        $assignment = $manager->find(Assignment::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::VIEW, $assignment->getLesson());

        return $assignment;
    }
}
