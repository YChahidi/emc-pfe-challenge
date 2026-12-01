# Contexte projet — PFE Challenge EMC, sujet 4 : réseau de médiathèques

Application Symfony 7.4 / PHP 8.3 / MySQL 8 / Doctrine ORM + migrations. Front : Twig (+ Turbo).
Modèle de données : `docs/MODELE.md`. Décisions et règles métier : `docs/DECISIONS.md`. Lis-les avant de coder.

## Règles de travail

- Avance par petites étapes. Après chaque étape cohérente (une entité, un service, un test), arrête-toi et propose un message de commit en français, au format Conventional Commits (`feat:`, `fix:`, `test:`, `docs:`, `chore:`).
- Ne lance jamais `git rebase`, `git push --force`, `git commit --amend` ni de squash : l'historique est évalué tel quel.
- Ne commite jamais de secret. Les vrais identifiants vont dans `.env.local` (ignoré par Git).
- Entités : attributs PHP Doctrine, types stricts, enums PHP natives (`enum Statut: string`), montants en `DECIMAL`.
- Logique métier dans des services (`src/Service/`), pas dans les contrôleurs.
- Toute règle métier ajoutée s'accompagne d'un test PHPUnit dans `tests/`.
- Pour chaque bug corrigé : écris d'abord un test de régression qui reproduit le bug, lance-le et montre-le échouer, puis corrige. Le message de commit du correctif mentionne ce test.
- Pas de nouvelle dépendance Composer sans me demander.
- Base de données de dev : conteneur Docker `mysql` sur 127.0.0.1:3306.
