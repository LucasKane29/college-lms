<?php

namespace App\Controller;

use App\Entity\Specialisation;
use App\Form\SpecialisationType;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/specialisations')]
#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_TEACHER') or is_granted('ROLE_CURATOR') or is_granted('ROLE_HEAD_TEACHER') or is_granted('ROLE_DIRECTOR')"))]
final class SpecialisationController extends AbstractController
{
    #[Route('', name: 'app_specialisations', methods: ['GET'])]
    public function index(EntityManagerInterface $manager): Response
    {
        $specialisations = $manager->createQueryBuilder()->select('s', 'g')->from(Specialisation::class, 's')
            ->leftJoin('s.groups', 'g')->orderBy('s.name', 'ASC')->addOrderBy('g.name', 'ASC')->getQuery()->getResult();
        $counts = array_column($manager->createQueryBuilder()->select('s.id', 'COUNT(u.id) AS total')->from(Specialisation::class, 's')
            ->leftJoin('s.groups', 'g')->leftJoin('g.students', 'u')->groupBy('s.id')->getQuery()->getArrayResult(), 'total', 'id');
        return $this->render('specialisation/index.html.twig', ['specialisations' => $specialisations, 'studentCounts' => $counts]);
    }

    #[Route('/new', name: 'app_specialisation_new', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'app_specialisation_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function form(Request $request, EntityManagerInterface $manager, ?int $id = null): Response
    {
        $specialisation = null === $id ? new Specialisation() : ($manager->find(Specialisation::class, $id) ?? throw $this->createNotFoundException());
        $form = $this->createForm(SpecialisationType::class, $specialisation, ['action' => $id ? $this->generateUrl('app_specialisation_edit', ['id' => $id]) : $this->generateUrl('app_specialisation_new')]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->persist($specialisation);
                $manager->flush();
                $this->addFlash('success', $id ? 'Спеціалізацію оновлено.' : 'Спеціалізацію створено.');
                return $this->redirectToRoute('app_specialisations', status: Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->get('name')->addError(new FormError('Спеціалізація з такою назвою вже існує.'));
            }
        }
        return $this->render('specialisation/form.html.twig', ['specialisationForm' => $form, 'editing' => null !== $id], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/delete', name: 'app_specialisation_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(int $id, Request $request, EntityManagerInterface $manager): Response
    {
        $specialisation = $manager->find(Specialisation::class, $id) ?? throw $this->createNotFoundException();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete_specialisation_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException('Недійсний токен форми.');
            if (!$specialisation->getGroups()->isEmpty()) {
                $this->addFlash('error', 'Спочатку переведіть групи до іншої спеціалізації.');
            } else {
                try {
                    $manager->remove($specialisation);
                    $manager->flush();
                    $this->addFlash('success', 'Спеціалізацію видалено.');
                } catch (ForeignKeyConstraintViolationException) {
                    $this->addFlash('error', 'До спеціалізації вже додали групу. Оновіть сторінку.');
                }
            }
            return $this->redirectToRoute('app_specialisations', status: Response::HTTP_SEE_OTHER);
        }
        return $this->render('specialisation/delete.html.twig', ['specialisation' => $specialisation]);
    }
}
