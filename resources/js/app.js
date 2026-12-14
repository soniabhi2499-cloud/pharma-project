import './bootstrap';

// Drawer (sidebar on phones) and the quick-action sheet. Body scroll is locked while either is open.
function setOverlay(id, open) {
    const el = document.getElementById(id);
    if (!el) return;
    if (id === 'sidebar') {
        el.classList.toggle('-translate-x-full', !open);
        document.getElementById('sidebar-backdrop')?.classList.toggle('hidden', !open);
    } else {
        el.classList.toggle('hidden', !open);
    }
    document.documentElement.classList.toggle('overflow-hidden', open);
}

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-sidebar-toggle]')) {
        const sidebar = document.getElementById('sidebar');
        setOverlay('sidebar', sidebar?.classList.contains('-translate-x-full'));
    }
    if (event.target.closest('[data-sheet-toggle]')) {
        setOverlay('quick-sheet', document.getElementById('quick-sheet')?.classList.contains('hidden'));
    }

    const menuButton = event.target.closest('[data-menu-button]');
    document.querySelectorAll('[data-menu]').forEach((menu) => {
        if (menuButton && menu.id === menuButton.dataset.menuButton) {
            menu.classList.toggle('hidden');
        } else if (!event.target.closest('[data-menu]')) {
            menu.classList.add('hidden');
        }
    });

    // Close any open <details> dropdown when clicking elsewhere.
    document.querySelectorAll('details[open]').forEach((d) => {
        if (!d.contains(event.target)) d.removeAttribute('open');
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    setOverlay('quick-sheet', false);
    if (window.innerWidth < 1024) setOverlay('sidebar', false);
    document.querySelectorAll('[data-menu]').forEach((m) => m.classList.add('hidden'));
});

// Ask before submitting forms marked data-confirm, or when the pressed button is marked data-confirm-click.
document.addEventListener('submit', (event) => {
    const message = event.submitter?.dataset.confirmClick || event.target.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Live filter for long checkbox lists: <input data-filter-target="list-id"> with items marked data-filter-item="search text".
document.addEventListener('input', (event) => {
    const listId = event.target.dataset.filterTarget;
    if (!listId) return;
    const term = event.target.value.trim().toLowerCase();
    document.querySelectorAll(`#${listId} [data-filter-item]`).forEach((item) => {
        item.hidden = term !== '' && !item.dataset.filterItem.includes(term);
    });
});

// Searchable select: <select data-searchable="placeholder"> gets a search box that narrows its options.
function enhanceSearchableSelect(select) {
    const input = document.createElement('input');
    input.type = 'search';
    input.className = 'form-input mb-1';
    input.placeholder = select.dataset.searchable || 'Type to search…';
    input.setAttribute('aria-label', 'Search ' + (select.labels?.[0]?.textContent?.trim() || 'options'));
    select.parentNode.insertBefore(input, select);

    const original = Array.from(select.children).map((node) => node.cloneNode(true));
    const matches = (option, term) => option.value === '' || option.textContent.toLowerCase().includes(term);

    input.addEventListener('input', () => {
        const term = input.value.trim().toLowerCase();
        const current = select.value;
        const nodes = [];
        original.forEach((node) => {
            if (node.tagName === 'OPTGROUP') {
                const group = node.cloneNode(false);
                Array.from(node.children).forEach((opt) => matches(opt, term) && group.appendChild(opt.cloneNode(true)));
                if (group.children.length) nodes.push(group);
            } else if (matches(node, term)) {
                nodes.push(node.cloneNode(true));
            }
        });
        select.replaceChildren(...nodes);
        select.value = current;
        // With one real match, pick it so a few keystrokes are enough.
        const real = Array.from(select.options).filter((o) => o.value !== '');
        if (term && real.length === 1 && select.value !== real[0].value) {
            select.value = real[0].value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

// Repeating rows: <div data-rows="name"> with a <template data-row-template> and [data-add-row] / [data-remove-row] buttons.
function addRow(container, values = {}) {
    const template = container.querySelector('template[data-row-template]');
    const index = Number(container.dataset.nextIndex || container.querySelectorAll('[data-row]').length);
    container.dataset.nextIndex = index + 1;
    const fragment = template.content.cloneNode(true);
    fragment.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace('__INDEX__', index);
        const key = field.name.match(/\[([a-z_]+)\]$/)?.[1];
        if (key && values[key] !== undefined) field.value = values[key];
    });
    container.querySelector('[data-row-list]').appendChild(fragment);
}

document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-add-row]');
    if (add) {
        addRow(document.getElementById(add.dataset.addRow));
    }
    const remove = event.target.closest('[data-remove-row]');
    if (remove) {
        remove.closest('[data-row]').remove();
    }

    const locate = event.target.closest('[data-capture-location]');
    if (locate) {
        const form = locate.closest('form');
        const status = form.querySelector('[data-location-status]');
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share location.';
            return;
        }
        status.textContent = 'Getting location…';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                form.querySelector('[name=latitude]').value = pos.coords.latitude.toFixed(7);
                form.querySelector('[name=longitude]').value = pos.coords.longitude.toFixed(7);
                form.querySelector('[name=location_accuracy]').value = Math.round(pos.coords.accuracy);
                status.textContent = `Location captured (±${Math.round(pos.coords.accuracy)} m).`;
            },
            () => { status.textContent = 'Location not shared. You can save the visit without it.'; },
            { enableHighAccuracy: true, timeout: 15000 },
        );
    }
    const clearLocation = event.target.closest('[data-clear-location]');
    if (clearLocation) {
        const form = clearLocation.closest('form');
        ['latitude', 'longitude', 'location_accuracy'].forEach((n) => (form.querySelector(`[name=${n}]`).value = ''));
        form.querySelector('[data-location-status]').textContent = 'Location removed.';
    }
});

