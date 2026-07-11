-- =====================================================================
-- Migration : Contrainte UNIQUE anti-doublons sur creneaux_emploi_temps
-- Date       : 2026-07-08
-- Contexte   : La détection de conflit (classe/enseignant/salle qui se
--              chevauchent) reste gérée côté PHP (emploi_temps_api.php),
--              car une contrainte SQL ne peut pas exprimer un chevauchement
--              d'intervalles horaires. Mais rien n'empêchait en base la
--              création de DEUX lignes strictement identiques (même classe,
--              même jour, même heure de début) en cas de double-clic, de
--              requête rejouée, ou d'appel API concurrent — ce filet de
--              sécurité manquait. Cette migration l'ajoute.
-- Application: exécuter ce script sur la base `psi` existante.
--              ATTENTION : si des doublons stricts existent déjà dans la
--              table, l'ALTER TABLE échouera — voir la requête de
--              vérification ci-dessous avant d'exécuter l'ajout de
--              contrainte.
-- =====================================================================

-- 1) Vérification préalable : repérer d'éventuels doublons stricts existants
--    (même classe, même jour, même heure de début). À exécuter d'abord ;
--    si cette requête ne renvoie aucune ligne, l'ALTER TABLE plus bas
--    passera sans erreur.
-- SELECT classe_id, jour_semaine, heure_debut, COUNT(*) AS nb
-- FROM creneaux_emploi_temps
-- GROUP BY classe_id, jour_semaine, heure_debut
-- HAVING COUNT(*) > 1;

-- 2) Contrainte anti-doublons : une classe ne peut pas avoir deux créneaux
--    démarrant exactement à la même heure, le même jour.
ALTER TABLE creneaux_emploi_temps
    ADD CONSTRAINT uq_creneau_classe_horaire
        UNIQUE (classe_id, jour_semaine, heure_debut);

-- Remarque : cette contrainte ne couvre que le cas du doublon EXACT
-- (même classe/jour/heure de début). Elle ne remplace pas la logique de
-- détection de chevauchement partiel (ex: 8h-9h30 qui chevauche 9h-10h),
-- qui reste assurée par emploi_temps_api.php et doit continuer à l'être.
