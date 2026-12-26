<?php

namespace App\Controller;

use App\Entity\{Assignment, AssignmentSubmission, LessonMark, LessonQuiz, LessonTopic};
use App\Form\{AssignmentType, SubmissionReviewType};
use App\Security\LessonVoter;
use App\Service\LessonFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AssignmentController extends AbstractController
{
    #[Route('/lessons/{lessonId}/assignments', name: 'app_lesson_assignments', requirements: ['lessonId' => '\d+'], methods: ['GET'])]
    public function index(int $lessonId, EntityManagerInterface $manager): Response
    {
        $lesson = $manager->find(LessonTopic::class, $lessonId) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $lesson);
        return $this->render('teacher/assignments.html.twig', ['lesson' => $lesson,
            'assignments' => $manager->getRepository(Assignment::class)->findBy(['lesson' => $lesson], ['id' => 'DESC']),
            'quizzes' => $manager->getRepository(LessonQuiz::class)->findBy(['lesson' => $lesson], ['id' => 'DESC'])]);
    }

    #[Route('/lessons/{lessonId}/assignments/new/{kind}', name: 'app_lesson_assignment_new', requirements: ['lessonId' => '\d+', 'kind' => 'file|text'], methods: ['GET', 'POST'])]
    #[Route('/assignments/{id}/edit', name: 'app_assignment_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, EntityManagerInterface $manager, ?int $lessonId = null, ?int $id = null, string $kind = 'file'): Response
    {
        if ($id !== null) $assignment = $this->assignment($id, $manager);
        else {
            $lesson = $manager->find(LessonTopic::class, $lessonId) ?? throw $this->createNotFoundException();
            $this->denyAccessUnlessGranted(LessonVoter::EDIT, $lesson);
            $assignment = (new Assignment())->setLesson($lesson)->setKind($kind);
        }
        $form = $this->createForm(AssignmentType::class, $assignment, ['action' => $id !== null
            ? $this->generateUrl('app_assignment_edit', ['id' => $id])
            : $this->generateUrl('app_lesson_assignment_new', ['lessonId' => $lessonId, 'kind' => $kind])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->persist($assignment); $manager->flush();
            return $this->redirectToRoute('app_assignment_show', ['id' => $assignment->getId()], Response::HTTP_SEE_OTHER);
        }
        return $this->render('teacher/assignment_form.html.twig', ['assignment' => $assignment, 'assignmentForm' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/assignments/{id}', name: 'app_assignment_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[Route('/assignments/{id}/reviews', name: 'app_assignment_reviews', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, EntityManagerInterface $manager): Response
    {
        $assignment = $this->assignment($id, $manager);
        $submissions = $manager->createQueryBuilder()->select('s', 'u', 'g')->from(AssignmentSubmission::class, 's')->join('s.student', 'u')->join('u.studentGroup', 'g')
            ->where('s.assignment = :assignment')->andWhere('g MEMBER OF d.groups')->join('s.assignment', 'a')->join('a.lesson', 'l')->join('l.discipline', 'd')
            ->setParameter('assignment', $assignment)->orderBy('s.submittedAt', 'DESC')->getQuery()->getResult();
        $reviewForms = [];
        foreach ($submissions as $submission) $reviewForms[$submission->getId()] = $this->createForm(SubmissionReviewType::class, $submission, ['action' => $this->generateUrl('app_submission_review', ['id' => $submission->getId()])])->createView();
        return $this->render('teacher/assignment_show.html.twig', ['assignment' => $assignment, 'submissions' => $submissions, 'reviewForms' => $reviewForms]);
    }

    #[Route('/assignments/{id}/delete', name: 'app_assignment_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, EntityManagerInterface $manager, LessonFileStorage $files): Response
    {
        $assignment = $this->assignment($id, $manager);
        if (!$this->isCsrfTokenValid('delete_assignment_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $lessonId = $assignment->getLesson()->getId();
        $stored = array_map(static fn (AssignmentSubmission $submission) => $submission->getStorageName(), $manager->getRepository(AssignmentSubmission::class)->findBy(['assignment' => $assignment]));
        $manager->remove($assignment); $manager->flush();
        foreach ($stored as $name) $files->remove($name);
        return $this->redirectToRoute('app_lesson_show', ['id' => $lessonId], Response::HTTP_SEE_OTHER);
    }

    #[Route('/submissions/{id}/review', name: 'app_submission_review', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function review(int $id, Request $request, EntityManagerInterface $manager): Response
    {
        $submission = $this->submission($id, $manager);
        $form = $this->createForm(SubmissionReviewType::class, $submission, ['action' => $this->generateUrl('app_submission_review', ['id' => $id])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->wrapInTransaction(function () use ($manager, $submission): void {
                $submission->review($this->getUser());
                $lesson = $submission->getAssignment()->getLesson();
                $mark = $manager->getRepository(LessonMark::class)->findOneBy(['lesson' => $lesson, 'student' => $submission->getStudent()]);
                if ($mark) $mark->setGrade($submission->getGrade());
                else $manager->persist(new LessonMark($lesson, $submission->getStudent(), $submission->getGrade()));
            });
            $this->addFlash('success', 'Роботу перевірено. Оцінку збережено в журналі.');
            return $this->redirectToRoute('app_assignment_reviews', ['id' => $submission->getAssignment()->getId()], Response::HTTP_SEE_OTHER);
        }
        return $this->render('teacher/submission_review.html.twig', ['submission' => $submission, 'reviewForm' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/submissions/{id}/download', name: 'app_submission_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, EntityManagerInterface $manager, LessonFileStorage $files): Response
    {
        $submission = $this->submission($id, $manager);
        if (!$submission->getStorageName() || !is_file($path = $files->path($submission->getStorageName()))) throw $this->createNotFoundException();
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $submission->getOriginalName() ?? 'submission', 'submission');
        return $response;
    }

    private function assignment(int $id, EntityManagerInterface $manager): Assignment
    {
        $assignment = $manager->find(Assignment::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $assignment->getLesson());
        return $assignment;
    }
    private function submission(int $id, EntityManagerInterface $manager): AssignmentSubmission
    {
        $submission = $manager->find(AssignmentSubmission::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $submission->getAssignment()->getLesson());
        if (!$submission->getAssignment()->getLesson()->getDiscipline()->getGroups()->contains($submission->getStudent()->getStudentGroup())) throw $this->createAccessDeniedException();
        return $submission;
    }
}