// Visit form: picking a doctor adds the products mapped to that doctor when no product is chosen yet.
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-contact-select]');
    if (!select) return;
    const form = select.closest('form');
    const map = JSON.parse(form.dataset.doctorProducts || '{}');
    const rows = document.getElementById('product-rows');
    if (!rows || !map[select.value]) return;
    const chosen = Array.from(rows.querySelectorAll('[data-row] select')).some((s) => s.value !== '');
    if (chosen) return;
    rows.querySelectorAll('[data-row]').forEach((row) => row.remove());
    map[select.value].forEach((productId) => addRow(rows, { product_id: productId }));
});

document.querySelectorAll('select[data-searchable]').forEach(enhanceSearchableSelect);

// Order form: default rates from the customer type, and live line/order totals.
// Display only: the server recomputes every amount when the order is saved.
(function orderForm() {
    const form = document.querySelector('form[data-order-form]');
    if (!form) return;

    const products = JSON.parse(form.dataset.products || '{}');
    const customerTypes = JSON.parse(form.dataset.customerTypes || '{}');
    const customerSelect = form.querySelector('[name=customer_id]');
    const rows = document.getElementById('order-lines');
    const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
    const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;

    const basisRate = (productId) => {
        const p = products[productId];
        if (!p) return '';
        return customerTypes[customerSelect.value] === 'chemist' ? p.retailer_rate : p.stockist_rate;
    };

    function recalc() {
        let gross = 0, discount = 0, tax = 0;
        rows.querySelectorAll('[data-row]').forEach((row) => {
            const productId = row.querySelector('[name$="[product_id]"]').value;
            const p = products[productId];
            const qty = parseInt(row.querySelector('[name$="[qty]"]').value, 10) || 0;
            const rate = parseFloat(row.querySelector('[name$="[rate]"]').value) || 0;
            const disc = parseFloat(row.querySelector('[name$="[discount_percent]"]').value) || 0;
            const g = round2(qty * rate);
            const d = round2(g * disc / 100);
            const t = round2((g - d) * (p ? parseFloat(p.gst) : 0) / 100);
            gross += g; discount += d; tax += t;
            row.querySelector('[data-line-gst]').textContent = p ? p.gst + '%' : '—';
            row.querySelector('[data-line-total]').textContent = productId ? inr.format(g - d + t) : '—';
            row.querySelector('[data-line-hint]').textContent = p
                ? `MRP ${inr.format(p.mrp)}` + (p.scheme ? ` · Scheme ${p.scheme}` : '')
                : '';
        });
        form.querySelector('[data-total=gross]').textContent = inr.format(gross);
        form.querySelector('[data-total=discount]').textContent = inr.format(discount);
        form.querySelector('[data-total=tax]').textContent = inr.format(tax);
        form.querySelector('[data-total=grand]').textContent = inr.format(gross - discount + tax);
    }

    form.addEventListener('change', (event) => {
        const field = event.target;
        if (field.matches('[name$="[product_id]"]')) {
            const rate = field.closest('[data-row]').querySelector('[name$="[rate]"]');
            rate.value = basisRate(field.value);
            rate.dataset.manual = '';
        }
        if (field.matches('[name$="[rate]"]')) {
            field.dataset.manual = '1';
        }
        if (field === customerSelect) {
            // A new customer type changes the default rate of lines whose rate was not typed in.
            rows.querySelectorAll('[data-row]').forEach((row) => {
                const rate = row.querySelector('[name$="[rate]"]');
                const productId = row.querySelector('[name$="[product_id]"]').value;
                if (productId && !rate.dataset.manual) rate.value = basisRate(productId);
            });
        }
        recalc();
    });
    // Lines prefilled without a rate (e.g. from a visit) get the default rate.
    rows.querySelectorAll('[data-row]').forEach((row) => {
        const rate = row.querySelector('[name$="[rate]"]');
        const productId = row.querySelector('[name$="[product_id]"]').value;
        if (productId && rate.value === '') rate.value = basisRate(productId);
    });

    form.addEventListener('input', recalc);
    form.addEventListener('click', (event) => {
        if (event.target.closest('[data-add-row], [data-remove-row]')) setTimeout(recalc);
    });
    recalc();
})();

