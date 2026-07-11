(function () {
    const tbodyCatalogue = document.getElementById('tbody-catalogue');
    const tbodyAffectations = document.getElementById('tbody-affectations');
    const selectClasse = document.getElementById('select-classe');
    const formNouvelleMatiere = document.getElementById('form-nouvelle-matiere');
    const alertMatiere = document.getElementById('alert-matiere');

    const labelCategorie = { litteraire: 'Littéraire', scientifique: 'Scientifique', sportive: 'Sportive', autre: 'Autre' };
    let optionsCache = null;

    async function chargerCatalogue() {
        tbodyCatalogue.innerHTML = '<tr><td colspan="3" class="text-muted">Chargement...</td></tr>';
        const res = await fetch('/psi-admin/api/matieres_api.php?action=catalogue_lister');
        const data = await res.json();
        if (!data.success || data.matieres.length === 0) {
            tbodyCatalogue.innerHTML = '<tr><td colspan="3" class="text-muted">Aucune matière enregistrée.</td></tr>';
            return;
        }
        tbodyCatalogue.innerHTML = data.matieres.map(m => `
            <tr><td>${m.nom}</td><td>${m.code || '—'}</td><td><span class="badge badge-neutral">${labelCategorie[m.categorie]}</span></td></tr>
        `).join('');
        optionsCache = null; // invalider le cache des options d'affectation
    }

    formNouvelleMatiere.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertMatiere.innerHTML = '';
        const formData = new FormData(formNouvelleMatiere);
        formData.append('action', 'catalogue_creer');
        const res = await fetch('/psi-admin/api/matieres_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) {
            formNouvelleMatiere.reset();
            chargerCatalogue();
        } else {
            alertMatiere.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
        }
    });

    async function getOptions() {
        if (optionsCache) return optionsCache;
        const res = await fetch('/psi-admin/api/matieres_api.php?action=affectations_options');
        const data = await res.json();
        optionsCache = data;
        return data;
    }

    async function chargerAffectations() {
        const classeId = selectClasse.value;
        if (!classeId) return;
        tbodyAffectations.innerHTML = '<tr><td colspan="4" class="text-muted">Chargement...</td></tr>';

        const [resAff, options] = await Promise.all([
            fetch(`/psi-admin/api/matieres_api.php?action=affectations_lister&classe_id=${classeId}`).then(r => r.json()),
            getOptions(),
        ]);

        const optionsMatieres = options.matieres.map(m => `<option value="${m.id}">${m.nom}</option>`).join('');
        const optionsEnseignants = `<option value="">— Aucun —</option>` + options.enseignants.map(e => `<option value="${e.id}">${e.prenom} ${e.nom}</option>`).join('');

        let lignesExistantes = '';
        if (resAff.success && resAff.affectations.length > 0) {
            lignesExistantes = resAff.affectations.map(a => `
                <tr>
                    <td>${a.matiere}</td>
                    <td>${a.coefficient}</td>
                    <td>${a.enseignant || '—'}</td>
                    <td style="text-align:right;">
                        <button class="btn btn-danger btn-sm" data-id="${a.id}" onclick="retirerAffectation(this)">Retirer</button>
                    </td>
                </tr>
            `).join('');
        } else {
            lignesExistantes = '<tr><td colspan="4" class="text-muted">Aucune matière affectée à cette classe.</td></tr>';
        }

        const ligneAjout = `
            <tr>
                <td><select id="new-matiere">${optionsMatieres}</select></td>
                <td><input type="number" id="new-coef" step="0.5" min="0.5" value="1" style="width:80px;"></td>
                <td><select id="new-enseignant">${optionsEnseignants}</select></td>
                <td style="text-align:right;"><button class="btn btn-primary btn-sm" onclick="ajouterAffectation(${classeId})">Affecter</button></td>
            </tr>
        `;

        tbodyAffectations.innerHTML = lignesExistantes + ligneAjout;
    }

    window.ajouterAffectation = async function (classeId) {
        const matiereId = document.getElementById('new-matiere').value;
        const coef = document.getElementById('new-coef').value;
        const enseignantId = document.getElementById('new-enseignant').value;

        const formData = new FormData();
        formData.append('action', 'affecter');
        formData.append('classe_id', classeId);
        formData.append('matiere_id', matiereId);
        formData.append('coefficient', coef);
        formData.append('enseignant_id', enseignantId);
        formData.append('csrf_token', CSRF_TOKEN);

        const res = await fetch('/psi-admin/api/matieres_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) chargerAffectations(); else alert(data.message);
    };

    window.retirerAffectation = async function (btn) {
        if (!confirm('Retirer cette matière de la classe ?')) return;
        const formData = new FormData();
        formData.append('action', 'retirer');
        formData.append('id', btn.dataset.id);
        formData.append('csrf_token', CSRF_TOKEN);
        const res = await fetch('/psi-admin/api/matieres_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) chargerAffectations(); else alert(data.message);
    };

    selectClasse.addEventListener('change', chargerAffectations);

    chargerCatalogue();
    if (selectClasse.value) chargerAffectations();
})();
