<?php
/**
 * functions.php — Fonctions utilitaires partagées par les pages psi-admin.
 */

/** Échappe une valeur pour affichage HTML sûr. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Formate un montant en FCFA. */
function formatMontant($montant): string
{
    return number_format((float)$montant, 0, ',', ' ') . ' ' . DEVISE;
}

/** Formate une date SQL (Y-m-d) en format togolais (d/m/Y). */
function formatDate(?string $date): string
{
    if (empty($date)) return '—';
    $t = strtotime($date);
    return $t ? date('d/m/Y', $t) : '—';
}

/** Formate une note sur 20 avec 2 décimales. */
function formatNote($note): string
{
    if ($note === null) return '—';
    return number_format((float)$note, 2, ',', '');
}

/** Calcule l'appréciation automatique correspondant à une moyenne. */
function appreciationAuto(float $moyenne): string
{
    if ($moyenne >= 18) return 'Excellent';
    if ($moyenne >= 16) return 'Très Bien';
    if ($moyenne >= 14) return 'Bien';
    if ($moyenne >= 12) return 'Assez Bien';
    if ($moyenne >= 10) return 'Passable';
    return 'Insuffisant';
}

/** Génère un matricule élève unique simple (année + séquence). */
function genererMatricule(PDO $pdo, int $etablissementId): string
{
    $annee = date('Y');
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total FROM eleves WHERE etablissement_id = :eid AND matricule LIKE :prefix"
    );
    $prefix = "ELV{$annee}%";
    $stmt->execute(['eid' => $etablissementId, 'prefix' => $prefix]);
    $total = (int)$stmt->fetch()['total'] + 1;
    return sprintf('ELV%s%04d', $annee, $total);
}

/** Renvoie une réponse JSON standardisée et termine le script. */
function json_response(bool $success, string $message = '', array $data = [], int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

/** Valide et déplace une photo uploadée (élève). Retourne le nom de fichier ou null. */
function traiterUploadPhoto(array $fichier, string $prefixe = 'eleve'): ?string
{
    if (empty($fichier['name']) || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Erreur lors du téléversement de la photo.');
    }

    $extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
    $extension = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $extensionsAutorisees, true)) {
        throw new RuntimeException('Format de photo non autorisé (jpg, png, webp uniquement).');
    }
    if ($fichier['size'] > 2 * 1024 * 1024) { // 2 Mo max
        throw new RuntimeException('La photo ne doit pas dépasser 2 Mo.');
    }

    $nomFichier = $prefixe . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $destination = UPLOAD_ELEVES_DIR . $nomFichier;

    if (!move_uploaded_file($fichier['tmp_name'], $destination)) {
        throw new RuntimeException('Impossible d\'enregistrer la photo sur le serveur.');
    }

    return $nomFichier;
}

/**
 * Enregistre un événement dans le journal d'activité (alimente le fil "Activité récente"
 * du tableau de bord). N'échoue jamais bruyamment : une erreur de journalisation ne doit
 * jamais casser l'action métier principale (inscription, paiement, etc.).
 */
function enregistrerActivite(PDO $pdo, int $etablissementId, string $type, string $description, ?int $utilisateurId = null, ?int $eleveId = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO journal_activite (etablissement_id, type, description, utilisateur_id, eleve_id)
             VALUES (:e, :type, :desc, :user, :eleve)'
        );
        $stmt->execute([
            'e' => $etablissementId,
            'type' => $type,
            'desc' => $description,
            'user' => $utilisateurId,
            'eleve' => $eleveId,
        ]);
    } catch (Exception $ex) {
        error_log('Journal activité: échec d\'enregistrement - ' . $ex->getMessage());
    }
}
