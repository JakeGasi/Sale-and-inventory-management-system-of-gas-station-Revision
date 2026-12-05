import 'bootstrap/js/dist/offcanvas';
import { clearCompletedPosDraft, initializePosCart } from './pos-cart';

const sidebar = document.getElementById('station-sidebar');
const menu = document.querySelector('[data-bs-target="#station-sidebar"][data-bs-toggle="offcanvas"]');
if (sidebar && menu) {
    sidebar.addEventListener('shown.bs.offcanvas', () => menu.setAttribute('aria-expanded', 'true'));
    sidebar.addEventListener('hidden.bs.offcanvas', () => menu.setAttribute('aria-expanded', 'false'));
}

document.querySelectorAll('[data-product-search]').forEach((search) => {
    const grid = document.getElementById(search.getAttribute('aria-controls'));
    const products = Array.from(grid.querySelectorAll('[data-product]'));
    const addProduct = grid.closest('form').querySelector('button[type="submit"]');
    const status = document.getElementById(search.getAttribute('aria-describedby'));

    search.hidden = false;
    search.labels[0].hidden = false;
    const filterProducts = () => {
        const query = search.value.trim().toLocaleLowerCase();
        let count = 0;
        products.forEach((product) => {
            product.hidden = !product.textContent.toLocaleLowerCase().includes(query);
            const option = product.querySelector('input');
            option.disabled = product.hidden;
            if (product.hidden) option.checked = false;
            else count++;
        });
        addProduct.disabled = count === 0;
        status.textContent = count ? `${count} ${query ? 'matching ' : ''}${count === 1 ? 'product' : 'products'}` : 'No matching products';
    };
    search.addEventListener('input', filterProducts);
    filterProducts();
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            const visible = products.filter((product) => !product.hidden);
            const first = visible[0]?.querySelector('input');
        if (visible.length === 1) first.click();
            first?.focus();
        }
    });
});

const checkout = document.querySelector('[data-checkout]');
const completedPos = document.querySelector('[data-pos-completed-checkout]');
if (completedPos) clearCompletedPosDraft(completedPos);
if (checkout) {
    const payment = checkout.elements.payment_method;
    const tendered = checkout.elements.amount_tendered;
    const promotion = checkout.elements.promotion;
    const total = checkout.querySelector('[data-payable]');
    const dialog = checkout.querySelector('dialog');
    const openPayment = checkout.querySelector('[data-payment-open]');
    const confirmPayment = checkout.querySelector('[data-payment-confirm]');
    const paymentTotal = dialog.querySelector('[data-payment-total]');
    const paymentTitle = dialog.querySelector('[data-payment-title]');

    function updateCheckout() {
        const cash = payment.value === 'cash';
        const wallet = ['gcash', 'maya', 'pricelocq'].includes(payment.value);
        confirmPayment.dataset.paymentTone = cash ? 'cash' : wallet ? 'wallet' : 'card';
        tendered.closest('label').hidden = !cash;
        tendered.disabled = !cash;
        tendered.required = cash;
        total.textContent = promotion?.checked ? total.dataset.discounted : total.dataset.regular;
        paymentTotal.textContent = total.textContent;
        paymentTitle.textContent = `${payment.selectedOptions[0].textContent} payment`;
    }

    checkout.addEventListener('change', updateCheckout);
    initializePosCart(checkout, updateCheckout);

    if (typeof dialog.showModal === 'function') {
        dialog.querySelector('[data-payment-inputs]').append(checkout.querySelector('[data-payment-fields]'));
        dialog.querySelector('[data-payment-actions]').append(confirmPayment);
        confirmPayment.textContent = 'Confirm payment and open receipt';
        openPayment.hidden = false;
        const showPayment = () => {
            updateCheckout();
            dialog.showModal();
            (dialog.querySelector('.is-invalid') || (tendered.disabled ? checkout.elements.reference_no : tendered)).focus();
        };
        openPayment.addEventListener('click', showPayment);
        dialog.querySelectorAll('[data-payment-close], [data-payment-cancel]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('close', () => openPayment.focus());
        checkout.addEventListener('submit', (event) => {
            if (!dialog.open) event.preventDefault();
        });
        if (checkout.hasAttribute('data-payment-error') && !openPayment.disabled) showPayment();
    }

    const viewport = window.visualViewport;
    if (viewport) {
        const updateKeyboardInset = () => {
            const active = document.activeElement;
            const editing = checkout.contains(active) && active.matches('input:not([type="checkbox"])');
            const inset = editing && viewport.scale === 1
                ? Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop)
                : 0;
            checkout.style.setProperty('--station-keyboard-inset', inset + 'px');
        };

        viewport.addEventListener('resize', updateKeyboardInset);
        viewport.addEventListener('scroll', updateKeyboardInset);
        checkout.addEventListener('focusin', updateKeyboardInset);
        checkout.addEventListener('focusout', () => requestAnimationFrame(updateKeyboardInset));
    }
}

const deliveryEntry = document.querySelector('[data-delivery-entry]');
if (deliveryEntry) {
    const declared = deliveryEntry.elements.invoice_liters;
    const received = deliveryEntry.elements.received_liters;
    const toggle = deliveryEntry.querySelector('[data-delivery-match-toggle]');
    const matches = toggle.querySelector('input');

    const copyDeclared = () => {
        if (matches.checked) received.value = declared.value;
    };
    matches.addEventListener('change', copyDeclared);
    declared.addEventListener('input', copyDeclared);
    received.addEventListener('input', () => {
        if (received.valueAsNumber !== declared.valueAsNumber) matches.checked = false;
    });
    toggle.hidden = false;
}

const report = document.querySelector('[data-report-period]');
if (report) {
    const period = report.elements.period;
    const updatePeriod = () => report.querySelectorAll('[data-period-field]').forEach((field) => {
        field.hidden = field.dataset.periodField !== period.value;
        field.querySelector('input').disabled = field.hidden;
    });
    period.addEventListener('change', updatePeriod);
    updatePeriod();
}

document.querySelectorAll('[data-staff-delete]').forEach((dialog) => {
    if (typeof dialog.showModal !== 'function') return;
    const cell = dialog.closest('td');
    const fallback = cell.querySelector('[data-staff-delete-fallback]');
    const open = cell.querySelector('[data-staff-delete-open]');
    const form = fallback.querySelector('form');
    const actions = document.createElement('div');
    actions.className = 'station-form-buttons justify-content-end';
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'btn btn-sm btn-outline-danger';
    cancel.textContent = 'Cancel';
    actions.append(cancel, form.querySelector('button'));
    form.append(actions);
    dialog.querySelector('[data-staff-delete-form]').append(form);
    fallback.hidden = true;
    open.hidden = false;

    open.addEventListener('click', () => {
        form.reset();
        dialog.showModal();
        cancel.focus();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => open.focus());
});
