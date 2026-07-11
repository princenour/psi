-- =====================================================================
-- PSI (Plateforme Scolaire Intégrée) — Schéma de référence complet
-- =====================================================================
-- Généré le 2026-07-08 par export structure-only (mysqldump --no-data)
-- de la base réelle, APRÈS application de toutes les migrations connues
-- à cette date (sql/migrations/*.sql), soit 26 tables :
--   - les 24 tables du cœur du système (élèves, classes, notes, finances...)
--   - creneaux_emploi_temps (module Emploi du temps, migration du 07/07/2026)
--   - discipline (module Discipline, migration du 08/07/2026)
--
-- OBJECTIF DE CE FICHIER :
-- Servir de référence unique et à jour des types de colonnes réels, pour
-- que les futures migrations restent alignées (ex: éviter qu'une nouvelle
-- table déclare classe_id en INT alors que classes.id est INT UNSIGNED,
-- ce qui provoque des erreurs de contrainte de clé étrangère silencieuses
-- ou des tris incohérents).
--
-- CE FICHIER N'EST PAS DESTINÉ À ÊTRE EXÉCUTÉ TEL QUEL SUR LA PRODUCTION :
-- toutes les instructions sont en CREATE TABLE IF NOT EXISTS (non
-- destructif), mais il ne contient AUCUNE donnée. Pour réimporter la base
-- complète avec données, utiliser sql/full_dump/psi_full_dump.sql à la
-- place. Pour appliquer une évolution ponctuelle, utiliser les fichiers
-- sql/migrations/*.sql un par un (jamais ce fichier).
-- =====================================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
CREATE TABLE IF NOT EXISTS `absences` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL,
  `date_absence` date NOT NULL,
  `heure_debut` time DEFAULT NULL,
  `heure_fin` time DEFAULT NULL,
  `justifiee` tinyint(1) NOT NULL DEFAULT 0,
  `motif` varchar(255) DEFAULT NULL,
  `piece_justificative` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_absence_classe` (`classe_id`),
  KEY `fk_absence_enseignant` (`enseignant_id`),
  KEY `idx_absence_eleve_date` (`eleve_id`,`date_absence`),
  CONSTRAINT `fk_absence_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_absence_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_absence_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `annees_scolaires` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `libelle` varchar(20) NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_annee_etablissement` (`etablissement_id`,`libelle`),
  CONSTRAINT `fk_annee_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `bulletins` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `periode_id` int(10) unsigned NOT NULL,
  `moyenne_generale` decimal(4,2) NOT NULL,
  `rang_general` smallint(5) unsigned DEFAULT NULL,
  `effectif_classe` smallint(5) unsigned DEFAULT NULL,
  `moyenne_litteraire` decimal(4,2) DEFAULT NULL,
  `moyenne_scientifique` decimal(4,2) DEFAULT NULL,
  `moyenne_sportive` decimal(4,2) DEFAULT NULL,
  `plus_forte_moyenne` decimal(4,2) DEFAULT NULL,
  `plus_faible_moyenne` decimal(4,2) DEFAULT NULL,
  `moyenne_classe_generale` decimal(4,2) DEFAULT NULL,
  `absences_justifiees` smallint(5) unsigned NOT NULL DEFAULT 0,
  `absences_non_justifiees` smallint(5) unsigned NOT NULL DEFAULT 0,
  `retards` smallint(5) unsigned NOT NULL DEFAULT 0,
  `expulsions` smallint(5) unsigned NOT NULL DEFAULT 0,
  `mention` enum('felicitations','encouragements','tableau_honneur','avertissement','blame') DEFAULT NULL,
  `appreciation_conseil` text DEFAULT NULL,
  `fichier_pdf` varchar(255) DEFAULT NULL,
  `qr_code` varchar(255) DEFAULT NULL,
  `date_generation` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bulletin_periode` (`eleve_id`,`periode_id`),
  KEY `fk_bulletin_classe` (`classe_id`),
  KEY `fk_bulletin_periode` (`periode_id`),
  CONSTRAINT `fk_bulletin_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_bulletin_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bulletin_periode` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `classes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `annee_scolaire_id` int(10) unsigned NOT NULL,
  `niveau_id` int(10) unsigned NOT NULL,
  `nom` varchar(50) NOT NULL,
  `enseignant_principal_id` int(10) unsigned DEFAULT NULL,
  `effectif_max` smallint(5) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classe_nom_annee` (`etablissement_id`,`annee_scolaire_id`,`nom`),
  KEY `fk_classe_annee` (`annee_scolaire_id`),
  KEY `fk_classe_niveau` (`niveau_id`),
  KEY `fk_classe_enseignant_principal` (`enseignant_principal_id`),
  CONSTRAINT `fk_classe_annee` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`),
  CONSTRAINT `fk_classe_enseignant_principal` FOREIGN KEY (`enseignant_principal_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_classe_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_classe_niveau` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `creneaux_emploi_temps` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `annee_scolaire_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `matiere_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL,
  `salle` varchar(50) DEFAULT NULL,
  `jour_semaine` tinyint(3) unsigned NOT NULL COMMENT '1=Lundi, 2=Mardi, 3=Mercredi, 4=Jeudi, 5=Vendredi, 6=Samedi',
  `heure_debut` time NOT NULL,
  `heure_fin` time NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_creneau_classe_horaire` (`classe_id`,`jour_semaine`,`heure_debut`),
  KEY `idx_classe_jour` (`classe_id`,`jour_semaine`),
  KEY `idx_enseignant_jour` (`enseignant_id`,`jour_semaine`),
  KEY `fk_cet_annee` (`annee_scolaire_id`),
  KEY `fk_cet_matiere` (`matiere_id`),
  CONSTRAINT `fk_cet_annee` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cet_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cet_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cet_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`),
  CONSTRAINT `chk_cet_horaire` CHECK (`heure_fin` > `heure_debut`),
  CONSTRAINT `chk_cet_jour` CHECK (`jour_semaine` between 1 and 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `discipline` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL COMMENT 'NULL si saisi par direction/secrÃ©tariat',
  `type` enum('observation','avertissement','blame','sanction','felicitation') NOT NULL,
  `gravite` enum('mineure','moyenne','grave') DEFAULT NULL COMMENT 'Sans objet pour une fÃ©licitation',
  `motif` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `mesure_disciplinaire` varchar(255) DEFAULT NULL COMMENT 'Ex: retenue 2h, exclusion temporaire 3 jours...',
  `date_incident` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_discipline_classe` (`classe_id`),
  KEY `fk_discipline_enseignant` (`enseignant_id`),
  KEY `idx_discipline_eleve_date` (`eleve_id`,`date_incident`),
  CONSTRAINT `fk_discipline_classe_fk` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_discipline_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discipline_enseignant_fk` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_discipline_gravite_felicitation` CHECK (`type` <> 'felicitation' or `gravite` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `eleves` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `matricule` varchar(30) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `sexe` enum('M','F') NOT NULL,
  `date_naissance` date DEFAULT NULL,
  `lieu_naissance` varchar(150) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `adresse` varchar(255) DEFAULT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `nom_parent` varchar(150) DEFAULT NULL,
  `contact_parent` varchar(30) DEFAULT NULL,
  `statut` enum('actif','transfere','exclu','diplome','abandon') NOT NULL DEFAULT 'actif',
  `date_inscription` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eleve_matricule` (`etablissement_id`,`matricule`),
  CONSTRAINT `fk_eleve_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `enseignants` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `matricule` varchar(30) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `sexe` enum('M','F') NOT NULL,
  `date_naissance` date DEFAULT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `specialite` varchar(150) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `statut` enum('actif','inactif') NOT NULL DEFAULT 'actif',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enseignant_matricule` (`etablissement_id`,`matricule`),
  CONSTRAINT `fk_enseignant_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `etablissements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(150) NOT NULL,
  `sigle` varchar(20) DEFAULT NULL,
  `adresse` varchar(255) DEFAULT NULL,
  `ville` varchar(100) DEFAULT NULL,
  `telephone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `directeur_nom` varchar(150) DEFAULT NULL,
  `devise` varchar(10) NOT NULL DEFAULT 'FCFA',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `evenements_calendrier` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned DEFAULT NULL,
  `titre` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('devoir','examen','evenement','vacance','reunion') NOT NULL,
  `date_debut` datetime NOT NULL,
  `date_fin` datetime DEFAULT NULL,
  `created_par` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_evenement_etablissement` (`etablissement_id`),
  KEY `fk_evenement_classe` (`classe_id`),
  KEY `fk_evenement_utilisateur` (`created_par`),
  KEY `idx_evenement_dates` (`date_debut`,`date_fin`),
  CONSTRAINT `fk_evenement_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_evenement_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_evenement_utilisateur` FOREIGN KEY (`created_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `inscriptions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `annee_scolaire_id` int(10) unsigned NOT NULL,
  `date_inscription` date NOT NULL,
  `statut` enum('en_cours','redouble','admis','transfere','abandon') NOT NULL DEFAULT 'en_cours',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inscription_annee` (`eleve_id`,`annee_scolaire_id`),
  KEY `fk_inscription_classe` (`classe_id`),
  KEY `fk_inscription_annee` (`annee_scolaire_id`),
  CONSTRAINT `fk_inscription_annee` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`),
  CONSTRAINT `fk_inscription_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_inscription_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `journal_activite` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `type` enum('inscription','paiement','absence','bulletin','note','message','discipline','autre') NOT NULL,
  `description` varchar(255) NOT NULL,
  `utilisateur_id` int(10) unsigned DEFAULT NULL,
  `eleve_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_activite_utilisateur` (`utilisateur_id`),
  KEY `fk_activite_eleve` (`eleve_id`),
  KEY `idx_activite_etablissement_date` (`etablissement_id`,`created_at`),
  CONSTRAINT `fk_activite_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_activite_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_activite_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `matieres` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `nom` varchar(100) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `categorie` enum('litteraire','scientifique','sportive','autre') NOT NULL DEFAULT 'autre',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_matiere_nom` (`etablissement_id`,`nom`),
  CONSTRAINT `fk_matiere_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `matieres_classes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `classe_id` int(10) unsigned NOT NULL,
  `matiere_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL,
  `coefficient` decimal(4,2) NOT NULL DEFAULT 1.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_matiere_classe` (`classe_id`,`matiere_id`),
  KEY `fk_mc_matiere` (`matiere_id`),
  KEY `fk_mc_enseignant` (`enseignant_id`),
  CONSTRAINT `fk_mc_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mc_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mc_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `expediteur_type` enum('parent','enseignant') NOT NULL,
  `expediteur_parent_id` int(10) unsigned DEFAULT NULL,
  `expediteur_enseignant_id` int(10) unsigned DEFAULT NULL,
  `destinataire_type` enum('parent','enseignant') NOT NULL,
  `destinataire_parent_id` int(10) unsigned DEFAULT NULL,
  `destinataire_enseignant_id` int(10) unsigned DEFAULT NULL,
  `contenu` text NOT NULL,
  `lu` tinyint(1) NOT NULL DEFAULT 0,
  `date_envoi` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_msg_exp_parent` (`expediteur_parent_id`),
  KEY `fk_msg_exp_enseignant` (`expediteur_enseignant_id`),
  KEY `fk_msg_dest_parent` (`destinataire_parent_id`),
  KEY `fk_msg_dest_enseignant` (`destinataire_enseignant_id`),
  KEY `idx_msg_eleve` (`eleve_id`,`date_envoi`),
  CONSTRAINT `fk_msg_dest_enseignant` FOREIGN KEY (`destinataire_enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_dest_parent` FOREIGN KEY (`destinataire_parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_exp_enseignant` FOREIGN KEY (`expediteur_enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_exp_parent` FOREIGN KEY (`expediteur_parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `moyennes_matieres` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `matiere_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `periode_id` int(10) unsigned NOT NULL,
  `moyenne_classe` decimal(4,2) DEFAULT NULL,
  `composition` decimal(4,2) DEFAULT NULL,
  `moyenne` decimal(4,2) NOT NULL,
  `coefficient` decimal(4,2) NOT NULL DEFAULT 1.00,
  `points_coef` decimal(6,2) NOT NULL,
  `rang` smallint(5) unsigned DEFAULT NULL,
  `appreciation` varchar(100) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_moyenne_matiere` (`eleve_id`,`matiere_id`,`periode_id`),
  KEY `fk_mm_matiere` (`matiere_id`),
  KEY `fk_mm_classe` (`classe_id`),
  KEY `fk_mm_periode` (`periode_id`),
  CONSTRAINT `fk_mm_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_mm_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mm_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`),
  CONSTRAINT `fk_mm_periode` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `niveaux` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `nom` varchar(50) NOT NULL,
  `cycle` enum('prescolaire','primaire','secondaire') NOT NULL,
  `ordre` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_niveau_etablissement` (`etablissement_id`),
  CONSTRAINT `fk_niveau_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `notes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `matiere_id` int(10) unsigned NOT NULL,
  `classe_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL,
  `periode_id` int(10) unsigned NOT NULL,
  `type_evaluation` enum('devoir','interrogation','composition') NOT NULL DEFAULT 'devoir',
  `note` decimal(4,2) NOT NULL,
  `note_sur` decimal(4,2) NOT NULL DEFAULT 20.00,
  `date_evaluation` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_note_matiere` (`matiere_id`),
  KEY `fk_note_classe` (`classe_id`),
  KEY `fk_note_enseignant` (`enseignant_id`),
  KEY `fk_note_periode` (`periode_id`),
  KEY `idx_note_lookup` (`eleve_id`,`matiere_id`,`periode_id`),
  CONSTRAINT `fk_note_classe` FOREIGN KEY (`classe_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_note_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_note_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_note_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`),
  CONSTRAINT `fk_note_periode` FOREIGN KEY (`periode_id`) REFERENCES `periodes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int(10) unsigned NOT NULL,
  `eleve_id` int(10) unsigned NOT NULL,
  `type` enum('absence','note','paiement','message','evenement') NOT NULL,
  `titre` varchar(150) NOT NULL,
  `contenu` text DEFAULT NULL,
  `lu` tinyint(1) NOT NULL DEFAULT 0,
  `lien` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_notif_eleve` (`eleve_id`),
  KEY `idx_notif_parent` (`parent_id`,`lu`),
  CONSTRAINT `fk_notif_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `paiements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `tranche_id` int(10) unsigned NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `mode_paiement` enum('especes','mobile_money','cheque','virement') NOT NULL,
  `operateur` enum('mtn','moov','wave') DEFAULT NULL,
  `reference_transaction` varchar(100) DEFAULT NULL,
  `statut` enum('en_attente','valide','echoue','rembourse') NOT NULL DEFAULT 'en_attente',
  `numero_recu` varchar(50) DEFAULT NULL,
  `fichier_recu_pdf` varchar(255) DEFAULT NULL,
  `enregistre_par` int(10) unsigned DEFAULT NULL,
  `date_paiement` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_paiement_recu` (`numero_recu`),
  KEY `fk_paiement_tranche` (`tranche_id`),
  KEY `fk_paiement_utilisateur` (`enregistre_par`),
  KEY `idx_paiement_eleve` (`eleve_id`),
  CONSTRAINT `fk_paiement_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_paiement_tranche` FOREIGN KEY (`tranche_id`) REFERENCES `tranches_scolarite` (`id`),
  CONSTRAINT `fk_paiement_utilisateur` FOREIGN KEY (`enregistre_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `parents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `telephone` varchar(30) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `mot_de_passe` varchar(255) NOT NULL,
  `statut` enum('actif','inactif') NOT NULL DEFAULT 'actif',
  `tentatives_echouees` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `verrouille_jusqu_a` datetime DEFAULT NULL,
  `derniere_connexion` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_parent_telephone` (`telephone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `parents_eleves` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int(10) unsigned NOT NULL,
  `eleve_id` int(10) unsigned NOT NULL,
  `lien_parente` enum('pere','mere','tuteur','autre') NOT NULL DEFAULT 'autre',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_parent_eleve` (`parent_id`,`eleve_id`),
  KEY `fk_pe_eleve` (`eleve_id`),
  CONSTRAINT `fk_pe_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pe_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `periodes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `annee_scolaire_id` int(10) unsigned NOT NULL,
  `nom` varchar(50) NOT NULL,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `ordre` tinyint(3) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_periode_annee` (`annee_scolaire_id`,`nom`),
  CONSTRAINT `fk_periode_annee` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `relances_sms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `eleve_id` int(10) unsigned NOT NULL,
  `paiement_concerne_id` int(10) unsigned DEFAULT NULL,
  `telephone` varchar(30) NOT NULL,
  `message` text NOT NULL,
  `statut_envoi` enum('envoye','echec') NOT NULL,
  `reponse_fournisseur` text DEFAULT NULL,
  `date_envoi` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_relance_eleve` (`eleve_id`),
  KEY `fk_relance_paiement` (`paiement_concerne_id`),
  CONSTRAINT `fk_relance_eleve` FOREIGN KEY (`eleve_id`) REFERENCES `eleves` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_relance_paiement` FOREIGN KEY (`paiement_concerne_id`) REFERENCES `paiements` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tranches_scolarite` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `annee_scolaire_id` int(10) unsigned NOT NULL,
  `niveau_id` int(10) unsigned DEFAULT NULL,
  `nom` varchar(100) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_echeance` date DEFAULT NULL,
  `ordre` tinyint(3) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_tranche_etablissement` (`etablissement_id`),
  KEY `fk_tranche_annee` (`annee_scolaire_id`),
  KEY `fk_tranche_niveau` (`niveau_id`),
  CONSTRAINT `fk_tranche_annee` FOREIGN KEY (`annee_scolaire_id`) REFERENCES `annees_scolaires` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tranche_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tranche_niveau` FOREIGN KEY (`niveau_id`) REFERENCES `niveaux` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `utilisateurs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `etablissement_id` int(10) unsigned NOT NULL,
  `enseignant_id` int(10) unsigned DEFAULT NULL,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `mot_de_passe` varchar(255) NOT NULL,
  `role` enum('direction','secretariat','enseignant') NOT NULL,
  `statut` enum('actif','inactif') NOT NULL DEFAULT 'actif',
  `tentatives_echouees` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `verrouille_jusqu_a` datetime DEFAULT NULL,
  `derniere_connexion` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_utilisateur_email` (`email`),
  KEY `fk_utilisateur_etablissement` (`etablissement_id`),
  KEY `fk_utilisateur_enseignant` (`enseignant_id`),
  CONSTRAINT `fk_utilisateur_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `enseignants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_utilisateur_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `etablissements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

