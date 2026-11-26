<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BusinessHour;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BusinessHour> */
class BusinessHourRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BusinessHour::class);
    }

    /** @return list<BusinessHour> */
    public function findForBusiness(int $businessId): array
    {
        return $this->findBy(['businessId' => $businessId], ['dayOfWeek' => 'ASC']);
    }
}
