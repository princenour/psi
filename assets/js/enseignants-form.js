(function () {
    const form = document.getElementById('form-enseignant');
    const alertBox = document.getElementById('form-alert');
    if (!form) return;
    const estModification = !!form.querySelector('input[name="id"]');

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertBox.innerHTML = '';
        const formData = new FormData(form);
        formData.append('action', estModification ? 'modifier' : 'creer');

        const btn = form.querySelector('button[type="submit"]');
        const texte = btn.textContent;
        btn.disabled = true; btn.textContent = 'Enregistrement...';

        try {
            const res = await fetch('/psi-admin/api/enseignants_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                alertBox.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                setTimeout(() => window.location.href = '/psi-admin/pages/enseignants/liste.php', 900);
            } else {
                alertBox.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
                btn.disabled = false; btn.textContent = texte;
            }
        } catch (err) {
            alertBox.innerHTML = '<div class="alert alert-danger">Erreur réseau.</div>';
            btn.disabled = false; btn.textContent = texte;
        }
    });
})();
