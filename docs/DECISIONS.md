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
- *Hypothèse à confirmer (service de perte)* : la déclaration de perte clôt le prêt (`retour` = date de déclaration) et crée une pénalité `PERTE` égale au prix de remplacement.
- *Hypothèse à confirmer (service de transfert)* : pendant un transfert lié à une réservation, celle-ci reste `EN_ATTENTE` avec l'exemplaire déjà attribué ; elle passe `A_RETIRER` à la réception (le délai de 7 jours démarre alors).

## Proxys de confiance (`trusted_proxies`)

- **Problème.** Derrière le proxy de GitHub Codespaces, Symfony ne lit pas les en-têtes `X-Forwarded-*` : les URL absolues (redirection vers `/login`, liens d'EasyAdmin) pointent vers `http://localhost:8000`, injoignable depuis le navigateur.
- **Décision.** `framework.trusted_proxies` lit la variable d'environnement `TRUSTED_PROXIES` (vide par défaut), avec les en-têtes `x-forwarded-for`, `x-forwarded-host`, `x-forwarded-proto` et `x-forwarded-port`. La valeur `127.0.0.1,REMOTE_ADDR` est définie **uniquement dans `.env.local`** (non versionné) ; `.env.example` la documente.
- **Pourquoi pas dans `.env` versionné : risque de « host header injection ».** Faire confiance à un proxy, c'est croire ce qu'il dit de la requête d'origine. Avec `REMOTE_ADDR`, Symfony fait confiance à *quiconque* l'appelle directement : si l'application est joignable sans passer par un proxy maîtrisé, un attaquant peut envoyer `X-Forwarded-Host: site-pirate.example` et Symfony générera des URL absolues vers ce domaine (lien de réinitialisation de mot de passe envoyé par e-mail, redirections, URL mises en cache par un proxy — *cache poisoning*). Il peut aussi falsifier `X-Forwarded-For` (contournement d'un filtrage ou d'une limitation par IP, journaux trompeurs) et `X-Forwarded-Proto` (faire croire à une connexion HTTPS).
- **En dev Codespaces**, le risque est acceptable : le port n'est exposé que via le proxy GitHub, authentifié et privé par défaut, et l'application ne contient que des données de démo.
- **En production**, `TRUSTED_PROXIES` doit contenir seulement l'adresse ou la plage CIDR du reverse proxy / load balancer réel (jamais `REMOTE_ADDR` si le serveur est joignable directement), et le serveur web doit n'accepter que les noms d'hôte attendus (`framework.trusted_hosts` en complément).
- **Vérifié** : avec la variable, `GET /admin` envoyé avec `X-Forwarded-Host`/`X-Forwarded-Proto` redirige vers `https://<hôte Codespaces>/login` ; sans elle, les en-têtes sont ignorés (`http://127.0.0.1:<port>/login`).
