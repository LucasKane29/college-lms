<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Security\TeacherInterface;
use App\Security\StudentInterface;
use App\Security\UserRole;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/** Pauses the previous role workspaces until their dedicated interfaces are built. */
final class AdministrationInterfaceSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly Environment $twig) {}

    public static function getSubscribedEvents(): array { return [KernelEvents::CONTROLLER => ['restrictInterface', 64]]; }

    public function restrictInterface(ControllerEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->security->getUser() || $this->security->isGranted('ROLE_ADMINISTRATION')) return;
        $request = $event->getRequest();
        $route = $request->attributes->get('_route', '');
        if (!str_starts_with($route, 'app_') || in_array($route, ['app_login', 'app_login_home', 'app_registration', 'app_logout', 'app_account'], true)) return;
        $user = $this->security->getUser();
        if ($user instanceof User && $user->getRole() === UserRole::Teacher && in_array($route, TeacherInterface::ROUTES, true)) return;
        if ($user instanceof User && $user->getRole() === UserRole::Student && in_array($route, StudentInterface::ROUTES, true)) return;
        $event->setController(function () use ($request): Response {
            if ($request->getContentTypeFormat() === 'json' || $request->getPreferredFormat() === 'json') {
                return new JsonResponse(['error' => 'Кабінет для вашої ролі ще розробляється.'], Response::HTTP_FORBIDDEN);
            }
            return new Response($this->twig->render('workspace/pending.html.twig'), Response::HTTP_FORBIDDEN);
        });
    }
}
