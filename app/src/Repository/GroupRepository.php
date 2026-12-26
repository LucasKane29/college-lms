<?php

namespace App\Repository;

use App\Entity\Group;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Group> */
class GroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Group::class);
    }

    public function manageableBy(User $actor, bool $admin): QueryBuilder
    {
        $query = $this->createQueryBuilder('g')->orderBy('g.name', 'ASC')->addOrderBy('g.id', 'ASC');
        if (!$admin) {
            $query->andWhere('g.curator = :curator')->setParameter('curator', $actor);
        }

        return $query;
    }

    /** @return list<array<string, mixed>> */
    public function findManagedCatalog(User $actor, bool $admin): array
    {
        return $this->manageableBy($actor, $admin)
            ->select('g.id', 'g.name', 'sp.name AS specialisationName', 'g.year', 'g.gradingScale', 'c.fullName AS curatorName',
                'COUNT(DISTINCT s.id) AS studentsCount', 'COUNT(DISTINCT d.id) AS disciplinesCount')
            ->leftJoin('g.specialisation', 'sp')->leftJoin('g.curator', 'c')->leftJoin('g.students', 's')->leftJoin('g.disciplines', 'd')
            ->groupBy('g.id', 'g.name', 'sp.name', 'g.year', 'g.gradingScale', 'c.fullName')
            ->orderBy('g.year', 'ASC')->addOrderBy('g.name', 'ASC')->addOrderBy('g.id', 'ASC')
            ->getQuery()->getArrayResult();
    }

    public function isTaughtBy(Group $group, User $teacher): bool
    {
        return 0 < (int) $this->createQueryBuilder('g')->select('COUNT(g.id)')
            ->innerJoin('g.disciplines', 'discipline')
            ->where('g.id = :id')->andWhere(':teacher MEMBER OF discipline.teachers')
            ->setParameter('id', $group->getId())->setParameter('teacher', $teacher)
            ->getQuery()->getSingleScalarResult();
    }

    /** @return array{groups: list<Group>, total: int, page: int, pages: int} */
    public function findForTeacherPage(User $teacher, bool $admin, int $page): array
    {
        $query = $this->createQueryBuilder('g')->distinct()->leftJoin('g.curator', 'curator')->addSelect('curator');
        if (!$admin) {
            $query->innerJoin('g.disciplines', 'discipline')->andWhere(':teacher MEMBER OF discipline.teachers')->setParameter('teacher', $teacher);
        }
        $total = (int) (clone $query)->select('COUNT(DISTINCT g.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, $page));
        $groups = $query->orderBy('g.name', 'ASC')->addOrderBy('g.id', 'ASC')
            ->setFirstResult(($page - 1) * 20)->setMaxResults(20)->getQuery()->getResult();

        return compact('groups', 'total', 'page', 'pages');
    }

    /** @return array{groups: list<Group>, total: int, page: int, pages: int} */
    public function findManagedPage(User $actor, bool $admin, int $page): array
    {
        $query = $this->manageableBy($actor, $admin);
        $total = (int) (clone $query)->select('COUNT(g.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, $page));
        $groups = $query->leftJoin('g.curator', 'curator')->addSelect('curator')
            ->setFirstResult(($page - 1) * 20)->setMaxResults(20)->getQuery()->getResult();

        return compact('groups', 'total', 'page', 'pages');
    }
}
