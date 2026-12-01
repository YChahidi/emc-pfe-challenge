# Modèle de données — Réseau de médiathèques

## Diagramme

```mermaid
erDiagram
    SITE ||--o{ EXEMPLAIRE : "rattache (site d'origine)"
    SITE ||--o{ EXEMPLAIRE : "localise (site actuel)"
    OEUVRE ||--|{ EDITION : "est publiée en"
    EDITION ||--o{ EXEMPLAIRE : "existe en"
    EDITION ||--o{ CONTRIBUTION : ""
    CONTRIBUTEUR ||--o{ CONTRIBUTION : ""
    FORMULE ||--o{ ADHERENT : "souscrite par"
    USER |o--o| ADHERENT : "compte de"
    ADHERENT ||--o{ PRET : ""
    EXEMPLAIRE ||--o{ PRET : ""
    ADHERENT ||--o{ RESERVATION : ""
    OEUVRE ||--o{ RESERVATION : "porte sur"
    SITE ||--o{ RESERVATION : "lieu de retrait"
    EXEMPLAIRE |o--o{ RESERVATION : "attribué à"
    ADHERENT ||--o{ PENALITE : ""
    PRET |o--o{ PENALITE : "origine"
    EXEMPLAIRE ||--o{ TRANSFERT : ""
    SITE ||--o{ TRANSFERT : "départ / arrivée"

    SITE { int id string nom string adresse }
    OEUVRE { int id string titre enum type "LIVRE|BD|DVD" text resume }
    EDITION { int id string isbn "unique, nullable" string editeur int annee string langue string couvertureUrl }
    CONTRIBUTEUR { int id string nom string prenom }
    CONTRIBUTION { int id enum role "AUTEUR|TRADUCTEUR|ILLUSTRATEUR|REALISATEUR" }
    EXEMPLAIRE { int id string codeBarre "unique" enum statut enum etat "BON|USE|ABIME" decimal prixRemplacement }
    FORMULE { int id string nom int maxPrets int dureePretJours int maxProlongations int maxReservations decimal prixAnnuel }
    USER { int id string email "unique" json roles string password }
    ADHERENT { int id string numeroCarte "unique" string nom string prenom date finAbonnement }
    PRET { int id datetime debut date echeance datetime retour "nullable" int nbProlongations }
    RESERVATION { int id datetime creeeLe enum statut "EN_ATTENTE|A_RETIRER|HONOREE|ANNULEE|EXPIREE" date limiteRetrait "nullable" }
    PENALITE { int id enum type "RETARD|PERTE|DEGRADATION" decimal montant datetime creeeLe bool payee }
    TRANSFERT { int id datetime envoyeLe datetime recuLe "nullable" enum motif "RESERVATION|RETOUR_SITE_ORIGINE|REEQUILIBRAGE" }
```

## Les trois niveaux du catalogue

| Niveau | Ce que c'est | Exemple |
|---|---|---|
| **Œuvre** | La création intellectuelle, indépendante du support | *L'Étranger*, Camus |
| **Édition** | Une publication précise, identifiée par son ISBN | Folio 1972, ISBN 9782070360024 |
| **Exemplaire** | L'objet physique posé sur une étagère, avec son code-barres | EX-000412, site Centre |

On réserve une **œuvre** (n'importe quel exemplaire convient), on emprunte un **exemplaire**, et l'API Open Library crée des **éditions**.

## Énumérations (`src/Enum/`)

| Enum | Valeurs | Utilisée par |
|---|---|---|
| `TypeOeuvre` | `LIVRE`, `BD`, `DVD` | `Oeuvre.type` |
| `RoleContribution` | `AUTEUR`, `TRADUCTEUR`, `ILLUSTRATEUR`, `REALISATEUR` | `Contribution.role` |
| `StatutExemplaire` | `DISPONIBLE`, `EMPRUNTE`, `MIS_DE_COTE`, `EN_TRANSIT`, `PERDU`, `RETIRE` | `Exemplaire.statut` |
| `EtatExemplaire` | `BON`, `USE`, `ABIME` | `Exemplaire.etat` |
| `StatutReservation` | `EN_ATTENTE`, `A_RETIRER`, `HONOREE`, `ANNULEE`, `EXPIREE` | `Reservation.statut` |
| `MotifTransfert` | `RESERVATION`, `RETOUR_SITE_ORIGINE`, `REEQUILIBRAGE` | `Transfert.motif` |
| `TypePenalite` | `RETARD`, `PERTE`, `DEGRADATION` | `Penalite.type` |

Réservation : `EN_ATTENTE` (dans la file) → `A_RETIRER` (exemplaire mis de côté au site de retrait, `limiteRetrait` renseignée) → `HONOREE` (retrait = prêt). Sorties : `ANNULEE` (par l'adhérent ou le bibliothécaire), `EXPIREE` (délai de retrait dépassé).

`Exemplaire.prixRemplacement` (`DECIMAL(8,2)`) sert de montant à la pénalité de perte et de plafond à la pénalité de retard.

## Cycle de vie d'un exemplaire (`statut`)

```mermaid
stateDiagram-v2
    [*] --> DISPONIBLE
    DISPONIBLE --> EMPRUNTE : prêt
    EMPRUNTE --> DISPONIBLE : retour, personne n'attend
    EMPRUNTE --> MIS_DE_COTE : retour, réservation en attente au même site
    EMPRUNTE --> EN_TRANSIT : retour, réservation en attente à l'autre site
    EN_TRANSIT --> MIS_DE_COTE : réception
    MIS_DE_COTE --> EMPRUNTE : retrait par le réservant
    MIS_DE_COTE --> DISPONIBLE : délai de retrait dépassé, file vide
    EMPRUNTE --> PERDU : déclaré perdu
    DISPONIBLE --> RETIRE : désherbage / trop abîmé
    PERDU --> [*]
    RETIRE --> [*]
```

## Choix de conception

- **Les contributions sont rattachées à l'édition**, pas à l'œuvre : un traducteur ou un illustrateur dépend de l'édition. Les auteurs d'une œuvre se déduisent de ses éditions. Une table `CONTRIBUTION` avec un `role` gère les auteurs multiples sans multiplier les colonnes.
- **`USER` et `ADHERENT` sont séparés** : un bibliothécaire a un compte mais n'est pas adhérent ; un adhérent peut exister sans compte en ligne (inscrit au guichet).
- **`PRET` garde l'historique** : un prêt n'est jamais supprimé, `retour` passe de `null` à une date. Les prêts en cours sont ceux où `retour IS NULL`.
- **La file de réservation est ordonnée par `creeeLe`** : le premier réservant en `EN_ATTENTE` est servi au retour.
- **Montants en `DECIMAL(8,2)`**, jamais en `float`.
- **Contraintes en base** en plus des validations PHP : unicité de `codeBarre`, `isbn`, `numeroCarte`, `email` ; clés étrangères partout.
  Contraintes `CHECK` (ajoutées à la main dans la migration initiale, Doctrine ne les gère pas) : montants positifs, sites de départ et d'arrivée distincts, cohérence des dates de prêt et de transfert.
  *Limite :* MySQL n'a pas d'index partiel, l'unicité « un seul prêt en cours par exemplaire » n'est donc pas une contrainte en base ; elle est garantie par le verrou pessimiste ci-dessous.
- **Concurrence** : le prêt et l'attribution d'une réservation se font dans une transaction avec verrou pessimiste (`SELECT … FOR UPDATE`) sur l'exemplaire, pour éviter deux prêts simultanés du même exemplaire.
