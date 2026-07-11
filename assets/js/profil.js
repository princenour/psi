(function () {
    const conteneur = document.getElementById('contenu-tab');
    const tabs = document.querySelectorAll('.tab-profil');
    const badgeStatut = document.getElementById('badge-statut');

    const labelStatut = {
        actif: '<span class="badge badge-success">Actif</span>',
        transfere: '<span class="badge badge-warning">Transféré</span>',
        exclu: '<span class="badge badge-danger">Exclu</span>',
        diplome: '<span class="badge badge-neutral">Diplômé</span>',
        abandon: '<span class="badge badge-danger">Abandon</span>',
    };

    async function appelApi(action) {
        const res = await fetch(`/psi-admin/api/profil_api.php?action=${action}&eleve_id=${ELEVE_ID}`);
        return res.json();
    }

    // --- Onglet Informations personnelles ---
    async function afficherInfos() {
        const data = await appelApi('infos');
        if (!data.success) { conteneur.innerHTML = `<p class="alert alert-danger">${data.message}</p>`; return; }
        const e = data.eleve;
        badgeStatut.innerHTML = labelStatut[e.statut] || e.statut;

        conteneur.innerHTML = `
            <div class="form-row">
                <div>
                    <p><strong>Sexe :</strong> ${e.sexe === 'M' ? 'Masculin' : 'Féminin'}</p>
                    <p><strong>Date de naissance :</strong> ${e.date_naissance ? new Date(e.date_naissance).toLocaleDateString('fr-FR') : '—'} ${e.age ? `(${e.age} ans)` : ''}</p>
                    <p><strong>Lieu de naissance :</strong> ${e.lieu_naissance || '—'}</p>
                </div>
                <div>
                    <p><strong>Adresse :</strong> ${e.adresse || '—'}</p>
                    <p><strong>Téléphone :</strong> ${e.telephone || '—'}</p>
                    <p><strong>Classe actuelle :</strong> ${e.niveau ? e.niveau + ' — ' + e.classe_nom : '—'}</p>
                </div>
            </div>
        `;
    }

    // --- Onglet Scolarité ---
    async function afficherScolarite() {
        const data = await appelApi('scolarite');
        if (!data.success || data.historique.length === 0) {
            conteneur.innerHTML = '<p class="text-muted">Aucun historique scolaire.</p>';
            return;
        }
        conteneur.innerHTML = `
            <table class="mini-table">
                <thead><tr><th>Année scolaire</th><th>Classe</th><th>Date d'inscription</th><th>Statut</th></tr></thead>
                <tbody>
                    ${data.historique.map(h => `
                        <tr>
                            <td>${h.annee}</td>
                            <td>${h.niveau} — ${h.classe_nom}</td>
                            <td>${new Date(h.date_inscription).toLocaleDateString('fr-FR')}</td>
                            <td>${h.statut}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    }

    // --- Onglet Résultats ---
    async function afficherResultats() {
        const data = await appelApi('resultats');
        if (!data.success || Object.keys(data.par_periode).length === 0) {
            conteneur.innerHTML = '<p class="text-muted">Aucune note saisie pour le moment.</p>';
            return;
        }

        let html = '';
        for (const [periode, lignes] of Object.entries(data.par_periode)) {
            const general = data.generaux.find(g => g.periode === periode);
            html += `<h2 style="font-size:15px;margin-top:20px;">${periode}${general ? ` — Moyenne générale : <strong>${general.moyenne_generale}/20</strong> (Rang ${general.rang_general}/${general.effectif_classe})` : ''}</h2>`;
            html += `<table class="mini-table">
                <thead><tr><th>Matière</th><th>Coef</th><th>Moy. classe</th><th>Composition</th><th>Moy./20</th><th>Rang</th><th>Appréciation</th></tr></thead>
                <tbody>
                    ${lignes.map(l => `
                        <tr>
                            <td>${l.matiere}</td><td>${l.coefficient}</td><td>${l.moyenne_classe ?? '—'}</td>
                            <td>${l.composition ?? '—'}</td><td><strong>${l.moyenne}</strong></td>
                            <td>${l.rang ?? '—'}</td><td>${l.appreciation || '—'}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>`;
        }
        conteneur.innerHTML = html;
    }

    // --- Onglet Bulletins ---
    async function afficherBulletins() {
        const data = await appelApi('bulletins');
        if (!data.success || data.bulletins.length === 0) {
            conteneur.innerHTML = '<p class="text-muted">Aucun bulletin généré pour le moment.</p>';
            return;
        }
        conteneur.innerHTML = `
            <table class="mini-table">
                <thead><tr><th>Période</th><th>Moyenne générale</th><th>Rang</th><th>Mention</th><th></th></tr></thead>
                <tbody>
                    ${data.bulletins.map(b => `
                        <tr>
                            <td>${b.periode}</td>
                            <td><strong>${b.moyenne_generale}/20</strong></td>
                            <td>${b.rang_general}/${b.effectif_classe}</td>
                            <td>${b.mention || '—'}</td>
                            <td style="text-align:right;"><a class="btn btn-primary btn-sm" target="_blank" href="/psi-admin/pages/bulletins/pdf.php?eleve_id=${ELEVE_ID}&periode_id=${b.periode_id}">Voir le PDF</a></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    }

    // --- Onglet Absences ---
    async function afficherAbsences() {
        const data = await appelApi('absences');
        if (!data.success) { conteneur.innerHTML = '<p class="alert alert-danger">Erreur de chargement.</p>'; return; }

        let html = `<p><span class="badge badge-success">${data.total_justifiees} justifiée(s)</span> &nbsp; <span class="badge badge-danger">${data.total_non_justifiees} non justifiée(s)</span></p>`;

        if (data.absences.length === 0) {
            html += '<p class="text-muted">Aucune absence enregistrée.</p>';
        } else {
            html += `<table class="mini-table">
                <thead><tr><th>Date</th><th>Classe</th><th>Statut</th><th>Motif</th></tr></thead>
                <tbody>
                    ${data.absences.map(a => `
                        <tr>
                            <td>${new Date(a.date_absence).toLocaleDateString('fr-FR')}</td>
                            <td>${a.classe_nom}</td>
                            <td>${a.justifiee == 1 ? '<span class="badge badge-success">Justifiée</span>' : '<span class="badge badge-danger">Non justifiée</span>'}</td>
                            <td>${a.motif || '—'}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>`;
        }
        conteneur.innerHTML = html;
    }

    // --- Onglet Discipline ---
    const labelTypeDiscipline = {
        observation: { texte: 'Observation', badge: 'badge-neutral' },
        avertissement: { texte: 'Avertissement', badge: 'badge-warning' },
        blame: { texte: 'Blâme', badge: 'badge-warning' },
        sanction: { texte: 'Sanction', badge: 'badge-danger' },
        felicitation: { texte: 'Félicitation', badge: 'badge-success' },
    };
    const labelGravite = { mineure: 'Mineure', moyenne: 'Moyenne', grave: 'Grave' };

    async function afficherDiscipline() {
        const data = await appelApi('discipline');
        if (!data.success) {
            conteneur.innerHTML = `<p class="alert alert-danger">${data.message}</p>`;
            return;
        }

        const c = data.compteurs;
        let html = `
            <div class="kpi-grid" style="grid-template-columns:repeat(5,1fr);">
                <div class="kpi-card"><div class="kpi-label">Observations</div><div class="kpi-value">${c.observation}</div></div>
                <div class="kpi-card"><div class="kpi-label">Avertissements</div><div class="kpi-value">${c.avertissement}</div></div>
                <div class="kpi-card"><div class="kpi-label">Blâmes</div><div class="kpi-value">${c.blame}</div></div>
                <div class="kpi-card"><div class="kpi-label">Sanctions</div><div class="kpi-value">${c.sanction}</div></div>
                <div class="kpi-card"><div class="kpi-label">Félicitations</div><div class="kpi-value">${c.felicitation}</div></div>
            </div>
        `;

        if (!data.classe_id) {
            html += '<p class="text-muted mt-16">Élève sans inscription active : impossible d\'ajouter un événement disciplinaire.</p>';
        } else {
            html += `
                <h2 style="font-size:15px;margin-top:20px;">Ajouter un événement</h2>
                <div id="alert-discipline"></div>
                <form id="form-discipline" class="form-row" style="grid-template-columns:1fr 1fr 1fr;align-items:end;">
                    <div class="form-group mb-0">
                        <label for="disc-type">Type *</label>
                        <select id="disc-type" name="type" required>
                            <option value="observation">Observation</option>
                            <option value="avertissement">Avertissement</option>
                            <option value="blame">Blâme</option>
                            <option value="sanction">Sanction</option>
                            <option value="felicitation">Félicitation</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="disc-gravite">Gravité</label>
                        <select id="disc-gravite" name="gravite">
                            <option value="">—</option>
                            <option value="mineure">Mineure</option>
                            <option value="moyenne">Moyenne</option>
                            <option value="grave">Grave</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="disc-date">Date de l'incident *</label>
                        <input type="date" id="disc-date" name="date_incident" required value="${new Date().toISOString().slice(0, 10)}">
                    </div>
                    <div class="form-group mb-0" style="grid-column:span 3;">
                        <label for="disc-motif">Motif *</label>
                        <input type="text" id="disc-motif" name="motif" required placeholder="Ex: Bavardage répété en classe, tenue non conforme...">
                    </div>
                    <div class="form-group mb-0" style="grid-column:span 2;">
                        <label for="disc-mesure">Mesure prise (optionnel)</label>
                        <input type="text" id="disc-mesure" name="mesure_disciplinaire" placeholder="Ex: Retenue 2h, convocation des parents...">
                    </div>
                    <button type="submit" class="btn btn-primary" style="height:42px;">Enregistrer</button>
                    <div class="form-group mb-0" style="grid-column:1 / -1;">
                        <label for="disc-description">Description (optionnel)</label>
                        <textarea id="disc-description" name="description" rows="2"></textarea>
                    </div>
                </form>
            `;
        }

        html += '<h2 style="font-size:15px;margin-top:24px;">Historique</h2>';
        if (data.discipline.length === 0) {
            html += '<p class="text-muted">Aucun événement disciplinaire enregistré.</p>';
        } else {
            html += `<table class="mini-table">
                <thead><tr><th>Date</th><th>Type</th><th>Gravité</th><th>Motif</th><th>Mesure</th><th>Signalé par</th></tr></thead>
                <tbody>
                    ${data.discipline.map(d => {
                        const t = labelTypeDiscipline[d.type] || { texte: d.type, badge: 'badge-neutral' };
                        return `
                        <tr>
                            <td>${new Date(d.date_incident).toLocaleDateString('fr-FR')}</td>
                            <td><span class="badge ${t.badge}">${t.texte}</span></td>
                            <td>${d.gravite ? labelGravite[d.gravite] : '—'}</td>
                            <td>${d.motif}${d.description ? `<br><span class="text-muted" style="font-size:12px;">${d.description}</span>` : ''}</td>
                            <td>${d.mesure_disciplinaire || '—'}</td>
                            <td>${d.enseignant_nom ? `${d.enseignant_prenom} ${d.enseignant_nom}` : 'Direction/secrétariat'}</td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>`;
        }

        conteneur.innerHTML = html;

        const form = document.getElementById('form-discipline');
        if (form) {
            const selectType = document.getElementById('disc-type');
            const selectGravite = document.getElementById('disc-gravite');
            selectType.addEventListener('change', () => {
                const estFelicitation = selectType.value === 'felicitation';
                selectGravite.disabled = estFelicitation;
                if (estFelicitation) selectGravite.value = '';
            });

            form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const alertBox = document.getElementById('alert-discipline');
                const fd = new FormData(form);
                fd.append('action', 'creer');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('eleve_id', ELEVE_ID);
                fd.append('classe_id', data.classe_id);

                const res = await fetch('/psi-admin/api/discipline_api.php', { method: 'POST', body: fd });
                const resultat = await res.json();
                if (!resultat.success) {
                    alertBox.innerHTML = `<p class="alert alert-danger">${resultat.message}</p>`;
                    return;
                }
                afficherDiscipline();
            });
        }
    }

    // --- Onglet Infos parentales ---
    async function afficherParents() {
        const data = await appelApi('parents');
        if (!data.success) { conteneur.innerHTML = '<p class="alert alert-danger">Erreur de chargement.</p>'; return; }

        let html = `<h2 style="font-size:15px;">Contact déclaré à l'inscription</h2>
            <p><strong>Nom :</strong> ${data.declare.nom_parent || '—'}</p>
            <p><strong>Téléphone :</strong> ${data.declare.contact_parent || '—'}</p>`;

        if (data.comptes_lies.length > 0) {
            html += `<h2 style="font-size:15px;margin-top:20px;">Comptes parents liés (portail psi-parents)</h2>
                <table class="mini-table">
                    <thead><tr><th>Nom</th><th>Lien</th><th>Téléphone</th><th>Email</th></tr></thead>
                    <tbody>
                        ${data.comptes_lies.map(p => `
                            <tr><td>${p.prenom} ${p.nom}</td><td>${p.lien_parente}</td><td>${p.telephone}</td><td>${p.email || '—'}</td></tr>
                        `).join('')}
                    </tbody>
                </table>`;
        } else {
            html += '<p class="text-muted mt-16">Aucun compte parent lié pour le moment (portail psi-parents à venir).</p>';
        }
        conteneur.innerHTML = html;
    }

    // --- Onglet Situation financière ---
    async function afficherFinances() {
        const data = await appelApi('finances');
        if (!data.success) { conteneur.innerHTML = '<p class="alert alert-danger">Erreur de chargement.</p>'; return; }

        const couleurSolde = data.solde_restant > 0 ? 'badge-danger' : 'badge-success';

        let html = `
            <div class="kpi-grid" style="grid-template-columns:repeat(3,1fr);">
                <div class="kpi-card"><div class="kpi-label">Total dû</div><div class="kpi-value">${Number(data.total_du).toLocaleString('fr-FR')} FCFA</div></div>
                <div class="kpi-card"><div class="kpi-label">Total payé</div><div class="kpi-value">${Number(data.total_paye).toLocaleString('fr-FR')} FCFA</div></div>
                <div class="kpi-card"><div class="kpi-label">Solde restant</div><div class="kpi-value"><span class="badge ${couleurSolde}">${Number(data.solde_restant).toLocaleString('fr-FR')} FCFA</span></div></div>
            </div>
            <h2 style="font-size:15px;margin-top:16px;">Détail par tranche (${data.pourcentage_paye}% payé)</h2>
            <table class="mini-table">
                <thead><tr><th>Tranche</th><th>Montant dû</th><th>Payé</th><th>Solde</th></tr></thead>
                <tbody>
                    ${data.tranches.map(t => `
                        <tr>
                            <td>${t.tranche}</td>
                            <td>${Number(t.montant_du).toLocaleString('fr-FR')} FCFA</td>
                            <td>${Number(t.montant_paye).toLocaleString('fr-FR')} FCFA</td>
                            <td>${Number(t.solde).toLocaleString('fr-FR')} FCFA</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
            <h2 style="font-size:15px;margin-top:20px;">Historique des paiements</h2>
        `;

        if (data.paiements.length === 0) {
            html += '<p class="text-muted">Aucun paiement enregistré.</p>';
        } else {
            html += `<table class="mini-table">
                <thead><tr><th>Reçu</th><th>Tranche</th><th>Montant</th><th>Mode</th><th>Date</th><th></th></tr></thead>
                <tbody>
                    ${data.paiements.map(p => `
                        <tr>
                            <td>${p.numero_recu}</td><td>${p.tranche}</td>
                            <td>${Number(p.montant).toLocaleString('fr-FR')} FCFA</td>
                            <td>${p.mode_paiement}</td>
                            <td>${new Date(p.date_paiement).toLocaleDateString('fr-FR')}</td>
                            <td style="text-align:right;"><a class="btn btn-outline btn-sm" target="_blank" href="/psi-admin/pages/finances/recu.php?id=${p.id}">Reçu</a></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>`;
        }
        conteneur.innerHTML = html;
    }

    const rendus = {
        infos: afficherInfos, scolarite: afficherScolarite, resultats: afficherResultats,
        bulletins: afficherBulletins, absences: afficherAbsences, discipline: afficherDiscipline,
        parents: afficherParents, finances: afficherFinances,
    };

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            conteneur.innerHTML = '<p class="text-muted">Chargement...</p>';
            rendus[tab.dataset.tab]();
        });
    });

    afficherInfos();
})();
