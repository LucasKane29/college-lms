<?php

namespace App\Tests\Functional;

use App\Entity\{Assignment, AssignmentSubmission, Discipline, Group, LessonAttachment, LessonMark, LessonQuiz, LessonTopic, Pair, Schedule, User};
use App\Security\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class TeacherWorkspaceTest extends WebTestCase
{
    private KernelBrowser $client;
    private array $ids = [];
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager();
        self::assertStringContainsString('groups-auth-test', $manager->getConnection()->getParams()['path']);
        $tool = new SchemaTool($manager); $tool->dropDatabase(); $tool->createSchema($manager->getMetadataFactory()->getAllMetadata());
        foreach (['teacher' => UserRole::Teacher, 'foreign' => UserRole::Teacher, 'admin' => UserRole::Admin, 'student' => UserRole::Student] as $key => $role) {
            $entities[$key] = (new User())->setFullName($key)->setEmail($key.'@example.test')->setPassword('fixture')->setRole($role);
        }
        $entities['group'] = (new Group())->setName('КН-21')->setGradingScale(5);
        $entities['otherGroup'] = (new Group())->setName('Чужа група');
        $entities['student']->setStudentGroup($entities['group']);
        $entities['discipline'] = (new Discipline())->setName('Програмування')->setRoom('Ауд. 101')->addTeacher($entities['teacher'])->addGroup($entities['group']);
        $entities['otherCourse'] = (new Discipline())->setName('Чужа дисципліна')->setRoom('Ауд. 102')->addTeacher($entities['foreign'])->addGroup($entities['otherGroup']);
        $entities['lesson'] = (new LessonTopic())->setDiscipline($entities['discipline'])->setName('Вступ');
        $entities['otherLesson'] = (new LessonTopic())->setDiscipline($entities['otherCourse'])->setName('Чужа лекція');
        $entities['pair'] = new Pair();
        $entities['slot'] = (new Schedule())->setDiscipline($entities['discipline'])->setGroup($entities['group'])->setPair($entities['pair'])->setLessonDate(new \DateTimeImmutable('2026-12-14'));
        $entities['otherSlot'] = (new Schedule())->setDiscipline($entities['otherCourse'])->setGroup($entities['otherGroup'])->setPair($entities['pair'])->setLessonDate(new \DateTimeImmutable('2026-12-15'));
        $entities['assignment'] = (new Assignment())->setLesson($entities['lesson'])->setTitle('Лабораторна робота')->setKind('text')->setDeadline(new \DateTimeImmutable('2027-01-01'));
        $entities['submission'] = (new AssignmentSubmission($entities['assignment'], $entities['student']))->setContent('Відповідь студента');
        foreach ($entities as $entity) $manager->persist($entity);
        $manager->flush();
        foreach ($entities as $key => $entity) $this->ids[$key] = $entity->getId();
        $this->login('teacher');
    }
    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function login(string $name): void { $this->client->loginUser($this->manager()->find(User::class, $this->ids[$name])); }
    private function courseUrl(): string { return '/teacher/disciplines/'.$this->ids['discipline']; }

    public function testTeacherDashboardCoursesAndReadOnlyScheduleUseTheirOwnData(): void
    {
        $this->client->request('GET', '/teacher/dashboard'); self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-interface="teacher"]');
        self::assertSelectorTextContains('[aria-label="На перевірку"]', 'Лабораторна робота');
        self::assertSelectorCount(3, '#workspace-menu a');
        self::assertSelectorNotExists('a[href="/admin/users"]');
        $this->client->request('GET', '/teacher/disciplines'); self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-discipline-id="'.$this->ids['discipline'].'"]');
        self::assertSelectorNotExists('article[data-discipline-id="'.$this->ids['otherCourse'].'"]');
        self::assertSelectorNotExists('a[href="/teacher/disciplines/new"]');
        $this->client->request('GET', '/schedule?from=2026-12-14&to=2026-12-20'); self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[draggable="true"]');
        self::assertSelectorNotExists('a[href*="/schedule/editor/"]');
        self::assertStringNotContainsString('Чужа дисципліна', $this->client->getResponse()->getContent());
        $this->client->request('POST', '/schedule/editor/action', ['kind' => 'delete', 'id' => $this->ids['slot']]); self::assertResponseStatusCodeSame(403);
    }

    public function testTeacherEditsOnlyNameAndRoomAndCannotReassignCourse(): void
    {
        $this->client->request('GET', $this->courseUrl().'/edit', server: ['HTTP_TURBO_FRAME' => 'entity-modal']); self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="discipline[hours]"]'); self::assertSelectorNotExists('[name^="discipline[teachers]"]');
        self::assertSelectorExists('[name="discipline[groups][]"][disabled]');
        $this->client->submitForm('Зберегти дисципліну', ['discipline[name]' => 'Алгоритми', 'discipline[room]' => 'Ауд. 305']); self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', $this->courseUrl().'/edit');
        $token = $this->client->getCrawler()->filter('[name="discipline[_token]"]')->attr('value');
        $this->client->request('POST', $this->courseUrl().'/edit', ['discipline' => ['name' => 'Зміна', 'room' => 'Ауд. 4', 'groups' => [$this->ids['otherGroup']], 'teachers' => [$this->ids['foreign']], '_token' => $token]]); self::assertResponseStatusCodeSame(422);
        $this->manager()->clear(); $course = $this->manager()->find(Discipline::class, $this->ids['discipline']);
        self::assertSame('Алгоритми', $course->getName()); self::assertSame([$this->ids['group']], $course->getGroups()->map(fn ($g) => $g->getId())->toArray());
        self::assertTrue($course->hasTeacher($this->manager()->find(User::class, $this->ids['teacher'])));
        $this->client->request('GET', '/teacher/disciplines/'.$this->ids['otherCourse'].'/edit'); self::assertResponseStatusCodeSame(403);
    }

    public function testTeacherCreatesLectureForAnExistingOwnSlotOnly(): void
    {
        $url = $this->courseUrl().'/topics/new';
        $this->client->request('GET', $url, server: ['HTTP_TURBO_FRAME' => 'entity-modal']); self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-reload-after-create="true"]');
        self::assertSelectorNotExists('select option[value="'.$this->ids['otherSlot'].'"]');
        $this->client->submitForm('Додати лекцію', ['teaching_lesson[name]' => 'Масиви', 'teaching_lesson[schedule]' => $this->ids['slot'], 'teaching_lesson[kind]' => 'Практика']);
        self::assertResponseRedirects($this->courseUrl(), 303);
        $slot = $this->manager()->find(Schedule::class, $this->ids['slot']);
        self::assertSame('Масиви', $slot->getTopic()->getName()); self::assertSame('Практика', $slot->getKind()); self::assertSame('2026-12-14', $slot->getLessonDate()->format('Y-m-d'));
        self::assertSame(2, $this->manager()->getRepository(Schedule::class)->count([]));
        $this->client->request('GET', $url); $token = $this->client->getCrawler()->filter('[name="teaching_lesson[_token]"]')->attr('value');
        foreach ([$this->ids['slot'], $this->ids['otherSlot']] as $id) {
            $this->client->request('POST', $url, ['teaching_lesson' => ['name' => 'Підміна', 'schedule' => $id, 'kind' => 'Лекція', '_token' => $token]]); self::assertResponseStatusCodeSame(422);
        }
        self::assertSame(3, $this->manager()->getRepository(LessonTopic::class)->count([]));
    }

    public function testCourseResourcesPersistAndRejectUnsafeUrls(): void
    {
        $url = $this->courseUrl().'/resources/video/edit';
        $this->client->request('GET', $url); $this->client->submitForm('Зберегти', ['course_resource[videoConferenceUrl]' => 'https://meet.example.com/class']); self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', $url); $this->client->submitForm('Зберегти', ['course_resource[videoConferenceUrl]' => 'javascript:alert(1)']); self::assertResponseStatusCodeSame(422);
        $url = $this->courseUrl().'/resources/literature/edit';
        $this->client->request('GET', $url); $token = $this->client->getCrawler()->filter('[name="course_resource[_token]"]')->attr('value');
        $this->client->request('POST', $url, ['course_resource' => ['literature' => [['title' => 'Підручник', 'url' => 'https://example.com/book']], '_token' => $token]]); self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', $this->courseUrl()); self::assertSelectorExists('a[href="https://example.com/book"]'); self::assertSelectorExists('a[href="https://meet.example.com/class"]');
        $this->login('foreign'); $this->client->request('GET', $url); self::assertResponseStatusCodeSame(403);
    }

    public function testFileAndTextAssignmentsPersistWithDeadlinesAndStayScoped(): void
    {
        foreach (['file', 'text'] as $kind) {
            $url = '/lessons/'.$this->ids['lesson'].'/assignments/new/'.$kind;
            $this->client->request('GET', $url); self::assertResponseIsSuccessful(); self::assertSelectorExists('form[data-reload-after-create="true"]');
            $values = ['assignment[title]' => 'Нове '.$kind, 'assignment[deadline]' => '2027-01-10T15:00', 'assignment[description]' => 'Інструкції'];
            if ($kind === 'file') $values['assignment[allowedFormats]'] = 'pdf, zip';
            $this->client->submitForm('Створити завдання', $values); self::assertResponseStatusCodeSame(303); $this->client->followRedirect(); self::assertResponseIsSuccessful();
        }
        $assignment = $this->manager()->getRepository(Assignment::class)->findOneBy(['title' => 'Нове file']);
        self::assertSame('2027-01-10 13:00', $assignment->getDeadline()->format('Y-m-d H:i'));
        $id = $assignment->getId();
        $this->client->request('POST', '/assignments/'.$id.'/delete', ['_token' => 'invalid']); self::assertResponseStatusCodeSame(403);
        $this->login('foreign');
        foreach (['', '/edit', '/reviews'] as $suffix) { $this->client->request('GET', '/assignments/'.$id.$suffix); self::assertResponseStatusCodeSame(403); }
        $this->client->request('GET', '/lessons/'.$this->ids['lesson'].'/assignments'); self::assertResponseStatusCodeSame(403);
    }

    public function testReviewUsesGroupScaleAndUpdatesLessonMark(): void
    {
        $url = '/submissions/'.$this->ids['submission'].'/review';
        $this->client->request('GET', $url); self::assertResponseIsSuccessful(); self::assertSelectorTextContains('main', 'Відповідь студента');
        $this->client->submitForm('Зберегти оцінку', ['submission_review[grade]' => 6]); self::assertResponseStatusCodeSame(422);
        self::assertNull($this->manager()->find(AssignmentSubmission::class, $this->ids['submission'])->getReviewedAt());
        $this->client->request('GET', $url); $this->client->submitForm('Зберегти оцінку', ['submission_review[grade]' => 5, 'submission_review[feedback]' => 'Добре']); self::assertResponseStatusCodeSame(303);
        $submission = $this->manager()->find(AssignmentSubmission::class, $this->ids['submission']); self::assertSame(5, $submission->getGrade()); self::assertNotNull($submission->getReviewedAt());
        self::assertSame($this->ids['teacher'], $submission->getReviewer()->getId()); self::assertSame(5, $this->manager()->getRepository(LessonMark::class)->findOneBy(['lesson' => $this->ids['lesson']])->getGrade());
        $this->client->request('GET', '/teacher/dashboard'); self::assertResponseIsSuccessful(); self::assertSelectorTextContains('[aria-label="На перевірку"]', 'Усі надіслані роботи перевірено');
        $this->login('foreign'); foreach (['review', 'download'] as $action) { $this->client->request('GET', '/submissions/'.$this->ids['submission'].'/'.$action); self::assertResponseStatusCodeSame(403); }
        $this->login('teacher'); $student = $this->manager()->find(User::class, $this->ids['student']); $student->transferStudentToGroup($this->manager()->find(Group::class, $this->ids['otherGroup'])); $this->manager()->flush();
        $this->client->request('GET', $url); self::assertResponseStatusCodeSame(403);
    }

    public function testTeacherQuizFieldsSaveAndPreviewCannotWriteAStudentAttempt(): void
    {
        $url = '/lessons/'.$this->ids['lesson'].'/tests/new';
        $this->client->request('GET', $url); self::assertResponseIsSuccessful();
        $token = $this->client->getCrawler()->filter('[name="lesson_quiz[_token]"]')->attr('value');
        $data = ['title' => 'Контрольна', 'timeLimitMinutes' => 30, 'maxAttempts' => 1, 'shuffleQuestions' => '1', 'shuffleAnswers' => '1', 'deadline' => '2027-01-20T14:00', '_token' => $token, 'questions' => [
            ['text' => '2+2?', 'kind' => 'single', 'points' => 1, 'answers' => [['text' => '4', 'correct' => '1'], ['text' => '5']]],
        ]];
        $this->client->request('POST', $url, ['lesson_quiz' => $data]); self::assertResponseStatusCodeSame(303);
        $quiz = $this->manager()->getRepository(LessonQuiz::class)->findOneBy(['title' => 'Контрольна']); self::assertSame(30, $quiz->getTimeLimitMinutes()); self::assertTrue($quiz->isShuffleQuestions());
        $id = $quiz->getId(); $this->client->request('GET', '/lesson-tests/'.$id.'/preview'); self::assertResponseIsSuccessful(); self::assertSelectorExists('[data-controller="quiz-preview"]'); self::assertSelectorCount(2, '[data-correct]');
        $this->client->request('POST', '/lesson-tests/'.$id.'/take', []); self::assertResponseStatusCodeSame(403);
        $this->login('foreign'); $this->client->request('GET', '/lesson-tests/'.$id.'/preview'); self::assertResponseStatusCodeSame(403);
    }

    public function testTeacherMaterialsCanBeUploadedPreviewedAndDeletedWithProtectedFiles(): void
    {
        $url = '/lessons/'.$this->ids['lesson'].'/materials/new';
        $this->client->request('GET', $url, server: ['HTTP_TURBO_FRAME' => 'entity-modal']); self::assertResponseIsSuccessful();
        $token = $this->client->getCrawler()->filter('[name="lesson_attachment[_token]"]')->attr('value');
        $temporary = tempnam(sys_get_temp_dir(), 'teacher-material-'); file_put_contents($temporary, 'Lecture notes for the class');
        try {
            $this->client->request('POST', $url, ['lesson_attachment' => ['title' => 'Конспект лекції', 'kind' => 'file', '_token' => $token]], ['lesson_attachment' => ['upload' => new UploadedFile($temporary, 'lecture.txt', 'text/plain', null, true)]]);
            self::assertResponseStatusCodeSame(303); $this->client->followRedirect(); self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('table', 'Конспект лекції'); self::assertSelectorTextContains('table', 'TXT');
            $material = $this->manager()->getRepository(LessonAttachment::class)->findOneBy(['title' => 'Конспект лекції']); $id = $material->getId();
            $this->client->request('GET', '/lesson-materials/'.$id.'/view'); self::assertResponseIsSuccessful();
            self::assertStringStartsWith('text/plain', $this->client->getResponse()->headers->get('Content-Type')); self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertStringContainsString('sandbox', $this->client->getResponse()->headers->get('Content-Security-Policy'));
            $this->login('foreign');
            foreach (['view', 'download', 'edit'] as $action) { $this->client->request('GET', '/lesson-materials/'.$id.'/'.$action); self::assertResponseStatusCodeSame(403); }
            $this->login('teacher'); $this->client->request('GET', '/lessons/'.$this->ids['lesson']);
            $this->client->submit($this->client->getCrawler()->filter('form[action="/lesson-materials/'.$id.'/delete"]')->form()); self::assertResponseStatusCodeSame(303);
            self::assertNull($this->manager()->find(LessonAttachment::class, $id));
        } finally { if (is_file($temporary)) unlink($temporary); }
    }

    public function testTeacherCanUseSharedGradesAttendanceAndModulesOnlyForOwnDiscipline(): void
    {
        $this->client->request('GET', $this->courseUrl().'/grades'); self::assertResponseIsSuccessful();
        $token = $this->client->getCrawler()->filter('[data-journal-token-value]')->attr('data-journal-token-value');
        $base = ['student' => $this->ids['student'], 'target' => $this->ids['lesson']];
        foreach ([['kind' => 'lesson', 'value' => 4], ['kind' => 'attendance', 'value' => true], ['kind' => 'create_module', 'title' => 'Модуль 1', 'start' => $this->ids['lesson'], 'end' => $this->ids['lesson']]] as $action) {
            $this->client->jsonRequest('POST', $this->courseUrl().'/journal', $action + $base, ['HTTP_X_CSRF_TOKEN' => $token]); self::assertResponseIsSuccessful();
        }
        self::assertSame(4, $this->manager()->getRepository(LessonMark::class)->findOneBy(['lesson' => $this->ids['lesson']])->getGrade());
        $this->client->request('GET', $this->courseUrl().'/attendance'); self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', $this->courseUrl().'/journal', ['kind' => 'lesson', 'value' => 6] + $base, ['HTTP_X_CSRF_TOKEN' => $token]); self::assertResponseStatusCodeSame(422);
        $this->login('foreign');
        foreach (['grades', 'attendance'] as $page) { $this->client->request('GET', $this->courseUrl().'/'.$page); self::assertResponseStatusCodeSame(403); }
        $this->client->jsonRequest('POST', $this->courseUrl().'/journal', ['kind' => 'lesson', 'value' => 1] + $base, ['HTTP_X_CSRF_TOKEN' => $token]); self::assertResponseStatusCodeSame(403);
    }
}
