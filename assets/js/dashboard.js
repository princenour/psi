(function () {
    // --- Dashboard enseignant : périmètre pédagogique uniquement ---
    // (aucune statistique globale de l'établissement ; voir includes/perimetre.php)
    const grilleMesClasses = document.getElementById('mes-classes-grille');
    if (grilleMesClasses) {
        (async function chargerMesClasses() {
            const res = await fetch('/psi-admin/api/dashboard_api.php?action=mes_classes');
            const data = await res.json();

            if (!data.success) {
                grilleMesClasses.innerHTML = `<p class="alert alert-danger">${data.message}</p>`;
                return;
            }
            if (data.classes.length === 0) {
                grilleMesClasses.innerHTML = '<p class="text-muted">Aucune classe ne vous a encore été affectée. Contactez la direction.</p>';
                return;
            }

            grilleMesClasses.innerHTML = data.classes.map(c => `
                <div class="carte-classe-ens">
                    <div class="infos-classe">
                        <div class="nom-classe">${c.classe_nom}</div>
                        <div class="nom-matiere">${c.matiere_nom} — coef. ${c.coefficient}</div>
                    </div>
                    <div style="display:flex;align-items:center;">
                        <span class="effectif-badge">${c.effectif} élève${c.effectif > 1 ? 's' : ''}</span>
                        <a class="btn btn-primary btn-sm"
                           href="/psi-admin/pages/notes/saisie.php?classe_id=${c.classe_id}&matiere_id=${c.matiere_id}">
                           Saisir les notes
                        </a>
                    </div>
                </div>
            `).join('');
        })();
        return; // Ne pas exécuter la logique du dashboard global ci-dessous.
    }

    // Palette cohérente avec assets/css/style.css (Violet & Gris futuriste)
    const COULEUR_PRIMAIRE = '#6C4FE0';
    const COULEUR_PRIMAIRE_CLAIRE = '#B69CFF';
    const COULEUR_PROFOND = '#3A2170';
    const COULEUR_SLATE = '#6B7280';
    const COULEUR_SUCCES = '#2FAE6C';
    const COULEUR_GRILLE = '#E7E4F3';

    Chart.defaults.font.family = "'Segoe UI', system-ui, sans-serif";
    Chart.defaults.color = COULEUR_SLATE;

    function formaterMoisLabel(cleAnneeMois) {
        const [annee, mois] = cleAnneeMois.split('-');
        const noms = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];
        return noms[parseInt(mois, 10) - 1] + ' ' + annee.slice(2);
    }

    // --- Cartes statistiques ---
    async function chargerCartes() {
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=stats_cartes');
        const data = await res.json();
        if (!data.success) return;
        document.getElementById('kpi-eleves').textContent = `${data.eleves_total} (${data.garcons} G / ${data.filles} F)`;
        document.getElementById('kpi-enseignants').textContent = data.enseignants;
        document.getElementById('kpi-classes').textContent = data.classes;
        document.getElementById('kpi-parents').textContent = data.parents;
        document.getElementById('kpi-connectes').textContent = data.connectes;
        document.getElementById('kpi-absents').textContent = data.absents_jour;
        document.getElementById('kpi-paiements-attente').textContent = data.paiements_en_attente;
        document.getElementById('kpi-bulletins').textContent = data.bulletins_generes;
    }

    // --- Graphique paiements (ligne) ---
    async function chargerGraphiquePaiements() {
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=graphique_paiements');
        const data = await res.json();
        if (!data.success) return;
        const cles = Object.keys(data.paiements);
        new Chart(document.getElementById('chart-paiements'), {
            type: 'line',
            data: {
                labels: cles.map(formaterMoisLabel),
                datasets: [{
                    label: 'Recettes (FCFA)',
                    data: cles.map(c => data.paiements[c]),
                    borderColor: COULEUR_PRIMAIRE,
                    backgroundColor: 'rgba(108,79,224,0.12)',
                    fill: true, tension: 0.3, pointRadius: 3,
                }],
            },
            options: {
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, grid: { color: COULEUR_GRILLE } }, x: { grid: { display: false } } },
            },
        });
    }

    // --- Graphique répartition sexe (doughnut) ---
    async function chargerGraphiqueSexe() {
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=repartition_sexe');
        const data = await res.json();
        if (!data.success) return;
        new Chart(document.getElementById('chart-sexe'), {
            type: 'doughnut',
            data: {
                labels: ['Garçons', 'Filles'],
                datasets: [{ data: [data.garcons, data.filles], backgroundColor: [COULEUR_PRIMAIRE, COULEUR_PRIMAIRE_CLAIRE] }],
            },
            options: { plugins: { legend: { position: 'bottom' } } },
        });
    }

    // --- Graphique effectifs (barres) ---
    async function chargerGraphiqueEffectifs() {
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=graphique_effectifs');
        const data = await res.json();
        if (!data.success) return;
        const cles = Object.keys(data.effectifs);
        new Chart(document.getElementById('chart-effectifs'), {
            type: 'bar',
            data: {
                labels: cles.map(formaterMoisLabel),
                datasets: [{ label: 'Nouvelles inscriptions', data: cles.map(c => data.effectifs[c]), backgroundColor: COULEUR_PROFOND, borderRadius: 4 }],
            },
            options: {
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: COULEUR_GRILLE } }, x: { grid: { display: false } } },
            },
        });
    }

    // --- Graphique résultats (moyenne générale par semestre) ---
    async function chargerGraphiqueResultats() {
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=graphique_resultats');
        const data = await res.json();
        if (!data.success) return;

        if (data.resultats.length === 0) {
            document.getElementById('note-resultats').textContent = 'Aucun bulletin calculé pour le moment.';
            return;
        }
        document.getElementById('note-resultats').textContent = 'Ligne de passage indicative : 10/20.';

        new Chart(document.getElementById('chart-resultats'), {
            type: 'line',
            data: {
                labels: data.resultats.map(r => r.periode),
                datasets: [{
                    label: 'Moyenne générale établissement',
                    data: data.resultats.map(r => r.moyenne),
                    borderColor: COULEUR_SUCCES,
                    backgroundColor: 'rgba(47,174,108,0.12)',
                    fill: true, tension: 0.2, pointRadius: 4,
                }],
            },
            options: {
                plugins: { legend: { display: false } },
                scales: { y: { min: 0, max: 20, grid: { color: COULEUR_GRILLE } }, x: { grid: { display: false } } },
            },
        });
    }

    // --- Taux de réussite par classe ---
    async function chargerTauxReussite() {
        const tbody = document.getElementById('tbody-reussite');
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=taux_reussite_classes');
        const data = await res.json();

        if (!data.success || data.classes.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Aucun bulletin calculé pour le moment.</td></tr>';
            return;
        }
        document.getElementById('periode-reussite').textContent = `— ${data.periode}`;

        tbody.innerHTML = data.classes.map(c => {
            const couleur = c.taux >= 70 ? 'badge-success' : c.taux >= 40 ? 'badge-warning' : 'badge-danger';
            return `
                <tr>
                    <td>${c.niveau} — ${c.classe}</td>
                    <td>${c.total}</td>
                    <td>${c.reussite}</td>
                    <td><span class="badge ${couleur}">${c.taux}%</span></td>
                </tr>
            `;
        }).join('');
    }

    // --- Activité récente ---
    const labelType = {
        inscription: '🎓', paiement: '💰', absence: '📅', bulletin: '📄', note: '📝', message: '✉️', discipline: '⚖️', autre: '•',
    };

    function tempsEcoule(dateStr) {
        const diffMs = Date.now() - new Date(dateStr.replace(' ', 'T')).getTime();
        const min = Math.floor(diffMs / 60000);
        if (min < 1) return 'à l\'instant';
        if (min < 60) return `il y a ${min} min`;
        const h = Math.floor(min / 60);
        if (h < 24) return `il y a ${h} h`;
        return `il y a ${Math.floor(h / 24)} j`;
    }

    async function chargerActivite() {
        const conteneur = document.getElementById('liste-activite');
        const res = await fetch('/psi-admin/api/dashboard_api.php?action=activite_recente');
        const data = await res.json();

        if (!data.success || data.activites.length === 0) {
            conteneur.innerHTML = '<p class="text-muted">Aucune activité récente.</p>';
            return;
        }

        conteneur.innerHTML = data.activites.map(a => `
            <div style="display:flex;gap:10px;padding:9px 0;border-bottom:1px solid var(--color-border);">
                <div style="font-size:18px;">${labelType[a.type] || '•'}</div>
                <div style="flex:1;">
                    <div style="font-size:14px;">${a.description}</div>
                    <div class="text-muted" style="font-size:12px;">${tempsEcoule(a.created_at)}${a.user_prenom ? ' • ' + a.user_prenom + ' ' + a.user_nom : ''}</div>
                </div>
            </div>
        `).join('');
    }

    chargerCartes();
    chargerGraphiquePaiements();
    chargerGraphiqueSexe();
    chargerGraphiqueEffectifs();
    chargerGraphiqueResultats();
    chargerTauxReussite();
    chargerActivite();

    // Rafraîchissement léger de l'activité et des cartes toutes les 30s (semi temps réel)
    setInterval(() => { chargerCartes(); chargerActivite(); }, 30000);
})();
