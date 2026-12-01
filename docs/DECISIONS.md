# Journal des décisions

Format : date — décision — justification. Les hypothèses sont modifiables si le client tranche autrement.

## 2026-12-01

- **Choix du sujet 4 (Médiathèque).** Domaine clair et règles métier testables ; l'API Open Library ne demande ni clé ni compte, ce qui limite le risque au niveau 4.
- **Environnement de dev : GitHub Codespaces.** Aucun outil installé sur la machine locale ; Docker disponible dans le codespace pour préparer le niveau 5.
- **Modèle en trois niveaux Œuvre / Édition / Exemplaire.** Voir `docs/MODELE.md`.

## Réponses aux « Questions à trancher »

### Deux éditions d'un même roman sont-elles la même œuvre ?
**Oui.** Elles partagent une `Oeuvre`, mais chacune est une `Edition` distincte (ISBN, éditeur, année, traducteur propres). Conséquence : une réservation porte sur l'œuvre, donc un adhérent n'attend pas inutilement une édition précise alors qu'une autre est disponible.
*Limite assumée :* une traduction et l'original sont la même œuvre ; si un adhérent veut une langue précise, le bibliothécaire peut le noter (évolution possible : filtre de langue sur la réservation).

### Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?
**Oui.** Il choisit son site de retrait. Si l'exemplaire attribué est ailleurs, un `Transfert` est créé et l'exemplaire passe `EN_TRANSIT` ; le délai de retrait ne démarre qu'à la réception.

### Combien de temps un document réservé reste-t-il mis de côté ?
**7 jours** après sa mise à disposition (`limiteRetrait`). Passé ce délai, la réservation passe `EXPIREE` et l'exemplaire est proposé au réservant suivant, ou redevient disponible. Valeur paramétrable.

### Comment représenter les auteurs multiples, traducteurs, illustrateurs ?
Table d'association `Contribution (edition, contributeur, role)`, le rôle étant une énumération (`AUTEUR`, `TRADUCTEUR`, `ILLUSTRATEUR`, `REALISATEUR`). Un contributeur peut avoir plusieurs rôles ; une édition autant de contributeurs que nécessaire.

### Que faire quand Open Library renvoie des données incomplètes ou différentes ?
**L'API propose, le bibliothécaire dispose.** L'import pré-remplit un formulaire ; rien n'écrase une fiche existante sans validation. Les champs manquants sont signalés ; en import par lot, les ISBN introuvables ou incomplets sont listés dans un rapport au lieu de bloquer tout le lot.

## Règles métier retenues (hypothèses)

- Retard : **0,50 MAD par jour et par document**, plafonné au prix de remplacement.
- Pénalités impayées supérieures à **20 MAD** : nouveaux prêts et réservations bloqués.
- Perte : pénalité égale au prix de remplacement ; exemplaire `PERDU`.
- Abonnement expiré : plus de nouveau prêt ni de réservation, les retours restent possibles.
- Prolongation : refusée si une réservation est en attente sur l'œuvre, si le prêt est en retard, ou si le maximum de la formule est atteint.

## Données de démonstration (fixtures)

- **Foundry + Faker, seed fixe, dates relatives au jour du chargement** : la démo montre toujours des prêts en retard et des retraits à venir, quel que soit le jour.
- **Catalogue réel partiel** : une cinquantaine d'œuvres réelles (auteurs, traducteurs, années de première publication exacts). Rééditions plausibles et ISBN générés : ce ne sont pas des références bibliographiques. Pas d'ISBN pour les DVD ni pour les éditions antérieures à 1970.
- **Tranché (`IncidentService`, niveau 2)** : la déclaration de perte clôt le prêt (`retour` = date de déclaration) et crée une pénalité `PERTE` égale au prix de remplacement.
- **Tranché (`TransfertService`, niveau 2)** : pendant un transfert lié à une réservation, celle-ci reste `EN_ATTENTE` avec l'exemplaire déjà attribué ; elle passe `A_RETIRER` à la réception (le délai de 7 jours démarre alors).

## Proxys de confiance (`trusted_proxies`)

