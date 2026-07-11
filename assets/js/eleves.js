/**
 * eleves.js — Gère la liste des élèves : recherche, filtre, pagination,
 * suppression, sans rechargement de page (fetch + JSON), sur le modèle
 * api_client.php / api.php de N-Food.
 */
(function () {
    const tbody = document.getElementById('tbody-eleves');
    const pagination = document.getElementById('pagination-eleves');
    const inputRecherche = document.getElementById('recherche');
    const selectStatut = document.getElementById('filtre-statut');

    let pageCourante = 1;
    let timerRecherche = null;
    let classeIdCourant = typeof CLASSE_ID_INITIAL !== 'undefined' ? CLASSE_ID_INITIAL : null;

    const badgeStatut = (statut) => {
        const map = {
            actif: 'badge-success',
            transfere: 'badge-warning',
            exclu: 'badge-danger',
            diplome: 'badge-neutral',
            abandon: 'badge-danger',
        };
        return `<span class="badge ${map[statut] || 'badge-neutral'}">${statut}</span>`;
    };

    async function chargerEleves(page = 1) {
        pageCourante = page;
        tbody.innerHTML = '<tr><td colspan="7" class="text-muted">Chargement...</td></tr>';

        const params = new URLSearchParams({
            action: 'lister',
            page: page,
            q: inputRecherche.value.trim(),
            statut: selectStatut.value,
        });
        if (classeIdCourant) params.append('classe_id', classeIdCourant);

        try {
            const res = await fetch(`/psi-admin/api/eleves_api.php?${params.toString()}`);
            const data = await res.json();

            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="7" class="alert alert-danger">${data.message}</td></tr>`;
                return;
            }

            if (data.eleves.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-muted">Aucun élève trouvé.</td></tr>';
                pagination.innerHTML = '';
                return;
            }

            tbody.innerHTML = data.eleves.map(el => `
                <tr>
                    <td>
                        ${el.photo_url
                            ? `<img src="${el.photo_url}" style="width:40px;height:40px;border-radius:8px;object-fit:cover;">`
                            : `<div style="width:40px;height:40px;border-radius:8px;background:var(--color-slate-light);display:flex;align-items:center;justify-content:center;font-weight:600;color:var(--color-primary-deep);">${(el.prenom[0]||'')}${(el.nom[0]||'')}</div>`
                        }
                    </td>
                    <td>${el.matricule}</td>
                    <td>${el.prenom} ${el.nom}</td>
                    <td>${el.sexe === 'M' ? 'Masculin' : 'Féminin'}</td>
                    <td>${el.contact_parent || '—'}</td>
                    <td>${badgeStatut(el.statut)}</td>
                    <td style="text-align:right;">
                        <a href="/psi-admin/pages/eleves/profil.php?id=${el.id}" class="btn btn-primary btn-sm">Profil</a>
                        <a href="/psi-admin/pages/eleves/modifier.php?id=${el.id}" class="btn btn-outline btn-sm">Modifier</a>
                        <button class="btn btn-danger btn-sm" data-id="${el.id}" data-nom="${el.prenom} ${el.nom}" onclick="supprimerEleve(this)">Supprimer</button>
                    </td>
                </tr>
            `).join('');

            renderPagination(data.page, data.total_pages, data.total);
        } catch (err) {
            tbody.innerHTML = '<tr><td colspan="7" class="alert alert-danger">Erreur réseau, veuillez réessayer.</td></tr>';
        }
    }

    function renderPagination(page, totalPages, total) {
        if (totalPages <= 1) {
            pagination.innerHTML = `${total} élève(s) au total.`;
            return;
        }
        let html = `${total} élève(s) — Page ${page}/${totalPages} &nbsp; `;
        if (page > 1) html += `<button class="btn btn-outline btn-sm" onclick="window.__psiChargerElevesPage(${page - 1})">← Précédent</button> `;
        if (page < totalPages) html += `<button class="btn btn-outline btn-sm" onclick="window.__psiChargerElevesPage(${page + 1})">Suivant →</button>`;
        pagination.innerHTML = html;
    }
    window.__psiChargerElevesPage = (p) => chargerEleves(p);

    window.supprimerEleve = async function (btn) {
        const id = btn.dataset.id;
        const nom = btn.dataset.nom;
        if (!confirm(`Confirmer la suppression de l'élève ${nom} ? Cette action est irréversible.`)) return;

        const formData = new FormData();
        formData.append('action', 'supprimer');
        formData.append('id', id);
        formData.append('csrf_token', CSRF_TOKEN);

        btn.disabled = true;
        btn.textContent = 'Suppression...';

        try {
            const res = await fetch('/psi-admin/api/eleves_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                chargerEleves(pageCourante);
            } else {
                alert(data.message);
                btn.disabled = false;
                btn.textContent = 'Supprimer';
            }
        } catch (err) {
            alert('Erreur réseau, veuillez réessayer.');
            btn.disabled = false;
            btn.textContent = 'Supprimer';
        }
    };

    inputRecherche.addEventListener('input', () => {
        clearTimeout(timerRecherche);
        timerRecherche = setTimeout(() => chargerEleves(1), 400);
    });
    selectStatut.addEventListener('change', () => chargerEleves(1));

    chargerEleves(1);
})();
