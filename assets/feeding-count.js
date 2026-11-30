const receiptForm = document.querySelector('[data-receipt-form]');
const servedTotal = document.querySelector('[data-served-total]');
const servedNote = document.querySelector('[data-served-note]');

if (receiptForm && servedTotal && servedNote) {
    const mealFields = receiptForm.querySelectorAll('[data-saved-meal]');

    receiptForm.addEventListener('change', (event) => {
        if (!event.target.matches('[data-saved-meal]')) {
            return;
        }

        let served = 0;
        let changed = false;
        for (const field of mealFields) {
            const outcome = field.value || field.dataset.savedMeal;
            served += Number(outcome === 'received');
            changed ||= field.value !== '' && field.value !== field.dataset.savedMeal;
        }
        servedTotal.textContent = served;
        servedNote.hidden = !changed;
    });
}