- **Problème.** Derrière le proxy de GitHub Codespaces, Symfony ne lit pas les en-têtes `X-Forwarded-*` : les URL absolues (redirection vers `/login`, liens d'EasyAdmin) pointent vers `http://localhost:8000`, injoignable depuis le navigateur.
- **Décision.** `framework.trusted_proxies` lit la variable d'environnement `TRUSTED_PROXIES` (vide par défaut), avec les en-têtes `x-forwarded-for`, `x-forwarded-host`, `x-forwarded-proto` et `x-forwarded-port`. La valeur `127.0.0.1,REMOTE_ADDR` est définie **uniquement dans `.env.local`** (non versionné) ; `.env.example` la documente.
- **Pourquoi pas dans `.env` versionné : risque de « host header injection ».** Faire confiance à un proxy, c'est croire ce qu'il dit de la requête d'origine. Avec `REMOTE_ADDR`, Symfony fait confiance à *quiconque* l'appelle directement : si l'application est joignable sans passer par un proxy maîtrisé, un attaquant peut envoyer `X-Forwarded-Host: site-pirate.example` et Symfony générera des URL absolues vers ce domaine (lien de réinitialisation de mot de passe envoyé par e-mail, redirections, URL mises en cache par un proxy — *cache poisoning*). Il peut aussi falsifier `X-Forwarded-For` (contournement d'un filtrage ou d'une limitation par IP, journaux trompeurs) et `X-Forwarded-Proto` (faire croire à une connexion HTTPS).
- **En dev Codespaces**, le risque est acceptable : le port n'est exposé que via le proxy GitHub, authentifié et privé par défaut, et l'application ne contient que des données de démo.
- **En production**, `TRUSTED_PROXIES` doit contenir seulement l'adresse ou la plage CIDR du reverse proxy / load balancer réel (jamais `REMOTE_ADDR` si le serveur est joignable directement), et le serveur web doit n'accepter que les noms d'hôte attendus (`framework.trusted_hosts` en complément).
- **Vérifié** : avec la variable, `GET /admin` envoyé avec `X-Forwarded-Host`/`X-Forwarded-Proto` redirige vers `https://<hôte Codespaces>/login` ; sans elle, les en-têtes sont ignorés (`http://127.0.0.1:<port>/login`).

## Services métier (niveau 2)

Les règles vivent dans `src/Service/`, les valeurs paramétrables (0,50 MAD/jour, seuil de 20 MAD, 7 jours de retrait) dans `config/services.yaml` (`App\Service\ReglesMetier`). Un refus lève `App\Exception\RegleMetierException`, dont le message en français est destiné à l'interface. L'heure vient du service `clock` (Symfony Clock), figée dans les tests.

### Emprunt (`PretService::emprunter`)

- **Conditions** : abonnement actif (dernier jour inclus), impayés **strictement** supérieurs à 20 MAD bloquants (20,00 MAD pile n'empêche pas d'emprunter), quota de prêts en cours de la formule, exemplaire `DISPONIBLE` ou `MIS_DE_COTE` pour cet adhérent.
- **Échéance** = jour de l'emprunt + durée de la formule (dernier jour inclus pour rendre sans retard).
- **Réservation honorée** : emprunter l'exemplaire mis de côté passe la réservation `A_RETIRER` en `HONOREE`. Si l'adhérent emprunte directement un exemplaire disponible d'une œuvre qu'il attendait (réservation encore en file), cette réservation est aussi honorée, pour ne pas lui attribuer un second exemplaire plus tard.
- **Concurrence** : transaction et verrou pessimiste (`SELECT … FOR UPDATE` via `EntityManager::refresh(…, PESSIMISTIC_WRITE)`) sur l'adhérent puis l'exemplaire ; l'état est relu en base après verrouillage. Ordre de verrouillage commun à tous les services (adhérent → exemplaire → réservations) pour éviter les interblocages ; un délai d'attente de verrou ou un interblocage MySQL devient un message « en cours de traitement sur un autre poste ».
- Un refus métier ne modifie rien (règles vérifiées avant toute écriture) et ne ferme pas l'EntityManager (`TransactionMetier` plutôt que `wrapInTransaction()`).

### Retour (`RetourService::rendre`) et attribution (`AttributionService`)

- **Retour possible sur n'importe quel site** : le bibliothécaire indique le site où l'exemplaire est déposé ; il devient le site actuel. Le retour reste toujours possible (abonnement expiré, impayés).
- **Pénalité de retard** créée au retour : 0,50 MAD par jour après l'échéance (rendre le jour de l'échéance = 0 jour), plafonnée au prix de remplacement, rattachée au prêt et non payée. Calcul en centimes entiers (`Montant`), jamais en `float`.
- **Attribution de l'exemplaire libéré**, logique partagée avec l'annulation, l'expiration et la réception (`AttributionService::liberer`) :
  1. premier réservant **en file** de l'œuvre (`EN_ATTENTE` sans exemplaire, par date de création puis id ; ligne verrouillée `FOR UPDATE` pour que deux retours simultanés ne servent pas la même personne). Exemplaire déjà au site de retrait → `MIS_DE_COTE`, réservation `A_RETIRER`, retrait jusqu'au **jour J + 7 inclus** ; sinon → transfert `RESERVATION` vers le site de retrait, exemplaire `EN_TRANSIT`, réservation `EN_ATTENTE` avec l'exemplaire attribué ;
  2. sinon, exemplaire hors de son site de rattachement → transfert `RETOUR_SITE_ORIGINE`, `EN_TRANSIT` ;
  3. sinon → `DISPONIBLE`.
