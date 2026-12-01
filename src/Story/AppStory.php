<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Adherent;
use App\Entity\Contributeur;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\EtatExemplaire;
use App\Enum\MotifTransfert;
use App\Enum\RoleContribution;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Enum\TypeOeuvre;
use App\Enum\TypePenalite;
use App\Factory\AdherentFactory;
use App\Factory\ContributeurFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\FormuleFactory;
use App\Factory\OeuvreFactory;
use App\Factory\PenaliteFactory;
use App\Factory\PretFactory;
use App\Factory\ReservationFactory;
use App\Factory\SiteFactory;
use App\Factory\TransfertFactory;
use App\Factory\UserFactory;
use App\Story\Data\CatalogueReel;
use App\Story\Data\Vocabulaire;
use Faker\Generator;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\faker;
use function Zenstruck\Foundry\Persistence\flush_after;

/**
 * Données de démonstration du réseau de médiathèques d'Agadir.
 *
 * Toutes les dates sont relatives au jour du chargement : les retards et les
 * réservations restent donc cohérents quel que soit le jour de la démo.
 * Seed Faker fixe : deux chargements le même jour donnent les mêmes données.
 *
 * Chargement : `php bin/console doctrine:fixtures:load` (ou `foundry:load-fixtures main`).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const SEED_PAR_DEFAUT = 2026;

    /** Seed Faker du chargement (modifiable par les tests et par FIXTURES_SEED, voir AppFixtures). */
    public static int $seed = self::SEED_PAR_DEFAUT;

    private const NB_OEUVRES = 300;
    private const NB_EDITIONS = 400;
    private const NB_EXEMPLAIRES = 600;
    private const NB_ADHERENTS = 150;
    private const NB_PRETS_PASSES = 700;
    private const NB_PRETS_EN_COURS = 90;
    private const NB_PRETS_EN_RETARD = 14;
    private const PENALITE_RETARD_CENTIMES_PAR_JOUR = 50;

    private Generator $faker;
    private \DateTimeImmutable $aujourdhui;
    private Site $centre;
    private Site $talborjt;

    /** @var array<string, Contributeur> */
    private array $contributeurs = [];
    /** @var list<Exemplaire> */
    private array $exemplaires = [];
    /** @var list<Adherent> */
    private array $adherents = [];
    /** Date à partir de laquelle chaque exemplaire est libre, indexée par spl_object_id. @var array<int, \DateTimeImmutable> */
    private array $libreLe = [];
    /** Prêts en cours par adhérent (spl_object_id). @var array<int, int> */
    private array $nbPretsEnCours = [];
    /** Réservations actives par adhérent (spl_object_id). @var array<int, int> */
    private array $nbReservationsActives = [];
    /** Exemplaires de chaque œuvre (spl_object_id de l'œuvre). @var array<int, list<Exemplaire>> */
    private array $exemplairesParOeuvre = [];
    /** Œuvres empruntées en ce moment par chaque adhérent. @var array<int, array<int, true>> */
    private array $oeuvresEmpruntees = [];

    public function build(): void
    {
        $this->faker = faker();
        $this->faker->seed(self::$seed);
        // unique() garde en mémoire, pour tout le processus, les valeurs déjà tirées : sans remise à zéro,
        // les données changeraient selon ce qui a été généré avant (par exemple d'autres tests).
        $this->faker->unique(true);
        $this->aujourdhui = new \DateTimeImmutable('today');

        flush_after(function (): void {
            $this->creerSites();
            $formules = $this->creerFormules();
            $editions = $this->creerCatalogue();
            $this->creerExemplaires($editions);
            $this->creerAdherents($formules);
            $this->creerComptes();

            // Scénarios fixes d'abord : l'historique aléatoire se cale ensuite sur les créneaux libres.
            $this->creerPretsAdherentDemo();
            $this->creerScenarioAdherentBloque();
            $this->declarerPertes();
            $this->creerTransfertsPasses();
            $this->creerPretsPasses();

            $this->retirerExemplairesAbimes();
            $this->creerPretsEnCours();
            $this->creerReservations();
        });
    }

    // ——— Référentiel ———

    private function creerSites(): void
    {
        $this->centre = SiteFactory::createOne(['nom' => 'Médiathèque Centre', 'adresse' => 'Avenue Hassan II, 80000 Agadir']);
        $this->talborjt = SiteFactory::createOne(['nom' => 'Médiathèque Talborjt', 'adresse' => 'Quartier Talborjt, 80000 Agadir']);
        $this->addState('siteCentre', $this->centre);
        $this->addState('siteTalborjt', $this->talborjt);
    }

    /** @return array{jeune: Formule, standard: Formule, famille: Formule} */
    private function creerFormules(): array
    {
        return [
            'jeune' => FormuleFactory::createOne(['nom' => 'Jeune', 'maxPrets' => 4, 'dureePretJours' => 21, 'maxProlongations' => 1, 'maxReservations' => 2, 'prixAnnuel' => '50.00']),
            'standard' => FormuleFactory::createOne(['nom' => 'Standard', 'maxPrets' => 6, 'dureePretJours' => 21, 'maxProlongations' => 2, 'maxReservations' => 3, 'prixAnnuel' => '100.00']),
            'famille' => FormuleFactory::createOne(['nom' => 'Famille', 'maxPrets' => 12, 'dureePretJours' => 28, 'maxProlongations' => 2, 'maxReservations' => 6, 'prixAnnuel' => '180.00']),
        ];
    }

    // ——— Catalogue ———

    /** @return array{reelles: list<Edition>, generees: list<Edition>} */
    private function creerCatalogue(): array
    {
        $reelles = [];
        foreach (CatalogueReel::oeuvres() as $donnees) {
            $oeuvre = OeuvreFactory::createOne(['titre' => $donnees['titre'], 'type' => $donnees['type'], 'resume' => $donnees['resume']]);
            foreach ($donnees['editions'] as [$editeur, $annee, $langue, $isbn, $traducteur]) {
                $edition = $this->creerEdition($oeuvre, $editeur, $annee, $langue, $isbn);
                foreach ($donnees['contributeurs'] as [$nom, $prenom, $roles]) {
                    foreach ($roles as $role) {
                        $edition->ajouterContributeur($this->contributeur($nom, $prenom), $role);
                    }
                }
                if (null !== $traducteur) {
                    $edition->ajouterContributeur($this->contributeur(...$traducteur), RoleContribution::TRADUCTEUR);
                }
                $reelles[] = $edition;
            }
        }

        $nbOeuvresGenerees = self::NB_OEUVRES - \count(CatalogueReel::oeuvres());
        $nbSecondesEditions = self::NB_EDITIONS - \count($reelles) - $nbOeuvresGenerees;
        $auteurs = $this->creerPoolContributeurs(90);
        $illustrateurs = $this->creerPoolContributeurs(20);
        $realisateurs = $this->creerPoolContributeurs(20);
        $traducteurs = $this->creerPoolContributeurs(15);

        $generees = [];
        $titres = [];
        for ($i = 0; $i < $nbOeuvresGenerees; ++$i) {
            $type = $this->faker->randomElement([...array_fill(0, 70, TypeOeuvre::LIVRE), ...array_fill(0, 18, TypeOeuvre::BD), ...array_fill(0, 12, TypeOeuvre::DVD)]);
            do {
                $titre = $this->titreFictif($type);
            } while (isset($titres[$titre]));
            $titres[$titre] = true;

            $oeuvre = OeuvreFactory::createOne(['titre' => $titre, 'type' => $type, 'resume' => $this->faker->optional(0.7)->realText(200)]);
            $nbEditions = $i < $nbSecondesEditions ? 2 : 1;
            $auteur = $this->faker->randomElement($type === TypeOeuvre::DVD ? $realisateurs : $auteurs);
            $illustrateur = $type === TypeOeuvre::BD ? $this->faker->randomElement($illustrateurs) : null;

            for ($e = 0; $e < $nbEditions; ++$e) {
                $langue = $type === TypeOeuvre::DVD ? $this->faker->randomElement(['ara', 'fre', 'fre']) : $this->faker->randomElement([...array_fill(0, 15, 'fre'), 'ara', 'ara', 'ara', 'ara', 'eng']);
                $editeur = match ($type) {
                    TypeOeuvre::DVD => null,
                    TypeOeuvre::BD => $this->faker->randomElement(Vocabulaire::EDITEURS_BD),
                    TypeOeuvre::LIVRE => $this->faker->randomElement(Vocabulaire::EDITEURS),
                };
                $edition = $this->creerEdition($oeuvre, $editeur, $this->faker->numberBetween(1975, 2025), $langue, null);
                $edition->ajouterContributeur($auteur, $type === TypeOeuvre::DVD ? RoleContribution::REALISATEUR : RoleContribution::AUTEUR);
                if (null !== $illustrateur) {
                    $edition->ajouterContributeur($illustrateur, RoleContribution::ILLUSTRATEUR);
                }
                if ($type === TypeOeuvre::LIVRE && $this->faker->boolean(12)) {
                    $edition->ajouterContributeur($this->faker->randomElement($traducteurs), RoleContribution::TRADUCTEUR);
                }
                $generees[] = $edition;
            }
        }

        return ['reelles' => $reelles, 'generees' => $generees];
    }

    private function creerEdition(Oeuvre $oeuvre, ?string $editeur, int $annee, string $langue, ?string $isbn): Edition
    {
        return EditionFactory::createOne([
            'oeuvre' => $oeuvre,
            // Pas d'ISBN pour les DVD ni avant 1970 (création de la norme).
            'isbn' => $oeuvre->getType() === TypeOeuvre::DVD || $annee < 1970 ? null : ($isbn ?? $this->faker->unique()->isbn13()),
            'editeur' => $editeur,
            'annee' => $annee,
            'langue' => $langue,
        ]);
    }

    private function contributeur(string $nom, ?string $prenom): Contributeur
    {
        return $this->contributeurs[$nom.'|'.$prenom] ??= ContributeurFactory::createOne(['nom' => $nom, 'prenom' => $prenom]);
    }

    /** @return list<Contributeur> */
    private function creerPoolContributeurs(int $nombre): array
    {
        $pool = [];
        while (\count($pool) < $nombre) {
            [$nom, $prenom] = $this->faker->boolean(60)
                ? [$this->faker->randomElement(Vocabulaire::NOMS), $this->faker->randomElement(Vocabulaire::PRENOMS)]
                : [$this->faker->lastName(), $this->faker->firstName()];
            $pool[$nom.'|'.$prenom] = $this->contributeur($nom, $prenom);
        }

        return array_values($pool);
    }

    private function titreFictif(TypeOeuvre $type): string
    {
        $titre = $this->faker->randomElement(Vocabulaire::SUJETS).' '.$this->faker->randomElement(Vocabulaire::COMPLEMENTS);

        return $type === TypeOeuvre::BD
            ? $this->faker->randomElement(Vocabulaire::SERIES_BD).', tome '.$this->faker->numberBetween(1, 12).' : '.$titre
            : $titre;
    }

    /** @param array{reelles: list<Edition>, generees: list<Edition>} $editions */
    private function creerExemplaires(array $editions): void
    {
        $toutes = [...$editions['reelles'], ...$editions['generees']];
        // Une copie par édition, puis les copies supplémentaires vont surtout aux œuvres connues.
        $cibles = $toutes;
        for ($i = \count($toutes); $i < self::NB_EXEMPLAIRES; ++$i) {
            $cibles[] = $this->faker->boolean(60) ? $this->faker->randomElement($editions['reelles']) : $this->faker->randomElement($toutes);
        }

        $debut = $this->aujourdhui->modify('-365 days');
        foreach ($cibles as $n => $edition) {
            $prix = match ($edition->getOeuvre()->getType()) {
                TypeOeuvre::LIVRE => $this->faker->numberBetween(8, 36) * 5,
                TypeOeuvre::BD => $this->faker->numberBetween(18, 40) * 5,
                TypeOeuvre::DVD => $this->faker->numberBetween(12, 30) * 5,
            };
            $exemplaire = ExemplaireFactory::createOne([
                'codeBarre' => \sprintf('EX-%06d', $n + 1),
                'edition' => $edition,
                'siteRattachement' => $this->faker->boolean(55) ? $this->centre : $this->talborjt,
                'prixRemplacement' => number_format($prix, 2, '.', ''),
                'etat' => $this->faker->randomElement([...array_fill(0, 14, EtatExemplaire::BON), ...array_fill(0, 5, EtatExemplaire::USE), EtatExemplaire::ABIME]),
            ]);
            $this->exemplaires[] = $exemplaire;
            $this->libreLe[spl_object_id($exemplaire)] = $debut;
            $this->exemplairesParOeuvre[spl_object_id($edition->getOeuvre())][] = $exemplaire;
        }
    }

    // ——— Adhérents et comptes ———

    /** @param array{jeune: Formule, standard: Formule, famille: Formule} $formules */
    private function creerAdherents(array $formules): void
    {
        for ($i = 1; $i <= self::NB_ADHERENTS; ++$i) {
            $demo = 1 === $i;
            $expire = !$demo && $i > 3 && $this->faker->boolean(12);
            $this->adherents[] = AdherentFactory::createOne([
                'numeroCarte' => \sprintf('AGA-%05d', $i),
                'prenom' => $demo ? 'Salma' : $this->faker->randomElement(Vocabulaire::PRENOMS),
                'nom' => $demo ? 'Amrani' : $this->faker->randomElement(Vocabulaire::NOMS),
                'formule' => $demo ? $formules['standard'] : $this->faker->randomElement([
                    ...array_fill(0, 3, $formules['jeune']), ...array_fill(0, 5, $formules['standard']), ...array_fill(0, 2, $formules['famille']),
                ]),
                'finAbonnement' => $expire
                    ? $this->aujourdhui->modify('-'.$this->faker->numberBetween(1, 200).' days')
                    : $this->aujourdhui->modify('+'.$this->faker->numberBetween(20, 360).' days'),
            ]);
        }
        $this->addState('adherentDemo', $this->adherents[0]);
        $this->addState('adherentBloque', $this->adherents[1]);
    }

    /** Mots de passe documentés dans le README. */
    private function creerComptes(): void
    {
        UserFactory::createOne(['email' => 'admin@demo.ma', 'password' => 'admin123', 'roles' => ['ROLE_ADMIN']]);
        UserFactory::createOne(['email' => 'biblio@demo.ma', 'password' => 'biblio123', 'roles' => ['ROLE_BIBLIOTHECAIRE']]);
        $compteAdherent = UserFactory::createOne(['email' => 'adherent@demo.ma', 'password' => 'adherent123', 'roles' => []]);
        $this->adherents[0]->setUser($compteAdherent);
    }

    // ——— Historique de prêts ———

    private function creerPretsPasses(): void
    {
        $limite = $this->aujourdhui->modify('-3 days');
        for ($i = 0; $i < self::NB_PRETS_PASSES; ++$i) {
            $exemplaire = $this->faker->randomElement($this->exemplaires);
            if ($exemplaire->getStatut() !== StatutExemplaire::DISPONIBLE) {
                continue;
            }
            $adherent = $this->faker->randomElement(\array_slice($this->adherents, 2)); // les comptes démo ont un historique maîtrisé
            $debut = $this->libreLe[spl_object_id($exemplaire)]
                ->modify('+'.$this->faker->numberBetween(1, 30).' days')
                ->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59));
            if ($debut > $limite || $debut > $adherent->getFinAbonnement()) {
                continue;
            }

            $duree = $adherent->getFormule()->getDureePretJours();
            $prolongations = $this->faker->boolean(15) ? 1 : 0;
            $echeance = $debut->setTime(0, 0)->modify('+'.($duree * (1 + $prolongations)).' days');
            $retour = $this->faker->boolean(18)
                ? $echeance->modify('+'.$this->faker->numberBetween(1, 20).' days')->setTime($this->faker->numberBetween(9, 18), 0)
                : $debut->modify('+'.$this->faker->numberBetween(2, $duree).' days');
            if ($retour >= $limite) {
                continue;
            }

            $this->enregistrerPretPasse($adherent, $exemplaire, $debut, $echeance, $retour, $prolongations, $this->faker->boolean(85));
        }
    }

    private function enregistrerPretPasse(
        Adherent $adherent,
        Exemplaire $exemplaire,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $echeance,
        \DateTimeImmutable $retour,
        int $prolongations = 0,
        bool $penalitePayee = true,
    ): Pret {
        $pret = PretFactory::createOne([
            'adherent' => $adherent,
            'exemplaire' => $exemplaire,
            'debut' => $debut,
            'echeance' => $echeance,
            'retour' => $retour,
            'nbProlongations' => $prolongations,
        ]);
        $this->libreLe[spl_object_id($exemplaire)] = $retour->setTime(0, 0);

        $jours = $pret->joursDeRetardLe($retour);
        if ($jours > 0) {
            PenaliteFactory::createOne([
                'adherent' => $adherent,
                'pret' => $pret,
                'type' => TypePenalite::RETARD,
                'montant' => $this->montantRetard($jours, $exemplaire),
                'creeeLe' => $retour,
                'payee' => $penalitePayee,
            ]);
        }

        return $pret;
    }

    /** 0,50 MAD par jour, plafonné au prix de remplacement (règle de docs/DECISIONS.md). */
    private function montantRetard(int $jours, Exemplaire $exemplaire): string
    {
        $prixCentimes = (int) round((float) $exemplaire->getPrixRemplacement() * 100);

        return number_format(min($jours * self::PENALITE_RETARD_CENTIMES_PAR_JOUR, $prixCentimes) / 100, 2, '.', '');
    }

    /** Un adhérent avec plus de 20 MAD de pénalités impayées : nouveaux prêts et réservations bloqués. */
    private function creerScenarioAdherentBloque(): void
    {
        $adherent = $this->adherents[1];
        foreach ([[-120, 30], [-75, 24]] as [$ilYa, $joursRetard]) {
            $debut = $this->aujourdhui->modify("$ilYa days 10:30");
            $exemplaire = $this->exemplaireLibre($debut, static fn (Exemplaire $e) => (float) $e->getPrixRemplacement() >= 50);
            $echeance = $debut->setTime(0, 0)->modify('+'.$adherent->getFormule()->getDureePretJours().' days');
            $this->enregistrerPretPasse($adherent, $exemplaire, $debut, $echeance, $echeance->modify("+$joursRetard days 11:00"), 0, false);
        }
    }

    /**
     * Exemplaires déclarés perdus. Hypothèse de démo : la déclaration clôt le prêt (`retour` = date de déclaration).
     * À confirmer lors de l'écriture du service de perte.
     */
    private function declarerPertes(): void
    {
        foreach ([true, false, false] as $payee) {
            $debut = $this->aujourdhui->modify('-'.$this->faker->numberBetween(60, 120).' days 15:00');
            $adherent = $this->adherentAbonneLe($debut);
            $exemplaire = $this->exemplaireLibre($debut);
            $echeance = $debut->setTime(0, 0)->modify('+'.$adherent->getFormule()->getDureePretJours().' days');
            $declaration = $echeance->modify('+10 days 10:00');

            $pret = PretFactory::createOne(['adherent' => $adherent, 'exemplaire' => $exemplaire, 'debut' => $debut, 'echeance' => $echeance, 'retour' => $declaration]);
            $exemplaire->setStatut(StatutExemplaire::PERDU);
            $this->libreLe[spl_object_id($exemplaire)] = $this->aujourdhui->modify('+1 year');
            PenaliteFactory::createOne([
                'adherent' => $adherent, 'pret' => $pret, 'type' => TypePenalite::PERTE,
                'montant' => $exemplaire->getPrixRemplacement(), 'creeeLe' => $declaration, 'payee' => $payee,
            ]);
        }

        // Une dégradation constatée au retour.
        $pret = $this->enregistrerPretPasse(
            $adherent = $this->adherentAbonneLe($this->aujourdhui->modify('-40 days')),
            $exemplaire = $this->exemplaireLibre($this->aujourdhui->modify('-40 days')),
            $debut = $this->aujourdhui->modify('-40 days 11:00'),
            $debut->setTime(0, 0)->modify('+21 days'),
            $this->aujourdhui->modify('-25 days 16:00'),
        );
        $exemplaire->setEtat(EtatExemplaire::ABIME);
        PenaliteFactory::createOne([
            'adherent' => $adherent, 'pret' => $pret, 'type' => TypePenalite::DEGRADATION,
            'montant' => '30.00', 'creeeLe' => $pret->getRetour(), 'payee' => true,
        ]);
    }

    private function retirerExemplairesAbimes(): void
    {
        $abimes = array_filter($this->exemplaires, static fn (Exemplaire $e) => $e->getEtat() === EtatExemplaire::ABIME && $e->getStatut() === StatutExemplaire::DISPONIBLE);
        foreach (\array_slice(array_values($abimes), 0, 6) as $exemplaire) {
            $exemplaire->setStatut(StatutExemplaire::RETIRE);
        }
    }

    // ——— Situation actuelle ———

    /** Le compte adherent@demo.ma : deux prêts en cours (dont un à rendre bientôt), un historique propre. */
    private function creerPretsAdherentDemo(): void
    {
        $demo = $this->adherents[0];
        $this->enregistrerPretPasse($demo, $this->exemplaireDeLOeuvre('Le Petit Prince', $this->aujourdhui->modify('-90 days')), $this->aujourdhui->modify('-90 days 17:00'), $this->aujourdhui->modify('-69 days'), $this->aujourdhui->modify('-75 days 12:00'));
        $this->enregistrerPretPasse($demo, $this->exemplaireDeLOeuvre('Samarcande', $this->aujourdhui->modify('-60 days')), $this->aujourdhui->modify('-60 days 10:00'), $this->aujourdhui->modify('-39 days'), $this->aujourdhui->modify('-37 days 18:00'), 0, true);

        $this->creerPretEnCours($demo, $this->exemplaireDeLOeuvre('Persepolis', $this->aujourdhui->modify('-19 days')), $this->aujourdhui->modify('-19 days 16:00'));
        $this->creerPretEnCours($demo, $this->exemplaireDeLOeuvre('Chanson douce', $this->aujourdhui->modify('-5 days')), $this->aujourdhui->modify('-5 days 11:00'));
    }

    private function creerPretsEnCours(): void
    {
        $actifs = array_values(array_filter(\array_slice($this->adherents, 2), fn (Adherent $a) => $a->abonnementActifLe($this->aujourdhui)));
        $crees = 0;
        $enRetard = 0;
        $essais = 0;
        while ($crees < self::NB_PRETS_EN_COURS && ++$essais < 5000) {
            $adherent = $this->faker->randomElement($actifs);
            $formule = $adherent->getFormule();
            if (($this->nbPretsEnCours[spl_object_id($adherent)] ?? 0) >= $formule->getMaxPrets()) {
                continue;
            }

            $retard = $enRetard < self::NB_PRETS_EN_RETARD;
            $ilYa = $retard
                ? $formule->getDureePretJours() + $this->faker->numberBetween(2, 25)
                : $this->faker->numberBetween(0, $formule->getDureePretJours() - 1);
            $debut = $this->aujourdhui->modify("-$ilYa days")->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59));
            $exemplaire = $this->exemplaireLibre($debut, null, false);
            if (null === $exemplaire) {
                continue;
            }

            $this->creerPretEnCours($adherent, $exemplaire, $debut);
            ++$crees;
            $enRetard += $retard ? 1 : 0;
        }
    }

    private function creerPretEnCours(Adherent $adherent, Exemplaire $exemplaire, \DateTimeImmutable $debut): void
    {
        PretFactory::createOne([
            'adherent' => $adherent,
            'exemplaire' => $exemplaire,
            'debut' => $debut,
            'echeance' => $debut->setTime(0, 0)->modify('+'.$adherent->getFormule()->getDureePretJours().' days'),
        ]);
        $exemplaire->setStatut(StatutExemplaire::EMPRUNTE);
        $this->libreLe[spl_object_id($exemplaire)] = $this->aujourdhui->modify('+1 year');
        $this->nbPretsEnCours[spl_object_id($adherent)] = ($this->nbPretsEnCours[spl_object_id($adherent)] ?? 0) + 1;
        $this->oeuvresEmpruntees[spl_object_id($adherent)][spl_object_id($exemplaire->getEdition()->getOeuvre())] = true;
    }

    // ——— Réservations et transferts ———

    private function creerReservations(): void
    {
        $actifs = array_values(array_filter(\array_slice($this->adherents, 2), fn (Adherent $a) => $a->abonnementActifLe($this->aujourdhui)));

        // 1. Files d'attente sur des œuvres dont aucun exemplaire n'est disponible.
        $indisponibles = [];
        foreach ($this->exemplairesParOeuvre as $exemplaires) {
            $statuts = array_map(static fn (Exemplaire $e) => $e->getStatut(), $exemplaires);
            if (\in_array(StatutExemplaire::EMPRUNTE, $statuts, true) && !\in_array(StatutExemplaire::DISPONIBLE, $statuts, true)) {
                $indisponibles[] = $exemplaires[0]->getEdition()->getOeuvre();
            }
        }
        foreach ($this->faker->randomElements($indisponibles, min(8, \count($indisponibles))) as $oeuvre) {
            $candidats = array_filter($actifs, fn (Adherent $a) => !isset($this->oeuvresEmpruntees[spl_object_id($a)][spl_object_id($oeuvre)]));
            foreach ($this->faker->randomElements($candidats, $this->faker->numberBetween(1, 3)) as $rang => $adherent) {
                $this->reserver($adherent, $oeuvre, $this->faker->randomElement([$this->centre, $this->talborjt]), $this->aujourdhui->modify('-'.(10 - 3 * $rang).' days 14:00'));
            }
        }
        // L'adhérent démo attend lui aussi un document (qu'il n'a pas déjà en main).
        $demo = $this->adherents[0];
        foreach ($indisponibles as $oeuvre) {
            if (!isset($this->oeuvresEmpruntees[spl_object_id($demo)][spl_object_id($oeuvre)])) {
                $this->reserver($demo, $oeuvre, $this->centre, $this->aujourdhui->modify('-1 day 18:30'));
                break;
            }
        }

        // 2. Documents mis de côté, à retirer sous 7 jours.
        $disponibles = array_values(array_filter($this->exemplaires, static fn (Exemplaire $e) => $e->getStatut() === StatutExemplaire::DISPONIBLE));
        foreach ($this->faker->randomElements($disponibles, 6) as $n => $exemplaire) {
            $adherent = $this->faker->randomElement($actifs);
            if ($n < 4) {
                $miseADisposition = $this->aujourdhui->modify('-'.$this->faker->numberBetween(0, 6).' days');
                $reservation = $this->reserver($adherent, $exemplaire->getEdition()->getOeuvre(), $exemplaire->getSiteActuel(), $miseADisposition->modify('-12 days 10:00'));
                $reservation->setExemplaire($exemplaire)->setStatut(StatutReservation::A_RETIRER)->setLimiteRetrait($miseADisposition->modify('+7 days'));
                $exemplaire->setStatut(StatutExemplaire::MIS_DE_COTE);
                continue;
            }

            // 3. Exemplaires en route vers l'autre site : la réservation reste EN_ATTENTE jusqu'à la réception.
            $autreSite = $exemplaire->getSiteActuel() === $this->centre ? $this->talborjt : $this->centre;
            $reservation = $this->reserver($adherent, $exemplaire->getEdition()->getOeuvre(), $autreSite, $this->aujourdhui->modify('-4 days 09:15'));
            $reservation->setExemplaire($exemplaire);
            $exemplaire->setStatut(StatutExemplaire::EN_TRANSIT);
            TransfertFactory::createOne([
                'exemplaire' => $exemplaire, 'siteDepart' => $exemplaire->getSiteActuel(), 'siteArrivee' => $autreSite,
                'motif' => MotifTransfert::RESERVATION, 'envoyeLe' => $this->aujourdhui->modify('-1 day 08:30'),
            ]);
        }

        // 4. Historique : réservations honorées, expirées, annulées.
        $oeuvres = array_map(static fn (array $ex) => $ex[0]->getEdition()->getOeuvre(), array_values($this->exemplairesParOeuvre));
        foreach ([[StatutReservation::HONOREE, 20], [StatutReservation::EXPIREE, 5], [StatutReservation::ANNULEE, 5]] as [$statut, $nombre]) {
            for ($i = 0; $i < $nombre; ++$i) {
                $oeuvre = $this->faker->randomElement($oeuvres);
                $creeeLe = $this->aujourdhui->modify('-'.$this->faker->numberBetween(30, 330).' days')->setTime($this->faker->numberBetween(9, 19), 0);
                $reservation = ReservationFactory::createOne([
                    'adherent' => $this->faker->randomElement(\array_slice($this->adherents, 2)),
                    'oeuvre' => $oeuvre,
                    'siteRetrait' => $this->faker->randomElement([$this->centre, $this->talborjt]),
                    'creeeLe' => $creeeLe,
                    'statut' => $statut,
                ]);
                if ($statut !== StatutReservation::ANNULEE) {
                    $reservation->setExemplaire($this->faker->randomElement($this->exemplairesParOeuvre[spl_object_id($oeuvre)]))
                        ->setLimiteRetrait($creeeLe->setTime(0, 0)->modify('+'.$this->faker->numberBetween(8, 20).' days'));
                }
            }
        }
    }

    private function reserver(Adherent $adherent, Oeuvre $oeuvre, Site $site, \DateTimeImmutable $creeeLe): Reservation
    {
        $this->nbReservationsActives[spl_object_id($adherent)] = ($this->nbReservationsActives[spl_object_id($adherent)] ?? 0) + 1;

        return ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $oeuvre, 'siteRetrait' => $site, 'creeeLe' => $creeeLe]);
    }

    /** Allers-retours passés entre les deux sites (réservation puis retour au site d'origine). */
    private function creerTransfertsPasses(): void
    {
        for ($i = 0; $i < 8; ++$i) {
            $aller = $this->aujourdhui->modify('-'.$this->faker->numberBetween(250, 340).' days 08:30');
            $exemplaire = $this->exemplaireLibre($aller);
            $origine = $exemplaire->getSiteRattachement();
            $autre = $origine === $this->centre ? $this->talborjt : $this->centre;
            TransfertFactory::createOne(['exemplaire' => $exemplaire, 'siteDepart' => $origine, 'siteArrivee' => $autre, 'motif' => MotifTransfert::RESERVATION, 'envoyeLe' => $aller, 'recuLe' => $aller->modify('+1 day 10:00')]);
            $retour = $aller->modify('+'.$this->faker->numberBetween(20, 35).' days');
            TransfertFactory::createOne(['exemplaire' => $exemplaire, 'siteDepart' => $autre, 'siteArrivee' => $origine, 'motif' => MotifTransfert::RETOUR_SITE_ORIGINE, 'envoyeLe' => $retour, 'recuLe' => $retour->modify('+1 day 11:00')]);
            // L'exemplaire était à l'autre site entre les deux : pas de prêt historique avant son retour.
            $this->libreLe[spl_object_id($exemplaire)] = $retour->modify('+2 days midnight');
        }
    }

    // ——— Outils ———

    /**
     * Un exemplaire disponible et libre à la date donnée.
     *
     * @param (callable(Exemplaire): bool)|null $filtre
     */
    private function exemplaireLibre(\DateTimeImmutable $le, ?callable $filtre = null, bool $obligatoire = true): ?Exemplaire
    {
        $candidats = array_filter($this->exemplaires, fn (Exemplaire $e) => $e->getStatut() === StatutExemplaire::DISPONIBLE
            && $this->libreLe[spl_object_id($e)] < $le->setTime(0, 0)
            && (null === $filtre || $filtre($e)));

        if ([] === $candidats) {
            return $obligatoire ? throw new \RuntimeException('Aucun exemplaire libre le '.$le->format('Y-m-d')) : null;
        }

        return $this->faker->randomElement($candidats);
    }

    /** Un adhérent (hors comptes de démo) dont l'abonnement couvre la date donnée. */
    private function adherentAbonneLe(\DateTimeImmutable $date): Adherent
    {
        return $this->faker->randomElement(array_filter(
            \array_slice($this->adherents, 2),
            static fn (Adherent $a) => $a->abonnementActifLe($date),
        ));
    }

    private function exemplaireDeLOeuvre(string $titre, \DateTimeImmutable $le): Exemplaire
    {
        return $this->exemplaireLibre($le, static fn (Exemplaire $e) => $e->getEdition()->getOeuvre()->getTitre() === $titre)
            ?? throw new \LogicException("Aucun exemplaire libre de « $titre »");
    }
}
