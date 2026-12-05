/** Billing screens (Milestone 7). No financial logic lives here: the server calculates every amount. */

/** "Pay full balance" fills the amount box from the invoice's server-rendered balance. */
export function initPaymentForm(root = document) {
    root.querySelectorAll('[data-payment-form]').forEach((form) => {
        const btn = form.querySelector('[data-fill-balance]');
        const amount = form.querySelector('input[name="amount"]');
        if (btn && amount) {
            btn.addEventListener('click', () => {
                amount.value = form.dataset.balance || '';
                amount.focus();
            });
        }
    });
}

/** Enables/disables the discount value + reason fields to match the chosen discount type. */
export function initDiscountForm(root = document) {
    root.querySelectorAll('[data-discount-type]').forEach((select) => {
        const form = select.closest('form');
        const sync = () => {
            const none = select.value === 'NONE';
            form.querySelectorAll('input[name="discount_value"], input[name="discount_reason"]').forEach((i) => {
                i.disabled = none;
                i.required = !none;
            });
        };
        select.addEventListener('change', sync);
        sync();
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        initPaymentForm();
        initDiscountForm();
    });
}