- Une réservation dont l'exemplaire est déjà en route n'est pas servie une seconde fois.

### Prolongation (`PretService::prolonger`)

- Nouvelle échéance = **échéance actuelle** + durée de prêt de la formule (et non « aujourd'hui + durée ») : prolonger tôt ne fait pas perdre de jours.
- Refusée si : le prêt est en retard (prolonger le jour même de l'échéance reste possible), le maximum de prolongations de la formule est atteint, ou quelqu'un attend l'œuvre en file. Une réservation déjà servie par un autre exemplaire (en transit) n'empêche pas de prolonger.
- *Choix* : l'abonnement expiré et les impayés **ne bloquent pas** la prolongation, qui n'est pas un nouveau prêt ; les règles de DECISIONS.md ne listent que les trois refus ci-dessus. Modifiable si le client le souhaite.

### Réservations (`ReservationService`)

- **Réserver** : abonnement actif, impayés sous le seuil, quota de la formule (réservations `EN_ATTENTE` et `A_RETIRER`), œuvre ni déjà empruntée (quelle que soit l'édition) ni déjà réservée par l'adhérent.
- **Réserver un document disponible est permis** : l'exemplaire est attribué aussitôt — mis de côté s'il est au site de retrait (préféré), sinon envoyé par transfert. Cela couvre la réservation en ligne d'un document en rayon, et la question « réserver un document disponible uniquement dans l'autre site » (oui, avec transfert).
- **Annuler** : possible tant que la réservation est en file, en transit ou à retirer. Un exemplaire mis de côté passe au réservant suivant (qui a ses propres 7 jours) ; un exemplaire en transit poursuit sa route et sera réattribué à sa réception. Le contrôle « qui a le droit d'annuler » (l'adhérent lui-même ou un bibliothécaire) relève de l'interface (niveau 3).
- **Expiration** : commande `app:reservations:expirer`, à planifier chaque jour (cron). Une réservation `A_RETIRER` expire le lendemain de sa date limite ; l'exemplaire est proposé au réservant suivant, sinon redevient disponible ou repart vers son site de rattachement. Une transaction par réservation, avec relecture sous verrou (retrait ou annulation entre-temps).

### Réception d'un transfert (`TransfertService::receptionner`)

- **Hypothèse des fixtures confirmée** : une réservation servie par un exemplaire d'un autre site reste `EN_ATTENTE` (exemplaire attribué) pendant le trajet ; à la réception, l'exemplaire est `MIS_DE_COTE` et la réservation `A_RETIRER`, avec 7 jours de retrait **à compter de la réception**, conformément à la réponse « le délai de retrait ne démarre qu'à la réception ».
- Réservation annulée pendant le trajet : l'exemplaire arrivé est traité comme libéré (réservant suivant, sinon retour à son site de rattachement, sinon disponible).
- `RETOUR_SITE_ORIGINE` : l'exemplaire est d'abord proposé aux réservants (il peut être mis de côté sur place), sinon il redevient disponible.
- `REEQUILIBRAGE` : le site d'arrivée devient le nouveau site de rattachement (sinon l'exemplaire repartirait aussitôt). Aucun service ne crée encore ce type de transfert.
- Un transfert ne se réceptionne qu'une fois.

### Perte et dégradation (`IncidentService`)

- **Perte** (hypothèse des fixtures confirmée) : sur un prêt en cours, la déclaration clôt le prêt (`retour` = date de déclaration, l'historique reste complet), l'exemplaire passe `PERDU` et l'adhérent doit le prix de remplacement. **Pas de pénalité de retard en plus**, même si le prêt était en retard : elle est plafonnée à ce même prix, l'adhérent paierait deux fois le document.
- **Dégradation** : constatée sur un prêt en cours ou rendu ; le bibliothécaire fixe le montant (strictement positif, au plus le prix de remplacement), l'exemplaire est noté `ABIME`. Le statut n'est pas modifié : retirer l'exemplaire du fonds (`RETIRE`) est une décision distincte.


### Test de concurrence (`tests/Concurrence/ConcurrenceEmpruntTest.php`)

- PHP n'a pas de threads et l'extension `pcntl` (fork) n'est pas installée : la concurrence est reproduite avec **plusieurs connexions MySQL réelles** sur la base de test, de deux façons complémentaires.
- **Test déterministe (deux connexions dans le même test)** : une seconde connexion DBAL, « l'autre poste », ouvre une transaction et verrouille l'exemplaire (`SELECT … FOR UPDATE`) comme un emprunt en cours. Le service, lancé avec `innodb_lock_wait_timeout = 1`, doit être **bloqué** par ce verrou (message « en cours de traitement sur un autre poste ») ; après le commit de l'autre poste, une nouvelle tentative relit l'état réel en base (`EMPRUNTE`) malgré l'entité périmée en mémoire et refuse l'emprunt. Résultat identique à chaque exécution, aucun aléa de timing.
- **Test réellement parallèle (deux processus)** : `symfony/process` lance deux processus PHP indépendants (`tests/Concurrence/emprunter.php`, chacun son noyau Symfony et sa connexion), synchronisés par une barrière temporelle, qui empruntent le même exemplaire au même instant ; sur trois manches, exactement un réussit et l'autre reçoit « n'est pas disponible (statut : emprunté) », avec un seul prêt en base.
- **Les tests détectent bien l'absence de verrou** : en retirant temporairement `PESSIMISTIC_WRITE` d'`emprunter`, les deux tests échouent (3 essais sur 3 ; le test parallèle obtient deux prêts du même exemplaire).
- Limite connue : un test parallèle peut en théorie passer par chance si les deux processus ne se chevauchent pas ; c'est pourquoi le test déterministe est la preuve principale, et le test parallèle la confirmation en conditions réelles.

## Interface et sécurité (niveau 3)

- **Rôles** : `ROLE_ADMIN` ⊃ `ROLE_BIBLIOTHECAIRE` ⊃ `ROLE_USER`. Catalogue public ; `/guichet`, `/statistiques` et `/admin` réservés au personnel ; `/mon-compte` aux comptes liés à une fiche adhérent. Défense en profondeur : `access_control` par préfixe et `#[IsGranted]` sur chaque contrôleur.
- **IDOR** : un prêt ou une réservation désigné dans l'URL doit appartenir à l'adhérent connecté (`ProprietaireVoter`). Sinon **404 plutôt que 403**, pour ne pas révéler l'existence du dossier. Testé avec un jeton CSRF valide, pour prouver que c'est bien le contrôle de propriété qui bloque.
- **CSRF** : toutes les actions POST portent un jeton (`#[IsCsrfTokenValid]`), propre à chaque dossier côté adhérent (`prolonger-<id>`, `annuler-<id>`, `reserver-<id>`). Symfony traite un jeton absent ou faux comme une erreur d'authentification : **redirection vers `/login`**, sans aucun effet. Formulaires EasyAdmin : jeton des formulaires Symfony (réponse 422).
- **Exhaustivité** : un test parcourt toutes les routes et échoue si une route n'est ni publique déclarée ni couverte par la matrice d'accès, ou si une action POST n'a pas de test CSRF.
- **Après un POST**, redirection 303 (modèle POST → redirection → GET, attendu par Turbo) avec message flash ; les refus métier affichent le message de `RegleMetierException`.
