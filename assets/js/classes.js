(function () {
    const tbody = document.getElementById('tbody-classes');

    async function charger() {
        tbody.innerHTML = '<tr><td colspan="5" class="text-muted">Chargement...</td></tr>';
        try {
            const res = await fetch('/psi-admin/api/classes_api.php?action=lister');
            const data = await res.json();
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="5" class="alert alert-danger">${data.message}</td></tr>`;
                return;
            }
            if (data.classes.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-muted">Aucune classe créée pour l\'année active.</td></tr>';
                return;
            }
            const peutGerer = USER_ROLE === 'direction' || USER_ROLE === 'secretariat';
            tbody.innerHTML = data.classes.map(c => `
                <tr>
                    <td>${c.niveau}</td>
                    <td><strong>${c.nom}</strong></td>
                    <td>${c.professeur_principal || '—'}</td>
                    <td>${c.effectif_actuel}${c.effectif_max ? ' / ' + c.effectif_max : ''}</td>
                    <td style="text-align:right;">
                        <a href="/psi-admin/pages/matieres/liste.php?classe_id=${c.id}" class="btn btn-outline btn-sm">Matières</a>
                        ${peutGerer ? `<a href="/psi-admin/pages/classes/modifier.php?id=${c.id}" class="btn btn-outline btn-sm">Modifier</a>` : ''}
                        ${USER_ROLE === 'direction' ? `<button class="btn btn-danger btn-sm" data-id="${c.id}" data-nom="${c.nom}" onclick="supprimerClasse(this)">Supprimer</button>` : ''}
                    </td>
                </tr>
            `).join('');
        } catch (err) {
            tbody.innerHTML = '<tr><td colspan="5" class="alert alert-danger">Erreur réseau.</td></tr>';
        }
    }

    window.supprimerClasse = async function (btn) {
        if (!confirm(`Supprimer la classe ${btn.dataset.nom} ?`)) return;
        const formData = new FormData();
        formData.append('action', 'supprimer');
        formData.append('id', btn.dataset.id);
        formData.append('csrf_token', CSRF_TOKEN);
        const res = await fetch('/psi-admin/api/classes_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) charger(); else alert(data.message);
    };

    charger();
})();
