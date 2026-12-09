(() => {
    'use strict';

    document.addEventListener('input', (event) => {
        const input = event.target;
        if (!input.matches('input[data-quiz-field]')) return;

        const fieldName = input.dataset.quizField;
        const changed = input.dataset.quizApplied === 'true' || input.value !== input.defaultValue;
        if (changed) input.name = fieldName;
        else input.removeAttribute('name');
    }, true);
})();
