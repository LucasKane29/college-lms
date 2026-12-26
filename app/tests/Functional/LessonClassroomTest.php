<?php

namespace App\Tests\Functional;

use App\Entity\{User, Group, Discipline, LessonTopic, Schedule, Pair, LessonAttachment, LessonQuiz, QuizQuestion, QuizAnswer, QuizAttempt};
use App\Entity\{Assignment, AssignmentSubmission};
use App\Security\UserRole;
use App\Service\LessonFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class LessonClassroomTest extends WebTestCase
{
    private KernelBrowser $client;
    private array $actors = [];
    private int $lessonId;
    private int $foreignLessonId;
    private int $unassignedId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $manager = $this->manager(); $params = $manager->getConnection()->getParams();
        self::assertSame('pdo_sqlite', $params['driver']); self::assertStringContainsString('auth-test', $params['path']);
        $schema = new SchemaTool($manager); $schema->dropDatabase(); $schema->createSchema($manager->getMetadataFactory()->getAllMetadata());
        foreach (['teacher' => UserRole::Teacher, 'co' => UserRole::Teacher, 'foreign' => UserRole::Teacher, 'head' => UserRole::HeadTeacher, 'admin' => UserRole::Admin, 'student' => UserRole::Student, 'peer' => UserRole::Student, 'outsider' => UserRole::Student, 'curator' => UserRole::Curator, 'director' => UserRole::Director] as $name => $role) {
            $user = (new User())->setEmail($name.'@example.test')->setFullName($name)->setRole($role)->setPassword('fixture');
            $manager->persist($user); $this->actors[$name] = $user;
        }
        $group = (new Group())->setName('КН-21')->setCurator($this->actors['curator']);
        $other = (new Group())->setName('КН-22')->setCurator($this->actors['curator']);
        $discipline = (new Discipline())->setName('Математика')->addTeacher($this->actors['teacher'])->addTeacher($this->actors['co'])->addGroup($group);
        $foreignDiscipline = (new Discipline())->setName('Фізика')->addTeacher($this->actors['foreign'])->addGroup($other);
        $lesson = (new LessonTopic())->setName('Похідна функції')->setDiscipline($discipline)->setDescription('Опис для студентів');
        $foreignLesson = (new LessonTopic())->setName('Чуже заняття')->setDiscipline($foreignDiscipline);
        $unassigned = (new LessonTopic())->setName('Ще не призначено')->setDiscipline($discipline);
        $pair = new Pair();
        foreach ([$group, $other, $discipline, $foreignDiscipline, $lesson, $foreignLesson, $unassigned, $pair] as $entity) $manager->persist($entity);
        $this->actors['student']->setStudentGroup($group); $this->actors['peer']->setStudentGroup($group); $this->actors['outsider']->setStudentGroup($other);
        $manager->persist((new Schedule())->setLessonDate(new \DateTimeImmutable('2026-11-09'))->setGroup($group)->setPair($pair)->setDiscipline($discipline)->setTopic($lesson));
        $manager->persist((new Schedule())->setLessonDate(new \DateTimeImmutable('2026-11-09'))->setGroup($other)->setPair($pair)->setDiscipline($foreignDiscipline)->setTopic($foreignLesson));
        $manager->flush();
        foreach ($this->actors as $name => $user) $this->actors[$name] = $user->getId();
        $this->lessonId = $lesson->getId(); $this->foreignLessonId = $foreignLesson->getId(); $this->unassignedId = $unassigned->getId();
    }

    private function manager(): EntityManagerInterface { return static::getContainer()->get(EntityManagerInterface::class); }
    private function login(string $name): void { $this->client->loginUser($this->manager()->find(User::class, $this->actors[$name])); }
    private function lesson(): LessonTopic { return $this->manager()->find(LessonTopic::class, $this->lessonId); }

    private function quiz(bool $published = true): LessonQuiz
    {
        $quiz = (new LessonQuiz())->setLesson($this->lesson())->setTitle('Перевірка знань')->setPublished($published);
        $single = (new QuizQuestion())->setText('Оберіть одну')->setPoints(2)
            ->addAnswer((new QuizAnswer())->setText('Варіант А')->setCorrect(true))->addAnswer((new QuizAnswer())->setText('Варіант Б'));
        $multi = (new QuizQuestion())->setText('Оберіть декілька')->setKind('multiple')->setPoints(3)->setPosition(1)
            ->addAnswer((new QuizAnswer())->setText('Варіант В')->setCorrect(true))->addAnswer((new QuizAnswer())->setText('Варіант Г')->setCorrect(true))->addAnswer((new QuizAnswer())->setText('Варіант Д'));
        $quiz->addQuestion($single)->addQuestion($multi); $this->manager()->persist($quiz); $this->manager()->flush();
        return $quiz;
    }

    public static function lessonRoles(): iterable
    {
        yield ['teacher', 200, 200]; yield ['co', 200, 200]; yield ['admin', 200, 200];
        yield ['head', 200, 403]; yield ['student', 200, 403]; yield ['foreign', 403, 403];
        yield ['outsider', 403, 403]; yield ['curator', 403, 403]; yield ['director', 200, 403];
    }

    #[DataProvider('lessonRoles')]
    public function testLessonAccessIsEnforced(string $actor, int $view, int $edit): void
    {
        $this->login($actor);
        $this->client->request('GET', '/lessons/'.$this->lessonId); self::assertResponseStatusCodeSame($view);
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/edit'); self::assertResponseStatusCodeSame($edit);
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new'); self::assertResponseStatusCodeSame($edit);
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/tests/new'); self::assertResponseStatusCodeSame($edit);
        $this->client->request('POST', '/lessons/'.$this->lessonId.'/edit', ['lesson_content' => ['name' => 'Зміна']]);
        self::assertResponseStatusCodeSame($edit === 200 ? 422 : 403);
    }

    public function testAdministratorCanManageNotesLinksAndDescriptions(): void
    {
        $this->login('admin');
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/edit');
        $this->client->submitForm('Зберегти заняття', ['lesson_content[description]' => 'Новий опис']); self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new');
        $this->client->submitForm('Зберегти матеріал', ['lesson_attachment[title]' => 'Конспект', 'lesson_attachment[kind]' => 'note', 'lesson_attachment[content]' => '<script>alert(1)</script>']);
        self::assertResponseStatusCodeSame(303); $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Новий опис'); $note = $this->manager()->getRepository(LessonAttachment::class)->findOneBy(['title' => 'Конспект']);
        $this->client->request('GET', '/lesson-materials/'.$note->getId().'/view'); self::assertSelectorTextContains('main', '<script>alert(1)</script>');
        self::assertStringNotContainsString('<script>alert(1)</script>', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new');
        $this->client->submitForm('Зберегти матеріал', ['lesson_attachment[title]' => 'Джерело', 'lesson_attachment[kind]' => 'link', 'lesson_attachment[url]' => 'https://example.org/lecture']);
        self::assertResponseStatusCodeSame(303); $this->client->followRedirect(); $link = $this->manager()->getRepository(LessonAttachment::class)->findOneBy(['title' => 'Джерело']);
        $this->client->request('GET', '/lesson-materials/'.$link->getId().'/view'); self::assertResponseRedirects('https://example.org/lecture');
        $this->login('admin'); $this->client->request('GET', '/lessons/'.$this->lessonId.'/edit');
        $this->client->submitForm('Зберегти заняття', ['lesson_content[name]' => 'Оновив адміністратор']); self::assertResponseStatusCodeSame(303);
        $this->login('head'); $this->client->request('GET', '/lessons/'.$this->lessonId); self::assertSelectorNotExists('a[href$="/materials/new"]');
    }

    public function testInvalidLinksMissingFilesAndForgedCsrfAreRejected(): void
    {
        $this->login('admin');
        foreach ([['link', 'javascript:alert(1)'], ['file', ''], ['note', '']] as [$kind, $url]) {
            $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new');
            $this->client->submitForm('Зберегти матеріал', ['lesson_attachment[title]' => 'Невалідний', 'lesson_attachment[kind]' => $kind, 'lesson_attachment[url]' => $url]);
            self::assertResponseStatusCodeSame(422);
        }
        $this->client->request('POST', '/lessons/'.$this->lessonId.'/materials/new', ['lesson_attachment' => ['title' => 'Без CSRF', 'kind' => 'note', 'content' => 'Текст', '_token' => 'bad']]);
        self::assertResponseStatusCodeSame(422); self::assertSame(0, $this->manager()->getRepository(LessonAttachment::class)->count([]));
    }

    public function testFileUploadDownloadPermissionsAndRemoval(): void
    {
        $this->login('admin'); $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new');
        $token = $this->client->getCrawler()->filter('input[name="lesson_attachment[_token]"]')->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'classroom-'); file_put_contents($path, 'Lecture notes for classroom.');
        $this->client->request('POST', '/lessons/'.$this->lessonId.'/materials/new', ['lesson_attachment' => ['title' => 'Документ', 'kind' => 'file', '_token' => $token]], ['lesson_attachment' => ['upload' => new UploadedFile($path, 'notes.txt', 'text/plain', null, true)]]);
        self::assertResponseStatusCodeSame(303);
        $material = $this->manager()->getRepository(LessonAttachment::class)->findOneBy(['title' => 'Документ']);
        $id = $material->getId(); $storedPath = static::getContainer()->get(LessonFileStorage::class)->path($material->getStorageName()); self::assertFileExists($storedPath);
        $this->login('admin'); $this->client->request('GET', '/lesson-materials/'.$id.'/download'); self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/octet-stream'); self::assertStringContainsString('attachment;', $this->client->getResponse()->headers->get('Content-Disposition'));
        $this->login('outsider'); $this->client->request('GET', '/lesson-materials/'.$id.'/download'); self::assertResponseStatusCodeSame(403);
        $this->login('admin'); $this->client->request('POST', '/lesson-materials/'.$id.'/delete', ['_token' => 'invalid']); self::assertResponseStatusCodeSame(403); self::assertFileExists($storedPath);
        $this->client->request('GET', '/lessons/'.$this->lessonId); $this->client->submit($this->client->getCrawler()->filter('form[action="/lesson-materials/'.$id.'/delete"]')->form()); self::assertResponseStatusCodeSame(303); self::assertFileDoesNotExist($storedPath);
    }

    public function testAdministratorQuizEditorCreatesNestedQuestionsAndValidatesCorrectAnswers(): void
    {
        $this->login('admin'); $this->client->request('GET', '/lessons/'.$this->lessonId.'/tests/new'); self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-form-collection-placeholder-value="__question__"]');
        $token = $this->client->getCrawler()->filter('input[name="lesson_quiz[_token]"]')->attr('value');
        $data = ['title' => 'Створений через редактор', 'maxAttempts' => 2, 'published' => '1', '_token' => $token, 'questions' => [
            ['text' => 'Скільки буде 2+2?', 'kind' => 'single', 'points' => 3, 'answers' => [['text' => '4', 'correct' => '1'], ['text' => '5']]],
        ]];
        $this->client->request('POST', '/lessons/'.$this->lessonId.'/tests/new', ['lesson_quiz' => $data]); self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect(); self::assertSelectorTextContains('main', 'Скільки буде 2+2?');
        $quiz = $this->manager()->getRepository(LessonQuiz::class)->findOneBy(['title' => 'Створений через редактор']); self::assertCount(1, $quiz->getQuestions());
        $id = $quiz->getId(); $this->client->request('GET', '/lesson-tests/'.$id.'/edit');
        $this->client->submitForm('Зберегти тест', ['lesson_quiz[title]' => 'Оновив викладач']); self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/lesson-tests/'.$id.'/edit');
        $data['_token'] = $this->client->getCrawler()->filter('input[name="lesson_quiz[_token]"]')->attr('value');
        $data['revision'] = $this->client->getCrawler()->filter('input[name="lesson_quiz[revision]"]')->attr('value');
        unset($data['questions'][0]['answers'][0]['correct']);
        $this->client->request('POST', '/lesson-tests/'.$id.'/edit', ['lesson_quiz' => $data]); self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'рівно одну правильну відповідь');
        $this->login('head'); $this->client->request('GET', '/lesson-tests/'.$id.'/edit'); self::assertResponseStatusCodeSame(403);
    }

    public function testExecutableUploadsAndForeignQuizSubmissionsAreRejected(): void
    {
        $this->login('admin'); $this->client->request('GET', '/lessons/'.$this->lessonId.'/materials/new');
        $token = $this->client->getCrawler()->filter('input[name="lesson_attachment[_token]"]')->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'classroom-'); file_put_contents($path, '<?php echo "not allowed";');
        $this->client->request('POST', '/lessons/'.$this->lessonId.'/materials/new', ['lesson_attachment' => ['title' => 'Небезпечний', 'kind' => 'file', '_token' => $token]], ['lesson_attachment' => ['upload' => new UploadedFile($path, 'script.php', null, null, true)]]);
        self::assertResponseStatusCodeSame(422); if (is_file($path)) unlink($path);
        self::assertSame(0, $this->manager()->getRepository(LessonAttachment::class)->count([]));
        $quiz = $this->quiz(); $id = $quiz->getId();
        $this->login('outsider');
        $this->client->request('GET', '/lesson-tests/'.$id.'/take');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/lesson-tests/'.$id.'/take', ['quiz_submission' => ['revision' => (string) $quiz->getRevision()]]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->manager()->getRepository(QuizAttempt::class)->count([]));
    }

    public function testQuizEditorRejectsStaleRevision(): void
    {
        $quiz = $this->quiz(); $id = $quiz->getId();
        $this->login('admin'); $this->client->request('GET', '/lesson-tests/'.$id.'/edit');
        $token = $this->client->getCrawler()->filter('input[name="lesson_quiz[_token]"]')->attr('value');
        $oldRevision = $this->client->getCrawler()->filter('input[name="lesson_quiz[revision]"]')->attr('value');
        $quiz = $this->manager()->find(LessonQuiz::class, $id); $quiz->revise(); $this->manager()->flush();
        $this->client->request('POST', '/lesson-tests/'.$id.'/edit', ['lesson_quiz' => ['title' => 'Застаріла зміна', 'maxAttempts' => 1, 'published' => '1', 'revision' => $oldRevision, '_token' => $token, 'questions' => [
            ['text' => 'Нове запитання', 'kind' => 'single', 'points' => 1, 'answers' => [['text' => 'Так', 'correct' => '1'], ['text' => 'Ні']]],
        ]]]);
        self::assertResponseStatusCodeSame(422); self::assertSelectorTextContains('main', 'Тест уже змінив інший викладач');
        $this->manager()->clear(); self::assertSame('Перевірка знань', $this->manager()->find(LessonQuiz::class, $id)->getTitle());
    }

    public function testStudentWorkspaceAndAssignmentSubmissionAreScopedToOwnGroup(): void
    {
        $assignment = (new Assignment())->setLesson($this->lesson())->setTitle('Практичне завдання')
            ->setKind('text')->setDeadline(new \DateTimeImmutable('+1 day'));
        $foreign = (new Assignment())->setLesson($this->manager()->find(LessonTopic::class, $this->foreignLessonId))
            ->setTitle('Чуже завдання')->setKind('text')->setDeadline(new \DateTimeImmutable('+1 day'));
        $this->manager()->persist($assignment);
        $this->manager()->persist($foreign);
        $this->manager()->flush();
        $url = '/student/assignments/'.$assignment->getId();
        $foreignUrl = '/student/assignments/'.$foreign->getId();
        $courseUrl = '/student/disciplines/'.$assignment->getLesson()->getDiscipline()->getId();

        $this->login('student');
        foreach (['/student/dashboard', '/student/disciplines', $courseUrl, '/student/group', '/student/assignments',
            '/student/grades', '/student/notifications', '/student/search?q=Математика', '/schedule', '/settings'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('[data-interface="student"]');
        }
        $this->client->request('GET', '/student/assignments');
        self::assertSelectorTextContains('main', 'Практичне завдання');
        self::assertSelectorTextNotContains('main', 'Чуже завдання');
        $this->client->request('GET', $foreignUrl);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $url);
        $this->client->submitForm('Надіслати роботу', ['form[answer]' => 'Власна відповідь']);
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Власна відповідь');
        $this->client->request('POST', $url, ['form' => ['answer' => 'Повтор']]);
        self::assertResponseRedirects($url, 303);
        self::assertSame(1, $this->manager()->getRepository(AssignmentSubmission::class)->count([]));
        $this->login('peer');
        $this->client->request('GET', $url);
        self::assertSelectorTextNotContains('main', 'Власна відповідь');
        $this->client->request('GET', $url.'/download');
        self::assertResponseStatusCodeSame(404);
    }

    public function testStudentCanTakePublishedQuizAndOnlyReadOwnResult(): void
    {
        $quiz = $this->quiz();
        $quizId = $quiz->getId();
        $answers = [];
        foreach ($quiz->getQuestions() as $question) {
            $correct = $question->getAnswers()->filter(static fn (QuizAnswer $answer) => $answer->isCorrect())
                ->map(static fn (QuizAnswer $answer) => (string) $answer->getId())->getValues();
            $answers['quiz_submission[q_'.$question->getId().']'] = $question->getKind() === 'multiple' ? $correct : $correct[0];
        }
        $this->login('student');
        $this->client->request('GET', '/lesson-tests/'.$quizId.'/take');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-student-quiz-seconds-value]');
        $this->client->submitForm('Здати тест', $answers);
        self::assertResponseStatusCodeSame(303);
        $result = $this->client->getResponse()->headers->get('Location');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-result]', '5/5');
        $this->login('peer');
        $this->client->request('GET', $result);
        self::assertResponseStatusCodeSame(403);
    }

    public function testNewGroupInheritsPublishedLectureAndTasksAfterTheOriginalSlotIsRemoved(): void
    {
        $lesson = $this->lesson();
        $course = $lesson->getDiscipline();
        $otherGroupId = $this->manager()->find(User::class, $this->actors['outsider'])->getStudentGroup()->getId();
        $assignment = (new Assignment())->setLesson($lesson)->setTitle('Завдання для дисципліни')
            ->setKind('text')->setDeadline(new \DateTimeImmutable('+1 day'));
        $this->manager()->persist($assignment);
        $this->manager()->persist((new LessonAttachment())->setLesson($lesson)->setKind('note')
            ->setTitle('Конспект з лекції')->setContent('Матеріал дисципліни'));
        $quiz = $this->quiz();
        $courseUrl = '/student/disciplines/'.$course->getId();
        $assignmentUrl = '/student/assignments/'.$assignment->getId();
        $quizUrl = '/lesson-tests/'.$quiz->getId();
        $editUrl = '/teacher/disciplines/'.$course->getId().'/edit';

        $this->login('outsider');
        $this->client->request('GET', $courseUrl);
        self::assertResponseStatusCodeSame(403);
        $this->login('admin');
        $crawler = $this->client->request('GET', $editUrl);
        $this->client->request('POST', $editUrl, ['discipline' => [
            '_token' => $crawler->filter('[name="discipline[_token]"]')->attr('value'),
            'name' => 'Математика', 'room' => '101', 'hours' => 60,
            'teachers' => [$this->actors['teacher']], 'groups' => [$otherGroupId],
        ]]);
        self::assertResponseStatusCodeSame(303);
        $original = $this->manager()->getRepository(Schedule::class)->findOneBy(['topic' => $this->lessonId]);
        $this->manager()->remove($original);
        $this->manager()->flush();

        $this->login('outsider');
        $this->client->request('GET', $courseUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-shared-topic-id="'.$this->lessonId.'"]', 'Похідна функції');
        self::assertSelectorExists('a[href="'.$assignmentUrl.'"]');
        self::assertSelectorExists('a[href="'.$quizUrl.'"]');
        self::assertSelectorNotExists('[data-schedule-id]');
        $this->client->request('GET', '/student/assignments');
        self::assertSelectorTextContains('main', 'Завдання для дисципліни');
        $this->client->request('GET', '/student/search?q='.urlencode('Похідна'));
        self::assertSelectorExists('a[href="/lessons/'.$this->lessonId.'"]');
        foreach (['/lessons/'.$this->lessonId, $assignmentUrl, $quizUrl] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
        }
        $this->client->request('GET', '/lessons/'.$this->lessonId);
        self::assertSelectorTextContains('main', 'Конспект з лекції');
        $this->client->request('GET', '/lessons/'.$this->unassignedId);
        self::assertResponseStatusCodeSame(403);
        $this->login('student');
        $this->client->request('GET', $assignmentUrl);
        self::assertResponseStatusCodeSame(403);
    }

    public function testStudentFileSubmissionIsVisibleToTheirTeacherAndDownloadableByOwner(): void
    {
        $assignment = (new Assignment())->setLesson($this->lesson())->setTitle('Звіт')
            ->setKind('file')->setAllowedFormats('txt')->setDeadline(new \DateTimeImmutable('+1 day'));
        $this->manager()->persist($assignment);
        $this->manager()->flush();
        $id = $assignment->getId();
        $url = '/student/assignments/'.$id;
        $temporary = tempnam(sys_get_temp_dir(), 'student-report-');
        file_put_contents($temporary, 'Student report');
        $file = null;
        try {
            $this->login('student');
            $crawler = $this->client->request('GET', $url);
            $token = $crawler->filter('input[name="form[_token]"]')->attr('value');
            $this->client->request('POST', $url, ['form' => ['_token' => $token]], ['form' => [
                'answer' => new UploadedFile($temporary, 'report.txt', 'text/plain', null, true),
            ]]);
            self::assertResponseRedirects($url, 303);
            $submission = $this->manager()->getRepository(AssignmentSubmission::class)->findOneBy(['assignment' => $id]);
            $file = static::getContainer()->get(LessonFileStorage::class)->path($submission->getStorageName());
            self::assertFileExists($file);
            $this->client->request('GET', $url.'/download');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'application/octet-stream');
            $this->login('teacher');
            $this->client->request('GET', '/assignments/'.$id.'/reviews');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'report.txt');
        } finally {
            if (is_file($temporary)) unlink($temporary);
            if ($file && is_file($file)) unlink($file);
        }
    }
}
