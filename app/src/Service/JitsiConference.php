<?php

namespace App\Service;

use App\Entity\Discipline;
use App\Entity\JitsiCredential;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Firebase\JWT\JWT;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class JitsiConference
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        #[Autowire(env: 'JITSI_PUBLIC_URL')] private readonly string $publicUrl,
        #[Autowire(env: 'JWT_APP_SECRET')] private readonly string $secret,
        #[Autowire('%kernel.default_locale%')] private readonly string $locale,
    ) {
    }

    public function isConfigured(): bool
    {
        return strlen($this->secret) >= 32
            && preg_match('~^https?://[a-z0-9.\-]+(?::\d+)?/?$~iD', $this->publicUrl) === 1;
    }

    public function start(Discipline $discipline, User $teacher): string
    {
        return $this->manager->wrapInTransaction(function () use ($discipline, $teacher): string {
            // Serialize room creation per discipline and credential creation per teacher.
            $this->manager->refresh($discipline, LockMode::PESSIMISTIC_WRITE);
            $this->manager->lock($teacher, LockMode::PESSIMISTIC_WRITE);
            $credential = $this->manager->find(JitsiCredential::class, $teacher->getId());
            if (null === $credential) {
                $credential = new JitsiCredential($teacher);
                $this->manager->persist($credential);
            }

            $room = $discipline->getJitsiRoom() ?? sprintf('discipline-%d-%s', $discipline->getId(), bin2hex(random_bytes(16)));
            $url = $this->roomUrl($room);
            $discipline->setJitsiConference($room, $url);

            $token = JWT::encode([
                'iss' => 'college-lms',
                'aud' => 'jitsi',
                'sub' => 'meet.jitsi',
                'room' => $room,
                'exp' => time() + 7200,
                'context' => ['user' => [
                    'id' => $credential->getCredentialId(),
                    'name' => $teacher->getFullName(),
                    'moderator' => true,
                ]],
            ], $this->secret, 'HS256');

            // Jitsi parses fragment values as JSON, including the JWT string.
            return $url.'#jwt='.rawurlencode(json_encode($token, JSON_THROW_ON_ERROR)).'&'.$this->roomOptions($discipline, $teacher);
        });
    }

    public function join(Discipline $discipline, User $student): string
    {
        return $this->roomUrl($discipline->getJitsiRoom()).'#'.$this->roomOptions($discipline, $student);
    }

    private function roomUrl(string $room): string
    {
        return rtrim($this->publicUrl, '/').'/'.$room.'?lang='.rawurlencode($this->locale);
    }

    private function roomOptions(Discipline $discipline, User $user): string
    {
        return 'config.subject='.rawurlencode(json_encode($discipline->getName(), JSON_THROW_ON_ERROR))
            .'&userInfo.displayName='.rawurlencode(json_encode($user->getFullName(), JSON_THROW_ON_ERROR));
    }
}
