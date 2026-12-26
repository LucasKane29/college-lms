<?php

namespace App\Repository;

use App\Entity\Discipline;
use App\Entity\LessonTopic;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<LessonTopic> */
final class LessonTopicRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LessonTopic::class);
    }

    /** @return list<LessonTopic> */
    public function publishedForCourse(Discipline $course): array
    {
        return $this->createQueryBuilder('l')->where('l.published = true')->andWhere('l.discipline = :course')->setParameter('course', $course)
            ->orderBy('l.id', 'ASC')->getQuery()->getResult();
    }
}
