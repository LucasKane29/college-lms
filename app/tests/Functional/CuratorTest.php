<?php

namespace App\Tests\Functional;

use App\Entity\Group;
use App\Entity\Specialisation;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CuratorTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        $parameters = $manager->getConnection()->getParams();
        self::assertSame('pdo_sqlite', $parameters['driver']);
        self::assertStringContainsString('auth-test', $parameters['path']);
        $schema = new SchemaTool($manager);
        $schema->dropDatabase();
        $schema->createSchema($manager->getMetadataFactory()->getAllMetadata());
    }

    private function specialisation(string $name): Specialisation
    {
        $specialisation = (new Specialisation())->setName($name);
        $this->manager()->persist($specialisation);
        $this->manager()->flush();
        return $specialisation;
    }

    private function manager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function user(string $email, UserRole $role): User
    {
        $user = (new User())->setEmail($email)->setFullName($email)->setRole($role)->setPassword('fixture-hash');
        $this->manager()->persist($user);
        $this->manager()->flush();

        return $user;
    }

    private function group(User $curator, string $name): Group
    {
        $group = (new Group())->setName($name)->setCurator($curator);
        $this->manager()->persist($group);
        $this->manager()->flush();

        return $group;
    }

    private function membership(int $studentId): ?int
    {
        $id = $this->manager()->getConnection()->fetchOne('SELECT group_id FROM users WHERE id = ?', [$studentId]);

        return null === $id ? null : (int) $id;
    }

    public static function forbiddenRoles(): iterable
    {
        foreach (UserRole::cases() as $role) {
            if (!in_array($role, [UserRole::Curator, UserRole::Admin, UserRole::HeadTeacher, UserRole::Director], true)) {
                yield $role->value => [$role];
            }
        }
    }

    #[DataProvider('forbiddenRoles')]
    public function testOtherRolesCannotUseCuratorRoutes(UserRole $role): void
    {
        $this->client->loginUser($this->user('actor@example.com', $role));
        foreach (['/curator/students', '/curator/groups', '/curator/groups/new', '/curator/groups/1', '/curator/students/1/assign'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('POST', '/curator/groups/new', ['group' => ['name' => 'Forbidden']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/curator/students');
        self::assertResponseRedirects('/login');
        $this->client->request('POST', '/curator/groups/new');
        self::assertResponseRedirects('/login');
    }







    public function testAdminCanCreateAndEditAllV0FieldsWithoutCurator(): void
    {
        $admin = $this->user('admin@example.com', UserRole::Admin);
        $teacher = $this->user('teacher@example.com', UserRole::Teacher);
        $teacherId = $teacher->getId();
        $specialisationId = $this->specialisation('Агрономія')->getId();
        $this->client->loginUser($admin);
        $this->client->request('GET', '/curator/groups/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertSelectorExists('dialog.group-dialog');
        self::assertSelectorCount(1, 'button[aria-label="Закрити діалог"]');
        self::assertSelectorExists('select[name="group[specialisation]"]');
        self::assertSelectorExists('button[data-action="modal#cancel"]');
        $this->client->submitForm('Створити групу', [
            'group[name]' => 'АГ-24', 'group[year]' => '1', 'group[specialisation]' => (string) $specialisationId,
            'group[gradingScale]' => '5', 'group[curator]' => '',
        ]);
        self::assertResponseRedirects('/curator/groups', 303);
        $group = $this->manager()->getRepository(Group::class)->findOneBy(['name' => 'АГ-24']);
        self::assertSame(5, $group->getGradingScale());
        self::assertNull($group->getCurator());
        $groupId = $group->getId();
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Не призначено');
        $this->client->request('GET', '/curator/groups/'.$groupId.'/edit', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertSelectorExists('select[name="group[specialisation]"] option[value="'.$specialisationId.'"][selected]');
        $this->client->submitForm('Зберегти зміни', [
            'group[name]' => 'АГ-25', 'group[year]' => '2', 'group[specialisation]' => (string) $specialisationId,
            'group[gradingScale]' => '12', 'group[curator]' => (string) $teacherId,
        ]);
        self::assertResponseRedirects('/curator/groups', 303);
        $group = $this->manager()->find(Group::class, $groupId);
        self::assertSame('АГ-25', $group->getName());
        self::assertSame(2, $group->getYear());
        self::assertSame(12, $group->getGradingScale());
        self::assertSame($teacherId, $group->getCurator()->getId());
    }













    public function testAdministratorCanManageAllGroupsButMustRemoveStudentBeforeRoleChange(): void
    {
        $owner = $this->user('owner@example.com', UserRole::Curator);
        $group = $this->group($owner, 'КН-21');
        $student = $this->user('student@example.com', UserRole::Student);
        $studentId = $student->getId();
        $groupId = $group->getId();
        $admin = $this->user('admin@example.com', UserRole::Admin);
        $adminId = $admin->getId();
        $this->client->loginUser($admin);
        $this->client->request('GET', '/curator/groups/'.$groupId);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/curator/students/'.$studentId.'/assign');
        $this->client->submitForm('Додати до групи', ['assign_student_group[group]' => $groupId]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame($groupId, $this->membership($studentId));
        $this->client->request('GET', '/admin/users', ['studentGroup' => $groupId]);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'tr[data-user-id]');
        self::assertSelectorNotExists('a[href="/admin/users/'.$studentId.'/role"]');
        $this->client->request('GET', '/admin/users/'.$studentId.'/role');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Спочатку вилучіть студента з групи');
        self::assertSelectorNotExists('select[name="user_role[role]"]');

        // Even a valid form token cannot bypass the restriction with a crafted POST.
        $crawler = $this->client->request('GET', '/admin/users/'.$adminId.'/role');
        $token = $crawler->filter('input[name="user_role[_token]"]')->attr('value');
        $this->client->request('POST', '/admin/users/'.$studentId.'/role', ['user_role' => ['role' => 'ROLE_TEACHER', '_token' => $token]]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame($groupId, $this->membership($studentId));
        self::assertSame(['ROLE_USER', 'ROLE_STUDENT'], json_decode($this->manager()->getConnection()->fetchOne('SELECT roles FROM users WHERE id = ?', [$studentId]), true, flags: JSON_THROW_ON_ERROR));

        $this->client->request('GET', '/curator/groups/'.$groupId);
        $this->client->submitForm('Вилучити з групи');
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/admin/users/'.$studentId.'/role');
        $this->client->submitForm('Зберегти роль', ['user_role[role]' => 'ROLE_TEACHER']);
        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->membership($studentId));
        self::assertSame(['ROLE_USER', 'ROLE_TEACHER'], json_decode($this->manager()->getConnection()->fetchOne('SELECT roles FROM users WHERE id = ?', [$studentId]), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testRoleUpdateRechecksMembershipAfterStudentWasLoaded(): void
    {
        $owner = $this->user('owner@example.com', UserRole::Curator);
        $group = $this->group($owner, 'КН-21');
        $student = $this->user('student@example.com', UserRole::Student);
        // Simulate another request assigning the group after this entity was loaded.
        $this->manager()->getConnection()->update('users', ['group_id' => $group->getId()], ['id' => $student->getId()]);
        self::assertFalse($student->isRoleLocked());
        $users = $this->manager()->getRepository(User::class);
        self::assertFalse($users->changeRoleIfAllowed($student, UserRole::Teacher));
        self::assertSame($group->getId(), $this->membership($student->getId()));
        $this->manager()->refresh($student);
        self::assertSame(UserRole::Student, $student->getRole());
    }
}