// Submit a GET filter/picker form as soon as its select changes: <select data-autosubmit>.
document.addEventListener('change', (event) => {
    if (event.target.matches('select[data-autosubmit], input[data-autosubmit]')) event.target.form.submit();
});

// Receipt allocation: <form data-allocation-form> with an amount field [data-receipt-amount] (or data-available on the form)
// and inputs [data-allocation][data-balance]. Shows allocated / left as advance, and fills oldest-first on request.
(() => {
    const form = document.querySelector('form[data-allocation-form]');
    if (!form) return;
    const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
    const amountField = form.querySelector('[data-receipt-amount]');
    const inputs = [...form.querySelectorAll('[data-allocation]')];
    const available = () => Math.round((amountField ? parseFloat(amountField.value) || 0 : parseFloat(form.dataset.available) || 0) * 100);

    function refresh() {
        const allocated = inputs.reduce((sum, input) => sum + Math.round((parseFloat(input.value) || 0) * 100), 0);
        const left = available() - allocated;
        form.querySelector('[data-allocated]').textContent = inr.format(allocated / 100);
        const leftEl = form.querySelector('[data-left]');
        leftEl.textContent = left < 0 ? `${inr.format(-left / 100)} too much` : inr.format(left / 100);
        leftEl.classList.toggle('text-red-700', left < 0);
    }

    form.querySelector('[data-auto-allocate]')?.addEventListener('click', () => {
        let left = available();
        inputs.forEach((input) => {
            const take = Math.min(left, Math.round(parseFloat(input.dataset.balance) * 100));
            input.value = take > 0 ? (take / 100).toFixed(2) : '';
            left -= Math.max(take, 0);
        });
        refresh();
    });
    form.querySelector('[data-clear-allocations]')?.addEventListener('click', () => {
        inputs.forEach((input) => { input.value = ''; });
        refresh();
    });
    form.addEventListener('input', refresh);
    refresh();
})();

// Period filter: preset chips submit at once (without the custom dates); "Custom" reveals the date fields.
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-period-custom-toggle]');
    if (!toggle) return;
    const box = toggle.closest('form').querySelector('[data-period-custom]');
    box?.classList.toggle('hidden');
    box?.querySelector('input')?.focus();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.target.closest('[data-period-custom]')) {
        event.preventDefault();
        event.target.form.requestSubmit(event.target.form.querySelector('[data-period-apply]'));
    }
});
document.addEventListener('submit', (event) => {
    const submitter = event.submitter;
    if (submitter?.name === 'period' && submitter.value !== 'custom') {
        event.target.querySelectorAll('[data-period-custom] input').forEach((input) => { input.disabled = true; });
    }
});

// Report "Print / Save as PDF": the browser's print dialog can save the page as a PDF.
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-print]')) window.print();
});

// Expense form: travel with kilometres is paid at the per-km rate, so the amount is worked out and locked.
function syncExpenseAmount(form) {
    const rate = parseFloat(form.dataset.kmRate || '0');
    const category = form.querySelector('[data-expense-category]');
    const km = form.querySelector('[data-expense-km]');
    const amount = form.querySelector('[data-expense-amount]');
    if (!category || !km || !amount) return;
    const auto = rate > 0 && category.value === 'travel' && parseFloat(km.value) > 0;
    amount.readOnly = auto;
    amount.classList.toggle('bg-slate-50', auto);
    if (auto) amount.value = (Math.round(parseFloat(km.value) * rate * 100) / 100).toFixed(2);
}
document.addEventListener('input', (event) => {
    const form = event.target.closest('[data-expense-form]');
    if (form) syncExpenseAmount(form);
});
document.addEventListener('change', (event) => {
    const form = event.target.closest('[data-expense-form]');
    if (form) syncExpenseAmount(form);
});
document.querySelectorAll('[data-expense-form]').forEach(syncExpenseAmount);


