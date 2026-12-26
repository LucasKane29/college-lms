<?php

namespace App\Tests\Functional;

use App\Entity\Attendance;
use App\Entity\Discipline;
use App\Entity\GradeModule;
use App\Entity\Group;
use App\Entity\LessonMark;
use App\Entity\LessonTopic;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class WorkspaceTest extends WebTestCase
{
    private KernelBrowser $client;
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        $params = $manager->getConnection()->getParams();
        self::assertSame('pdo_sqlite', $params['driver']);
        self::assertStringContainsString('auth-test', $params['path']);
        $schema = new SchemaTool($manager);
        $schema->dropDatabase();
        $schema->createSchema($manager->getMetadataFactory()->getAllMetadata());
        foreach (['teacher' => UserRole::Teacher, 'foreign' => UserRole::Teacher, 'student' => UserRole::Student, 'outsider' => UserRole::Student, 'admin' => UserRole::Admin] as $name => $role) {
            $user = (new User())->setEmail($name.'@example.com')->setFullName('Користувач '.$name)->setRole($role);
            $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'OldPassword123!'));
            $manager->persist($user);
            $actors[$name] = $user;
        }
        $group = (new Group())->setName('КН-21')->setCurator($actors['admin']);
        $actors['student']->setStudentGroup($group);
        $discipline = (new Discipline())->setName('Програмування')->addTeacher($actors['teacher'])->addGroup($group);
        $lesson = (new LessonTopic())->setName('Вступ')->setDiscipline($discipline);
        $last = (new LessonTopic())->setName('Практика')->setDiscipline($discipline);
        $foreign = (new Discipline())->setName('Чужа дисципліна')->addTeacher($actors['foreign']);
        $foreignLesson = (new LessonTopic())->setName('Чуже заняття')->setDiscipline($foreign);
        foreach (compact('group', 'discipline', 'lesson', 'last', 'foreignLesson', 'foreign') as $entity) $manager->persist($entity);
        $manager->flush();
        foreach ($actors + compact('discipline', 'lesson', 'last', 'foreignLesson') as $name => $entity) $this->ids[$name] = $entity->getId();
    }

    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function login(string $actor): void { $this->client->loginUser($this->manager()->find(User::class, $this->ids[$actor])); }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/teacher/disciplines/'.$this->ids['discipline'].'/grades');
        self::assertResponseIsSuccessful();

        return $crawler->filter('[data-journal-token-value]')->attr('data-journal-token-value');
    }

    private function save(array $data, string $token): void
    {
        $this->client->jsonRequest('POST', '/teacher/disciplines/'.$this->ids['discipline'].'/journal', $data, ['HTTP_X_CSRF_TOKEN' => $token]);
    }

    public function testDashboardAndDirectoryUseRealDataAndEnforceRoles(): void
    {
        $this->login('admin');
        $this->client->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'КН-21');
        $this->client->request('GET', '/teachers?q=teacher');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'Користувач teacher');
        self::assertSelectorTextNotContains('tbody', 'Користувач student');
        $this->login('student');
        $this->client->request('GET', '/dashboard');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/teachers');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['discipline'].'/grades');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAttendanceMarksAndModulesPersistAndCanBeCleared(): void
    {
        $this->login('admin');
        $token = $this->token();
        $base = ['student' => $this->ids['student'], 'target' => $this->ids['lesson']];
        $this->save($base + ['kind' => 'attendance', 'value' => true], $token);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->manager()->getRepository(Attendance::class)->findOneBy([])->isPresent());
        $this->save($base + ['kind' => 'lesson', 'value' => 9], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(9, $this->manager()->getRepository(LessonMark::class)->findOneBy([])->getGrade());
        $this->save(['kind' => 'create_module', 'title' => 'Модуль 1', 'start' => $this->ids['lesson'], 'end' => $this->ids['last']], $token);
        self::assertResponseIsSuccessful();
        $module = $this->manager()->getRepository(GradeModule::class)->findOneBy([]);
        self::assertNotNull($module);
        $this->save($base + ['kind' => 'lesson', 'value' => 11], $token);
        self::assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(11, $response['averages'][$this->ids['student'].':'.$module->getId()]);
        $this->save($base + ['kind' => 'lesson', 'value' => null], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->manager()->getRepository(LessonMark::class)->count([]));
    }

    public function testJournalRejectsInvalidCsrfForeignStudentsAndForeignLessons(): void
    {
        $this->login('admin');
        $token = $this->token();
        $base = ['kind' => 'lesson', 'student' => $this->ids['student'], 'target' => $this->ids['lesson'], 'value' => 10];
        $this->save($base, 'invalid'); self::assertResponseStatusCodeSame(403);
        $this->save(array_replace($base, ['student' => $this->ids['outsider']]), $token); self::assertResponseStatusCodeSame(422);
        $this->save(array_replace($base, ['target' => $this->ids['foreignLesson']]), $token); self::assertResponseStatusCodeSame(422);
        $this->save(array_replace($base, ['value' => 13]), $token); self::assertResponseStatusCodeSame(422);
        $this->save(array_replace($base, ['value' => 2.5]), $token); self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->manager()->getRepository(LessonMark::class)->count([]));
        $this->login('foreign');
        $this->save($base, $token); self::assertResponseStatusCodeSame(403);
    }

    public function testJournalRespectsGroupGradingScale(): void
    {
        $student = $this->manager()->find(User::class, $this->ids['student']);
        $student->getStudentGroup()->setGradingScale(5);
        $this->manager()->flush();
        $this->login('admin');
        $token = $this->token();
        $base = ['kind' => 'lesson', 'student' => $this->ids['student'], 'target' => $this->ids['lesson']];
        $this->save($base + ['value' => 6], $token);
        self::assertResponseStatusCodeSame(422);
        $this->save($base + ['value' => 5], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(5, $this->manager()->getRepository(LessonMark::class)->findOneBy([])->getGrade());
    }

    public function testSettingsSaveProfileAndRequireCurrentPassword(): void
    {
        $this->login('admin');
        $this->client->request('GET', '/settings');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Зберегти зміни', ['profile[fullName]' => 'Нове ім’я', 'profile[phoneNumber]' => '+380671234567']);
        self::assertResponseRedirects('/settings', 303);
        $this->client->followRedirect();
        self::assertInputValueSame('profile[fullName]', 'Нове ім’я');
        $this->client->submitForm('Змінити пароль', ['change_password[currentPassword]' => 'wrong', 'change_password[newPassword][first]' => 'NewPassword123!', 'change_password[newPassword][second]' => 'NewPassword123!']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Поточний пароль неправильний');
    }

    public function testAdminCreatesAccountsAndFormsSupportModalRequests(): void
    {
        $this->login('admin');
        $this->client->request('GET', '/admin/people/teacher/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#entity-modal dialog');
        $this->client->submitForm('Створити викладача', [
            'person_create[fullName]' => 'Новий викладач', 'person_create[email]' => 'new-teacher@example.com',
            'person_create[position]' => 'Викладач', 'person_create[department]' => 'Комп’ютерні науки',
            'person_create[plainPassword]' => 'TeacherPass123!',
        ]);
        self::assertResponseRedirects('/teachers', 303);
        $user = $this->manager()->getRepository(User::class)->findOneBy(['email' => 'new-teacher@example.com']);
        self::assertSame(UserRole::Teacher, $user->getRole());
        self::assertNotSame('TeacherPass123!', $user->getPassword());
        $this->login('teacher');
        $this->client->request('GET', '/admin/people/student/new');
        self::assertResponseStatusCodeSame(403);
    }
}
