<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<User> */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email]);
    }

    /** Foglalt-e az e-mail (opcionálisan egy felhasználó kivételével). */
    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $qb = $this->createQueryBuilder('u')->select('COUNT(u.id)')->where('u.email = :email')->setParameter('email', $email);
        if ($exceptId !== null) {
            $qb->andWhere('u.id <> :id')->setParameter('id', $exceptId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
