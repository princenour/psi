<?php
/**
 * api/finances_api.php — Tranches de scolarité, paiements (manuel + Kkiapay), relances SMS.
 *
 * Actions :
 *   - tranches_lister / tranches_creer
 *   - paiements_lister / paiements_creer_manuel
 *   - kkiapay_verifier (vérifie une transaction Kkiapay puis enregistre le paiement)
 *   - impayes_lister (élèves en retard de paiement sur une tranche donnée)
 *   - relance_sms_envoyer
 *   - tresorerie_resume (KPI du tableau de bord)
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/perimetre.php';
require_once __DIR__ . '/../includes/kkiapay.php';
require_once __DIR__ . '/../includes/sms.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée. Veuillez vous reconnecter.', [], 401);
}

$pdo = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// --- Contrôle d'accès (correctif sécurité) ---
// Avant ce correctif, la quasi-totalité des actions de LECTURE de ce fichier
// (paiements_lister, impayes_lister, tresorerie_resume/mensuel/par_tranche)
// et l'action kkiapay_verifier n'avaient AUCUNE vérification de rôle : un
// enseignant authentifié pouvait consulter l'intégralité des données
// financières de l'établissement, voire déclencher l'enregistrement d'un
// paiement. Ce module est entièrement réservé à direction/secrétariat —
// aucun rôle enseignant n'a de besoin légitime d'y accéder, en lecture
// comme en écriture (cf. profil_api.php où l'onglet "finances" est déjà
// bloqué pour tout enseignant, même professeur principal).
if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
    refuserAccesPerimetre($pdo, $user, "finances_api.php?action={$action} — module réservé direction/secrétariat");
}

function genererNumeroRecu(PDO $pdo): string
{
    $annee = date('Y');
    $stmt = $pdo->prepare("SELECT COUNT(*) c FROM paiements WHERE numero_recu LIKE :p");
    $stmt->execute(['p' => "REC{$annee}%"]);
    return sprintf('REC%s%05d', $annee, (int)$stmt->fetch()['c'] + 1);
}

switch ($action) {

    case 'tranches_lister':
        $stmt = $pdo->prepare(
            "SELECT t.id, t.nom, t.montant, t.date_echeance, t.ordre, n.nom AS niveau
             FROM tranches_scolarite t
             LEFT JOIN niveaux n ON n.id = t.niveau_id
             JOIN annees_scolaires a ON a.id = t.annee_scolaire_id
             WHERE t.etablissement_id = :e AND a.active = 1
             ORDER BY t.ordre"
        );
        $stmt->execute(['e' => $user['etablissement_id']]);
        json_response(true, '', ['tranches' => $stmt->fetchAll()]);
        break;

    case 'tranches_creer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $nom = trim($_POST['nom'] ?? '');
        $montant = (float)($_POST['montant'] ?? 0);
        if ($nom === '' || $montant <= 0) {
            json_response(false, 'Veuillez renseigner un nom et un montant valide.', [], 422);
        }

        $anneeStmt = $pdo->prepare('SELECT id FROM annees_scolaires WHERE etablissement_id = :e AND active = 1 LIMIT 1');
        $anneeStmt->execute(['e' => $user['etablissement_id']]);
        $annee = $anneeStmt->fetch();
        if (!$annee) {
            json_response(false, 'Aucune année scolaire active.', [], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO tranches_scolarite (etablissement_id, annee_scolaire_id, niveau_id, nom, montant, date_echeance, ordre)
             VALUES (:e, :a, :n, :nom, :montant, :echeance, :ordre)'
        );
        $stmt->execute([
            'e' => $user['etablissement_id'],
            'a' => $annee['id'],
            'n' => !empty($_POST['niveau_id']) ? (int)$_POST['niveau_id'] : null,
            'nom' => $nom,
            'montant' => $montant,
            'echeance' => ($_POST['date_echeance'] ?? '') ?: null,
            'ordre' => (int)($_POST['ordre'] ?? 1),
        ]);
        json_response(true, 'Tranche créée.', ['id' => (int)$pdo->lastInsertId()]);
        break;

    case 'paiements_lister':
        $eleveId = (int)($_GET['eleve_id'] ?? 0);
        $where = '1=1';
        $params = ['e' => $user['etablissement_id']];
        if ($eleveId) {
            $where = 'p.eleve_id = :eleve_id';
            $params['eleve_id'] = $eleveId;
        }
        $stmt = $pdo->prepare(
            "SELECT p.*, e.nom, e.prenom, e.matricule, t.nom AS tranche_nom
             FROM paiements p
             JOIN eleves e ON e.id = p.eleve_id
             JOIN tranches_scolarite t ON t.id = p.tranche_id
             WHERE e.etablissement_id = :e AND $where
             ORDER BY p.date_paiement DESC
             LIMIT 100"
        );
        $stmt->execute($params);
        json_response(true, '', ['paiements' => $stmt->fetchAll()]);
        break;

    case 'paiements_creer_manuel':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $trancheId = (int)($_POST['tranche_id'] ?? 0);
        $montant = (float)($_POST['montant'] ?? 0);
        $mode = $_POST['mode_paiement'] ?? '';

        if (!$eleveId || !$trancheId || $montant <= 0 || !in_array($mode, ['especes', 'cheque', 'virement'], true)) {
            json_response(false, 'Données de paiement invalides.', [], 422);
        }

        $numeroRecu = genererNumeroRecu($pdo);
        $stmt = $pdo->prepare(
            'INSERT INTO paiements (eleve_id, tranche_id, montant, mode_paiement, statut, numero_recu, enregistre_par, date_paiement)
             VALUES (:e, :t, :m, :mode, "valide", :recu, :user, NOW())'
        );
        $stmt->execute([
            'e' => $eleveId, 't' => $trancheId, 'm' => $montant, 'mode' => $mode,
            'recu' => $numeroRecu, 'user' => $user['id'],
        ]);

        $eleveInfo = $pdo->prepare('SELECT nom, prenom FROM eleves WHERE id = :id');
        $eleveInfo->execute(['id' => $eleveId]);
        $eleveInfo = $eleveInfo->fetch();
        enregistrerActivite(
            $pdo, $user['etablissement_id'], 'paiement',
            "Paiement de " . formatMontant($montant) . " enregistré pour {$eleveInfo['prenom']} {$eleveInfo['nom']} (reçu {$numeroRecu})",
            $user['id'], $eleveId
        );

        json_response(true, "Paiement enregistré (reçu {$numeroRecu}).", ['id' => (int)$pdo->lastInsertId(), 'numero_recu' => $numeroRecu]);
        break;

    case 'kkiapay_verifier':
        csrf_verify_or_die();
        $transactionId = trim($_POST['transaction_id'] ?? '');
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $trancheId = (int)($_POST['tranche_id'] ?? 0);

        if ($transactionId === '' || !$eleveId || !$trancheId) {
            json_response(false, 'Paramètres de transaction manquants.', [], 422);
        }

        // Évite le double-enregistrement si la même transaction est déjà connue
        $check = $pdo->prepare('SELECT id FROM paiements WHERE reference_transaction = :ref');
        $check->execute(['ref' => $transactionId]);
        if ($check->fetch()) {
            json_response(true, 'Ce paiement a déjà été enregistré.');
        }

        $verif = kkiapay_verifier_transaction($transactionId);
        if (!$verif) {
            json_response(false, 'Impossible de joindre Kkiapay pour vérifier la transaction. Réessayez dans un instant.', [], 502);
        }

        $statut = strtoupper($verif['status'] ?? $verif['transactionStatus'] ?? '');
        if ($statut !== 'SUCCESS') {
            json_response(false, 'La transaction Kkiapay n\'est pas confirmée (statut : ' . ($statut ?: 'inconnu') . ').', [], 422);
        }

        $montant = (float)($verif['amount'] ?? 0);
        $operateur = kkiapay_operateur_depuis_reponse($verif);
        $numeroRecu = genererNumeroRecu($pdo);

        $stmt = $pdo->prepare(
            'INSERT INTO paiements (eleve_id, tranche_id, montant, mode_paiement, operateur, reference_transaction, statut, numero_recu, date_paiement)
             VALUES (:e, :t, :m, "mobile_money", :op, :ref, "valide", :recu, NOW())'
        );
        $stmt->execute([
            'e' => $eleveId, 't' => $trancheId, 'm' => $montant, 'op' => $operateur,
            'ref' => $transactionId, 'recu' => $numeroRecu,
        ]);

        $eleveInfo = $pdo->prepare('SELECT nom, prenom FROM eleves WHERE id = :id');
        $eleveInfo->execute(['id' => $eleveId]);
        $eleveInfo = $eleveInfo->fetch();
        enregistrerActivite(
            $pdo, $user['etablissement_id'], 'paiement',
            "Paiement Mobile Money de " . formatMontant($montant) . " confirmé pour {$eleveInfo['prenom']} {$eleveInfo['nom']} (reçu {$numeroRecu})",
            $user['id'], $eleveId
        );

        json_response(true, "Paiement Mobile Money confirmé (reçu {$numeroRecu}).", [
            'id' => (int)$pdo->lastInsertId(), 'numero_recu' => $numeroRecu, 'montant' => $montant,
        ]);
        break;

    case 'impayes_lister':
        $trancheId = (int)($_GET['tranche_id'] ?? 0);
        if (!$trancheId) {
            json_response(false, 'Tranche manquante.', [], 422);
        }
        // Élèves actifs de l'établissement n'ayant pas de paiement validé pour cette tranche
        $stmt = $pdo->prepare(
            "SELECT e.id, e.nom, e.prenom, e.matricule, e.contact_parent
             FROM eleves e
             WHERE e.etablissement_id = :etab AND e.statut = 'actif'
             AND e.id NOT IN (
                 SELECT eleve_id FROM paiements WHERE tranche_id = :t AND statut = 'valide'
             )
             ORDER BY e.nom, e.prenom"
        );
        $stmt->execute(['etab' => $user['etablissement_id'], 't' => $trancheId]);
        json_response(true, '', ['impayes' => $stmt->fetchAll()]);
        break;

    case 'relance_sms_envoyer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $trancheId = !empty($_POST['tranche_id']) ? (int)$_POST['tranche_id'] : null;

        $stmt = $pdo->prepare('SELECT nom, prenom, contact_parent FROM eleves WHERE id = :id AND etablissement_id = :e');
        $stmt->execute(['id' => $eleveId, 'e' => $user['etablissement_id']]);
        $eleve = $stmt->fetch();
        if (!$eleve || empty($eleve['contact_parent'])) {
            json_response(false, 'Numéro du parent introuvable pour cet élève.', [], 422);
        }

        $message = "PSI - Rappel : la scolarité de {$eleve['prenom']} {$eleve['nom']} presente un impaye. Merci de regulariser rapidement. Contactez l'ecole pour plus d'infos.";
        $resultat = envoyer_sms($eleve['contact_parent'], $message);

        $stmt = $pdo->prepare(
            'INSERT INTO relances_sms (eleve_id, paiement_concerne_id, telephone, message, statut_envoi, reponse_fournisseur)
             VALUES (:e, NULL, :tel, :msg, :statut, :reponse)'
        );
        $stmt->execute([
            'e' => $eleveId,
            'tel' => $eleve['contact_parent'],
            'msg' => $message,
            'statut' => $resultat['success'] ? 'envoye' : 'echec',
            'reponse' => $resultat['reponse'],
        ]);

        if ($resultat['success']) {
            json_response(true, 'SMS de relance envoyé à ' . $eleve['contact_parent'] . '.');
        }
        json_response(false, 'Échec de l\'envoi du SMS. Vérifiez la configuration Africa\'s Talking dans config.php.', [], 502);
        break;

    case 'tresorerie_resume':
        $etabId = $user['etablissement_id'];

        $recettesMois = $pdo->prepare(
            "SELECT COALESCE(SUM(p.montant),0) total FROM paiements p
             JOIN eleves e ON e.id = p.eleve_id
             WHERE e.etablissement_id = :e AND p.statut = 'valide'
             AND MONTH(p.date_paiement) = MONTH(CURDATE()) AND YEAR(p.date_paiement) = YEAR(CURDATE())"
        );
        $recettesMois->execute(['e' => $etabId]);
        $recettesMois = (float)$recettesMois->fetch()['total'];

        $attendu = $pdo->prepare(
            "SELECT COALESCE(SUM(t.montant),0) total FROM tranches_scolarite t
             JOIN annees_scolaires a ON a.id = t.annee_scolaire_id
             WHERE t.etablissement_id = :e AND a.active = 1"
        );
        $attendu->execute(['e' => $etabId]);
        $montantTrancheUnitaire = (float)$attendu->fetch()['total'];

        $nbElevesActifs = $pdo->prepare("SELECT COUNT(*) c FROM eleves WHERE etablissement_id = :e AND statut = 'actif'");
        $nbElevesActifs->execute(['e' => $etabId]);
        $nbElevesActifs = (int)$nbElevesActifs->fetch()['c'];

        $totalAttendu = $montantTrancheUnitaire * $nbElevesActifs;

        $totalEncaisse = $pdo->prepare(
            "SELECT COALESCE(SUM(p.montant),0) total FROM paiements p
             JOIN eleves e ON e.id = p.eleve_id
             WHERE e.etablissement_id = :e AND p.statut = 'valide'"
        );
        $totalEncaisse->execute(['e' => $etabId]);
        $totalEncaisse = (float)$totalEncaisse->fetch()['total'];

        $tauxRecouvrement = $totalAttendu > 0 ? round(($totalEncaisse / $totalAttendu) * 100, 1) : 0;

        json_response(true, '', [
            'recettes_mois' => $recettesMois,
            'total_encaisse' => $totalEncaisse,
            'total_attendu' => $totalAttendu,
            'taux_recouvrement' => $tauxRecouvrement,
            'nb_eleves_actifs' => $nbElevesActifs,
        ]);
        break;

    case 'tresorerie_mensuel':
        // Recettes des 12 derniers mois (pour le graphique d'évolution)
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(p.date_paiement, '%Y-%m') AS mois, SUM(p.montant) AS total
             FROM paiements p
             JOIN eleves e ON e.id = p.eleve_id
             WHERE e.etablissement_id = :e AND p.statut = 'valide'
               AND p.date_paiement >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY mois
             ORDER BY mois"
        );
        $stmt->execute(['e' => $user['etablissement_id']]);
        $parMois = $stmt->fetchAll();

        // Génère les 12 derniers mois même sans paiement (pour un graphique continu)
        $resultat = [];
        for ($i = 11; $i >= 0; $i--) {
            $cle = date('Y-m', strtotime("-{$i} months"));
            $resultat[$cle] = 0;
        }
        foreach ($parMois as $m) {
            $resultat[$m['mois']] = (float)$m['total'];
        }

        json_response(true, '', ['mensuel' => $resultat]);
        break;

    case 'tresorerie_par_tranche':
        $etabId = $user['etablissement_id'];
        $nbElevesActifs = $pdo->prepare("SELECT COUNT(*) c FROM eleves WHERE etablissement_id = :e AND statut = 'actif'");
        $nbElevesActifs->execute(['e' => $etabId]);
        $nbElevesActifs = (int)$nbElevesActifs->fetch()['c'];

        $stmt = $pdo->prepare(
            "SELECT t.id, t.nom, t.montant,
                    COALESCE((SELECT SUM(p.montant) FROM paiements p WHERE p.tranche_id = t.id AND p.statut = 'valide'), 0) AS encaisse,
                    (SELECT COUNT(DISTINCT p.eleve_id) FROM paiements p WHERE p.tranche_id = t.id AND p.statut = 'valide') AS nb_payeurs
             FROM tranches_scolarite t
             JOIN annees_scolaires a ON a.id = t.annee_scolaire_id
             WHERE t.etablissement_id = :e AND a.active = 1
             ORDER BY t.ordre"
        );
        $stmt->execute(['e' => $etabId]);
        $tranches = $stmt->fetchAll();

        foreach ($tranches as &$t) {
            $attendu = (float)$t['montant'] * $nbElevesActifs;
            $t['attendu'] = $attendu;
            $t['taux'] = $attendu > 0 ? round(((float)$t['encaisse'] / $attendu) * 100, 1) : 0;
            $t['nb_eleves_actifs'] = $nbElevesActifs;
        }
        unset($t);

        json_response(true, '', ['tranches' => $tranches]);
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
