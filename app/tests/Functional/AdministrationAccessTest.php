<?php

namespace App\Tests\Functional;

use App\Entity\{Discipline, Group, LessonTopic, Pair, Specialisation, User};
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdministrationAccessTest extends WebTestCase
{
    private KernelBrowser $client;
    private array $ids;
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        self::assertStringContainsString('auth-test', $manager->getConnection()->getParams()['path']);
        $tool = new SchemaTool($manager); $tool->dropDatabase(); $tool->createSchema($manager->getMetadataFactory()->getAllMetadata());
        foreach (UserRole::cases() as $role) {
            $user = (new User())->setEmail(strtolower($role->name).'@example.com')->setFullName($role->label())->setRole($role);
            $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Password123!'));
            $manager->persist($user); $users[$role->name] = $user;
        }
        $specialisation = (new Specialisation())->setName('Комп’ютерні науки');
        $group = (new Group())->setName('КН-21')->setSpecialisation($specialisation)->setYear(2)->setCurator($users['Curator']);
        $users['Student']->setStudentGroup($group);
        $discipline = (new Discipline())->setName('Математика')->setRoom('Ауд. 101')->addTeacher($users['Teacher'])->addGroup($group);
        $lesson = (new LessonTopic())->setName('Похідна')->setDiscipline($discipline);
        $pair = new Pair();
        foreach (compact('specialisation', 'group', 'discipline', 'lesson', 'pair') as $entity) $manager->persist($entity);
        $manager->flush();
        foreach ($users + compact('specialisation', 'group', 'discipline', 'lesson', 'pair') as $key => $entity) $this->ids[$key] = $entity->getId();
    }
    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    public static function roles(): iterable { foreach (UserRole::cases() as $role) yield $role->name => [$role]; }

    #[DataProvider('roles')]
    public function testAdministrationInterfaceIsLimitedToTheThreeAdministrativeRoles(UserRole $role): void
    {
        $administration = in_array($role, [UserRole::HeadTeacher, UserRole::Director, UserRole::Admin], true);
        $this->client->loginUser($this->manager()->find(User::class, $this->ids[$role->name]));
        $this->client->request('GET', '/account');
        if ($administration) {
            self::assertResponseRedirects('/dashboard', 303); $this->client->followRedirect();
            self::assertSelectorExists('#workspace-navigation');
            self::assertSelectorNotExists('[data-ui="role-workspace"]');
        } elseif ($role === UserRole::Teacher) {
            self::assertResponseRedirects('/teacher/dashboard', 303); $this->client->followRedirect();
            self::assertSelectorExists('[data-interface="teacher"]');
        } elseif ($role === UserRole::Student) {
            self::assertResponseRedirects('/student/dashboard', 303); $this->client->followRedirect();
            self::assertSelectorExists('[data-interface="student"]');
        } else {
            self::assertResponseIsSuccessful(); self::assertSelectorTextContains('h1', 'Кабінет у розробці');
            self::assertSelectorExists('[data-ui="role-workspace"][data-role="'.$role->value.'"]');
            self::assertSelectorNotExists('#workspace-navigation');
            self::assertSelectorCount(1, 'form');
            self::assertSelectorExists('form[action="/logout"] input[name="_csrf_token"]');
        }
        $routes = ['/dashboard', '/schedule', '/teachers', '/curator/groups', '/curator/students', '/teacher/disciplines', '/specialisations', '/settings',
            '/curator/groups/'.$this->ids['group'], '/teacher/disciplines/'.$this->ids['discipline'], '/lessons/'.$this->ids['lesson']];
        foreach ($routes as $route) {
            $this->client->request('GET', $route);
            $allowedTeacher = $role === UserRole::Teacher && (in_array($route, ['/schedule', '/settings', '/teacher/disciplines'], true) || str_starts_with($route, '/teacher/disciplines/') || str_starts_with($route, '/lessons/'));
            $allowedStudent = $role === UserRole::Student && in_array($route, ['/schedule', '/settings'], true);
            self::assertResponseStatusCodeSame($administration || $allowedTeacher || $allowedStudent ? 200 : 403);
            if (!$administration && !$allowedTeacher && !$allowedStudent
                && !($role === UserRole::Student && str_starts_with($route, '/lessons/'))) {
                self::assertSelectorExists('[data-ui="role-workspace"]');
                self::assertSelectorNotExists('#workspace-navigation');
                self::assertSelectorNotExists('table');
            }
        }
        $this->client->request('GET', '/admin/users');
        self::assertResponseStatusCodeSame($role === UserRole::Admin ? 200 : 403);
        $teacherEdit = '/admin/people/teacher/'.$this->ids['Teacher'].'/edit';
        $canManageTeachers = in_array($role, [UserRole::Admin, UserRole::HeadTeacher], true);
        if ($administration) {
            $this->client->request('GET', '/teachers');
            if ($canManageTeachers) {
                self::assertSelectorExists('a[href="'.$teacherEdit.'"]');
            } else {
                self::assertSelectorNotExists('a[href="'.$teacherEdit.'"], a[href="/admin/people/teacher/new"]');
            }
        }
        foreach (['/admin/people/teacher/new', $teacherEdit] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame($canManageTeachers ? 200 : 403);
        }
        $this->client->request('GET', '/admin/people/student/'.$this->ids['Student'].'/edit');
        self::assertResponseStatusCodeSame($role === UserRole::Admin ? 200 : 403);
        $this->client->request('GET', '/specialisations/new');
        self::assertResponseStatusCodeSame($role === UserRole::Admin ? 200 : 403);
        $this->client->request('GET', '/curator/groups/new');
        self::assertResponseStatusCodeSame($role === UserRole::Admin ? 200 : 403);
        $this->client->request('GET', '/teacher/disciplines/new');
        self::assertResponseStatusCodeSame(in_array($role, [UserRole::Admin, UserRole::HeadTeacher], true) ? 200 : 403);
        if (!$administration) {
            $count = $this->manager()->getRepository(Discipline::class)->count([]);
            $this->client->request('GET', '/teacher/disciplines/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
            self::assertResponseStatusCodeSame(403); self::assertSelectorNotExists('dialog');
            $this->client->request('POST', '/teacher/disciplines/new', ['discipline' => ['name' => 'Заборонено']]);
            self::assertResponseStatusCodeSame(403);
            self::assertSame($count, $this->manager()->getRepository(Discipline::class)->count([]));
            $this->client->jsonRequest('POST', '/schedule/editor/action', ['kind' => 'delete', 'id' => 1]);
            self::assertResponseStatusCodeSame(403); self::assertResponseHeaderSame('Content-Type', 'application/json');
        }
    }

    #[DataProvider('roles')]
    public function testLoginLandsInTheCorrectInterfaceAndIgnoresOldRoleTargetPaths(UserRole $role): void
    {
        $this->client->request('GET', '/teacher/disciplines');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Увійти', ['email' => strtolower($role->name).'@example.com', 'password' => 'Password123!']);
        $administration = in_array($role, [UserRole::HeadTeacher, UserRole::Director, UserRole::Admin], true);
        self::assertResponseRedirects($administration ? '/teacher/disciplines' : (match ($role) { UserRole::Teacher => '/teacher/dashboard', UserRole::Student => '/student/dashboard', default => '/account' }), 303);
        $this->client->followRedirect(); self::assertResponseIsSuccessful();
        self::assertSelectorExists($administration || in_array($role, [UserRole::Teacher, UserRole::Student], true) ? '#workspace-navigation' : '[data-ui="role-workspace"]');
    }
}
