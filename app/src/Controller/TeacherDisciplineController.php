<?php

namespace App\Controller;

use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\LessonTopic;
use App\Entity\Schedule;
use App\Form\DisciplineType;
use App\Form\LessonTopicType;
use App\Form\TeachingLessonType;
use App\Form\CourseResourceType;
use App\Repository\DisciplineRepository;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use App\Security\DisciplineVoter;
use App\Security\LessonVoter;
use App\Security\UserRole;
use App\Service\ScheduleManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\ExpressionLanguage\Expression;

#[Route('/teacher')]
#[IsGranted(new Expression("is_granted('ROLE_TEACHER') or is_granted('ROLE_ADMINISTRATION')"))]
class TeacherDisciplineController extends AbstractController
{
    #[Route('/disciplines', name: 'app_teacher_disciplines', methods: ['GET'])]
    public function index(Request $request, \App\Service\AdministrationCatalog $catalog, \App\Service\TeacherWorkspace $workspace, EntityManagerInterface $manager): Response
    {
        if ($this->getUser()->getRole() === UserRole::Teacher) return $this->render('teacher/courses.html.twig', $workspace->courses($this->getUser()));
        $rows = $catalog->disciplines($this->getUser(), $this->isGranted('ROLE_ADMINISTRATION'));

        return $this->render('discipline/index.html.twig', [
            'rows' => $rows, 'total' => count($rows),
            'groups' => $manager->getRepository(Group::class)->findBy([], ['name' => 'ASC']),
            'teachers' => $catalog->teachers(),
        ]);
    }

