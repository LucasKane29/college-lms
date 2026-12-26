<?php

namespace App\Tests\Functional;

use App\Entity\Attendance;
use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\Specialisation;
use App\Entity\LessonMark;
use App\Entity\LessonTopic;
use App\Entity\Pair;
use App\Entity\Schedule;
use App\Entity\User;
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AdministrationPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        self::assertSame('pdo_sqlite', $manager->getConnection()->getParams()['driver']);
        self::assertStringContainsString('auth-test', $manager->getConnection()->getParams()['path']);
        $schema = new SchemaTool($manager);
        $schema->dropDatabase();
        $schema->createSchema($manager->getMetadataFactory()->getAllMetadata());
        foreach (['admin' => UserRole::Admin, 'head' => UserRole::HeadTeacher, 'teacher' => UserRole::Teacher, 'student' => UserRole::Student, 'foreign' => UserRole::Teacher] as $name => $role) {
            $users[$name] = (new User())->setFullName('Користувач '.$name)->setEmail($name.'@example.com')->setRole($role)->setPassword('fixture-hash');
            $manager->persist($users[$name]);
        }
        $users['teacher']->setPosition('Викладач першої категорії')->setDepartment('Комісія комп’ютерних наук');
        $group = (new Group())->setName('КН-21')->setCurator($users['admin'])->setYear(2)->setSpecialisation($this->specialisation('Комп’ютерні науки'));
        $secondGroup = (new Group())->setName('АГ-22')->setCurator($users['admin'])->setYear(1)->setSpecialisation($this->specialisation('Агрономія'))->setGradingScale(5);
        $users['student']->setStudentGroup($group)->setBirthDate(new \DateTimeImmutable('2006-05-12'))->setPhoneNumber('+380671234567');
        $discipline = (new Discipline())->setName('Програмування')->setRoom('Ауд. 210')->setHours(90)->setProgress(40)->addTeacher($users['teacher'])->addGroup($group);
        $foreignDiscipline = (new Discipline())->setName('Інша дисципліна')->setRoom('Ауд. 100')->addTeacher($users['foreign'])->addGroup($secondGroup);
        $pair = (new Pair())->setNumber(1);
        $secondPair = (new Pair())->setNumber(2)->setWeekdayStart(new \DateTimeImmutable('1970-01-01 10:40'))->setWeekdayEnd(new \DateTimeImmutable('1970-01-01 12:00'));
        $lesson = (new LessonTopic())->setName('Алгоритми')->setDiscipline($discipline);
        foreach (compact('group', 'secondGroup', 'discipline', 'foreignDiscipline', 'pair', 'secondPair', 'lesson') as $entity) $manager->persist($entity);
        $manager->flush();
        foreach ($users + compact('group', 'secondGroup', 'discipline', 'foreignDiscipline', 'pair', 'secondPair', 'lesson') as $name => $entity) $this->ids[$name] = $entity->getId();
    }

    private function specialisation(string $name): Specialisation
    {
        $specialisation = (new Specialisation())->setName($name);
        $this->manager()->persist($specialisation);
        return $specialisation;
    }

    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function login(string $name): void { $this->client->loginUser($this->manager()->find(User::class, $this->ids[$name])); }

    public function testDirectoriesContainV0ColumnsFiltersIconsAndPopups(): void
    {
        $this->login('admin');
        $this->client->request('GET', '/curator/students');
        self::assertResponseIsSuccessful();
        foreach (['Дата народження', 'Телефон', 'Група'] as $column) self::assertSelectorTextContains('thead', $column);
        self::assertSelectorExists('select[aria-label="Фільтр за групою"][data-catalog-target="filter"]');
        self::assertSelectorExists('a[aria-label="Редагувати студента Користувач student"][data-turbo-frame="entity-modal"] svg');
        self::assertSelectorExists('[data-action="catalog#showMore"]');
        $this->client->request('GET', '/teachers');
        self::assertResponseIsSuccessful();
        foreach (['Циклова комісія', 'Дисципліни', 'Групи'] as $column) self::assertSelectorTextContains('thead', $column);
        self::assertSelectorTextContains('tr[data-teacher-id="'.$this->ids['teacher'].'"]', 'Викладач першої категорії');
        self::assertSelectorTextContains('tr[data-teacher-id="'.$this->ids['teacher'].'"]', 'Комісія комп’ютерних наук');
        $this->client->request('GET', '/teacher/disciplines');
        self::assertResponseIsSuccessful();
        foreach (['Аудиторія', 'Годин', 'Програма', 'Серед. бал'] as $column) self::assertSelectorTextContains('thead', $column);
        self::assertSelectorExists('progress[value="40"]');
        self::assertSelectorCount(2, 'select[data-catalog-target="filter"]');
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['discipline'].'/edit', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="discipline[code]"]');
        self::assertInputValueSame('discipline[room]', 'Ауд. 210');
        self::assertInputValueSame('discipline[hours]', '90');
        self::assertSelectorCount(2, '[data-controller="multi-select"]');
    }

    public function testAdministratorCannotCreateLessonsThroughTheCatalogOrMaterialsPage(): void
    {
        $manager = $this->manager();
        $record = (new Schedule())->setDiscipline($manager->find(Discipline::class, $this->ids['discipline']))
            ->setGroup($manager->find(Group::class, $this->ids['group']))->setPair($manager->find(Pair::class, $this->ids['pair']))->setLessonDate(new \DateTimeImmutable('2026-12-14'));
        $manager->persist($record); $manager->flush();
        $scheduleId = $record->getId();
        $this->login('admin');
        $url = '/teacher/disciplines/'.$this->ids['discipline'];
        $count = $this->manager()->getRepository(LessonTopic::class)->count([]);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="lesson_topic"]');
        self::assertSelectorExists('nav a[href="'.$url.'/edit"]');
        $this->client->request('POST', $url.'/topics/new', ['lesson_topic' => ['name' => 'Заборонене заняття']]);
        self::assertResponseStatusCodeSame(403);
        $materials = $url.'/lessons/'.$scheduleId.'/materials';
        $this->client->request('GET', $materials);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="lesson_topic"]');
        $this->client->request('POST', $materials, ['lesson_topic' => ['name' => 'Інше заборонене заняття']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($count, $this->manager()->getRepository(LessonTopic::class)->count([]));
        self::assertNull($this->manager()->find(Schedule::class, $scheduleId)->getTopic());
        $this->login('teacher');
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="lesson_topic"]');
    }

    public function testDisciplineDetailMatchesV0AndEveryLessonOpensItsMaterials(): void
    {
        $manager = $this->manager();
        $discipline = $manager->find(Discipline::class, $this->ids['discipline']);
        $group = $manager->find(Group::class, $this->ids['group']);
        $pair = $manager->find(Pair::class, $this->ids['pair']);
        $records = [];
        foreach (['Лекція', 'Практика', 'Лабораторна'] as $index => $kind) {
            $record = (new Schedule())->setDiscipline($discipline)->setGroup($group)->setPair($pair)->setKind($kind)->setLessonDate(new \DateTimeImmutable('2026-12-'.(14 + $index)));
            if (0 === $index) $record->setTopic($manager->find(LessonTopic::class, $this->ids['lesson']));
            $manager->persist($record); $records[] = $record;
        }
        $manager->flush();
        $scheduleId = $records[1]->getId();
        $this->login('admin');
        $url = '/teacher/disciplines/'.$this->ids['discipline'];
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-ui="discipline-students-count"]', '1 студентів');
        self::assertSelectorTextContains('[aria-label="Інформація про дисципліну"]', 'Ауд. 210');
        self::assertSelectorTextContains('[aria-label="Інформація про дисципліну"]', '40%');
        self::assertSelectorCount(3, 'nav[aria-label="Розділи дисципліни"] a svg');
        self::assertSelectorExists('nav a[data-turbo-frame="entity-modal"][href="'.$url.'/edit"]');
        self::assertSelectorCount(3, 'tr[data-lesson-id]');
        self::assertSelectorCount(3, 'tr[data-lesson-id] a[href$="/materials"] svg, tr[data-lesson-id] a[href="/lessons/'.$this->ids['lesson'].'"] svg');
        self::assertSelectorExists('[data-ui="lesson-type"].bg-blue-100');
        self::assertSelectorExists('[data-ui="lesson-type"].bg-emerald-100');
        self::assertSelectorExists('details[data-ui="lesson-catalog"]:not([open])');
        $materials = $url.'/lessons/'.$scheduleId.'/materials';
        self::assertSelectorExists('a[href="'.$materials.'"]');
        $count = $this->manager()->getRepository(LessonTopic::class)->count([]);
        $this->client->request('GET', $materials);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Матеріалів ще немає.');
        self::assertSelectorNotExists('form[name="lesson_topic"]');
        self::assertSame($count, $this->manager()->getRepository(LessonTopic::class)->count([]));
        $topicId = $this->ids['lesson'];
        $this->client->request('GET', '/lessons/'.$topicId.'/materials/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertSelectorExists('form[action="/lessons/'.$topicId.'/materials/new"]');
        $this->client->request('GET', '/lessons/'.$topicId.'/tests/new', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertSelectorExists('form[action="/lessons/'.$topicId.'/tests/new"]');
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['foreignDiscipline'].'/lessons/'.$scheduleId.'/materials');
        self::assertResponseStatusCodeSame(404);
        $this->login('foreign');
        $this->client->request('GET', $materials);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreationFormsRequestFullReloadAndEditingFormsKeepTheirCurrentBehavior(): void
    {
        $this->login('admin');
        $createRoutes = ['/curator/groups/new', '/specialisations/new', '/admin/people/student/new', '/admin/people/teacher/new', '/teacher/disciplines/new',
            '/schedule/editor/2026-12-14/'.$this->ids['pair'].'/0', '/schedule/pairs/new',
            '/lessons/'.$this->ids['lesson'].'/materials/new', '/lessons/'.$this->ids['lesson'].'/tests/new'];
        foreach ($createRoutes as $route) {
            $this->client->request('GET', $route, server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('form[data-reload-after-create="true"]');
            self::assertSelectorExists('body[data-controller~="creation-refresh"]');
        }
        foreach (['/curator/groups/'.$this->ids['group'].'/edit', '/admin/people/student/'.$this->ids['student'].'/edit', '/admin/people/teacher/'.$this->ids['teacher'].'/edit', '/teacher/disciplines/'.$this->ids['discipline'].'/edit'] as $route) {
            $this->client->request('GET', $route);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('form[data-reload-after-create="false"]');
        }
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['discipline']);
        self::assertSelectorNotExists('form[data-reload-after-create="true"]');
        $this->login('teacher');
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['discipline']);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[data-reload-after-create="true"]');
    }

    #[TestWith(['admin'])]
    #[TestWith(['head'])]
    public function testTeacherDetailsPersistAndAreRequired(string $actor): void
    {
        $this->login($actor);
        $this->client->request('GET', '/admin/people/teacher/'.$this->ids['teacher'].'/edit', server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        $this->client->submitForm('Зберегти зміни', ['person_details[position]' => 'Доцент', 'person_details[department]' => 'Природничі науки']);
        self::assertResponseRedirects('/teachers', 303);
        $teacher = $this->manager()->find(User::class, $this->ids['teacher']);
        self::assertSame('Доцент', $teacher->getPosition());
        self::assertSame('Природничі науки', $teacher->getDepartment());
        $this->client->request('GET', '/admin/people/teacher/'.$this->ids['teacher'].'/edit');
        $this->client->submitForm('Зберегти зміни', ['person_details[position]' => '']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testStudentPhotoAndGroupTransferPersistAndPhotoAccessIsProtected(): void
    {
        $this->login('admin');
        $temporary = tempnam(sys_get_temp_dir(), 'student-photo-');
        file_put_contents($temporary, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6ydsAAAAASUVORK5CYII='));
        $crawler = $this->client->request('GET', '/admin/people/student/'.$this->ids['student'].'/edit');
        $form = $crawler->selectButton('Зберегти зміни')->form();
        $form['person_details[studentGroup]'] = (string) $this->ids['secondGroup'];
        $form['person_details[photo]']->upload($temporary);
        $this->client->submit($form);
        self::assertResponseRedirects('/curator/students', 303);
        $student = $this->manager()->find(User::class, $this->ids['student']);
        self::assertSame($this->ids['secondGroup'], $student->getStudentGroup()->getId());
        self::assertNotNull($student->getPhotoPath());
        $this->client->request('GET', '/students/'.$student->getId().'/photo');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        $this->login('teacher');
        $this->client->request('GET', '/students/'.$this->ids['student'].'/photo');
        self::assertResponseStatusCodeSame(403);
        $this->login('admin');
        $this->client->request('GET', '/admin/people/student/'.$this->ids['student'].'/edit');
        $this->client->submitForm('Зберегти зміни', ['person_details[removePhoto]' => true]);
        self::assertResponseRedirects('/curator/students', 303);
        self::assertNull($this->manager()->find(User::class, $this->ids['student'])->getPhotoPath());
        @unlink($temporary);
    }

    public function testDashboardUsesRecordedGradesAttendanceAndStudyYears(): void
    {
        $student = $this->manager()->find(User::class, $this->ids['student']);
        $lesson = $this->manager()->find(LessonTopic::class, $this->ids['lesson']);
        $this->manager()->persist(new LessonMark($lesson, $student, 9));
        $this->manager()->persist(new Attendance($lesson, $student, true));
        $this->manager()->flush();
        $this->login('admin');
        $this->client->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('svg[aria-label="Середній бал за 12-бальною шкалою"] rect[aria-label="КН-21: 9"]');
        self::assertSelectorExists('svg[aria-label="Відвідування груп, %"] rect[aria-label="КН-21: 100%"]');
        self::assertSelectorTextContains('section[aria-label="Студенти за курсами"]', '2 курс');
        self::assertSelectorTextContains('section[aria-label="Групи"] thead', 'Спеціалізація');
        self::assertSelectorExists('[role="tablist"][aria-label="Система оцінювання"]');
    }

    public function testScheduleMutationsReturnCalendarStreamsAndKeepTheSelectedPeriodAndGroup(): void
    {
        $this->login('admin');
        $view = '/schedule?from=2026-12-14&to=2026-12-18&group='.$this->ids['group'];
        $this->client->request('GET', $view);
        self::assertSelectorExists('turbo-frame#schedule-workspace[data-turbo-action="replace"]');
        $this->client->setServerParameter('HTTP_TURBO_FRAME', 'entity-modal');
        $this->client->setServerParameter('HTTP_ACCEPT', 'text/vnd.turbo-stream.html, text/html');
        $this->client->request('GET', '/schedule/editor/2026-12-14/'.$this->ids['pair'].'/0?return='.urlencode($view));
        $this->client->submitForm('Додати у розклад', ['schedule_editor[discipline]' => $this->ids['discipline'], 'schedule_editor[group]' => $this->ids['group']]);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/vnd.turbo-stream.html; charset=UTF-8');
        self::assertSelectorExists('turbo-stream[action="update"][target="entity-modal"]');
        self::assertSelectorExists('turbo-stream[action="update"][target="schedule-workspace"]');
        self::assertSelectorNotExists('turbo-stream[action="refresh"]');
        self::assertStringNotContainsString('<!DOCTYPE html>', $this->client->getResponse()->getContent());
        self::assertInputValueSame('from', '2026-12-14');
        self::assertSelectorExists('select[name="group"] option[value="'.$this->ids['group'].'"][selected]');
        $crawler = $this->client->getCrawler();
        $action = $crawler->filter('[data-schedule-editor-url-value]')->attr('data-schedule-editor-url-value');
        parse_str(parse_url($action, PHP_URL_QUERY), $query);
        self::assertSame($view, $query['return']);
        $token = $crawler->filter('[data-schedule-editor-token-value]')->attr('data-schedule-editor-token-value');
        $id = $this->manager()->getRepository(Schedule::class)->findOneBy([])->getId();
        $this->client->setServerParameter('HTTP_TURBO_FRAME', '');
        $headers = ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html', 'HTTP_X_CSRF_TOKEN' => $token];
        $this->client->jsonRequest('POST', $action, ['kind' => 'move', 'id' => $id, 'date' => '2026-12-15', 'pair' => $this->ids['secondPair']], $headers);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/vnd.turbo-stream.html; charset=UTF-8');
        self::assertSelectorExists('[data-date="2026-12-15"][data-pair="'.$this->ids['secondPair'].'"] [data-id="'.$id.'"]');
        self::assertSelectorNotExists('[data-date="2026-12-14"] [data-id="'.$id.'"]');
        self::assertInputValueSame('from', '2026-12-14');
        $this->client->setServerParameter('HTTP_TURBO_FRAME', 'entity-modal');
        $this->client->setServerParameter('HTTP_ACCEPT', 'text/vnd.turbo-stream.html, text/html');
        $this->client->request('GET', '/schedule/editor/2026-12-15/'.$this->ids['secondPair'].'/'.$id.'?return='.urlencode($view));
        $this->client->submitForm('Зберегти зміни', ['schedule_editor[room]' => 'Ауд. 301', 'schedule_editor[kind]' => 'Практика']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-stream[target="schedule-workspace"]');
        self::assertSame('Ауд. 301', $this->manager()->find(Schedule::class, $id)->getRoom());
        self::assertSame('Практика', $this->manager()->find(Schedule::class, $id)->getKind());
        $this->client->request('GET', '/schedule/editor/2026-12-15/'.$this->ids['secondPair'].'/0?return='.urlencode($view));
        $this->client->submitForm('Додати у розклад', ['schedule_editor[discipline]' => $this->ids['discipline'], 'schedule_editor[group]' => $this->ids['group']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('turbo-frame#entity-modal dialog');
        self::assertSelectorTextContains('[role="alert"]', 'Для цієї групи вже є заняття');
        self::assertSelectorNotExists('turbo-stream');
        $this->client->setServerParameter('HTTP_TURBO_FRAME', '');
        $this->client->jsonRequest('POST', $action, ['kind' => 'delete', 'id' => $id], $headers);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-stream[target="schedule-workspace"]');
        self::assertSelectorNotExists('[data-id="'.$id.'"]');
        self::assertInputValueSame('from', '2026-12-14');
        self::assertSame(0, $this->manager()->getRepository(Schedule::class)->count([]));
    }

    public function testDashboardCountsOnlyLessonsDatedWithinTheCurrentWeek(): void
    {
        $manager = $this->manager();
        $monday = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Kyiv')))->modify('monday this week');
        foreach ([-7, 0, 6, 7] as $offset) {
            $manager->persist((new Schedule())->setDiscipline($manager->find(Discipline::class, $this->ids['discipline']))
                ->setGroup($manager->find(Group::class, $this->ids['group']))->setPair($manager->find(Pair::class, $this->ids['pair']))
                ->setLessonDate($monday->modify(sprintf('%+d days', $offset))));
        }
        $manager->flush();
        $this->login('admin');
        $this->client->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '2 занять на тиждень');
    }

    public function testSameWeekdayInAnotherWeekIsAnIndependentLesson(): void
    {
        $this->login('admin');
        $ids = [];
        foreach (['2026-12-14', '2026-12-21'] as $date) {
            $this->client->request('GET', '/schedule/editor/'.$date.'/'.$this->ids['pair'].'/0');
            self::assertSelectorNotExists('[name="schedule_editor[repeatWeekly]"]');
            self::assertSelectorTextContains('main', (new \DateTimeImmutable($date))->format('d.m.Y'));
            $this->client->submitForm('Додати у розклад', ['schedule_editor[discipline]' => $this->ids['discipline'], 'schedule_editor[group]' => $this->ids['group']]);
            self::assertResponseRedirects('/schedule', 303);
            $ids[] = $this->manager()->getRepository(Schedule::class)->findOneBy(['lessonDate' => new \DateTimeImmutable($date)])->getId();
        }
        self::assertSame(2, $this->manager()->getRepository(Schedule::class)->count([]));
        foreach (['2026-12-14' => $ids[0], '2026-12-21' => $ids[1]] as $date => $id) {
            $this->client->request('GET', '/schedule?from='.$date.'&to='.$date);
            self::assertSelectorCount(1, '[data-ui~="schedule-cell"][data-ui~="filled"]');
            self::assertSelectorExists('[draggable="true"][data-id="'.$id.'"]');
        }
        foreach (['2026-12-07', '2026-12-28'] as $date) {
            $this->client->request('GET', '/schedule?from='.$date.'&to='.$date);
            self::assertSelectorNotExists('[data-ui~="schedule-cell"][data-ui~="filled"]');
        }
        $crawler = $this->client->request('GET', '/schedule?from=2026-12-14&to=2026-12-14');
        $token = $crawler->filter('[data-schedule-editor-token-value]')->attr('data-schedule-editor-token-value');
        $this->client->jsonRequest('POST', '/schedule/editor/action', ['kind' => 'delete', 'id' => $ids[0]], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->manager()->find(Schedule::class, $ids[1]));
    }

    public function testDatedSchedulePopupMovesAndRejectsConflictsAndUnauthorizedActions(): void
    {
        $this->login('admin');
        $url = '/schedule/editor/2026-12-14/'.$this->ids['pair'].'/0';
        $this->client->request('GET', $url, server: ['HTTP_TURBO_FRAME' => 'entity-modal']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[data-dependent-select-target="source"]');
        self::assertSelectorNotExists('[name="schedule_editor[repeatWeekly]"]');
        $this->client->submitForm('Додати у розклад', ['schedule_editor[discipline]' => $this->ids['discipline'], 'schedule_editor[group]' => $this->ids['group']]);
        self::assertResponseRedirects('/schedule', 303);
        $record = $this->manager()->getRepository(Schedule::class)->findOneBy([]);
        $recordId = $record->getId();
        self::assertSame('2026-12-14', $record->getLessonDate()->format('Y-m-d'));
        $this->client->request('GET', '/schedule?from=2026-12-21&to=2026-12-25');
        self::assertSelectorNotExists('[data-ui~="schedule-cell"][data-ui~="filled"]');
        $crawler = $this->client->request('GET', '/schedule?from=2026-12-14&to=2026-12-18');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-ui~="schedule-cell"][data-ui~="filled"]', 'Програмування');
        self::assertSelectorExists('[draggable="true"][data-id="'.$recordId.'"]');
        $token = $crawler->filter('[data-schedule-editor-token-value]')->attr('data-schedule-editor-token-value');
        $base = ['kind' => 'move', 'id' => $recordId, 'date' => '2026-12-22', 'pair' => $this->ids['secondPair']];
        $this->client->jsonRequest('POST', '/schedule/editor/action', $base, ['HTTP_X_CSRF_TOKEN' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('POST', '/schedule/editor/action', $base, ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        $moved = $this->manager()->find(Schedule::class, $recordId);
        self::assertSame('2026-12-22', $moved->getLessonDate()->format('Y-m-d'));
        self::assertSame($this->ids['secondPair'], $moved->getPair()->getId());
        $this->client->request('GET', '/schedule/editor/2026-12-22/'.$this->ids['secondPair'].'/0');
        $this->client->submitForm('Додати у розклад', ['schedule_editor[discipline]' => $this->ids['discipline'], 'schedule_editor[group]' => $this->ids['group']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Для цієї групи вже є заняття');
        self::assertSame(1, $this->manager()->getRepository(Schedule::class)->count([]));
        $this->login('teacher');
        $this->client->jsonRequest('POST', '/schedule/editor/action', $base, ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseStatusCodeSame(403);
        $this->login('admin');
        foreach (['2026-12-01' => ['2026-12-31', 'Місячний вигляд'], '2026-01-01' => ['2026-12-31', 'Річний вигляд']] as $from => [$to, $label]) {
            $crawler = $this->client->request('GET', '/schedule?from='.$from.'&to='.$to);
            self::assertResponseIsSuccessful(); self::assertSelectorTextContains('main', $label);
        }
        $token = $crawler->filter('[data-schedule-editor-token-value]')->attr('data-schedule-editor-token-value');
        $this->client->jsonRequest('POST', '/schedule/editor/action', ['kind' => 'delete', 'id' => $recordId], ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->manager()->getRepository(Schedule::class)->count([]));
    }
}
