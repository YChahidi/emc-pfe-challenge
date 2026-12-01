<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial : catalogue, exemplaires, adhérents, prêts, réservations, pénalités, transferts.
 * Les contraintes CHECK sont ajoutées à la main (non gérées par Doctrine) pour doubler les validations PHP.
 */
final class Version20261201202034 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial du réseau de médiathèques';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE adherent (id INT AUTO_INCREMENT NOT NULL, numero_carte VARCHAR(20) NOT NULL, nom VARCHAR(150) NOT NULL, prenom VARCHAR(150) NOT NULL, fin_abonnement DATE NOT NULL, formule_id INT NOT NULL, user_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_90D3F060158BD4C0 (numero_carte), UNIQUE INDEX UNIQ_90D3F060A76ED395 (user_id), INDEX idx_adherent_nom (nom), INDEX IDX_90D3F0602A68F4D1 (formule_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributeur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, prenom VARCHAR(150) DEFAULT NULL, INDEX idx_contributeur_nom (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, edition_id INT NOT NULL, contributeur_id INT NOT NULL, UNIQUE INDEX uniq_contribution_edition_contributeur_role (edition_id, contributeur_id, role), INDEX IDX_EA351E1574281A5E (edition_id), INDEX IDX_EA351E15B903F8C2 (contributeur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn VARCHAR(13) DEFAULT NULL, editeur VARCHAR(255) DEFAULT NULL, annee INT DEFAULT NULL, langue VARCHAR(10) DEFAULT NULL, couverture_url VARCHAR(500) DEFAULT NULL, oeuvre_id INT NOT NULL, UNIQUE INDEX UNIQ_A891181FCC1CF4E6 (isbn), INDEX IDX_A891181F88194DE8 (oeuvre_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE exemplaire (id INT AUTO_INCREMENT NOT NULL, code_barre VARCHAR(32) NOT NULL, statut VARCHAR(20) NOT NULL, etat VARCHAR(10) NOT NULL, prix_remplacement NUMERIC(8, 2) NOT NULL, edition_id INT NOT NULL, site_rattachement_id INT NOT NULL, site_actuel_id INT NOT NULL, UNIQUE INDEX UNIQ_5EF83C923DBB6887 (code_barre), INDEX idx_exemplaire_statut (statut), INDEX IDX_5EF83C9274281A5E (edition_id), INDEX IDX_5EF83C9267D5E16 (site_rattachement_id), INDEX IDX_5EF83C926F95948A (site_actuel_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE formule (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, max_prets SMALLINT UNSIGNED NOT NULL, duree_pret_jours SMALLINT UNSIGNED NOT NULL, max_prolongations SMALLINT UNSIGNED NOT NULL, max_reservations SMALLINT UNSIGNED NOT NULL, prix_annuel NUMERIC(8, 2) NOT NULL, UNIQUE INDEX UNIQ_605C9C986C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE oeuvre (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, type VARCHAR(20) NOT NULL, resume LONGTEXT DEFAULT NULL, INDEX idx_oeuvre_titre (titre), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalite (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, montant NUMERIC(8, 2) NOT NULL, creee_le DATETIME NOT NULL, payee TINYINT DEFAULT 0 NOT NULL, adherent_id INT NOT NULL, pret_id INT DEFAULT NULL, INDEX idx_penalite_adherent_payee (adherent_id, payee), INDEX IDX_C62D8C5D25F06C53 (adherent_id), INDEX IDX_C62D8C5D1B61704B (pret_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE pret (id INT AUTO_INCREMENT NOT NULL, debut DATETIME NOT NULL, echeance DATE NOT NULL, retour DATETIME DEFAULT NULL, nb_prolongations SMALLINT UNSIGNED DEFAULT 0 NOT NULL, adherent_id INT NOT NULL, exemplaire_id INT NOT NULL, INDEX idx_pret_exemplaire_retour (exemplaire_id, retour), INDEX idx_pret_adherent_retour (adherent_id, retour), INDEX idx_pret_echeance (echeance), INDEX IDX_52ECE97925F06C53 (adherent_id), INDEX IDX_52ECE9795843AA21 (exemplaire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, creee_le DATETIME NOT NULL, statut VARCHAR(20) NOT NULL, limite_retrait DATE DEFAULT NULL, adherent_id INT NOT NULL, oeuvre_id INT NOT NULL, site_retrait_id INT NOT NULL, exemplaire_id INT DEFAULT NULL, INDEX idx_reservation_file (oeuvre_id, statut, creee_le), INDEX idx_reservation_adherent_statut (adherent_id, statut), INDEX idx_reservation_limite_retrait (statut, limite_retrait), INDEX IDX_42C8495525F06C53 (adherent_id), INDEX IDX_42C8495588194DE8 (oeuvre_id), INDEX IDX_42C849555EF1CABF (site_retrait_id), INDEX IDX_42C849555843AA21 (exemplaire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, adresse VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_694309E46C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfert (id INT AUTO_INCREMENT NOT NULL, envoye_le DATETIME NOT NULL, recu_le DATETIME DEFAULT NULL, motif VARCHAR(30) NOT NULL, exemplaire_id INT NOT NULL, site_depart_id INT NOT NULL, site_arrivee_id INT NOT NULL, INDEX idx_transfert_exemplaire_recu (exemplaire_id, recu_le), INDEX IDX_1E4EACBB5843AA21 (exemplaire_id), INDEX IDX_1E4EACBBC808883E (site_depart_id), INDEX IDX_1E4EACBBCAF9F187 (site_arrivee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE adherent ADD CONSTRAINT FK_90D3F0602A68F4D1 FOREIGN KEY (formule_id) REFERENCES formule (id)');
        $this->addSql('ALTER TABLE adherent ADD CONSTRAINT FK_90D3F060A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E1574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E15B903F8C2 FOREIGN KEY (contributeur_id) REFERENCES contributeur (id)');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181F88194DE8 FOREIGN KEY (oeuvre_id) REFERENCES oeuvre (id)');
        $this->addSql('ALTER TABLE exemplaire ADD CONSTRAINT FK_5EF83C9274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE exemplaire ADD CONSTRAINT FK_5EF83C9267D5E16 FOREIGN KEY (site_rattachement_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE exemplaire ADD CONSTRAINT FK_5EF83C926F95948A FOREIGN KEY (site_actuel_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE penalite ADD CONSTRAINT FK_C62D8C5D25F06C53 FOREIGN KEY (adherent_id) REFERENCES adherent (id)');
        $this->addSql('ALTER TABLE penalite ADD CONSTRAINT FK_C62D8C5D1B61704B FOREIGN KEY (pret_id) REFERENCES pret (id)');
        $this->addSql('ALTER TABLE pret ADD CONSTRAINT FK_52ECE97925F06C53 FOREIGN KEY (adherent_id) REFERENCES adherent (id)');
        $this->addSql('ALTER TABLE pret ADD CONSTRAINT FK_52ECE9795843AA21 FOREIGN KEY (exemplaire_id) REFERENCES exemplaire (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495525F06C53 FOREIGN KEY (adherent_id) REFERENCES adherent (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495588194DE8 FOREIGN KEY (oeuvre_id) REFERENCES oeuvre (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849555EF1CABF FOREIGN KEY (site_retrait_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849555843AA21 FOREIGN KEY (exemplaire_id) REFERENCES exemplaire (id)');
        $this->addSql('ALTER TABLE transfert ADD CONSTRAINT FK_1E4EACBB5843AA21 FOREIGN KEY (exemplaire_id) REFERENCES exemplaire (id)');
        $this->addSql('ALTER TABLE transfert ADD CONSTRAINT FK_1E4EACBBC808883E FOREIGN KEY (site_depart_id) REFERENCES site (id)');
        $this->addSql('ALTER TABLE transfert ADD CONSTRAINT FK_1E4EACBBCAF9F187 FOREIGN KEY (site_arrivee_id) REFERENCES site (id)');

        // Contraintes CHECK (MySQL >= 8.0.16), ajoutées à la main.
        $this->addSql('ALTER TABLE exemplaire ADD CONSTRAINT chk_exemplaire_prix_remplacement CHECK (prix_remplacement >= 0)');
        $this->addSql('ALTER TABLE formule ADD CONSTRAINT chk_formule_limites CHECK (max_prets > 0 AND duree_pret_jours > 0 AND prix_annuel >= 0)');
        $this->addSql('ALTER TABLE penalite ADD CONSTRAINT chk_penalite_montant CHECK (montant > 0)');
        $this->addSql('ALTER TABLE pret ADD CONSTRAINT chk_pret_dates CHECK (echeance >= DATE(debut) AND (retour IS NULL OR retour >= debut))');
        $this->addSql('ALTER TABLE transfert ADD CONSTRAINT chk_transfert_sites_distincts CHECK (site_depart_id <> site_arrivee_id)');
        $this->addSql('ALTER TABLE transfert ADD CONSTRAINT chk_transfert_dates CHECK (recu_le IS NULL OR recu_le >= envoye_le)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adherent DROP FOREIGN KEY FK_90D3F0602A68F4D1');
        $this->addSql('ALTER TABLE adherent DROP FOREIGN KEY FK_90D3F060A76ED395');
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E1574281A5E');
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E15B903F8C2');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181F88194DE8');
        $this->addSql('ALTER TABLE exemplaire DROP FOREIGN KEY FK_5EF83C9274281A5E');
        $this->addSql('ALTER TABLE exemplaire DROP FOREIGN KEY FK_5EF83C9267D5E16');
        $this->addSql('ALTER TABLE exemplaire DROP FOREIGN KEY FK_5EF83C926F95948A');
        $this->addSql('ALTER TABLE penalite DROP FOREIGN KEY FK_C62D8C5D25F06C53');
        $this->addSql('ALTER TABLE penalite DROP FOREIGN KEY FK_C62D8C5D1B61704B');
        $this->addSql('ALTER TABLE pret DROP FOREIGN KEY FK_52ECE97925F06C53');
        $this->addSql('ALTER TABLE pret DROP FOREIGN KEY FK_52ECE9795843AA21');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495525F06C53');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495588194DE8');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849555EF1CABF');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849555843AA21');
        $this->addSql('ALTER TABLE transfert DROP FOREIGN KEY FK_1E4EACBB5843AA21');
        $this->addSql('ALTER TABLE transfert DROP FOREIGN KEY FK_1E4EACBBC808883E');
        $this->addSql('ALTER TABLE transfert DROP FOREIGN KEY FK_1E4EACBBCAF9F187');
        $this->addSql('DROP TABLE adherent');
        $this->addSql('DROP TABLE contributeur');
        $this->addSql('DROP TABLE contribution');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE exemplaire');
        $this->addSql('DROP TABLE formule');
        $this->addSql('DROP TABLE oeuvre');
        $this->addSql('DROP TABLE penalite');
        $this->addSql('DROP TABLE pret');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE site');
        $this->addSql('DROP TABLE transfert');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
