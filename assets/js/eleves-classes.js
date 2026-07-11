(function () {
    const grille = document.getElementById('grille-niveaux');
    const carteGroupes = document.getElementById('carte-groupes');
    const titreNiveau = document.getElementById('titre-niveau');
    const tabsGroupes = document.getElementById('tabs-groupes');

    async function chargerNiveaux() {
        const res = await fetch('/psi-admin/api/classes_api.php?action=niveaux_lister');
        const data = await res.json();
        if (!data.success || data.niveaux.length === 0) {
            grille.innerHTML = '<p class="text-muted">Aucun niveau configuré.</p>';
            return;
        }

        grille.innerHTML = data.niveaux.map(n => `
            <div class="niveau-card" data-niveau-id="${n.id}" data-niveau-nom="${n.nom}" onclick="selectionnerNiveau(this)">
                <div class="niveau-nom">${n.nom}</div>
                <div class="niveau-stat">${n.effectif} élève(s)</div>
                <div class="niveau-stat">${n.garcons} G / ${n.filles} F</div>
                <div class="niveau-stat">Moy. : ${n.moyenne ?? '—'}</div>
            </div>
        `).join('');
    }

    window.selectionnerNiveau = async function (carte) {
        document.querySelectorAll('.niveau-card').forEach(c => c.classList.remove('selected'));
        carte.classList.add('selected');

        const niveauId = carte.dataset.niveauId;
        const niveauNom = carte.dataset.niveauNom;
        titreNiveau.textContent = `Classes — ${niveauNom}`;
        carteGroupes.style.display = 'block';
        tabsGroupes.innerHTML = '<span class="text-muted">Chargement...</span>';

        const res = await fetch(`/psi-admin/api/classes_api.php?action=groupes_du_niveau&niveau_id=${niveauId}`);
        const data = await res.json();

        if (!data.success || data.groupes.length === 0) {
            tabsGroupes.innerHTML = '<span class="text-muted">Aucune classe créée pour ce niveau. <a href="/psi-admin/pages/classes/ajouter.php">Créer une classe</a></span>';
            return;
        }

        tabsGroupes.innerHTML = data.groupes.map(g => `
            <button class="tab-groupe" onclick="window.location.href='/psi-admin/pages/eleves/liste.php?classe_id=${g.id}'">
                ${g.nom} <span style="opacity:0.75;">(${g.effectif})</span>
            </button>
        `).join('');
    };

    chargerNiveaux();
})();
