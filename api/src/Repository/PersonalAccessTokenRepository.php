<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PersonalAccessToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PersonalAccessToken> */
class PersonalAccessTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PersonalAccessToken::class);
    }

    public function findByHash(string $hash): ?PersonalAccessToken
    {
        return $this->findOneBy(['token' => $hash]);
    }

    public function deleteForOwner(string $tokenableType, int $ownerId, ?int $exceptId = null): void
    {
        $qb = $this->createQueryBuilder('t')->delete()
            ->where('t.tokenableType = :type')->andWhere('t.tokenableId = :owner')
            ->setParameter('type', $tokenableType)->setParameter('owner', $ownerId);
        if ($exceptId !== null) {
            $qb->andWhere('t.id <> :except')->setParameter('except', $exceptId);
        }
        $qb->getQuery()->execute();
    }

    public function deleteById(int $id): void
    {
        $this->createQueryBuilder('t')->delete()->where('t.id = :id')->setParameter('id', $id)->getQuery()->execute();
    }
}
