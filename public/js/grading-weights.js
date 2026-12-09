(() => {
    'use strict';

    const percent = (value) => (value / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
    const numeric = (field) => Math.round((Number(field.value) || 0) * 100);

    function refresh(panel, editedField) {
        const fields = [...panel.querySelectorAll('.bobot-input')];
        const save = panel.querySelector('#btn-save-bobot');
        const totalLabel = panel.querySelector('[data-weight-total]');
        const status = panel.querySelector('[data-weight-status]');
        if (!fields.length || !save || !totalLabel || !status) return false;

        const total = fields.reduce((sum, field) => sum + numeric(field), 0);
        fields.forEach((field) => {
            const remaining = Math.max(0, Math.min(10000, 10000 - total + numeric(field)));
            field.max = String(remaining / 100);
            field.title = 'Maksimal ' + percent(remaining) + ' dengan bobot lain saat ini.';
            const invalid = field.validity.badInput || (field.value !== '' && !field.validity.valid);
            field.classList.toggle('is-invalid', invalid);
        });

        const valid = total === 10000 && fields.every((field) => field.validity.valid && field.value !== '');
        save.disabled = !valid || save.dataset.weightSaving === 'true';
        totalLabel.textContent = percent(total);
        totalLabel.classList.toggle('text-success', valid);
        totalLabel.classList.toggle('text-danger', !valid);

        if (editedField?.validity.rangeOverflow) {
            status.textContent = editedField.title + ' Kurangi bobot lain dulu jika ingin menaikkannya.';
        } else if (total > 10000) {
            status.textContent = 'Total kelebihan ' + percent(total - 10000) + '. Kurangi bobot salah satu komponen.';
        } else if (total < 10000) {
            status.textContent = 'Sisa bobot ' + percent(10000 - total) + '. Lengkapi hingga 100%.';
        } else if (!valid) {
            status.textContent = 'Isi semua bobot dengan angka 0–100 dan maksimal dua angka desimal.';
        } else {
            status.textContent = 'Total bobot sudah 100%.';
        }

        return valid;
    }

    document.addEventListener('input', (event) => {
        const field = event.target;
        if (field.matches('#bobot-panel .bobot-input')) refresh(field.closest('#bobot-panel'), field);
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('#btn-edit-bobot, #btn-cancel-bobot, #btn-save-bobot');
        const panel = button?.closest('#bobot-panel');
        if (!panel) return;

        if (button.id === 'btn-cancel-bobot') {
            panel.querySelectorAll('.bobot-input').forEach((field) => { field.value = field.defaultValue; });
        }
        const valid = refresh(panel);
        if (button.id === 'btn-save-bobot' && !valid) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    window.refreshGradingWeights = refresh;
})();
