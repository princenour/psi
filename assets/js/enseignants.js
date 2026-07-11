(function () {
    const tbody = document.getElementById('tbody-enseignants');
    const inputRecherche = document.getElementById('recherche');
    let timer = null;

    const badgeStatut = (s) => `<span class="badge ${s === 'actif' ? 'badge-success' : 'badge-danger'}">${s}</span>`;

    async function chargerHeures(id) {
        try {
            const res = await fetch(`/psi-admin/api/emploi_temps_api.php?action=creneaux_enseignant&enseignant_id=${id}`);
            const data = await res.json();
            const cellule = document.getElementById(`heures-${id}`);
            if (cellule) cellule.textContent = data.success ? `${data.total_heures} h/sem.` : '—';
        } catch (err) {
            // silencieux : la charge horaire est une info secondaire, ne bloque pas l'affichage
        }
    }

    async function charger() {
        tbody.innerHTML = '<tr><td colspan="7" class="text-muted">Chargement...</td></tr>';
        const params = new URLSearchParams({ action: 'lister', q: inputRecherche.value.trim() });
        try {
            const res = await fetch(`/psi-admin/api/enseignants_api.php?${params}`);
            const data = await res.json();
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="7" class="alert alert-danger">${data.message}</td></tr>`;
                return;
            }
            if (data.enseignants.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-muted">Aucun enseignant trouvé.</td></tr>';
                return;
            }
            tbody.innerHTML = data.enseignants.map(en => `
                <tr>
                    <td>${en.matricule}</td>
                    <td>${en.prenom} ${en.nom}</td>
                    <td>${en.specialite || '—'}</td>
                    <td>${en.telephone || '—'}</td>
                    <td id="heures-${en.id}" class="text-muted">…</td>
                    <td>${badgeStatut(en.statut)}</td>
                    <td style="text-align:right;">
                        <a href="/psi-admin/pages/emploi_temps/planning_enseignant.php?id=${en.id}" class="btn btn-outline btn-sm">Planning</a>
                        ${USER_ROLE === 'direction' ? `
                            <a href="/psi-admin/pages/enseignants/modifier.php?id=${en.id}" class="btn btn-outline btn-sm">Modifier</a>
                            <button class="btn btn-danger btn-sm" data-id="${en.id}" data-nom="${en.prenom} ${en.nom}" onclick="supprimerEnseignant(this)">Supprimer</button>
                        ` : ''}
                    </td>
                </tr>
            `).join('');
            data.enseignants.forEach(en => chargerHeures(en.id));
        } catch (err) {
            tbody.innerHTML = '<tr><td colspan="7" class="alert alert-danger">Erreur réseau.</td></tr>';
        }
    }

    window.supprimerEnseignant = async function (btn) {
        if (!confirm(`Supprimer l'enseignant ${btn.dataset.nom} ?`)) return;
        const formData = new FormData();
        formData.append('action', 'supprimer');
        formData.append('id', btn.dataset.id);
        formData.append('csrf_token', CSRF_TOKEN);
        const res = await fetch('/psi-admin/api/enseignants_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) charger(); else alert(data.message);
    };

    inputRecherche.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(charger, 400); });
    charger();
})();
