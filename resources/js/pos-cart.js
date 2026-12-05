function parseFixed(value, scale) {
    const match = /^(\d{0,14})(?:\.(\d{0,4}))?$/.exec(String(value));
    if (!match) return null;
    const [, whole, fraction = ''] = match;
    if ((!whole && !fraction) || fraction.length > scale) return null;
    return BigInt((whole || '0') + fraction.padEnd(scale, '0'));
}

function fixed(value, scale) {
    const digits = value.toString().padStart(scale + 1, '0');
    return scale ? `${digits.slice(0, -scale)}.${digits.slice(-scale)}` : digits;
}

function formatted(value, scale) {
    const [whole, fraction] = fixed(value, scale).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return fraction ? `${grouped}.${fraction}` : grouped;
}

const money = cents => `₱${formatted(cents, 2)}`;
const roundHalfUp = (value, divisor) => (value + divisor / 2n) / divisor;
const productKey = (type, id) => `${type}:${id}`;

function quote(product, basis, value) {
    if (product.fuel ? !['liters', 'pesos'].includes(basis) : basis !== 'packages') return null;
    const amount = parseFixed(value, product.quantityScale);
    const maxAmount = product.fuel ? 999999900n : 9999999n;
    if (!amount || amount > maxAmount || !product.price || product.price > (product.fuel ? 9999999999n : 99999999n)) return null;

    // Use scaled integers so the preview rounds the same way as Laravel.
    const pesos = basis === 'pesos';
    const qty = pesos ? roundHalfUp(amount * 10000n, product.price) : amount;
    const total = pesos ? amount : product.fuel ? roundHalfUp(qty * product.price, 10000n) : qty * product.price;
    if (!qty || !total) return null;

    return {
        qty,
        total,
        input: {
            type: product.type,
            item_id: product.id,
            basis,
            amount: fixed(amount, product.quantityScale),
            unit_price: fixed(product.price, product.priceScale),
            pack_size: product.packSize,
        },
    };
}

function readDraft(storageKey) {
    try {
        return JSON.parse(sessionStorage.getItem(storageKey));
    } catch {
        return null;
    }
}

function saveDraft(storageKey, draft) {
    try {
        sessionStorage.setItem(storageKey, JSON.stringify(draft));
        return true;
    } catch {
        return false;
    }
}

