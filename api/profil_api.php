<?php
/**
 * api/profil_api.php — Alimente le profil élève 360° (pages/eleves/profil.php).
 * Chaque onglet correspond à une action, pour ne charger que la donnée nécessaire.
 *
 * Actions : infos, scolarite, resultats, bulletins, absences, parents, finances
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/perimetre.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée.', [], 401);
}

$pdo = getDB();
$etabId = $user['etablissement_id'];
$eleveId = (int)($_GET['eleve_id'] ?? 0);
$action = $_GET['action'] ?? '';

// Vérifie que l'élève appartient bien à l'établissement de l'utilisateur (isolation multi-tenant)
$verif = $pdo->prepare('SELECT id FROM eleves WHERE id = :id AND etablissement_id = :e');
$verif->execute(['id' => $eleveId, 'e' => $etabId]);
if (!$verif->fetch()) {
    json_response(false, 'Élève introuvable.', [], 404);
}

/**
 * --- Contrôle d'accès (correctif sécurité) ---
 * Avant ce correctif, n'importe quel enseignant authentifié pouvait consulter
 * la fiche complète de N'IMPORTE QUEL élève de l'établissement (y compris les
 * finances et les contacts parents), simplement en changeant eleve_id dans
 * l'URL. Règles désormais appliquées pour le rôle "enseignant" :
 *
 *   1. Un enseignant ne peut consulter QUE les élèves d'une classe où il
 *      enseigne au moins une matière (périmètre), ou dont il est professeur
 *      principal — sinon 403 sur tout l'onglet.
 *   2. Onglet "finances"  : jamais un enseignant, même professeur principal
 *      (donnée sans rapport avec la pédagogie).
 *   3. Onglets "bulletins" et "parents" : réservés à direction/secrétariat
 *      et au professeur principal de la classe de l'élève.
 *   4. Onglet "resultats" : un enseignant non professeur-principal ne voit
 *      que les lignes de SA/SES matière(s), jamais celles des collègues.
 *
 * direction/secretariat gardent un accès complet, inchangé.
 */
$estEnseignant = $user['role'] === 'enseignant';
$enseignantId = (int)($user['enseignant_id'] ?? 0);
$estProfPrincipal = false;

if ($estEnseignant) {
    $classeEleve = classeActuelleEleve($pdo, $eleveId);
    $estProfPrincipal = $classeEleve !== null && estProfPrincipal($pdo, $enseignantId, $classeEleve);
    $aPerimetreClasse = $classeEleve !== null && classeDansPerimetre($pdo, $enseignantId, $etabId, $classeEleve);

    if (!$estProfPrincipal && !$aPerimetreClasse) {
        refuserAccesPerimetre($pdo, $user, "profil_api.php?action={$action} (eleve={$eleveId}) — aucune classe commune");
    }

    if ($action === 'finances') {
        refuserAccesPerimetre($pdo, $user, "profil_api.php?action=finances (eleve={$eleveId}) — réservé direction/secrétariat");
    }

    if (in_array($action, ['bulletins', 'parents'], true) && !$estProfPrincipal) {
        refuserAccesPerimetre($pdo, $user, "profil_api.php?action={$action} (eleve={$eleveId}) — réservé au professeur principal");
    }
}

