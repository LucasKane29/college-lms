<?php

namespace App\Security;

use App\Entity\Discipline;
use App\Entity\LessonTopic;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

final class LessonVoter extends Voter
{
    public const VIEW = 'LESSON_VIEW';
    public const EDIT = 'LESSON_EDIT';
    public const CREATE = 'LESSON_CREATE';


    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::CREATE], true) && ($subject instanceof LessonTopic || $subject instanceof Discipline);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) return false;
        $discipline = $subject instanceof LessonTopic ? $subject->getDiscipline() : $subject;
        if ($attribute === self::CREATE) return $user->getRole() === UserRole::Teacher && $discipline->hasTeacher($user);
        if ($user->getRole() === UserRole::Admin) return true;
        if ($user->getRole() === UserRole::Teacher && $discipline->hasTeacher($user)) return true;
        if ($attribute === self::EDIT) return false;
        if (in_array($user->getRole(), [UserRole::HeadTeacher, UserRole::Director], true)) return true;
        if ($user->getRole() !== UserRole::Student || !$user->getStudentGroup()) return false;
        if (!$discipline->getGroups()->contains($user->getStudentGroup())) return false;
        if ($subject instanceof Discipline) return true;

        return $subject->isPublished();
    }
}
