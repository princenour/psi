-- =====================================================================
-- Migration : Emploi du temps (créneaux hebdomadaires par classe)
-- Date       : 2026-07-07
-- Application: exécuter ce script sur la base `psi` existante
--              (phpMyAdmin > Importer, ou requête SQL directe).
-- =====================================================================

CREATE TABLE IF NOT EXISTS creneaux_emploi_temps (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    etablissement_id  INT UNSIGNED NOT NULL,
    annee_scolaire_id INT UNSIGNED NOT NULL,
    classe_id         INT UNSIGNED NOT NULL,
    matiere_id        INT UNSIGNED NOT NULL,
    enseignant_id     INT UNSIGNED NULL,
    salle             VARCHAR(50) NULL,
    jour_semaine      TINYINT UNSIGNED NOT NULL COMMENT '1=Lundi, 2=Mardi, 3=Mercredi, 4=Jeudi, 5=Vendredi, 6=Samedi',
    heure_debut       TIME NOT NULL,
    heure_fin         TIME NOT NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_classe_jour (classe_id, jour_semaine),
    KEY idx_enseignant_jour (enseignant_id, jour_semaine),

    CONSTRAINT fk_cet_annee
        FOREIGN KEY (annee_scolaire_id) REFERENCES annees_scolaires(id) ON DELETE CASCADE,
    CONSTRAINT fk_cet_classe
        FOREIGN KEY (classe_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_cet_matiere
        FOREIGN KEY (matiere_id) REFERENCES matieres(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cet_enseignant
        FOREIGN KEY (enseignant_id) REFERENCES enseignants(id) ON DELETE SET NULL,

    CONSTRAINT chk_cet_horaire CHECK (heure_fin > heure_debut),
    CONSTRAINT chk_cet_jour CHECK (jour_semaine BETWEEN 1 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Remarque : si votre colonne `id` sur classes / matieres / enseignants / annees_scolaires
-- n'est pas en INT UNSIGNED, adaptez les types ci-dessus avant l'import pour que les
-- clés étrangères soient acceptées par MySQL/MariaDB (mêmes type, taille et signe requis).
