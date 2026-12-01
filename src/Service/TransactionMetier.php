<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exemplaire;
use App\Exception\RegleMetierException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Exécute une opération métier dans une transaction : flush puis commit si tout va bien, rollback sinon.
 *
 * Contrairement à EntityManager::wrapInTransaction(), un refus métier ne ferme pas l'EntityManager :
 * les règles sont vérifiées avant toute modification, l'interface peut donc afficher l'erreur et continuer.
 *
 * Ordre de verrouillage commun à tous les services, pour éviter les interblocages :
 * l'adhérent d'abord, puis l'exemplaire, puis les réservations.
 */
final readonly class TransactionMetier
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function executer(callable $operation, ?Exemplaire $exemplaireConcerne = null): mixed
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();
        try {
            $resultat = $operation();
            $this->em->flush();
            $connexion->commit();

            return $resultat;
        } catch (LockWaitTimeoutException|DeadlockException $e) {
            $connexion->rollBack();
            if (null === $exemplaireConcerne) {
                throw $e;
            }
            throw RegleMetierException::operationConcurrente($exemplaireConcerne);
        } catch (\Throwable $e) {
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }
            throw $e;
        }
    }
}
