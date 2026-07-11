(function () {
    const form = document.getElementById('form-tranche');
    const alertBox = document.getElementById('alert-tranche');
    const tbody = document.getElementById('tbody-tranches');

    async function charger() {
        tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Chargement...</td></tr>';
        const res = await fetch('/psi-admin/api/finances_api.php?action=tranches_lister');
        const data = await res.json();
        if (!data.success || data.tranches.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Aucune tranche créée.</td></tr>';
            return;
        }
        tbody.innerHTML = data.tranches.map(t => `
            <tr>
                <td>${t.nom}</td>
                <td>${t.niveau || 'Tous niveaux'}</td>
                <td>${Number(t.montant).toLocaleString('fr-FR')} FCFA</td>
                <td>${t.date_echeance ? new Date(t.date_echeance).toLocaleDateString('fr-FR') : '—'}</td>
            </tr>
        `).join('');
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertBox.innerHTML = '';
        const formData = new FormData(form);
        formData.append('action', 'tranches_creer');

        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;

        try {
            const res = await fetch('/psi-admin/api/finances_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                form.reset();
                charger();
            } else {
                alertBox.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
            }
        } catch (err) {
            alertBox.innerHTML = '<div class="alert alert-danger">Erreur réseau.</div>';
        }
        btn.disabled = false;
    });

    charger();
})();
