<?php
/**
 * pages/finances/recu.php — Génère le reçu PDF d'un paiement (TCPDF).
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$tcpdfPath = __DIR__ . '/../../lib/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    die('La librairie TCPDF est introuvable dans psi-admin/lib/tcpdf/.');
}
require_once $tcpdfPath;

$pdo = getDB();
$paiementId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT p.*, e.nom, e.prenom, e.matricule, t.nom AS tranche_nom,
            et.nom AS etab_nom, et.sigle AS etab_sigle, et.adresse AS etab_adresse,
            et.telephone AS etab_telephone, et.email AS etab_email, et.devise
     FROM paiements p
     JOIN eleves e ON e.id = p.eleve_id
     JOIN tranches_scolarite t ON t.id = p.tranche_id
     JOIN etablissements et ON et.id = e.etablissement_id
     WHERE p.id = :id AND e.etablissement_id = :etab"
);
$stmt->execute(['id' => $paiementId, 'etab' => $user['etablissement_id']]);
$paiement = $stmt->fetch();

if (!$paiement) {
    die('Reçu introuvable.');
}

$labelMode = [
    'especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'cheque' => 'Chèque', 'virement' => 'Virement',
];
$labelOperateur = ['mtn' => 'MTN Mobile Money', 'moov' => 'Moov Money', 'wave' => 'Wave'];

class RecuPDF extends TCPDF {
    public $entete = '';
    public function Header() {
        $this->SetFont('helvetica', '', 8);
        $this->SetXY(10, 8);
        $this->MultiCell(0, 4, $this->entete, 0, 'L');
    }
    public function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 7);
        $this->Cell(0, 10, 'Reçu généré par PSI (Plateforme Scolaire Intégrée)', 0, 0, 'C');
    }
}

$pdf = new RecuPDF('P', 'mm', [148, 210], true, 'UTF-8', false); // format A5
$pdf->entete = strtoupper($paiement['etab_nom']) . ($paiement['etab_sigle'] ? ' (' . $paiement['etab_sigle'] . ')' : '') . "\n"
    . ($paiement['etab_adresse'] ?? '') . ($paiement['etab_telephone'] ? ' — ' . $paiement['etab_telephone'] : '');

$pdf->SetCreator('PSI');
$pdf->SetTitle('Reçu ' . $paiement['numero_recu']);
$pdf->SetMargins(10, 22, 10);
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'REÇU DE PAIEMENT', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(0, 6, 'N° ' . $paiement['numero_recu'], 0, 1, 'C');
$pdf->Ln(4);

$html = '<table cellpadding="4" cellspacing="0" border="1" style="width:100%;font-size:10px;">
<tr><td width="40%" style="background-color:#EDEAF9;"><b>Élève</b></td><td>' . e($paiement['prenom'] . ' ' . $paiement['nom']) . '</td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Matricule</b></td><td>' . e($paiement['matricule']) . '</td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Tranche</b></td><td>' . e($paiement['tranche_nom']) . '</td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Montant</b></td><td><b>' . formatMontant($paiement['montant']) . '</b></td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Mode de paiement</b></td><td>' . e($labelMode[$paiement['mode_paiement']] ?? $paiement['mode_paiement'])
    . ($paiement['operateur'] ? ' — ' . e($labelOperateur[$paiement['operateur']] ?? $paiement['operateur']) : '') . '</td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Référence</b></td><td>' . e($paiement['reference_transaction'] ?: '—') . '</td></tr>
<tr><td style="background-color:#EDEAF9;"><b>Date</b></td><td>' . formatDate(substr($paiement['date_paiement'], 0, 10)) . ' à ' . substr($paiement['date_paiement'], 11, 5) . '</td></tr>
</table>';
$pdf->writeHTML($html, true, false, false, false, '');

$pdf->Ln(10);
$pdf->SetFont('helvetica', '', 9);
$pdf->Cell(0, 5, 'Cachet et signature', 0, 1, 'R');

$pdf->Output('recu_' . $paiement['numero_recu'] . '.pdf', 'I');
