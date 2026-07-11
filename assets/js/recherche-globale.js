(function () {
    const input = document.getElementById('recherche-globale');
    const resultats = document.getElementById('recherche-globale-resultats');
    if (!input) return;

    let timer = null;

    input.addEventListener('input', function () {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) {
            resultats.style.display = 'none';
            return;
        }
        timer = setTimeout(() => rechercher(q), 300);
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#recherche-globale-conteneur')) {
            resultats.style.display = 'none';
        }
    });

    async function rechercher(q) {
        try {
            const res = await fetch(`/psi-admin/api/recherche_api.php?q=${encodeURIComponent(q)}`);
            const data = await res.json();
            if (!data.success) return;

            const total = data.eleves.length + data.classes.length + data.enseignants.length;
            if (total === 0) {
                resultats.innerHTML = '<div style="padding:14px;color:var(--color-slate);font-size:13px;">Aucun résultat.</div>';
                resultats.style.display = 'block';
                return;
            }

            let html = '';

            if (data.eleves.length > 0) {
                html += '<div style="padding:8px 14px 4px;font-size:11px;text-transform:uppercase;color:var(--color-slate);font-weight:700;">Élèves</div>';
                html += data.eleves.map(el => `
                    <a href="/psi-admin/pages/eleves/profil.php?id=${el.id}" style="display:flex;align-items:center;gap:10px;padding:8px 14px;color:var(--color-dark);">
                        ${el.photo_url ? `<img src="${el.photo_url}" style="width:28px;height:28px;border-radius:6px;object-fit:cover;">` : `<div style="width:28px;height:28px;border-radius:6px;background:var(--color-slate-light);"></div>`}
                        <div>
                            <div style="font-size:13px;font-weight:600;">${el.prenom} ${el.nom}</div>
                            <div style="font-size:11px;color:var(--color-slate);">${el.matricule}${el.classe_nom ? ' • ' + el.classe_nom : ''}</div>
                        </div>
                    </a>
                `).join('');
            }

            if (data.classes.length > 0) {
                html += '<div style="padding:8px 14px 4px;font-size:11px;text-transform:uppercase;color:var(--color-slate);font-weight:700;">Classes</div>';
                html += data.classes.map(c => `
                    <a href="/psi-admin/pages/eleves/liste.php?classe_id=${c.id}" style="display:block;padding:8px 14px;font-size:13px;color:var(--color-dark);">${c.niveau} — ${c.nom}</a>
                `).join('');
            }

            if (data.enseignants.length > 0) {
                html += '<div style="padding:8px 14px 4px;font-size:11px;text-transform:uppercase;color:var(--color-slate);font-weight:700;">Enseignants</div>';
                html += data.enseignants.map(en => `
                    <a href="/psi-admin/pages/enseignants/modifier.php?id=${en.id}" style="display:block;padding:8px 14px;font-size:13px;color:var(--color-dark);">${en.prenom} ${en.nom} <span style="color:var(--color-slate);">${en.specialite ? '— ' + en.specialite : ''}</span></a>
                `).join('');
            }

            resultats.innerHTML = html;
            resultats.style.display = 'block';
        } catch (err) {
            resultats.style.display = 'none';
        }
    }
})();