    #[Route('/disciplines/new', name: 'app_teacher_discipline_new', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression("is_granted('ROLE_TEACHER') or is_granted('ROLE_HEAD_TEACHER')"))]
    public function create(Request $request, EntityManagerInterface $manager): Response
    {
        $discipline = new Discipline();
        $manageTeachers = $this->isGranted('ROLE_HEAD_TEACHER');
        if (!$manageTeachers) {
            $discipline->addTeacher($this->getUser());
        }
        $form = $this->createForm(DisciplineType::class, $discipline, [
            'manage_teachers' => $manageTeachers,
            'action' => $this->generateUrl('app_teacher_discipline_new'),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->persist($discipline);
            $manager->flush();
            $this->addFlash('success', 'Дисципліну створено.');

            return $this->redirectToRoute('app_teacher_discipline_show', ['id' => $discipline->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('discipline/form.html.twig', ['disciplineForm' => $form, 'discipline' => $discipline, 'creating' => true]);
    }

    #[Route('/disciplines/{id}', name: 'app_teacher_discipline_show', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function show(int $id, Request $request, DisciplineRepository $disciplines, ScheduleManager $schedule, EntityManagerInterface $manager): Response
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(DisciplineVoter::VIEW, $discipline);

        $topicForm = $this->isGranted(LessonVoter::CREATE, $discipline)
            ? $this->createForm(LessonTopicType::class, (new LessonTopic())->setDiscipline($discipline), [
                'action' => $this->generateUrl('app_teacher_discipline_topic_new', ['id' => $id]),
            ]) : null;

        return $this->render('discipline/show.html.twig', [
            'discipline' => $discipline, 'topicForm' => $topicForm?->createView(),
            'topics' => $manager->getRepository(LessonTopic::class)->findBy(['discipline' => $discipline], ['id' => 'ASC']),
        ]
            + $schedule->disciplinePage($discipline, $request->query->getInt('page', 1), $this->getUser()->getRole() === UserRole::Teacher));
    }

    #[Route('/disciplines/{id}/lessons/{scheduleId}/materials', name: 'app_teacher_discipline_materials', requirements: ['id' => '\\d+', 'scheduleId' => '\\d+'], methods: ['GET', 'POST'])]
    public function materials(int $id, int $scheduleId, Request $request, EntityManagerInterface $manager): Response
    {
        $discipline = $manager->find(Discipline::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(DisciplineVoter::VIEW, $discipline);
        $planned = $manager->find(Schedule::class, $scheduleId) ?? throw $this->createNotFoundException();
        if ($planned->getDiscipline() !== $discipline || !$discipline->getGroups()->contains($planned->getGroup())) throw $this->createNotFoundException();
        if ($planned->getTopic()) return $this->redirectToRoute('app_lesson_show', ['id' => $planned->getTopic()->getId()]);
        $topic = (new LessonTopic())->setDiscipline($discipline);
        $form = null;
        if ($this->isGranted(LessonVoter::CREATE, $discipline)) {
            $form = $this->createForm(LessonTopicType::class, $topic, ['action' => $this->generateUrl('app_teacher_discipline_materials', ['id' => $id, 'scheduleId' => $scheduleId])]);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $manager->wrapInTransaction(function () use ($manager, $topic, $planned): void {
                    $topic->publish();
                    $manager->persist($topic);
                    $manager->flush();
                    $changed = $manager->createQueryBuilder()->update(Schedule::class, 's')->set('s.topic', ':topic')->where('s.id = :id')->andWhere('s.topic IS NULL')
                        ->setParameter('topic', $topic)->setParameter('id', $planned->getId())->getQuery()->execute();
                    if (1 !== $changed) throw new ConflictHttpException('Заняття вже змінив інший викладач. Оновіть сторінку.');
                });
                $manager->refresh($planned);
                return $this->redirectToRoute('app_lesson_show', ['id' => $topic->getId()], Response::HTTP_SEE_OTHER);
            }
        } elseif ($request->isMethod('POST')) {
            throw $this->createAccessDeniedException();
        }
        return $this->render('discipline/materials_empty.html.twig', ['discipline' => $discipline, 'planned' => $planned, 'topicForm' => $form?->createView()], new Response(status: $form?->isSubmitted() ? 422 : 200));
    }

    #[Route('/disciplines/{id}/topics/new', name: 'app_teacher_discipline_topic_new', requirements: ['id' => '\\d+'], methods: ['GET', 'POST'])]
    public function createTopic(int $id, Request $request, DisciplineRepository $disciplines, EntityManagerInterface $manager): Response
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::CREATE, $discipline);
        $topic = (new LessonTopic())->setDiscipline($discipline);
        $form = $this->createForm(TeachingLessonType::class, $topic, ['discipline' => $discipline, 'action' => $this->generateUrl('app_teacher_discipline_topic_new', ['id' => $id])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $planned = $form->get('schedule')->getData();
            if (!$planned) throw $this->createNotFoundException();
            $manager->wrapInTransaction(function () use ($manager, $topic, $planned, $form): void {
                $topic->publish();
                $manager->persist($topic); $manager->flush();
                $changed = $manager->createQueryBuilder()->update(Schedule::class, 's')->set('s.topic', ':topic')->set('s.kind', ':kind')
                    ->where('s.id = :id')->andWhere('s.topic IS NULL')->andWhere('s.discipline = :discipline')
                    ->setParameter('topic', $topic)->setParameter('kind', $form->get('kind')->getData())->setParameter('id', $planned->getId())->setParameter('discipline', $topic->getDiscipline())->getQuery()->execute();
                if (1 !== $changed) throw new ConflictHttpException('Заняття вже змінив інший викладач. Оновіть сторінку.');
            });
            $manager->refresh($planned);
            return $this->redirectToRoute('app_teacher_discipline_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
        return $this->render('teacher/lesson_form.html.twig', ['discipline' => $discipline, 'topicForm' => $form], new Response(status: $request->isMethod('POST') ? 422 : 200));
    }

    #[Route('/disciplines/{id}/resources/{resource}/edit', name: 'app_teacher_resource_edit', requirements: ['id' => '\\d+', 'resource' => 'video|literature'], methods: ['GET', 'POST'])]
    public function resource(int $id, string $resource, Request $request, EntityManagerInterface $manager): Response
    {
        $discipline = $manager->find(Discipline::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LessonVoter::EDIT, $discipline);
        if ($resource === 'video' && null !== $discipline->getJitsiRoom()) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(CourseResourceType::class, $discipline, ['resource' => $resource, 'action' => $this->generateUrl('app_teacher_resource_edit', ['id' => $id, 'resource' => $resource])]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->flush();
            return $this->redirectToRoute('app_teacher_discipline_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
        return $this->render('teacher/resource_form.html.twig', ['discipline' => $discipline, 'resource' => $resource, 'resourceForm' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/disciplines/{id}/edit', name: 'app_teacher_discipline_edit', requirements: ['id' => '\\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, DisciplineRepository $disciplines, EntityManagerInterface $manager): Response
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(DisciplineVoter::EDIT_DETAILS, $discipline);
        $form = $this->createForm(DisciplineType::class, $discipline, [
            'manage_teachers' => $this->isGranted(DisciplineVoter::MANAGE, $discipline),
            'teacher_editor' => !$this->isGranted(DisciplineVoter::MANAGE, $discipline),
            'action' => $this->generateUrl('app_teacher_discipline_edit', ['id' => $id]),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->flush();
            $this->addFlash('success', 'Дисципліну та її групи оновлено.');

            return $this->redirectToRoute('app_teacher_discipline_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('discipline/form.html.twig', ['disciplineForm' => $form, 'discipline' => $discipline, 'creating' => false]);
    }

    #[Route('/groups', name: 'app_teacher_groups', methods: ['GET'])]
    #[IsGranted('ROLE_TEACHER')]
    public function groups(Request $request, GroupRepository $groups): Response
    {
        return $this->render('discipline/groups.html.twig', $groups->findForTeacherPage(
            $this->getUser(), $this->isGranted('ROLE_ADMIN'), $request->query->getInt('page', 1),
        ));
    }

    #[Route('/groups/{id}', name: 'app_teacher_group_show', requirements: ['id' => '\\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_TEACHER')]
    public function students(int $id, Request $request, GroupRepository $groups, UserRepository $users): Response
    {
        $group = $groups->find($id) ?? throw $this->createNotFoundException();
        if (!$this->isGranted('ROLE_ADMIN') && !$groups->isTaughtBy($group, $this->getUser())) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('discipline/students.html.twig', $users->findFilteredPage(
            ['studentGroup' => $group, 'role' => UserRole::Student], $request->query->getInt('page', 1), 20,
        ) + ['group' => $group]);
    }

    private function managedDiscipline(int $id, DisciplineRepository $disciplines): Discipline
    {
        $discipline = $disciplines->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(DisciplineVoter::MANAGE, $discipline);

        return $discipline;
    }
}
