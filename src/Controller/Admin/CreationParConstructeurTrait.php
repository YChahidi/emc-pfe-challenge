<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Nos entités exigent leurs valeurs obligatoires au constructeur (pas d'objet à moitié valide).
 * EasyAdmin, lui, instancie l'entité sans argument avant d'afficher le formulaire « Créer ».
 *
 * Solution documentée par EasyAdmin : createEntity() renvoie null, et l'option `empty_data`
 * du formulaire construit l'entité avec les valeurs saisies. Si une valeur obligatoire manque,
 * on renvoie null : la contrainte NotBlank posée sur le champ affiche alors l'erreur.
 */
trait CreationParConstructeurTrait
{
    public function createEntity(string $entityFqcn): ?object
    {
        return null;
    }

    /**
     * @param list<string> $champsObligatoires noms des champs (et des arguments nommés de $fabrique)
     * @param \Closure     $fabrique           reçoit les valeurs obligatoires en arguments nommés
     */
    private function creationParConstructeur(Crud $crud, array $champsObligatoires, \Closure $fabrique): Crud
    {
        return $crud->setFormOptions([
            'empty_data' => static function (FormInterface $form) use ($champsObligatoires, $fabrique): ?object {
                $valeurs = [];
                foreach ($champsObligatoires as $champ) {
                    $valeur = $form->get($champ)->getData();
                    if (null === $valeur || '' === $valeur) {
                        return null;
                    }
                    $valeurs[$champ] = $valeur;
                }

                return $fabrique(...$valeurs);
            },
        ], []);
    }

    /** Champ requis à la création : l'erreur s'affiche sur le champ même si l'entité n'a pas pu être construite. */
    private static function obligatoireALaCreation(FieldInterface $champ, string $pageName): FieldInterface
    {
        return Crud::PAGE_NEW === $pageName
            ? $champ->setFormTypeOption('constraints', [new NotBlank()])
            : $champ;
    }
}
