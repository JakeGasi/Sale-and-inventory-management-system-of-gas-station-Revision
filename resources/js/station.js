import 'bootstrap/js/dist/offcanvas';
import './pwa';
import { clearCompletedPosDraft, initializePosCart } from './pos-cart';

const tankReadingForm = document.querySelector('[data-tank-readings]');
const tankPreview = document.querySelector('[data-tank-preview]');
if (tankReadingForm && tankPreview?.querySelector('[data-tank-combined]')) {
    const tank = tankReadingForm.elements.fuel_tank_id;
    const dips = [...tankReadingForm.querySelectorAll('[data-tank-dip]')];
    const combined = tankPreview.querySelector('[data-tank-combined]');
    const methodLabel = tankPreview.querySelector('[data-tank-method]');
    const reference = tankPreview.querySelector('[data-tank-reference]');
    const exactRule = tankPreview.querySelector('[data-tank-exact]');
    const interpolationRule = tankPreview.querySelector('[data-tank-interpolation]');
    const result = tankPreview.querySelector('[data-tank-conversion-result]');
    const millimeters = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const updateCombinedDip = () => {
        const chart = tank.selectedOptions[0]?.dataset;
        const mean = chart?.method === 'mean';
        const interpolate = chart?.interpolate === '1';
        methodLabel.textContent = mean ? 'Arithmetic mean' : 'Median';
        reference.textContent = chart?.chartReference ?? '';
        exactRule.hidden = interpolate;
        interpolationRule.hidden = !interpolate;
        combined.textContent = '—';

        if (dips.every(dip => dip.validity.valid && /^\d+$/.test(dip.value))) {
            const values = dips.map(dip => dip.valueAsNumber).sort((left, right) => left - right);
            const depth = mean ? values.reduce((total, value) => total + value, 0) / values.length : values[1];
            combined.textContent = millimeters.format(depth) + ' mm';
        }
    };

    const clearVolumePreview = () => {
        result.hidden = true;
        updateCombinedDip();
    };
    tank.addEventListener('change', clearVolumePreview);
    dips.forEach(dip => dip.addEventListener('input', clearVolumePreview));
    updateCombinedDip();
}

const stationHeader = document.querySelector('body:not(.station-header-static) .station-header');
if (stationHeader && typeof ResizeObserver === 'function') {
    const measure = new Map();
    const observer = new ResizeObserver(entries => entries.forEach(({ target }) => measure.get(target)()));
    const observeHeight = (element, scope, property) => {
        const update = () => scope.style.setProperty(property, `${element.getBoundingClientRect().height}px`);
        measure.set(element, update);
        update();
        observer.observe(element, { box: 'border-box' });
    };

    const root = document.documentElement;
    observeHeight(stationHeader, root, '--station-header-height');
    const pageControls = document.querySelector('.station-page-controls');
    if (pageControls) observeHeight(pageControls, root, '--station-page-controls-height');
    document.querySelectorAll('.station-scroll-table').forEach(region => {
        observeHeight(region.querySelector('thead'), region, '--station-table-heading-height');
    });
    document.querySelectorAll('.station-shift-header').forEach(header => {
        observeHeight(header, header.parentElement, '--station-shift-header-height');
    });
}

document.querySelectorAll('[data-record-details]').forEach(button => {
    const row = document.getElementById(button.getAttribute('aria-controls'));
    const setExpanded = (expanded) => {
        button.setAttribute('aria-expanded', String(expanded));
        row.hidden = !expanded;
    };
    setExpanded(button.getAttribute('aria-expanded') === 'true');
    button.hidden = false;
    button.addEventListener('click', () => setExpanded(row.hidden));
});

