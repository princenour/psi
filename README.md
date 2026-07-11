# Dossier lib/ — librairies tierces (sans Composer)

## TCPDF (génération des bulletins PDF)

✅ **TCPDF est déjà installé** dans `psi-admin/lib/tcpdf/` (version 6.7.5, classique et
autonome — aucune dépendance Composer). Aucune action n'est nécessaire, `pages/bulletins/pdf.php`
fonctionne directement après import du projet.

Pour alléger l'archive, seules les 14 polices PDF de base ont été conservées dans
`lib/tcpdf/fonts/` (Helvetica, Times, Courier, Symbol, ZapfDingbats — largement suffisantes
pour un document en français). Les polices Unicode/CJK volumineuses (chinois, japonais, coréen,
DejaVu, FreeFont) ont été retirées ; si vous avez besoin d'une police supplémentaire plus tard,
téléchargez la version complète depuis https://github.com/tecnickcom/TCPDF/releases (tag 6.7.5
ou supérieur — éviter la branche `main`, restructurée et dépendante de Composer) et copiez les
fichiers de police manquants dans `lib/tcpdf/fonts/`.

Testé : génération PDF, tableaux HTML, QR code (`write2DBarcode`) et accents français validés
avec PHP 8.3.
