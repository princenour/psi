-- =====================================================================
-- Migration : Module Discipline (observations, avertissements, blâmes,
--              sanctions, félicitations)
-- Date       : 2026-07-08
-- Contexte   : L'onglet "Discipline" du profil élève 360° existait déjà
--              côté UI (bouton + placeholder JS) mais sans aucune table
--              ni API derrière. Cette migration crée le socle de données.
-- Application: exécuter ce script sur la base `psi` existante
--              (phpMyAdmin > Importer, ou requête SQL directe).
-- =====================================================================

CREATE TABLE IF NOT EXISTS discipline (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    eleve_id              INT UNSIGNED NOT NULL,
    classe_id             INT UNSIGNED NOT NULL,
    enseignant_id         INT UNSIGNED NULL COMMENT 'NULL si saisi par direction/secrétariat',
    type                  ENUM('observation','avertissement','blame','sanction','felicitation') NOT NULL,
    gravite               ENUM('mineure','moyenne','grave') NULL COMMENT 'Sans objet pour une félicitation',
    motif                 VARCHAR(255) NOT NULL,
    description           TEXT NULL,
    mesure_disciplinaire  VARCHAR(255) NULL COMMENT 'Ex: retenue 2h, exclusion temporaire 3 jours...',
    date_incident         DATE NOT NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY fk_discipline_classe (classe_id),
    KEY fk_discipline_enseignant (enseignant_id),
    KEY idx_discipline_eleve_date (eleve_id, date_incident),

    CONSTRAINT chk_discipline_gravite_felicitation
        CHECK (type <> 'felicitation' OR gravite IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contraintes de clé étrangère ajoutées séparément (convention du projet,
-- cf. sql/full_dump/psi_full_dump.sql où toutes les CONSTRAINT sont en fin
-- de script) :
ALTER TABLE discipline
    ADD CONSTRAINT fk_discipline_eleve
        FOREIGN KEY (eleve_id) REFERENCES eleves(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_discipline_classe_fk
        FOREIGN KEY (classe_id) REFERENCES classes(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_discipline_enseignant_fk
        FOREIGN KEY (enseignant_id) REFERENCES enseignants(id) ON DELETE SET NULL;

-- Ajout de la valeur 'discipline' à l'énumération du journal d'activité,
-- pour que les événements du module apparaissent proprement dans le fil
-- d'activité du tableau de bord (cf. dashboard_api.php + assets/js/dashboard.js).
ALTER TABLE journal_activite
    MODIFY type ENUM('inscription','paiement','absence','bulletin','note','message','discipline','autre')
    COLLATE utf8mb4_unicode_ci NOT NULL;