// ---------------------------------------------------------------------------------------------
// Polish: toasts, phone tables, filters, number count-up and button loading states.
// ---------------------------------------------------------------------------------------------

function dismissToast(toast) {
    toast.style.opacity = '0';
    toast.style.transform = 'translateY(-8px) scale(0.98)';
    setTimeout(() => toast.remove(), 300);
}
document.querySelectorAll('[data-toast][data-autodismiss]').forEach((toast) => {
    let timer = setTimeout(() => dismissToast(toast), Number(toast.dataset.autodismiss));
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.addEventListener('mouseleave', () => { timer = setTimeout(() => dismissToast(toast), 2000); });
});
document.addEventListener('click', (event) => {
    const close = event.target.closest('[data-toast-close]');
    if (close) dismissToast(close.closest('[data-toast]'));
});

// Tables turn into stacked cards on phones: each cell gets its column name as a label.
function stackTables(root = document) {
    root.querySelectorAll('table.table:not([data-stack]):not([data-no-stack])').forEach((table) => {
        const headers = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent.trim());
        if (!headers.length) return;
        table.querySelectorAll('tbody tr, tfoot tr').forEach((row) => {
            let col = 0;
            Array.from(row.children).forEach((cell) => {
                if (!cell.hasAttribute('data-label')) cell.setAttribute('data-label', headers[col] ?? '');
                col += Number(cell.getAttribute('colspan') || 1);
            });
        });
        table.setAttribute('data-stack', '');
    });
}
stackTables();

// On phones, GET filter forms fold behind a "Filters" button that shows how many are in use.
function foldFilters() {
    if (window.innerWidth >= 640) return;
    document.querySelectorAll('main form.card').forEach((form) => {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.dataset.folded || form.querySelector('[data-period-chips]')) return;
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]), select'));
        if (fields.length < 2) return;
        const used = fields.filter((f) => f.value && f.value !== '' && !(f.tagName === 'SELECT' && f.selectedIndex === 0 && f.options[0]?.value === '')).length;
        form.dataset.folded = '1';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-secondary mb-4 w-full justify-between';
        button.innerHTML = `<span class="flex items-center gap-2"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/></svg>Filters</span>`
            + (used ? `<span class="badge bg-brand-50 text-brand-700">${used} in use</span>` : '<span class="text-xs text-slate-400">Tap to show</span>');
        const hasErrors = form.querySelector('.form-error');
        if (!hasErrors) form.classList.add('hidden');
        button.addEventListener('click', () => form.classList.toggle('hidden'));
        form.before(button);
    });
}
foldFilters();

// Numbers count up when they appear: <p data-countup>₹1,23,456.00</p>.
function countUp(el) {
    const text = el.textContent.trim();
    const match = text.match(/^([^0-9-]*)(-?[0-9][0-9,]*(?:\.[0-9]+)?)(.*)$/);
    if (!match) return;
    const [, prefix, num, suffix] = match;
    const target = parseFloat(num.replace(/,/g, ''));
    if (!isFinite(target) || target === 0) return;
    const decimals = (num.split('.')[1] || '').length;
    const indian = /,\d{2},/.test(num) || prefix.includes('₹');
    const fmt = new Intl.NumberFormat(indian ? 'en-IN' : 'en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals, useGrouping: num.includes(',') || indian });
    const duration = 900;
    const start = performance.now();
    const step = (now) => {
        const t = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - t, 3);
        el.textContent = prefix + fmt.format(target * eased) + suffix;
        if (t < 1) requestAnimationFrame(step); else el.textContent = text;
    };
    requestAnimationFrame(step);
}
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const seen = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                seen.unobserve(entry.target);
                countUp(entry.target);
            }
        });
    }, { threshold: 0.4 });
    document.querySelectorAll('[data-countup]').forEach((el) => seen.observe(el));
}

// Pressed submit buttons show a spinner, and a form cannot be sent twice while the page loads.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const form = event.target;
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' || form.target === '_blank') return;
    if (form.dataset.submitting) {
        event.preventDefault();
        return;
    }
    form.dataset.submitting = '1';
    event.submitter?.classList.add('is-loading');
});
// Coming back with the browser's back button restores a fresh state.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting]').forEach((f) => delete f.dataset.submitting);
    document.querySelectorAll('.is-loading').forEach((b) => b.classList.remove('is-loading'));
});