function newCheckoutKey() {
    if (crypto.randomUUID) return crypto.randomUUID();

    // Web Crypto can still supply random bytes on HTTP POS installations.
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function clearCompletedPosDraft(receipt) {
    const { posDraftKey, posCompletedCheckout } = receipt.dataset;
    if (posCompletedCheckout && readDraft(posDraftKey)?.key === posCompletedCheckout) {
        saveDraft(posDraftKey, null);
    }
}

export function initializePosCart(checkout, updatePayment) {
    const config = JSON.parse(checkout.dataset.cartConfig);
    const section = checkout.closest('#pos-current-sale');
    const items = section.querySelector('[data-cart-items]');
    const rowTemplate = section.querySelector('[data-cart-row]');
    const empty = section.querySelector('[data-cart-empty]').content.firstElementChild.cloneNode(true);
    const count = section.querySelector('[data-cart-count]');
    const subtotalOutput = section.querySelector('[data-cart-subtotal]');
    const payable = checkout.querySelector('[data-payable]');
    const promotion = checkout.elements.promotion;
    const confirm = checkout.querySelector('[data-payment-confirm]');
    const openPayment = checkout.querySelector('[data-payment-open]');
    const jumpTotal = document.querySelector('[data-cart-jump-total]');
    const cartError = section.querySelector('[data-cart-error]');
    const discount = parseFixed(config.discount, 2) ?? 0n;
    const products = new Map();
    const lines = new Map();

    const saved = readDraft(config.storageKey);
    const restored = Array.isArray(config.restored.entries) ? config.restored : null;
    const draft = restored ?? (Array.isArray(saved?.entries) ? saved : {
        entries: config.initial,
        sessionKey: config.sessionKey,
    });
    let key = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(draft.key) ? draft.key : newCheckoutKey();
    let draftSaved = false;
    let removedUnavailable = false;

    function updateStock(product, reserved) {
        const remaining = product.stock > reserved ? product.stock - reserved : 0n;
        product.stockLabel.textContent = `${formatted(remaining, product.quantityScale)} ${product.fuel ? 'L' : 'packages'} available`;
    }

    function updateSummary(edited = false) {
        const cart = [...lines.values()];
        const entries = cart.flatMap(line => line.parts.map(part => part.input));
        const subtotal = cart.reduce((sum, line) => sum + line.total, 0n);
        const discounted = subtotal - roundHalfUp(subtotal * discount, 10000n);
        const due = promotion?.checked ? discounted : subtotal;
        const invalidLine = cart.find(line => line.invalidInput || line.qty > line.product.stock);
        const maxTotalExceeded = subtotal > 999999999999n;
        let message = '';
        if (invalidLine) {
            const { product } = invalidLine;
            message = `Enter a valid quantity for ${product.label}. Stock available: ${formatted(product.stock, product.quantityScale)} ${product.fuel ? 'L' : 'packages'}.`;
        } else if (maxTotalExceeded) {
            message = 'The subtotal exceeds the supported sale total.';
        } else if (removedUnavailable) {
            message = 'Unavailable items were removed from the cart.';
        }
        cartError.textContent = message;
        cartError.hidden = !message;
        empty.hidden = cart.length > 0;
        count.textContent = `${cart.length} ${cart.length === 1 ? 'line item' : 'line items'}`;
        subtotalOutput.textContent = money(subtotal);
        payable.dataset.regular = money(subtotal);
        payable.dataset.discounted = money(discounted);
        jumpTotal.textContent = money(due);
        jumpTotal.hidden = !cart.length;
        confirm.disabled = openPayment.disabled = !config.hasShift || !cart.length || Boolean(invalidLine) || maxTotalExceeded;

        if (edited) key = newCheckoutKey();
        checkout.elements.checkout_key.value = key;
        checkout.elements.cart.value = JSON.stringify(entries);
        checkout.elements.cart_session_key.value = draft.sessionKey || '';
        checkout.elements.quoted_total.value = fixed(due, 2);
        if (edited || !draftSaved) {
            draftSaved = saveDraft(config.storageKey, { key, entries, sessionKey: draft.sessionKey });
        }
        updatePayment();
    }

    function updateLine(line, updateInput = true) {
        line.qty = line.parts.reduce((sum, part) => sum + part.qty, 0n);
        line.total = line.parts.reduce((sum, part) => sum + part.total, 0n);
        const input = line.row.querySelector('[data-cart-quantity]');
        if (updateInput) input.value = fixed(line.qty, line.product.quantityScale);
        const invalid = line.invalidInput || line.qty > line.product.stock;
        input.classList.toggle('is-invalid', invalid);
        input.setAttribute('aria-invalid', String(invalid));
        line.row.querySelector('[data-cart-line-total]').textContent = money(line.total);
        updateStock(line.product, line.qty);
    }

    function appendLine(product, parts) {
        const row = rowTemplate.content.firstElementChild.cloneNode(true);
        const line = { product, parts, row, invalidInput: false };
        const input = row.querySelector('[data-cart-quantity]');
        const remove = row.querySelector('[data-cart-remove]');
        row.querySelector('[data-cart-name]').textContent = product.label;
        row.querySelector('[data-cart-price]').textContent = `₱${formatted(product.price, product.priceScale)} / ${product.fuel ? 'L' : product.packSize}`;
        row.querySelector('[data-cart-quantity-label]').textContent = product.fuel ? `Liters of ${product.label}` : `Packages of ${product.label}`;
        input.min = input.step = product.fuel ? '0.01' : '1';
        input.max = fixed(product.stock, product.quantityScale);
        input.inputMode = product.fuel ? 'decimal' : 'numeric';
        remove.setAttribute('aria-label', `Remove ${product.label}`);

        input.addEventListener('input', () => {
            const part = quote(product, product.fuel ? 'liters' : 'packages', input.value);
            line.invalidInput = !part || part.qty > product.stock;
            const changed = !line.invalidInput && part.qty !== line.qty;
            if (changed) line.parts = [part];
            updateLine(line, false);
            updateSummary(changed);
        });
        remove.addEventListener('click', () => {
            lines.delete(product.key);
            row.remove();
            updateStock(product, 0n);
            updateSummary(true);
            section.focus({ preventScroll: true });
        });

        lines.set(product.key, line);
        items.append(row);
        updateLine(line);
    }

    for (const form of document.querySelectorAll('[data-pos-catalog]')) {
        const type = form.elements.type.value;
        const fuel = type === 'fuel';
        const quantityScale = fuel ? 2 : 0;
        const priceScale = fuel ? 4 : 2;
        const amount = form.elements.amount;
        const status = form.querySelector('[data-cart-catalog-message]');
        form.querySelector('[data-cart-add-hint]').hidden = false;
        if (fuel && !amount.value) amount.value = '1';

        for (const card of form.querySelectorAll('[data-product]')) {
            const id = card.querySelector('input[name="item_id"]').value;
            const key = productKey(type, id);
            const packSize = fuel ? null : card.dataset.package;
            products.set(key, {
                key, type, id, fuel, packSize, priceScale, quantityScale,
                label: fuel ? card.dataset.name : `${card.dataset.name} (${packSize})`,
                price: parseFixed(card.dataset.price, priceScale),
                stock: parseFixed(card.dataset.stock, quantityScale) ?? 0n,
                stockLabel: card.querySelector('[data-product-stock]'),
            });
        }

        function add(id) {
            const product = products.get(productKey(type, id));
            const part = quote(product, fuel ? form.elements.basis.value : 'packages', amount.value);
            const line = lines.get(product.key);
            const withinStock = part && part.qty + (line?.qty ?? 0n) <= product.stock;
            status.hidden = false;
            status.classList.toggle('text-danger', !withinStock);
            status.classList.toggle('text-secondary', Boolean(withinStock));
            if (!withinStock) {
                status.textContent = !product.price || product.price > (fuel ? 9999999999n : 99999999n)
                    ? `Set a valid selling price for ${product.label}.`
                    : `Enter a positive ${fuel ? 'amount' : 'package count'} within the available stock for ${product.label}.`;
                return;
            }
            if (line) {
                line.parts.push(part);
                line.invalidInput = false;
                updateLine(line);
            } else {
                appendLine(product, [part]);
            }
            removedUnavailable = false;
            status.textContent = `Added ${product.label} to the transaction.`;
            updateSummary(true);
        }

        form.addEventListener('click', event => {
            if (event.target.matches('input[name="item_id"]')) add(event.target.value);
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            const selected = form.querySelector('input[name="item_id"]:checked:not(:disabled)');
            if (selected) add(selected.value);
        });
    }

    items.replaceChildren(empty);
    const restoredLines = new Map();
    for (const entry of draft.entries) {
        const product = products.get(productKey(entry?.type, entry?.item_id));
        const part = product && quote(product, entry.basis, entry.amount);
        if (!part) {
            removedUnavailable = true;
            continue;
        }
        if (!restoredLines.has(product.key)) restoredLines.set(product.key, []);
        restoredLines.get(product.key).push(part);
    }
    for (const [key, parts] of restoredLines) appendLine(products.get(key), parts);

    for (const name of ['cart', 'cart_session_key', 'quoted_total']) checkout.elements[name].disabled = false;
    promotion?.addEventListener('change', () => updateSummary());
    checkout.addEventListener('submit', event => {
        if (confirm.disabled) event.preventDefault();
    });
    window.addEventListener('pageshow', event => {
        // A restored history page can still contain a draft cleared by the receipt.
        if (event.persisted && draftSaved && readDraft(config.storageKey)?.key !== key) location.reload();
    });
    updateSummary();
}
