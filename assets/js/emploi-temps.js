(function () {
    // Créneaux horaires standards (modifiable ici si l'établissement a une grille différente).
    // Les lignes "pause" ne sont pas cliquables.
    const CRENEAUX_STANDARD = [
        { debut: '07:30', fin: '08:25' },
        { debut: '08:25', fin: '09:20' },
        { debut: '09:20', fin: '10:15' },
        { pause: 'Pause (10h15 – 10h30)' },
        { debut: '10:30', fin: '11:25' },
        { debut: '11:25', fin: '12:20' },
        { pause: 'Pause déjeuner (12h20 – 13h30)' },
        { debut: '13:30', fin: '14:25' },
        { debut: '14:25', fin: '15:20' },
        { debut: '15:20', fin: '16:15' },
    ];

    const scriptTag = document.currentScript;
    const mode = scriptTag && scriptTag.dataset.mode === 'planning-enseignant' ? 'planning' : 'edition';

    function hhmm(t) { return (t || '').substring(0, 5); }

    function tintClasse(matiereId) {
        return 'tt-tint-' + ((matiereId % 6) + 1);
    }

    function construireLignes(creneaux) {
        // Fusionne les créneaux standards avec d'éventuels horaires personnalisés non prévus.
        const debutsConnus = new Set(CRENEAUX_STANDARD.filter(c => c.debut).map(c => c.debut));
        const lignes = [...CRENEAUX_STANDARD];
        creneaux.forEach(c => {
            const d = hhmm(c.heure_debut);
            if (!debutsConnus.has(d)) {
                lignes.push({ debut: d, fin: hhmm(c.heure_fin) });
                debutsConnus.add(d);
            }
        });
        return lignes.filter(l => l.pause || l.debut).sort((a, b) => {
            const ka = a.debut || '00:00';
            const kb = b.debut || '00:00';
            return ka.localeCompare(kb);
        });
    }

    function celluleContenu(creneau) {
        if (!creneau) return '';
        return `<div class="tt-matiere">${creneau.matiere}</div>
                <div class="tt-enseignant">${creneau.enseignant || 'Non assigné'}</div>
                ${creneau.salle ? `<div class="tt-salle">📍 ${creneau.salle}</div>` : ''}`;
    }

    function rendreGrille(conteneurId, creneaux, jours, options) {
        const conteneur = document.getElementById(conteneurId);
        if (!conteneur) return;
        const lignes = construireLignes(creneaux);
        const joursIds = Object.keys(jours);

        let html = '<table class="timetable"><thead><tr><th></th>';
        joursIds.forEach(j => html += `<th>${jours[j]}</th>`);
        html += '</tr></thead><tbody>';

        lignes.forEach(ligne => {
            if (ligne.pause) {
                html += `<tr><td class="tt-heure"></td><td colspan="${joursIds.length}" class="tt-pause">${ligne.pause}</td></tr>`;
                return;
            }
            html += `<tr><td class="tt-heure">${ligne.debut}<br>${ligne.fin}</td>`;
            joursIds.forEach(j => {
                const creneau = creneaux.find(c => String(c.jour_semaine) === j && hhmm(c.heure_debut) === ligne.debut);
                if (creneau) {
                    html += `<td><div class="tt-cell tt-cell-lecture ${tintClasse(creneau.matiere_id || creneau.id)}"
                                ${options.editable ? `data-id="${creneau.id}" onclick="ouvrirModaleCreneau(this)"` : ''}>
                                ${celluleContenu(creneau)}
                            </div></td>`;
                } else if (options.editable) {
                    html += `<td><div class="tt-cell" data-jour="${j}" data-debut="${ligne.debut}" data-fin="${ligne.fin}"
                                onclick="ouvrirModaleVide(this)"></div></td>`;
                } else {
                    html += '<td></td>';
                }
            });
            html += '</tr>';
        });

        html += '</tbody></table>';
        conteneur.innerHTML = html;
    }

    // ===================================================================
    // MODE PLANNING ENSEIGNANT (lecture seule)
    // ===================================================================
    if (mode === 'planning') {
        async function chargerPlanning() {
            const res = await fetch(`/psi-admin/api/emploi_temps_api.php?action=creneaux_enseignant&enseignant_id=${ENSEIGNANT_ID}`);
            const data = await res.json();
            if (!data.success) {
                document.getElementById('grille-planning-enseignant').innerHTML =
                    `<p class="alert alert-danger">${data.message}</p>`;
                return;
            }
            document.getElementById('total-heures').textContent = data.total_heures + ' h';
            if (data.creneaux.length === 0) {
                document.getElementById('grille-planning-enseignant').innerHTML =
                    '<p class="text-muted">Aucun créneau enregistré pour cet enseignant.</p>';
                return;
            }
            rendreGrille('grille-planning-enseignant', data.creneaux, data.jours, { editable: false });
        }
        chargerPlanning();
        return;
    }

    // ===================================================================
    // MODE ÉDITION (grille par classe, direction/secrétariat)
    // ===================================================================
    const selectClasse = document.getElementById('select-classe');
    const carteGrille = document.getElementById('carte-grille');
    const titreGrille = document.getElementById('titre-grille');
    const modale = document.getElementById('modale-creneau');
    const form = document.getElementById('form-creneau');
    const erreurBox = document.getElementById('creneau-erreur');
    let classeIdCourante = null;
    let creneauxCourants = [];
    let joursCourants = {};

    async function chargerClasses() {
        const res = await fetch('/psi-admin/api/classes_api.php?action=lister');
        const data = await res.json();
        if (!data.success) return;
        selectClasse.innerHTML = '<option value="">— Sélectionner une classe —</option>' +
            data.classes.map(c => `<option value="${c.id}">${c.niveau} — ${c.nom}</option>`).join('');
    }

    async function chargerGrille(classeId) {
        classeIdCourante = classeId;
        const res = await fetch(`/psi-admin/api/emploi_temps_api.php?action=creneaux_lister&classe_id=${classeId}`);
        const data = await res.json();
        if (!data.success) {
            alert(data.message);
            return;
        }
        creneauxCourants = data.creneaux;
        joursCourants = data.jours;
        titreGrille.textContent = 'Grille hebdomadaire — ' + selectClasse.selectedOptions[0].textContent;
        carteGrille.style.display = 'block';
        rendreGrille('grille-emploi-temps', creneauxCourants, joursCourants, { editable: true });
    }

    async function chargerMatieresDisponibles(matiereEnseignantSelectionne) {
        const selectMatiere = document.getElementById('creneau-matiere');
        const res = await fetch(`/psi-admin/api/emploi_temps_api.php?action=matieres_disponibles&classe_id=${classeIdCourante}`);
        const data = await res.json();
        if (!data.success || data.matieres.length === 0) {
            selectMatiere.innerHTML = '<option value="">Aucune matière affectée à cette classe</option>';
            return;
        }
        selectMatiere.innerHTML = data.matieres.map(m =>
            `<option value="${m.matiere_id}|${m.enseignant_id || ''}">${m.matiere}${m.enseignant ? ' — ' + m.enseignant : ' (aucun enseignant assigné)'}</option>`
        ).join('');
        if (matiereEnseignantSelectionne) selectMatiere.value = matiereEnseignantSelectionne;
    }

    window.ouvrirModaleVide = async function (cellule) {
        document.getElementById('modale-titre').textContent = 'Ajouter un créneau';
        document.getElementById('creneau-id').value = '';
        document.getElementById('creneau-jour').value = cellule.dataset.jour;
        document.getElementById('creneau-debut').value = cellule.dataset.debut;
        document.getElementById('creneau-fin').value = cellule.dataset.fin;
        document.getElementById('creneau-salle').value = '';
        document.getElementById('btn-supprimer-creneau').style.display = 'none';
        erreurBox.style.display = 'none';
        await chargerMatieresDisponibles(null);
        modale.style.display = 'flex';
    };

    window.ouvrirModaleCreneau = async function (cellule) {
        const id = cellule.dataset.id;
        const creneau = creneauxCourants.find(c => String(c.id) === id);
        if (!creneau) return;
        document.getElementById('modale-titre').textContent = 'Modifier le créneau';
        document.getElementById('creneau-id').value = id;
        document.getElementById('creneau-jour').value = creneau.jour_semaine;
        document.getElementById('creneau-debut').value = hhmm(creneau.heure_debut);
        document.getElementById('creneau-fin').value = hhmm(creneau.heure_fin);
        document.getElementById('creneau-salle').value = creneau.salle || '';
        document.getElementById('btn-supprimer-creneau').style.display = 'inline-flex';
        erreurBox.style.display = 'none';
        await chargerMatieresDisponibles(`${creneau.matiere_id}|${creneau.enseignant_id || ''}`);
        modale.style.display = 'flex';
    };

    document.getElementById('btn-ajouter-creneau').addEventListener('click', () => {
        window.ouvrirModaleVide({ dataset: { jour: '1', debut: '07:30', fin: '08:25' } });
    });
    document.getElementById('btn-annuler-creneau').addEventListener('click', () => modale.style.display = 'none');

    document.getElementById('btn-supprimer-creneau').addEventListener('click', async () => {
        const id = document.getElementById('creneau-id').value;
        if (!id || !confirm('Supprimer ce créneau ?')) return;
        const formData = new FormData();
        formData.append('action', 'supprimer');
        formData.append('id', id);
        formData.append('csrf_token', CSRF_TOKEN);
        const res = await fetch('/psi-admin/api/emploi_temps_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) {
            modale.style.display = 'none';
            chargerGrille(classeIdCourante);
        } else {
            alert(data.message);
        }
    });

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const [matiereId, enseignantId] = document.getElementById('creneau-matiere').value.split('|');
        if (!matiereId) {
            erreurBox.textContent = 'Veuillez sélectionner une matière.';
            erreurBox.style.display = 'block';
            return;
        }
        const id = document.getElementById('creneau-id').value;
        const formData = new FormData();
        formData.append('action', id ? 'modifier' : 'creer');
        if (id) formData.append('id', id);
        formData.append('classe_id', classeIdCourante);
        formData.append('matiere_id', matiereId);
        formData.append('enseignant_id', enseignantId || '');
        formData.append('jour_semaine', document.getElementById('creneau-jour').value);
        formData.append('heure_debut', document.getElementById('creneau-debut').value);
        formData.append('heure_fin', document.getElementById('creneau-fin').value);
        formData.append('salle', document.getElementById('creneau-salle').value);
        formData.append('csrf_token', CSRF_TOKEN);

        const res = await fetch('/psi-admin/api/emploi_temps_api.php', { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) {
            modale.style.display = 'none';
            chargerGrille(classeIdCourante);
        } else {
            erreurBox.textContent = data.message;
            erreurBox.style.display = 'block';
        }
    });

    selectClasse.addEventListener('change', () => {
        if (selectClasse.value) chargerGrille(selectClasse.value);
        else carteGrille.style.display = 'none';
    });

    chargerClasses();
})();
