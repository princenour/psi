/**
 * app.js — Comportements JS globaux de psi-admin (menu actif, confirmations, etc.)
 * Les modules spécifiques (élèves, notes, bulletins...) ont leur propre fichier JS.
 */

/**
 * Bouton "Retour" de includes/header.php. Utilise l'historique du navigateur si
 * document.referrer pointe vers une page de l'application (même origine) ; sinon,
 * fallback vers le tableau de bord — plus robuste qu'un simple history.back(), qui
 * renverrait l'utilisateur hors de l'application (ex. Google) s'il est arrivé via
 * un lien externe, ou ne ferait rien si l'historique est vide (arrivée directe).
 */
function retourPagePrecedente() {
    const referrerMemeOrigine = document.referrer && document.referrer.startsWith(window.location.origin);
    if (referrerMemeOrigine && window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = '/psi-admin/pages/dashboard.php';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // Marque le lien de la sidebar correspondant à l'URL courante comme actif
    const liens = document.querySelectorAll('.sidebar nav a');
    liens.forEach(lien => {
        if (lien.getAttribute('href') && window.location.pathname.startsWith(lien.getAttribute('href').split('?')[0])
            && lien.getAttribute('href') !== '/psi-admin/pages/logout.php') {
            lien.classList.add('active');
        }
    });
});
