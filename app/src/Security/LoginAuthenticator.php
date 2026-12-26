<?php

namespace App\Security;

use App\Entity\User;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class LoginAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public function __construct(private readonly UrlGeneratorInterface $urlGenerator, private readonly RoleHierarchyInterface $roleHierarchy)
    {
    }

    public function authenticate(Request $request): Passport
    {
        $email = mb_strtolower(trim($request->request->getString('email')));
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return new Passport(
            new UserBadge($email),
            new PasswordCredentials($request->request->getString('password')),
            [new CsrfTokenBadge('login', $request->request->getString('_csrf_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $target = $this->getTargetPath($request->getSession(), $firewallName);
        $this->removeTargetPath($request->getSession(), $firewallName);

        $administration = in_array('ROLE_ADMINISTRATION', $this->roleHierarchy->getReachableRoleNames($token->getRoleNames()), true);
        $user = $token->getUser();
        $home = match ($user instanceof User ? $user->getRole() : null) {
            UserRole::Teacher => 'app_teacher_dashboard',
            UserRole::Student => 'app_student_dashboard',
            default => 'app_account',
        };
        return new RedirectResponse($administration ? ($target ?? $this->urlGenerator->generate('app_dashboard')) : $this->urlGenerator->generate($home), Response::HTTP_SEE_OTHER);
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate('app_login');
    }
}
