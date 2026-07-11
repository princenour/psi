/**
 * eleves-form.js — Soumission AJAX du formulaire élève (ajout ou modification),
 * détectée automatiquement selon la présence d'un champ "id".
 */
(function () {
    const form = document.getElementById('form-eleve');
    const alertBox = document.getElementById('form-alert');
    if (!form) return;

    const estModification = !!form.querySelector('input[name="id"]');

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertBox.innerHTML = '';

        const formData = new FormData(form);
        formData.append('action', estModification ? 'modifier' : 'creer');

        const btnSubmit = form.querySelector('button[type="submit"]');
        const texteOriginal = btnSubmit.textContent;
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Enregistrement...';

        try {
            const res = await fetch('/psi-admin/api/eleves_api.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success) {
                alertBox.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                setTimeout(() => {
                    window.location.href = '/psi-admin/pages/eleves/liste.php';
                }, 900);
            } else {
                alertBox.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
                btnSubmit.disabled = false;
                btnSubmit.textContent = texteOriginal;
            }
        } catch (err) {
            alertBox.innerHTML = '<div class="alert alert-danger">Erreur réseau, veuillez réessayer.</div>';
            btnSubmit.disabled = false;
            btnSubmit.textContent = texteOriginal;
        }
    });
})();
