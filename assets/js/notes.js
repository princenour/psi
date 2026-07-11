(function () {
    const selectClasse = document.getElementById('select-classe');
    const selectMatiere = document.getElementById('select-matiere');
    const selectPeriode = document.getElementById('select-periode');
    const carteSaisie = document.getElementById('carte-saisie');
    const tbody = document.getElementById('tbody-notes');
    const titreContexte = document.getElementById('titre-contexte');
    const coefAffiche = document.getElementById('coef-affiche');
    const btnCalculer = document.getElementById('btn-calculer');
    const alertNotes = document.getElementById('alert-notes');

    let coefficientCourant = 1;

    async function chargerMatieres(classeId, matiereAPreselectionner) {
        selectMatiere.innerHTML = '<option value="">Chargement...</option>';
        selectMatiere.disabled = true;
        carteSaisie.style.display = 'none';
        if (!classeId) return;

        const res = await fetch(`/psi-admin/api/notes_api.php?action=matieres_de_classe&classe_id=${classeId}`);
        const data = await res.json();
        if (data.matieres.length === 0) {
            selectMatiere.innerHTML = '<option value="">Aucune matière affectée à cette classe</option>';
            return;
        }
        selectMatiere.innerHTML = '<option value="">— Choisir —</option>' +
            data.matieres.map(m => `<option value="${m.id}" data-coef="${m.coefficient}">${m.nom} (coef. ${m.coefficient})</option>`).join('');
        selectMatiere.disabled = false;

        if (matiereAPreselectionner && data.matieres.some(m => String(m.id) === String(matiereAPreselectionner))) {
            selectMatiere.value = matiereAPreselectionner;
            chargerNotes();
        }
    }

    selectClasse.addEventListener('change', function () {
        chargerMatieres(selectClasse.value, null);
    });

    // Raccourci "Saisir les notes" depuis le tableau de bord enseignant :
    // /psi-admin/pages/notes/saisie.php?classe_id=X&matiere_id=Y — pré-filtre la sélection.
    (function preselectionnerDepuisUrl() {
        const params = new URLSearchParams(window.location.search);
        const classeId = params.get('classe_id');
        const matiereId = params.get('matiere_id');
        if (!classeId) return;
        if ([...selectClasse.options].some(o => o.value === classeId)) {
            selectClasse.value = classeId;
            chargerMatieres(classeId, matiereId);
        }
    })();

    async function chargerNotes() {
        const classeId = selectClasse.value;
        const matiereId = selectMatiere.value;
        const periodeId = selectPeriode.value;
        if (!classeId || !matiereId || !periodeId) {
            carteSaisie.style.display = 'none';
            return;
        }

        carteSaisie.style.display = 'block';
        const nomMatiere = selectMatiere.options[selectMatiere.selectedIndex].text;
        const nomClasse = selectClasse.options[selectClasse.selectedIndex].text;
        const nomPeriode = selectPeriode.options[selectPeriode.selectedIndex].text;
        titreContexte.textContent = `${nomClasse} — ${nomMatiere} — ${nomPeriode}`;

        tbody.innerHTML = '<tr><td colspan="8" class="text-muted">Chargement...</td></tr>';
        alertNotes.innerHTML = '';

        const res = await fetch(`/psi-admin/api/notes_api.php?action=lister&classe_id=${classeId}&matiere_id=${matiereId}&periode_id=${periodeId}`);
        const data = await res.json();

        if (!data.success) {
            tbody.innerHTML = `<tr><td colspan="8" class="alert alert-danger">${data.message}</td></tr>`;
            return;
        }

        coefficientCourant = data.coefficient;
        coefAffiche.textContent = coefficientCourant;

        if (data.eleves.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-muted">Aucun élève inscrit dans cette classe.</td></tr>';
            return;
        }

        tbody.innerHTML = data.eleves.map(el => `
            <tr data-eleve-id="${el.eleve_id}">
                <td>${el.prenom} ${el.nom}</td>
                <td><input type="number" class="input-note" data-type="interrogation" min="0" max="20" step="0.25" value="${el.interrogation ?? ''}"></td>
                <td><input type="number" class="input-note" data-type="devoir" min="0" max="20" step="0.25" value="${el.devoir ?? ''}"></td>
                <td><input type="number" class="input-note" data-type="composition" min="0" max="20" step="0.25" value="${el.composition ?? ''}"></td>
                <td class="cell-moyenne-classe">${el.moyenne_classe ?? '—'}</td>
                <td class="cell-moyenne"><strong>${el.moyenne ?? '—'}</strong></td>
                <td class="cell-rang">${el.rang ?? '—'}</td>
                <td class="cell-appreciation">${el.appreciation ?? '—'}</td>
            </tr>
        `).join('');
    }

    btnCalculer.addEventListener('click', async function () {
        const classeId = selectClasse.value;
        const matiereId = selectMatiere.value;
        const periodeId = selectPeriode.value;

        const notes = Array.from(tbody.querySelectorAll('tr')).map(tr => {
            const eleveId = tr.dataset.eleveId;
            const get = (type) => {
                const input = tr.querySelector(`input[data-type="${type}"]`);
                return input && input.value !== '' ? input.value : null;
            };
            return {
                eleve_id: eleveId,
                interrogation: get('interrogation'),
                devoir: get('devoir'),
                composition: get('composition'),
            };
        });

        btnCalculer.disabled = true;
        btnCalculer.textContent = 'Calcul en cours...';

        const formData = new FormData();
        formData.append('action', 'enregistrer');
        formData.append('classe_id', classeId);
        formData.append('matiere_id', matiereId);
        formData.append('periode_id', periodeId);
        formData.append('notes', JSON.stringify(notes));
        formData.append('csrf_token', CSRF_TOKEN);

        try {
            const res = await fetch('/psi-admin/api/notes_api.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success) {
                alertNotes.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                // Met à jour l'affichage des colonnes calculées sans recharger toute la page
                const parEleve = {};
                data.resultats.forEach(r => parEleve[r.eleve_id] = r);
                tbody.querySelectorAll('tr').forEach(tr => {
                    const r = parEleve[tr.dataset.eleveId];
                    if (!r) return;
                    tr.querySelector('.cell-moyenne-classe').textContent = r.moyenne_classe ?? '—';
                    tr.querySelector('.cell-moyenne').innerHTML = `<strong>${r.moyenne ?? '—'}</strong>`;
                    tr.querySelector('.cell-rang').textContent = r.rang ?? '—';
                });
                chargerNotes(); // recharge complète pour récupérer les appréciations automatiques à jour
            } else {
                alertNotes.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
            }
        } catch (err) {
            alertNotes.innerHTML = '<div class="alert alert-danger">Erreur réseau, veuillez réessayer.</div>';
        }

        btnCalculer.disabled = false;
        btnCalculer.textContent = 'Enregistrer & calculer les moyennes';
    });

    selectMatiere.addEventListener('change', chargerNotes);
    selectPeriode.addEventListener('change', chargerNotes);
})();
