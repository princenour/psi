(function () {
    const selectClasseForm = document.getElementById('classe_id');
    const selectEleve = document.getElementById('eleve_id');
    const form = document.getElementById('form-absence');
    const alertAbsence = document.getElementById('alert-absence');
    const filtreClasse = document.getElementById('filtre-classe');
    const tbody = document.getElementById('tbody-absences');

    selectClasseForm.addEventListener('change', async function () {
        const classeId = selectClasseForm.value;
        selectEleve.innerHTML = '<option value="">Chargement...</option>';
        selectEleve.disabled = true;
        if (!classeId) return;

        const res = await fetch(`/psi-admin/api/absences_api.php?action=eleves_de_classe&classe_id=${classeId}`);
        const data = await res.json();
        if (data.eleves.length === 0) {
            selectEleve.innerHTML = '<option value="">Aucun élève dans cette classe</option>';
            return;
        }
        selectEleve.innerHTML = '<option value="">— Choisir —</option>' +
            data.eleves.map(e => `<option value="${e.id}">${e.prenom} ${e.nom}</option>`).join('');
        selectEleve.disabled = false;
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertAbsence.innerHTML = '';
        const formData = new FormData(form);
        formData.append('action', 'creer');

        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;

        try {
            const res = await fetch('/psi-admin/api/absences_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                alertAbsence.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                chargerHistorique();
            } else {
                alertAbsence.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
            }
        } catch (err) {
            alertAbsence.innerHTML = '<div class="alert alert-danger">Erreur réseau.</div>';
        }
        btn.disabled = false;
    });

    async function chargerHistorique() {
        tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Chargement...</td></tr>';
        const classeId = filtreClasse.value;
        const res = await fetch(`/psi-admin/api/absences_api.php?action=lister${classeId ? '&classe_id=' + classeId : ''}`);
        const data = await res.json();

        if (!data.success || data.absences.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Aucune absence enregistrée.</td></tr>';
            return;
        }

        tbody.innerHTML = data.absences.map(a => `
            <tr>
                <td>${new Date(a.date_absence).toLocaleDateString('fr-FR')}</td>
                <td>${a.prenom} ${a.nom}</td>
                <td>${a.classe_nom}</td>
                <td>${a.justifiee == 1 ? '<span class="badge badge-success">Justifiée</span>' : '<span class="badge badge-danger">Non justifiée</span>'}</td>
                <td>${a.motif || '—'}</td>
                <td style="text-align:right;">
                    <button class="btn btn-danger btn-sm" data-id="${a.id}" onclick="supprimerAbsence(this)">Supprimer</button>
                </td>
            </tr>
        `).join('');
    }

    window.supprimerAbsence = async function (btn) {
        if (!confirm('Supprimer cette absence ?')) return;
        const formData = new FormData();
        formData.append('action', 'supprimer');
        formData.append('id', btn.dataset.id);
        formData.append('csrf_token', CSRF_TOKEN);
        const res = await fetch('/psi-admin/api/absences_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) chargerHistorique(); else alert(data.message);
    };

    filtreClasse.addEventListener('change', chargerHistorique);
    chargerHistorique();
})();
