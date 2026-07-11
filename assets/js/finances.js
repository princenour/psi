(function () {
    const selectTranchePaiement = document.getElementById('paiement-tranche');
    const selectTrancheImpayes = document.getElementById('select-tranche-impayes');
    const selectEleve = document.getElementById('paiement-eleve');
    const selectMode = document.getElementById('paiement-mode');
    const inputMontant = document.getElementById('paiement-montant');
    const btnEnregistrer = document.getElementById('btn-enregistrer-paiement');
    const alertPaiement = document.getElementById('alert-paiement');
    const tbodyImpayes = document.getElementById('tbody-impayes');
    const tbodyPaiements = document.getElementById('tbody-paiements');

    let tranchesCache = [];

    // --- KPI trésorerie ---
    async function chargerKpi() {
        const res = await fetch('/psi-admin/api/finances_api.php?action=tresorerie_resume');
        const data = await res.json();
        if (!data.success) return;
        document.getElementById('kpi-recettes-mois').textContent = Number(data.recettes_mois).toLocaleString('fr-FR') + ' FCFA';
        document.getElementById('kpi-total-encaisse').textContent = Number(data.total_encaisse).toLocaleString('fr-FR') + ' FCFA';
        document.getElementById('kpi-taux').textContent = data.taux_recouvrement + ' %';
        document.getElementById('kpi-eleves').textContent = data.nb_eleves_actifs;
    }

    // --- Tranches (partagées entre le formulaire de paiement et les impayés) ---
    async function chargerTranches() {
        const res = await fetch('/psi-admin/api/finances_api.php?action=tranches_lister');
        const data = await res.json();
        tranchesCache = data.tranches || [];

        const options = '<option value="">— Choisir —</option>' +
            tranchesCache.map(t => `<option value="${t.id}" data-montant="${t.montant}">${t.nom} (${Number(t.montant).toLocaleString('fr-FR')} FCFA)</option>`).join('');
        selectTranchePaiement.innerHTML = options;
        selectTrancheImpayes.innerHTML = '<option value="">— Choisir une tranche —</option>' +
            tranchesCache.map(t => `<option value="${t.id}">${t.nom}</option>`).join('');
    }

    selectTranchePaiement.addEventListener('change', function () {
        const option = this.options[this.selectedIndex];
        const montant = option.dataset.montant;
        if (montant) inputMontant.value = montant;
    });

    // --- Enregistrement d'un paiement ---
    btnEnregistrer.addEventListener('click', async function () {
        alertPaiement.innerHTML = '';
        const eleveId = selectEleve.value;
        const trancheId = selectTranchePaiement.value;
        const montant = inputMontant.value;
        const mode = selectMode.value;

        if (!eleveId || !trancheId || !montant) {
            alertPaiement.innerHTML = '<div class="alert alert-danger">Veuillez remplir tous les champs.</div>';
            return;
        }

        if (mode === 'mobile_money') {
            ouvrirKkiapay(eleveId, trancheId, montant);
            return;
        }

        const formData = new FormData();
        formData.append('action', 'paiements_creer_manuel');
        formData.append('eleve_id', eleveId);
        formData.append('tranche_id', trancheId);
        formData.append('montant', montant);
        formData.append('mode_paiement', mode);
        formData.append('csrf_token', CSRF_TOKEN);

        btnEnregistrer.disabled = true;
        try {
            const res = await fetch('/psi-admin/api/finances_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                alertPaiement.innerHTML = `<div class="alert alert-success">${data.message} <a href="/psi-admin/pages/finances/recu.php?id=${data.id}" target="_blank">Voir le reçu</a></div>`;
                chargerHistorique();
                chargerKpi();
            } else {
                alertPaiement.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
            }
        } catch (err) {
            alertPaiement.innerHTML = '<div class="alert alert-danger">Erreur réseau.</div>';
        }
        btnEnregistrer.disabled = false;
    });

    // --- Widget Kkiapay ---
    function ouvrirKkiapay(eleveId, trancheId, montant) {
        if (typeof openKkiapayWidget !== 'function') {
            alertPaiement.innerHTML = '<div class="alert alert-danger">Le widget Kkiapay n\'a pas pu se charger (vérifiez votre connexion).</div>';
            return;
        }

        openKkiapayWidget({
            amount: parseInt(montant, 10),
            key: KKIAPAY_PUBLIC_KEY,
            sandbox: KKIAPAY_SANDBOX,
            data: JSON.stringify({ eleve_id: eleveId, tranche_id: trancheId }),
        });

        addSuccessListener(async function (response) {
            alertPaiement.innerHTML = '<div class="alert alert-success">Paiement reçu, vérification en cours...</div>';
            const formData = new FormData();
            formData.append('action', 'kkiapay_verifier');
            formData.append('transaction_id', response.transactionId);
            formData.append('eleve_id', eleveId);
            formData.append('tranche_id', trancheId);
            formData.append('csrf_token', CSRF_TOKEN);

            try {
                const res = await fetch('/psi-admin/api/finances_api.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    alertPaiement.innerHTML = `<div class="alert alert-success">${data.message}${data.id ? ` <a href="/psi-admin/pages/finances/recu.php?id=${data.id}" target="_blank">Voir le reçu</a>` : ''}</div>`;
                    chargerHistorique();
                    chargerKpi();
                } else {
                    alertPaiement.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
                }
            } catch (err) {
                alertPaiement.innerHTML = '<div class="alert alert-danger">Erreur lors de la vérification du paiement.</div>';
            }
        });

        addFailedListener(function () {
            alertPaiement.innerHTML = '<div class="alert alert-danger">Le paiement Mobile Money a échoué ou a été annulé.</div>';
        });
    }

    // --- Impayés + relance SMS ---
    selectTrancheImpayes.addEventListener('change', async function () {
        const trancheId = this.value;
        if (!trancheId) { tbodyImpayes.innerHTML = '<tr><td colspan="3" class="text-muted">Sélectionnez une tranche.</td></tr>'; return; }

        tbodyImpayes.innerHTML = '<tr><td colspan="3" class="text-muted">Chargement...</td></tr>';
        const res = await fetch(`/psi-admin/api/finances_api.php?action=impayes_lister&tranche_id=${trancheId}`);
        const data = await res.json();

        if (!data.success || data.impayes.length === 0) {
            tbodyImpayes.innerHTML = '<tr><td colspan="3" class="text-muted">Aucun impayé pour cette tranche 🎉</td></tr>';
            return;
        }

        tbodyImpayes.innerHTML = data.impayes.map(el => `
            <tr>
                <td>${el.prenom} ${el.nom} <span class="text-muted">(${el.matricule})</span></td>
                <td>${el.contact_parent || '—'}</td>
                <td style="text-align:right;">
                    <button class="btn btn-outline btn-sm" data-eleve-id="${el.id}" data-tranche-id="${trancheId}" onclick="envoyerRelance(this)" ${!el.contact_parent ? 'disabled' : ''}>Envoyer un SMS</button>
                </td>
            </tr>
        `).join('');
    });

    window.envoyerRelance = async function (btn) {
        btn.disabled = true;
        btn.textContent = 'Envoi...';
        const formData = new FormData();
        formData.append('action', 'relance_sms_envoyer');
        formData.append('eleve_id', btn.dataset.eleveId);
        formData.append('tranche_id', btn.dataset.trancheId);
        formData.append('csrf_token', CSRF_TOKEN);

        try {
            const res = await fetch('/psi-admin/api/finances_api.php', { method: 'POST', body: formData });
            const data = await res.json();
            btn.textContent = data.success ? 'SMS envoyé ✓' : 'Échec';
            if (!data.success) alert(data.message);
        } catch (err) {
            btn.textContent = 'Erreur';
        }
    };

    // --- Historique des paiements ---
    async function chargerHistorique() {
        tbodyPaiements.innerHTML = '<tr><td colspan="7" class="text-muted">Chargement...</td></tr>';
        const res = await fetch('/psi-admin/api/finances_api.php?action=paiements_lister');
        const data = await res.json();

        if (!data.success || data.paiements.length === 0) {
            tbodyPaiements.innerHTML = '<tr><td colspan="7" class="text-muted">Aucun paiement enregistré.</td></tr>';
            return;
        }

        const labelMode = { especes: 'Espèces', mobile_money: 'Mobile Money', cheque: 'Chèque', virement: 'Virement' };
        tbodyPaiements.innerHTML = data.paiements.map(p => `
            <tr>
                <td>${p.numero_recu || '—'}</td>
                <td>${p.prenom} ${p.nom}</td>
                <td>${p.tranche_nom}</td>
                <td>${Number(p.montant).toLocaleString('fr-FR')} FCFA</td>
                <td>${labelMode[p.mode_paiement] || p.mode_paiement}</td>
                <td>${new Date(p.date_paiement).toLocaleDateString('fr-FR')}</td>
                <td style="text-align:right;">
                    <a class="btn btn-outline btn-sm" target="_blank" href="/psi-admin/pages/finances/recu.php?id=${p.id}">PDF</a>
                </td>
            </tr>
        `).join('');
    }

    chargerKpi();
    chargerTranches();
    chargerHistorique();
})();
