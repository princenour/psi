<?php
/**
 * pages/bulletins/pdf.php — Génère le bulletin PDF d'un élève pour une période donnée,
 * fidèle au modèle MEN Togo : en-tête établissement, tableau des disciplines,
 * résultats élève/classe, absences, mentions du conseil, QR code de vérification.
 *
 * IMPORTANT : nécessite la librairie TCPDF (aucun Composer utilisé, conformément à la stack).
 * Installation :
 *   1. Télécharger TCPDF : https://github.com/tecnickcom/TCPDF/releases
 *   2. Extraire le contenu dans psi-admin/lib/tcpdf/ (le fichier principal doit se trouver
 *      à psi-admin/lib/tcpdf/tcpdf.php)
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/perimetre.php';
$user = require_auth();

$tcpdfPath = __DIR__ . '/../../lib/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    die(
        'La librairie TCPDF n\'est pas installée. Téléchargez-la depuis ' .
        'https://github.com/tecnickcom/TCPDF/releases puis extrayez-la dans ' .
        '<code>psi-admin/lib/tcpdf/</code> (le fichier <code>tcpdf.php</code> doit se trouver ' .
        'directement dans ce dossier). Voir le README pour le détail.'
    );
}
require_once $tcpdfPath;

$pdo = getDB();

$eleveId = (int)($_GET['eleve_id'] ?? 0);
$periodeId = (int)($_GET['periode_id'] ?? 0);

// --- Récupération du bulletin ---
$stmt = $pdo->prepare(
    "SELECT b.*, e.nom, e.prenom, e.matricule, e.sexe, e.date_naissance,
            cl.id AS classe_id, cl.nom AS classe_nom, n.nom AS niveau,
            p.nom AS periode_nom, a.libelle AS annee_libelle,
            et.nom AS etab_nom, et.sigle AS etab_sigle, et.adresse AS etab_adresse,
            et.telephone AS etab_telephone, et.email AS etab_email, et.logo AS etab_logo,
            et.directeur_nom, et.devise
     FROM bulletins b
     JOIN eleves e ON e.id = b.eleve_id
     JOIN classes cl ON cl.id = b.classe_id
     JOIN niveaux n ON n.id = cl.niveau_id
     JOIN periodes p ON p.id = b.periode_id
     JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
     JOIN etablissements et ON et.id = e.etablissement_id
     WHERE b.eleve_id = :e AND b.periode_id = :p"
);
$stmt->execute(['e' => $eleveId, 'p' => $periodeId]);
$bulletin = $stmt->fetch();

if (!$bulletin) {
    die('Bulletin introuvable. Calculez d\'abord les bulletins de la classe depuis la page Bulletins.');
}

// --- Contrôle d'accès (correctif sécurité) ---
// Avant ce correctif, n'importe quel utilisateur authentifié (y compris un
// enseignant sans lien avec la classe) pouvait générer le PDF du bulletin de
// n'importe quel élève en changeant eleve_id/periode_id dans l'URL — aucune
// vérification d'établissement ni de rôle n'était faite.
// Règle : direction/secrétariat = accès complet ; enseignant = uniquement s'il
// est professeur principal de la classe de l'élève.
$verifEtab = $pdo->prepare('SELECT etablissement_id FROM eleves WHERE id = :id');
$verifEtab->execute(['id' => $eleveId]);
$etabEleve = $verifEtab->fetch();
if (!$etabEleve || (int)$etabEleve['etablissement_id'] !== (int)$user['etablissement_id']) {
    http_response_code(404);
    die('Bulletin introuvable.');
}

if ($user['role'] === 'enseignant') {
    $enseignantId = (int)($user['enseignant_id'] ?? 0);
    if (!estProfPrincipal($pdo, $enseignantId, (int)$bulletin['classe_id'])) {
        http_response_code(403);
        die('Accès non autorisé : la génération du bulletin PDF est réservée à la direction, au secrétariat et au professeur principal de la classe.');
    }
}

// --- Détail par matière (colonnes exactes du modèle : Discipline, Coef, Moy. de classe, Composition, Moy./20, Rang, Moy. Coef., Appréciation) ---
$stmt = $pdo->prepare(
    "SELECT m.nom AS discipline, mm.coefficient, mm.moyenne_classe, mm.composition,
            mm.moyenne, mm.rang, mm.points_coef, mm.appreciation
     FROM moyennes_matieres mm
     JOIN matieres m ON m.id = mm.matiere_id
     WHERE mm.eleve_id = :e AND mm.periode_id = :p
     ORDER BY m.nom"
);
$stmt->execute(['e' => $eleveId, 'p' => $periodeId]);
$matieres = $stmt->fetchAll();

$labelMention = [
    'felicitations' => 'Félicitations',
    'encouragements' => 'Encouragements',
    'tableau_honneur' => "Tableau d'honneur",
    'avertissement' => 'Avertissement',
    'blame' => 'Blâme',
];

// ---------------------------------------------------------------------
// Génération du PDF
// ---------------------------------------------------------------------
class BulletinPDF extends TCPDF {
    public $enteteTexte = '';
    public function Header() {
        $this->SetFont('helvetica', '', 8);
        $this->SetXY(10, 8);
        $this->MultiCell(0, 4, $this->enteteTexte, 0, 'L');
    }
    public function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 7);
        $this->Cell(0, 10, 'Document généré par PSI (Plateforme Scolaire Intégrée) — Page ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, 0, 'C');
    }
}

$pdf = new BulletinPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->enteteTexte = strtoupper($bulletin['etab_nom']) . ($bulletin['etab_sigle'] ? ' (' . $bulletin['etab_sigle'] . ')' : '') . "\n"
    . ($bulletin['etab_adresse'] ?? '') . ($bulletin['etab_adresse'] ? ' — ' : '') . ($bulletin['etab_telephone'] ?? '')
    . ($bulletin['etab_email'] ? ' — ' . $bulletin['etab_email'] : '');

$pdf->SetCreator('PSI');
$pdf->SetAuthor($bulletin['etab_nom']);
$pdf->SetTitle('Bulletin — ' . $bulletin['prenom'] . ' ' . $bulletin['nom']);
$pdf->SetMargins(10, 22, 10);
$pdf->SetAutoPageBreak(true, 18);
$pdf->AddPage();

$numeroSemestre = stripos($bulletin['periode_nom'], '2') !== false ? '2e' : '1er';

// --- Titre ---
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'BULLETIN DU ' . strtoupper($numeroSemestre) . ' SEMESTRE', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(0, 6, 'Année scolaire ' . $bulletin['annee_libelle'], 0, 1, 'C');
$pdf->Ln(2);

// --- Infos élève ---
$pdf->SetFont('helvetica', '', 10);
$html = '
<table cellpadding="3" cellspacing="0" style="width:100%;">
<tr>
    <td width="50%"><b>Élève :</b> ' . e($bulletin['prenom'] . ' ' . $bulletin['nom']) . '</td>
    <td width="25%"><b>Matricule :</b> ' . e($bulletin['matricule']) . '</td>
    <td width="25%"><b>Sexe :</b> ' . ($bulletin['sexe'] === 'M' ? 'Masculin' : 'Féminin') . '</td>
</tr>
<tr>
    <td><b>Classe :</b> ' . e($bulletin['niveau'] . ' — ' . $bulletin['classe_nom']) . '</td>
    <td><b>Effectif :</b> ' . (int)$bulletin['effectif_classe'] . '</td>
    <td><b>Édité le :</b> ' . formatDate(date('Y-m-d')) . '</td>
</tr>
</table>';
$pdf->writeHTML($html, true, false, false, false, '');
$pdf->Ln(2);

// --- Tableau principal des disciplines ---
$html = '<table cellpadding="2.5" cellspacing="0" border="1" style="width:100%;font-size:9px;">
<tr style="background-color:#EDEAF9;font-weight:bold;">
    <td width="24%">Discipline</td>
    <td width="8%" align="center">Coef</td>
    <td width="12%" align="center">Moy. de classe</td>
    <td width="12%" align="center">Composition</td>
    <td width="10%" align="center">Moy./20</td>
    <td width="8%" align="center">Rang</td>
    <td width="10%" align="center">Moy. Coef.</td>
    <td width="16%">Appréciation</td>
</tr>';

$sommeCoef = 0; $sommePoints = 0;
foreach ($matieres as $m) {
    $html .= '<tr>
        <td>' . e($m['discipline']) . '</td>
        <td align="center">' . formatNote($m['coefficient']) . '</td>
        <td align="center">' . formatNote($m['moyenne_classe']) . '</td>
        <td align="center">' . formatNote($m['composition']) . '</td>
        <td align="center"><b>' . formatNote($m['moyenne']) . '</b></td>
        <td align="center">' . e((string)($m['rang'] ?? '—')) . '</td>
        <td align="center">' . formatNote($m['points_coef']) . '</td>
        <td>' . e($m['appreciation'] ?? '') . '</td>
    </tr>';
    $sommeCoef += (float)$m['coefficient'];
    $sommePoints += (float)$m['points_coef'];
}
$html .= '<tr style="background-color:#F7F6FB;font-weight:bold;">
    <td colspan="6" align="right">TOTAUX</td>
    <td align="center">' . number_format($sommeCoef, 2) . '</td>
    <td align="center">' . number_format($sommePoints, 2) . '</td>
</tr>';
$html .= '</table>';
$pdf->writeHTML($html, true, false, false, false, '');
$pdf->Ln(3);

// --- Résultats élève / Résultats classe ---
$html = '<table cellpadding="3" cellspacing="0" style="width:100%;font-size:9px;">
<tr>
    <td width="50%" valign="top">
        <table cellpadding="2" cellspacing="0" border="1" style="width:100%;">
            <tr style="background-color:#EDEAF9;font-weight:bold;"><td colspan="2">RÉSULTATS DE L\'ÉLÈVE</td></tr>
            <tr><td>Moyenne générale</td><td align="center"><b>' . formatNote($bulletin['moyenne_generale']) . ' / 20</b></td></tr>
            <tr><td>Rang</td><td align="center">' . (int)$bulletin['rang_general'] . ' / ' . (int)$bulletin['effectif_classe'] . '</td></tr>
            <tr><td>Moyenne littéraire</td><td align="center">' . formatNote($bulletin['moyenne_litteraire']) . '</td></tr>
            <tr><td>Moyenne scientifique</td><td align="center">' . formatNote($bulletin['moyenne_scientifique']) . '</td></tr>
            <tr><td>Moyenne sportive</td><td align="center">' . formatNote($bulletin['moyenne_sportive']) . '</td></tr>
        </table>
    </td>
    <td width="50%" valign="top">
        <table cellpadding="2" cellspacing="0" border="1" style="width:100%;">
            <tr style="background-color:#EDEAF9;font-weight:bold;"><td colspan="2">RÉSULTATS DE LA CLASSE</td></tr>
            <tr><td>Plus forte moyenne</td><td align="center">' . formatNote($bulletin['plus_forte_moyenne']) . '</td></tr>
            <tr><td>Plus faible moyenne</td><td align="center">' . formatNote($bulletin['plus_faible_moyenne']) . '</td></tr>
            <tr><td>Moyenne générale de la classe</td><td align="center">' . formatNote($bulletin['moyenne_classe_generale']) . '</td></tr>
            <tr><td>Effectif de la classe</td><td align="center">' . (int)$bulletin['effectif_classe'] . '</td></tr>
        </table>
    </td>
</tr>
</table>';
$pdf->writeHTML($html, true, false, false, false, '');
$pdf->Ln(3);

// --- Assiduité + Mentions ---
$mentionCochee = fn($val) => $bulletin['mention'] === $val ? '&#9746;' : '&#9744;';
$html = '<table cellpadding="3" cellspacing="0" style="width:100%;font-size:9px;">
<tr>
    <td width="45%" valign="top">
        <table cellpadding="2" cellspacing="0" border="1" style="width:100%;">
            <tr style="background-color:#EDEAF9;font-weight:bold;"><td colspan="2">ASSIDUITÉ</td></tr>
            <tr><td>Absences justifiées</td><td align="center">' . (int)$bulletin['absences_justifiees'] . '</td></tr>
            <tr><td>Absences non justifiées</td><td align="center">' . (int)$bulletin['absences_non_justifiees'] . '</td></tr>
            <tr><td>Retards</td><td align="center">' . (int)$bulletin['retards'] . '</td></tr>
        </table>
    </td>
    <td width="55%" valign="top">
        <table cellpadding="2" cellspacing="0" border="1" style="width:100%;">
            <tr style="background-color:#EDEAF9;font-weight:bold;"><td>MENTION DU CONSEIL DE CLASSE</td></tr>
            <tr><td>' . $mentionCochee('felicitations') . ' Félicitations &nbsp;&nbsp; ' . $mentionCochee('encouragements') . ' Encouragements</td></tr>
            <tr><td>' . $mentionCochee('tableau_honneur') . ' Tableau d\'honneur &nbsp;&nbsp; ' . $mentionCochee('avertissement') . ' Avertissement</td></tr>
            <tr><td>' . $mentionCochee('blame') . ' Blâme</td></tr>
        </table>
    </td>
</tr>
</table>';
$pdf->writeHTML($html, true, false, false, false, '');

if (!empty($bulletin['appreciation_conseil'])) {
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', 'I', 9);
    $pdf->MultiCell(0, 5, 'Appréciation du conseil de classe : ' . $bulletin['appreciation_conseil'], 0, 'L');
}

// --- Signatures + QR code ---
$pdf->Ln(10);
$ySignatures = $pdf->GetY();
$pdf->SetFont('helvetica', '', 9);
$pdf->SetXY(15, $ySignatures);
$pdf->Cell(80, 5, 'Le Professeur Principal', 0, 0, 'C');
$pdf->SetXY(115, $ySignatures);
$pdf->Cell(80, 5, 'Le Proviseur / Directeur', 0, 0, 'C');

$pdf->SetXY(15, $ySignatures + 18);
$pdf->Cell(80, 0, '', 'T', 0, 'C');
$pdf->SetXY(115, $ySignatures + 18);
$pdf->Cell(80, 0, '', 'T', 0, 'C');

// QR code de vérification (données : matricule + période + moyenne générale + date de génération)
$donneesQr = json_encode([
    'matricule' => $bulletin['matricule'],
    'periode' => $bulletin['periode_nom'],
    'moyenne' => $bulletin['moyenne_generale'],
    'genere_le' => $bulletin['date_generation'],
]);
$pdf->write2DBarcode($donneesQr, 'QRCODE,M', 170, $ySignatures + 22, 25, 25, [
    'border' => false, 'vpadding' => 1, 'hpadding' => 1,
    'module_width' => 1, 'module_height' => 1,
    'foreground' => [58, 33, 112], 'background' => [255, 255, 255],
]);
$pdf->SetFont('helvetica', '', 7);
$pdf->SetXY(155, $ySignatures + 48);
$pdf->Cell(55, 4, 'QR code de vérification', 0, 0, 'C');

$pdf->Output('bulletin_' . $bulletin['matricule'] . '_' . preg_replace('/\s+/', '_', $bulletin['periode_nom']) . '.pdf', 'I');
