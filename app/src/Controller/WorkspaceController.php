<?php

namespace App\Controller;

use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\LessonTopic;
use App\Entity\User;
use App\Form\ChangePasswordType;
use App\Form\ProfileType;
use App\Form\PersonCreateType;
use App\Form\UserEditType;
use App\Form\PersonDetailsType;
use App\Service\AdministrationCatalog;
use App\Service\StudentPhotoStorage;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Form\FormError;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class WorkspaceController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function dashboard(AdministrationCatalog $catalog): Response
    {
        if (!$this->isGranted('ROLE_ADMINISTRATION')) {
            return $this->redirectToRoute('app_account');
        }

        return $this->render('workspace/dashboard.html.twig', $catalog->dashboard($this->getUser()));
    }

    #[Route('/teachers', name: 'app_teachers', methods: ['GET'])]
    #[IsGranted('ROLE_ADMINISTRATION')]
    public function teachers(Request $request, AdministrationCatalog $catalog): Response
    {
        $query = trim($request->query->getString('q'));

        $teachers = $catalog->teachers();

        return $this->render('workspace/teachers.html.twig', ['teachers' => $teachers, 'total' => count($teachers), 'search' => $query]);
    }

    #[Route('/settings', name: 'app_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request, EntityManagerInterface $manager, UserPasswordHasherInterface $hasher): Response
    {
        $user = $this->getUser();
        $profile = $this->createForm(ProfileType::class, $user);
        $password = $this->createForm(ChangePasswordType::class);
        $profile->handleRequest($request);
        $password->handleRequest($request);

        if ($profile->isSubmitted() && $profile->isValid()) {
            $manager->flush();
            $this->addFlash('success', 'Особисті дані оновлено.');

            return $this->redirectToRoute('app_settings', status: Response::HTTP_SEE_OTHER);
        }
        if ($password->isSubmitted() && $password->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $password->get('newPassword')->getData()));
            $manager->flush();
            $this->addFlash('success', 'Пароль змінено.');

            return $this->redirectToRoute('app_settings', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('workspace/settings.html.twig', [
            'profileForm' => $profile, 'passwordForm' => $password,
            'passwordTab' => $password->isSubmitted(),
        ]);
    }

    #[Route('/admin/people/{kind}/new', name: 'app_person_new', requirements: ['kind' => 'student|teacher'], methods: ['GET', 'POST'])]
    public function createPerson(string $kind, Request $request, EntityManagerInterface $manager, UserPasswordHasherInterface $hasher, StudentPhotoStorage $photos): Response
    {
        $student = 'student' === $kind;
        $this->denyAccessUnlessGranted($student ? 'ROLE_ADMIN' : 'ROLE_HEAD_TEACHER');
        $user = (new User())->setRole($student ? UserRole::Student : UserRole::Teacher);
        $form = $this->createForm(PersonCreateType::class, $user, ['student' => $student,
            'action' => $this->generateUrl('app_person_new', ['kind' => $kind]),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($student) {
                $user->transferStudentToGroup($form->get('studentGroup')->getData());
                if ($file = $form->get('photo')->getData()) $user->setPhotoPath($photos->store($file));
            }
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            try {
                $manager->persist($user);
                $manager->flush();
                $this->addFlash('success', $student ? 'Студента створено.' : 'Викладача створено.');

                return $this->redirectToRoute($student ? 'app_curator_students' : 'app_teachers', status: Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $photos->remove($user->getPhotoPath());
                $user->setPhotoPath(null);
                $form->get('email')->addError(new FormError('Ця електронна адреса вже зареєстрована.'));
            }
        }

        return $this->render('workspace/person_form.html.twig', ['personForm' => $form, 'person' => $user, 'student' => $student, 'creating' => true]);
    }

    #[Route('/admin/people/{kind}/{id}/edit', name: 'app_person_edit', requirements: ['kind' => 'student|teacher', 'id' => '\d+'], methods: ['GET', 'POST'])]
    public function editPerson(string $kind, int $id, Request $request, EntityManagerInterface $manager, StudentPhotoStorage $photos): Response
    {
        $student = 'student' === $kind;
        $this->denyAccessUnlessGranted($student ? 'ROLE_ADMIN' : 'ROLE_HEAD_TEACHER');
        $user = $manager->find(User::class, $id) ?? throw $this->createNotFoundException();
        if ($user->getRole() !== ($student ? UserRole::Student : UserRole::Teacher)) throw $this->createNotFoundException();
        $oldPhoto = $user->getPhotoPath();
        $form = $this->createForm(PersonDetailsType::class, $user, ['student' => $student,
            'action' => $this->generateUrl('app_person_edit', ['kind' => $kind, 'id' => $id]),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($student) {
                $user->transferStudentToGroup($form->get('studentGroup')->getData());
                if ($form->get('removePhoto')->getData()) $user->setPhotoPath(null);
                if ($file = $form->get('photo')->getData()) $user->setPhotoPath($photos->store($file));
            }
            try {
                $manager->flush();
                if ($oldPhoto !== $user->getPhotoPath()) $photos->remove($oldPhoto);
                $this->addFlash('success', 'Дані оновлено.');

                return $this->redirectToRoute($student ? 'app_curator_students' : 'app_teachers', status: Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                if ($oldPhoto !== $user->getPhotoPath()) $photos->remove($user->getPhotoPath());
                $user->setPhotoPath($oldPhoto);
                $form->get('email')->addError(new FormError('Ця електронна адреса вже зареєстрована.'));
            }
        }

        return $this->render('workspace/person_form.html.twig', ['personForm' => $form, 'person' => $user, 'student' => $student, 'creating' => false]);
    }

    #[Route('/students/{id}/photo', name: 'app_student_photo', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function photo(int $id, EntityManagerInterface $manager, StudentPhotoStorage $photos, GroupRepository $groups): Response
    {
        $student = $manager->find(User::class, $id) ?? throw $this->createNotFoundException();
        $actor = $this->getUser();
        $group = $student->getStudentGroup();
        if (!$this->isGranted('ROLE_ADMINISTRATION') && !$this->isGranted('ROLE_CURATOR') && $actor !== $student
            && !($group && ($actor->getStudentGroup() === $group || ($this->isGranted('ROLE_TEACHER') && $groups->isTaughtBy($group, $actor))))) {
            throw $this->createAccessDeniedException();
        }
        $path = $photos->path($student->getPhotoPath()) ?? throw $this->createNotFoundException();
        $response = new \Symfony\Component\HttpFoundation\BinaryFileResponse($path);
        $response->setPrivate()->setMaxAge(300);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
