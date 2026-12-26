<?php

declare(strict_types=1);

namespace DoctrineMigrationsDev;

use App\Security\UserRole;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create one local test account for each LMS role.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->environment('APP_ENV') !== 'dev', 'Test accounts are only available in dev.');
        $encodedPasswords = $this->environment('LMS_TEST_ACCOUNT_PASSWORDS');
        $this->skipIf($encodedPasswords === '', 'Set LMS_TEST_ACCOUNT_PASSWORDS to opt in to local test accounts.');
        $passwords = json_decode($encodedPasswords, true, flags: JSON_THROW_ON_ERROR);
        $this->abortIf(!is_array($passwords), 'Expected a password map keyed by role slug.');

        foreach (UserRole::cases() as $role) {
            $slug = strtolower(str_replace('_', '-', substr($role->value, strlen('ROLE_'))));
            $email = 'lms-'.$slug.'@example.test';
            $password = $passwords[$slug] ?? null;
            $this->abortIf(!is_string($password) || strlen($password) < 16 || strlen($password) > 72, 'Supply a password of 16 to 72 bytes for '.$slug.'.');
            $this->abortIf(false !== $this->connection->fetchOne('SELECT id FROM users WHERE email = ?', [$email]), 'Test account address is already in use: '.$email);

            $roles = $role === UserRole::User ? [$role->value] : [UserRole::User->value, $role->value];
            $this->addSql('INSERT INTO users (email, full_name, roles, password, created_at) VALUES (?, ?, ?, ?, ?)', [
                $email,
                'Тест — '.$role->label(),
                json_encode($roles, JSON_THROW_ON_ERROR),
                password_hash($password, PASSWORD_BCRYPT),
                (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Test accounts may own LMS data. Remove them explicitly if no longer needed.');
    }

    private function environment(string $name): string
    {
        return (string) ($_SERVER[$name] ?? $_ENV[$name] ?? (getenv($name) ?: ''));
    }
}
