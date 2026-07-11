(function () {
    const selectClasse = document.getElementById('select-classe');
    const selectPeriode = document.getElementById('select-periode');
    const btnCalculer = document.getElementById('btn-calculer');
    const alertBulletins = document.getElementById('alert-bulletins');
    const carteBulletins = document.getElementById('carte-bulletins');
    const tbody = document.getElementById('tbody-bulletins');
    const titreContexte = document.getElementById('titre-contexte');

    const modale = document.getElementById('modale-conseil');
    const formConseil = document.getElementById('form-conseil');

    const labelMention = {
        felicitations: 'Félicitations', encouragements: 'Encouragements',
        tableau_honneur: "Tableau d'honneur", avertissement: 'Avertissement', blame: 'Blâme',
    };

    async function chargerBulletins() {
        const classeId = selectClasse.value;
        const periodeId = selectPeriode.value;
        if (!classeId || !periodeId) { carteBulletins.style.display = 'none'; return; }

        carteBulletins.style.display = 'block';
        titreContexte.textContent = `${selectClasse.options[selectClasse.selectedIndex].text} — ${selectPeriode.options[selectPeriode.selectedIndex].text}`;
        tbody.innerHTML = '<tr><td colspan="8" class="text-muted">Chargement...</td></tr>';

        const res = await fetch(`/psi-admin/api/bulletins_api.php?action=lister&classe_id=${classeId}&periode_id=${periodeId}`);
        const data = await res.json();

        if (!data.success || data.bulletins.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-muted">Aucun bulletin calculé. Cliquez sur "Calculer les bulletins".</td></tr>';
            return;
        }

        tbody.innerHTML = data.bulletins.map(b => `
            <tr>
                <td>${b.rang_general}<span class="text-muted">/${b.effectif_classe}</span></td>
                <td>${b.prenom} ${b.nom}</td>
                <td><strong>${b.moyenne_generale}</strong></td>
                <td>${b.moyenne_litteraire ?? '—'}</td>
                <td>${b.moyenne_scientifique ?? '—'}</td>
                <td>${b.moyenne_sportive ?? '—'}</td>
                <td>${b.mention ? `<span class="badge badge-neutral">${labelMention[b.mention]}</span>` : '—'}</td>
                <td style="text-align:right;">
                    <button class="btn btn-outline btn-sm" onclick='ouvrirModaleConseil(${JSON.stringify(b)})'>Conseil</button>
                    <a class="btn btn-primary btn-sm" target="_blank" href="/psi-admin/pages/bulletins/pdf.php?eleve_id=${b.eleve_id}&periode_id=${periodeId}">PDF</a>
                </td>
            </tr>
        `).join('');
    }

    btnCalculer.addEventListener('click', async function () {
        const classeId = selectClasse.value;
        const periodeId = selectPeriode.value;
        if (!classeId || !periodeId) {
            alertBulletins.innerHTML = '<div class="alert alert-danger">Sélectionnez une classe et un semestre.</div>';
            return;
        }
        btnCalculer.disabled = true;
        btnCalculer.textContent = 'Calcul en cours...';
        alertBulletins.innerHTML = '';

        const formData = new FormData();
        formData.append('action', 'calculer');
        formData.append('classe_id', classeId);
        formData.append('periode_id', periodeId);
        formData.append('csrf_token', CSRF_TOKEN);

        try {
            const res = await fetch('/psi-admin/api/bulletins_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                alertBulletins.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                chargerBulletins();
            } else {
                alertBulletins.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
            }
        } catch (err) {
            alertBulletins.innerHTML = '<div class="alert alert-danger">Erreur réseau.</div>';
        }
        btnCalculer.disabled = false;
        btnCalculer.textContent = 'Calculer les bulletins';
    });

    window.ouvrirModaleConseil = function (bulletin) {
        document.getElementById('modale-titre').textContent = `Conseil de classe — ${bulletin.prenom} ${bulletin.nom}`;
        document.getElementById('modale-eleve-id').value = bulletin.eleve_id;
        document.getElementById('modale-periode-id').value = selectPeriode.value;
        document.getElementById('mention').value = bulletin.mention || '';
        document.getElementById('appreciation_conseil').value = bulletin.appreciation_conseil || '';
        document.getElementById('absences_justifiees').value = bulletin.absences_justifiees || 0;
        document.getElementById('absences_non_justifiees').value = bulletin.absences_non_justifiees || 0;
        document.getElementById('retards').value = bulletin.retards || 0;
        document.getElementById('expulsions').value = bulletin.expulsions || 0;
        modale.style.display = 'flex';
    };
    window.fermerModaleConseil = function () { modale.style.display = 'none'; };

    formConseil.addEventListener('submit', async function (e) {
        e.preventDefault();
        const formData = new FormData(formConseil);
        formData.append('action', 'maj_infos');
        const res = await fetch('/psi-admin/api/bulletins_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) {
            fermerModaleConseil();
            chargerBulletins();
        } else {
            alert(data.message);
        }
    });

    selectClasse.addEventListener('change', chargerBulletins);
    selectPeriode.addEventListener('change', chargerBulletins);
})();