switch ($action) {

    case 'infos':
        $stmt = $pdo->prepare(
            "SELECT e.*, cl.nom AS classe_nom, n.nom AS niveau
             FROM eleves e
             LEFT JOIN inscriptions i ON i.eleve_id = e.id AND i.statut = 'en_cours'
             LEFT JOIN classes cl ON cl.id = i.classe_id
             LEFT JOIN niveaux n ON n.id = cl.niveau_id
             WHERE e.id = :id"
        );
        $stmt->execute(['id' => $eleveId]);
        $eleve = $stmt->fetch();
        $eleve['photo_url'] = !empty($eleve['photo']) ? UPLOAD_ELEVES_URL . $eleve['photo'] : null;
        $eleve['age'] = $eleve['date_naissance'] ? floor((time() - strtotime($eleve['date_naissance'])) / 31557600) : null;
        json_response(true, '', ['eleve' => $eleve]);
        break;

    case 'scolarite':
        $stmt = $pdo->prepare(
            "SELECT i.date_inscription, i.statut, cl.nom AS classe_nom, n.nom AS niveau, a.libelle AS annee
             FROM inscriptions i
             JOIN classes cl ON cl.id = i.classe_id
             JOIN niveaux n ON n.id = cl.niveau_id
             JOIN annees_scolaires a ON a.id = i.annee_scolaire_id
             WHERE i.eleve_id = :id
             ORDER BY a.date_debut DESC"
        );
        $stmt->execute(['id' => $eleveId]);
        json_response(true, '', ['historique' => $stmt->fetchAll()]);
        break;

    case 'resultats':
        // Un enseignant qui n'est pas professeur principal ne doit voir que les
        // lignes de résultats de SA/SES propre(s) matière(s), jamais celles
        // enseignées par ses collègues sur ce même élève.
        if ($estEnseignant && !$estProfPrincipal) {
            $stmt = $pdo->prepare(
                "SELECT p.nom AS periode, p.ordre, m.nom AS matiere, mm.coefficient, mm.moyenne_classe,
                        mm.composition, mm.moyenne, mm.rang, mm.points_coef, mm.appreciation
                 FROM moyennes_matieres mm
                 JOIN matieres m ON m.id = mm.matiere_id
                 JOIN periodes p ON p.id = mm.periode_id
                 JOIN matieres_classes mc ON mc.classe_id = mm.classe_id AND mc.matiere_id = mm.matiere_id
                 WHERE mm.eleve_id = :id AND mc.enseignant_id = :ens
                 ORDER BY p.ordre, m.nom"
            );
            $stmt->execute(['id' => $eleveId, 'ens' => $enseignantId]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT p.nom AS periode, p.ordre, m.nom AS matiere, mm.coefficient, mm.moyenne_classe,
                        mm.composition, mm.moyenne, mm.rang, mm.points_coef, mm.appreciation
                 FROM moyennes_matieres mm
                 JOIN matieres m ON m.id = mm.matiere_id
                 JOIN periodes p ON p.id = mm.periode_id
                 WHERE mm.eleve_id = :id
                 ORDER BY p.ordre, m.nom"
            );
            $stmt->execute(['id' => $eleveId]);
        }
        $lignes = $stmt->fetchAll();

        // Regroupe par période pour l'affichage en onglets/sections
        $parPeriode = [];
        foreach ($lignes as $l) {
            $parPeriode[$l['periode']][] = $l;
        }

        // Moyenne générale + rang par période (issus de bulletins, si déjà calculés).
        // Donnée de niveau "bulletin" : un enseignant simple (non professeur principal)
        // ne doit pas la voir, cohérent avec la restriction de l'onglet "bulletins".
        $generaux = [];
        if (!$estEnseignant || $estProfPrincipal) {
            $stmtGen = $pdo->prepare(
                "SELECT p.nom AS periode, b.moyenne_generale, b.rang_general, b.effectif_classe
                 FROM bulletins b JOIN periodes p ON p.id = b.periode_id
                 WHERE b.eleve_id = :id ORDER BY p.ordre"
            );
            $stmtGen->execute(['id' => $eleveId]);
            $generaux = $stmtGen->fetchAll();
        }

        json_response(true, '', ['par_periode' => $parPeriode, 'generaux' => $generaux]);
        break;

    case 'bulletins':
        $stmt = $pdo->prepare(
            "SELECT b.id, b.periode_id, p.nom AS periode, b.moyenne_generale, b.rang_general,
                    b.effectif_classe, b.mention, b.date_generation
             FROM bulletins b
             JOIN periodes p ON p.id = b.periode_id
             WHERE b.eleve_id = :id
             ORDER BY p.ordre DESC"
        );
        $stmt->execute(['id' => $eleveId]);
        json_response(true, '', ['bulletins' => $stmt->fetchAll()]);
        break;

    case 'absences':
        $stmt = $pdo->prepare(
            "SELECT a.date_absence, a.justifiee, a.motif, cl.nom AS classe_nom
             FROM absences a JOIN classes cl ON cl.id = a.classe_id
             WHERE a.eleve_id = :id ORDER BY a.date_absence DESC LIMIT 50"
        );
        $stmt->execute(['id' => $eleveId]);
        $absences = $stmt->fetchAll();

        $justifiees = count(array_filter($absences, fn($a) => (int)$a['justifiee'] === 1));
        $nonJustifiees = count($absences) - $justifiees;

        json_response(true, '', [
            'absences' => $absences,
            'total_justifiees' => $justifiees,
            'total_non_justifiees' => $nonJustifiees,
        ]);
        break;

    case 'discipline':
        $stmt = $pdo->prepare(
            "SELECT d.id, d.type, d.gravite, d.motif, d.description, d.mesure_disciplinaire,
                    d.date_incident, ens.nom AS enseignant_nom, ens.prenom AS enseignant_prenom
             FROM discipline d
             LEFT JOIN enseignants ens ON ens.id = d.enseignant_id
             WHERE d.eleve_id = :id
             ORDER BY d.date_incident DESC, d.id DESC"
        );
        $stmt->execute(['id' => $eleveId]);
        $evenements = $stmt->fetchAll();

        $compteurs = array_fill_keys(['observation', 'avertissement', 'blame', 'sanction', 'felicitation'], 0);
        foreach ($evenements as $ev) {
            if (isset($compteurs[$ev['type']])) {
                $compteurs[$ev['type']]++;
            }
        }

        // La classe actuelle est nécessaire côté front pour le formulaire
        // d'ajout d'un nouvel événement disciplinaire (classe_id requis par
        // discipline_api.php?action=creer).
        $classeActuelle = classeActuelleEleve($pdo, $eleveId);

        json_response(true, '', [
            'discipline' => $evenements,
            'compteurs' => $compteurs,
            'classe_id' => $classeActuelle,
        ]);
        break;

    case 'parents':
        // Coordonnées déclarées à l'inscription
        $stmt = $pdo->prepare('SELECT nom_parent, contact_parent FROM eleves WHERE id = :id');
        $stmt->execute(['id' => $eleveId]);
        $declare = $stmt->fetch();

        // Comptes parents liés (psi-parents), s'ils existent déjà
        $stmt = $pdo->prepare(
            "SELECT pa.nom, pa.prenom, pa.telephone, pa.email, pe.lien_parente
             FROM parents_eleves pe JOIN parents pa ON pa.id = pe.parent_id
             WHERE pe.eleve_id = :id"
        );
        $stmt->execute(['id' => $eleveId]);
        $comptesLies = $stmt->fetchAll();

        json_response(true, '', ['declare' => $declare, 'comptes_lies' => $comptesLies]);
        break;

    case 'finances':
        $stmt = $pdo->prepare(
            "SELECT t.nom AS tranche, t.montant AS montant_du,
                    COALESCE((SELECT SUM(p2.montant) FROM paiements p2 WHERE p2.tranche_id = t.id AND p2.eleve_id = :id1 AND p2.statut = 'valide'), 0) AS montant_paye
             FROM tranches_scolarite t
             JOIN annees_scolaires a ON a.id = t.annee_scolaire_id
             WHERE a.active = 1 AND t.etablissement_id = :etab
             ORDER BY t.ordre"
        );
        $stmt->execute(['id1' => $eleveId, 'etab' => $etabId]);
        $tranches = $stmt->fetchAll();

        $totalDu = 0; $totalPaye = 0;
        foreach ($tranches as &$t) {
            $t['montant_du'] = (float)$t['montant_du'];
            $t['montant_paye'] = (float)$t['montant_paye'];
            $t['solde'] = $t['montant_du'] - $t['montant_paye'];
            $totalDu += $t['montant_du'];
            $totalPaye += $t['montant_paye'];
        }

        $stmtPaiements = $pdo->prepare(
            "SELECT p.id, p.montant, p.mode_paiement, p.numero_recu, p.date_paiement, t.nom AS tranche
             FROM paiements p JOIN tranches_scolarite t ON t.id = p.tranche_id
             WHERE p.eleve_id = :id AND p.statut = 'valide'
             ORDER BY p.date_paiement DESC"
        );
        $stmtPaiements->execute(['id' => $eleveId]);

        json_response(true, '', [
            'tranches' => $tranches,
            'paiements' => $stmtPaiements->fetchAll(),
            'total_du' => $totalDu,
            'total_paye' => $totalPaye,
            'solde_restant' => $totalDu - $totalPaye,
            'pourcentage_paye' => $totalDu > 0 ? round(($totalPaye / $totalDu) * 100, 1) : 0,
        ]);
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
