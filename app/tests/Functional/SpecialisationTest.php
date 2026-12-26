<?php

namespace App\Tests\Functional;

use App\Entity\Group;
use App\Entity\Specialisation;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SpecialisationTest extends WebTestCase
{
    private KernelBrowser $client;
    private int $specialisationId;
    private int $groupId;
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        self::assertStringContainsString('auth-test', $manager->getConnection()->getParams()['path']);
        $schema = new SchemaTool($manager);
        $schema->dropDatabase();
        $schema->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $specialisation = (new Specialisation())->setName('Комп’ютерні науки');
        $group = (new Group())->setName('КН-21')->setYear(2)->setSpecialisation($specialisation);
        $student = (new User())->setRole(UserRole::Student)->setEmail('student@example.com')->setFullName('Студент')->setPassword('hash')->setStudentGroup($group);
        foreach ([$specialisation, $group, $student] as $entity) $manager->persist($entity);
        foreach (UserRole::cases() as $role) {
            if ($role !== UserRole::Student) $manager->persist((new User())->setRole($role)->setFullName($role->label())->setEmail($role->name.'@example.com')->setPassword('hash'));
        }
        $manager->flush();
        $this->specialisationId = $specialisation->getId(); $this->groupId = $group->getId();
    }
    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function login(UserRole $role): void { $this->client->loginUser($this->manager()->getRepository(User::class)->findOneBy(['email' => strtolower($role === UserRole::Student ? 'student' : $role->name).'@example.com'])); }

    public function testAdministratorCanCreateRenameAndDeleteUnusedSpecialisations(): void
    {
        $this->login(UserRole::Admin);
        $this->client->request('GET', '/specialisations');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="catalog"]');
        self::assertSelectorExists('a[data-turbo-frame="entity-modal"][href="/specialisations/new"]');
        self::assertSelectorTextContains('tr[data-specialisation-id="'.$this->specialisationId.'"]', 'КН-21');
        $this->client->request('GET', '/specialisations/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertSelectorExists('turbo-frame#entity-modal dialog');
        $this->client->submitForm('Створити спеціалізацію', ['specialisation[name]' => '  Агрономія  ']);
        self::assertResponseRedirects('/specialisations', 303);
        $id = $this->manager()->getRepository(Specialisation::class)->findOneBy(['name' => 'Агрономія'])->getId();
        $this->client->request('GET', '/specialisations/'.$this->specialisationId.'/edit');
        $this->client->submitForm('Зберегти зміни', ['specialisation[name]' => 'Програмна інженерія']);
        self::assertResponseRedirects('/specialisations', 303);
        $this->client->request('GET', '/curator/groups');
        self::assertSelectorTextContains('tr[data-group-id="'.$this->groupId.'"]', 'Програмна інженерія');
        $this->client->request('GET', '/specialisations/'.$id.'/delete');
        $this->client->submitForm('Видалити спеціалізацію');
        self::assertResponseRedirects('/specialisations', 303);
        self::assertNull($this->manager()->find(Specialisation::class, $id));
    }

    public function testInvalidNamesCsrfAndDeletionWithGroupsAreRejected(): void
    {
        $this->login(UserRole::Admin);
        foreach (['', 'Комп’ютерні науки', str_repeat('а', 161)] as $name) {
            $this->client->request('GET', '/specialisations/new');
            $this->client->submitForm('Створити спеціалізацію', ['specialisation[name]' => $name]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorExists('form[data-reload-after-create="true"]');
        }
        $this->client->request('POST', '/specialisations/'.$this->specialisationId.'/delete', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $crawler = $this->client->request('GET', '/specialisations/'.$this->specialisationId.'/delete');
        self::assertSelectorExists('button[type="submit"][disabled]');
        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/specialisations/'.$this->specialisationId.'/delete', ['_token' => $token]);
        self::assertResponseRedirects('/specialisations', 303);
        self::assertNotNull($this->manager()->find(Specialisation::class, $this->specialisationId));
        self::assertSame($this->specialisationId, $this->manager()->find(Group::class, $this->groupId)->getSpecialisation()->getId());
    }

    public function testOnlyAdministratorCanModifySpecialisationsAndStaffCanRead(): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Admin) continue;
            $this->login($role);
            $this->client->request('GET', '/specialisations');
            self::assertResponseStatusCodeSame(in_array($role, [UserRole::HeadTeacher, UserRole::Director], true) ? 200 : 403);
            self::assertSelectorNotExists('a[href="/specialisations/new"]');
            foreach (['/new', '/'.$this->specialisationId.'/edit', '/'.$this->specialisationId.'/delete'] as $path) {
                foreach (['GET', 'POST'] as $method) {
                    $this->client->request($method, '/specialisations'.$path);
                    self::assertResponseStatusCodeSame(403);
                }
            }
        }
    }

    public function testGroupSelectUsesExistingSpecialisationsAndCannotCreateOneImplicitly(): void
    {
        $this->login(UserRole::Admin);
        $this->client->request('GET', '/curator/groups/new');
        self::assertSelectorExists('select[name="group[specialisation]"] option[value="'.$this->specialisationId.'"]');
        self::assertSelectorNotExists('input[name="group[specialisation]"]');
        $this->client->submitForm('Створити групу', ['group[name]' => 'КН-22', 'group[year]' => 1, 'group[specialisation]' => $this->specialisationId]);
        self::assertResponseRedirects('/curator/groups', 303);
        $group = $this->manager()->getRepository(Group::class)->findOneBy(['name' => 'КН-22']);
        self::assertSame($this->specialisationId, $group->getSpecialisation()->getId());
        self::assertCount(2, $group->getSpecialisation()->getGroups());
        $crawler = $this->client->request('GET', '/curator/groups/new');
        $token = $crawler->filter('input[name="group[_token]"]')->attr('value');
        $this->client->request('POST', '/curator/groups/new', ['group' => ['name' => 'Зайва', 'year' => 1, 'specialisation' => 'Нова неузгоджена назва', '_token' => $token]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->manager()->getRepository(Specialisation::class)->count([]));
        self::assertNull($this->manager()->getRepository(Group::class)->findOneBy(['name' => 'Зайва']));
    }
}