document.querySelectorAll('[data-shift-close]').forEach(form => {
    const cash = form.elements.physical_cash;
    const notes = form.elements.notes;
    const varianceOutput = form.querySelector('[data-cash-variance]');
    const status = form.querySelector('[data-cash-status]');
    const help = form.querySelector('[data-cash-explanation]');
    const missingExplanation = 'Enter an explanation for the cash shortage or excess before closing.';
    const wholePesos = new Intl.NumberFormat('en-PH');

    const toCents = amount => {
        const negative = amount.startsWith('-');
        const [whole, fraction = ''] = (negative ? amount.slice(1) : amount).split('.');
        const cents = BigInt(whole || '0') * 100n + BigInt(fraction.padEnd(2, '0'));
        return negative ? -cents : cents;
    };
    const expected = toCents(form.dataset.shiftClose);
    const update = () => {
        const valid = cash.validity.valid && /^-?(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(cash.value);
        const variance = valid ? toCents(cash.value) - expected : 0n;
        const absolute = variance < 0n ? -variance : variance;
        const sign = variance < 0n ? '−' : variance > 0n ? '+' : '';
        varianceOutput.textContent = valid
            ? `${sign}₱${wholePesos.format(absolute / 100n)}.${String(absolute % 100n).padStart(2, '0')}`
            : '—';
        status.textContent = !valid ? 'Pending count' : variance < 0n ? 'Shortage' : variance > 0n ? 'Excess' : 'Balanced';
        notes.required = variance !== 0n;
        const missing = notes.required && notes.value.trim() === '';
        notes.setCustomValidity(missing ? missingExplanation : '');
        help.textContent = missing ? missingExplanation : 'Required for a cash shortage or excess.';
        help.classList.toggle('text-danger', missing);
    };

    cash.addEventListener('input', update);
    notes.addEventListener('input', update);
    update();
});

const inventoryGrades = document.getElementById('inventory-grades');
if (inventoryGrades) {
    const gradeLink = document.querySelector('a[href="#inventory-grades"]');
    const openGrades = () => { inventoryGrades.open = true; };
    gradeLink.addEventListener('click', openGrades);
    const openGradeFragment = () => {
        if (location.hash === gradeLink.hash) openGrades();
    };
    window.addEventListener('hashchange', openGradeFragment);
    openGradeFragment();
}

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

document.querySelectorAll('[data-delivery-review]').forEach((review) => {
    const dialog = review.querySelector('dialog');
    if (typeof dialog.showModal !== 'function') return;

    const buttons = review.querySelector('[data-review-buttons]');
    const fallback = review.querySelector('[data-review-fallback]');
    const form = fallback.querySelector('form');
    const decision = form.elements.basis;
    const received = form.elements.received_liters;
    const notes = form.elements.notes;
    const cancel = form.querySelector('[data-review-cancel]');
    const submit = form.querySelector('[data-review-submit]');
    const savedDecision = decision.value;
    let opener;

    dialog.querySelector('.station-payment-body').append(form);
    form.querySelector('[data-review-picker]').hidden = true;
    fallback.hidden = true;
    cancel.hidden = false;
    buttons.hidden = false;

    const openReview = (button) => {
        opener = button;
        if (decision.value !== button.dataset.reviewDecision) notes.value = '';
        decision.value = button.dataset.reviewDecision;
        const rejecting = decision.value === 'reject';
        dialog.querySelector('[data-review-title]').textContent = rejecting ? 'Reject delivery' : 'Approve delivery';
        dialog.querySelector('[data-review-approve-copy]').hidden = rejecting;
        dialog.querySelector('[data-review-reject-copy]').hidden = !rejecting;
        form.querySelector('[data-review-notes-label]').textContent = rejecting ? 'Rejection reason' : 'Approval remarks (optional)';
        notes.required = rejecting;
        if (received) {
            form.querySelector('[data-review-liters]').hidden = rejecting;
            received.disabled = rejecting;
            received.required = !rejecting;
        }
        submit.textContent = rejecting ? 'Confirm rejection' : 'Confirm approval';
        submit.classList.toggle('btn-danger', rejecting);
        submit.classList.toggle('btn-warning', !rejecting);
        dialog.showModal();
        (rejecting ? notes : received || cancel).focus();
    };

    const decisionButtons = [...buttons.querySelectorAll('[data-review-decision]')];
    decisionButtons.forEach(button => button.addEventListener('click', () => openReview(button)));
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => opener.focus());
    const previousOpener = decisionButtons.find(button => button.dataset.reviewDecision === savedDecision);
    if (previousOpener) openReview(previousOpener);
});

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
