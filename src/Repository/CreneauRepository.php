<?php

namespace App\Repository;

use App\Entity\Creneau;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Creneau>
 */
class CreneauRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Creneau::class);
    }

    /**
     * Créneaux d'une langue entre deux dates, triés par heure.
     *
     * @return list<Creneau>
     */
    public function findEntre(string $langue, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.langue = :langue')
            ->andWhere('c.debut >= :du')
            ->andWhere('c.debut < :au')
            ->setParameter('langue', $langue)
            ->setParameter('du', $du)
            ->setParameter('au', $au)
            ->orderBy('c.debut', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Nombre de créneaux encore libres (et à venir) par jour, pour le calendrier.
     *
     * @return array<string, int> clé : date au format Y-m-d
     */
    public function compterLibresParJour(string $langue, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $maintenant = new \DateTimeImmutable();
        $parJour = [];

        foreach ($this->findEntre($langue, $du, $au) as $creneau) {
            if (!$creneau->isReserve() && $creneau->getDebut() > $maintenant) {
                $jour = $creneau->getDebut()->format('Y-m-d');
                $parJour[$jour] = ($parJour[$jour] ?? 0) + 1;
            }
        }

        return $parJour;
    }

    /** Prochain créneau libre à venir (sert à choisir le jour affiché par défaut). */
    public function findProchainLibre(string $langue): ?Creneau
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.langue = :langue')
            ->andWhere('c.debut > :maintenant')
            ->andWhere('c.reserveLe IS NULL')
            ->setParameter('langue', $langue)
            ->setParameter('maintenant', new \DateTimeImmutable())
            ->orderBy('c.debut', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** L'étudiant (identifié par son mail) a-t-il déjà un oral de cette langue ce semestre ? */
    public function findReservationEtudiant(string $email, string $langue, string $semestre): ?Creneau
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.etudiantEmail = :email')
            ->andWhere('c.langue = :langue')
            ->andWhere('c.semestre = :semestre')
            ->setParameter('email', mb_strtolower($email))
            ->setParameter('langue', $langue)
            ->setParameter('semestre', $semestre)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
