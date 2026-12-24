const sidebar = document.querySelector('[data-sidebar]');
const sidebarOverlay = document.querySelector('[data-sidebar-overlay]');

document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        sidebar?.classList.toggle('-translate-x-full');
        sidebarOverlay?.classList.toggle('hidden');
    });
});

sidebarOverlay?.addEventListener('click', () => {
    sidebar?.classList.add('-translate-x-full');
    sidebarOverlay.classList.add('hidden');
});

function setContainerDisabled(container, disabled) {
    container?.querySelectorAll('input, select').forEach((field) => {
        field.disabled = disabled;
    });
}

const pdvForm = document.querySelector('[data-pdv-form]');

if (pdvForm) {
    const serviceCheckboxes = Array.from(document.querySelectorAll('[data-service-checkbox]'));
    const selectedList = document.querySelector('[data-selected-services]');
    const summaryCount = document.querySelector('[data-summary-count]');
    const summarySubtotal = document.querySelector('[data-summary-subtotal]');
    const summaryTotal = document.querySelector('[data-summary-total]');
    const summaryPayment = document.querySelector('[data-summary-payment]');
    const singleAmount = document.querySelector('[data-single-amount]');
    const singleMethod = document.querySelector('[data-single-method]');
    const splitToggle = document.querySelector('[data-split-toggle]');
    const singleSection = document.querySelector('[data-single-payment]');
    const splitSection = document.querySelector('[data-split-payments]');
    const paymentKindRadios = Array.from(document.querySelectorAll('[data-payment-kind]'));
    const cardTypeRadios = Array.from(document.querySelectorAll('[data-card-type]'));
    const cardTypesContainer = document.querySelector('[data-card-types]');

    const fixedTotal = pdvForm.dataset.fixedTotal || '';
    const fixedCount = pdvForm.dataset.fixedCount || '';
    const fixedName = pdvForm.dataset.fixedName || '';

    function formatMoney(value) {
        return `R$ ${Number(value || 0).toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    }

    function getSelectedServices() {
        if (fixedTotal !== '') {
            return [{ id: null, name: fixedName || 'Serviço', price: Number(fixedTotal) }];
        }

        return serviceCheckboxes
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => ({
                id: checkbox.value,
                name: checkbox.dataset.name || 'Serviço',
                price: Number(checkbox.dataset.price || 0),
            }));
    }

    function renderSelectedServices() {
        if (!selectedList) {
            return;
        }

        selectedList.innerHTML = '';
        const services = getSelectedServices();

        if (services.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'text-sm text-zinc-500';
            empty.textContent = 'Nenhum serviço selecionado.';
            selectedList.appendChild(empty);
            return;
        }

        services.forEach((service) => {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 rounded-lg border border-ink-700 bg-ink-850 px-3 py-2 text-sm';

            const name = document.createElement('span');
            name.className = 'text-zinc-200';
            name.textContent = service.name;

            const right = document.createElement('div');
            right.className = 'flex items-center gap-3';

            const price = document.createElement('span');
            price.className = 'font-medium text-gold-300';
            price.textContent = formatMoney(service.price);
            right.appendChild(price);

            if (fixedTotal === '') {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'rounded px-1 text-xs text-red-300 transition hover:text-red-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-400/70';
                remove.textContent = 'Remover';
                remove.addEventListener('click', () => {
                    const checkbox = serviceCheckboxes.find((item) => item.value === service.id);
                    if (checkbox) {
                        checkbox.checked = false;
                        updateAll();
                    }
                });
                right.appendChild(remove);
            }

            row.appendChild(name);
            row.appendChild(right);
            selectedList.appendChild(row);
        });
    }

    function syncPaymentMethod() {
        const kind = paymentKindRadios.find((radio) => radio.checked)?.value || '';

        cardTypesContainer?.classList.toggle('hidden', kind !== 'card');

        if (!singleMethod) {
            return;
        }

        if (kind === 'pix') {
            singleMethod.value = 'pix';
        } else if (kind === 'cash') {
            singleMethod.value = 'cash';
        } else if (kind === 'card') {
            let selectedCard = cardTypeRadios.find((radio) => radio.checked);
            if (!selectedCard && cardTypeRadios[0]) {
                cardTypeRadios[0].checked = true;
                selectedCard = cardTypeRadios[0];
            }
            singleMethod.value = selectedCard?.value || 'credit_card';
        } else {
            singleMethod.value = '';
        }
    }

    function updatePaymentSummary() {
        if (!summaryPayment) {
            return;
        }

        if (splitToggle?.checked) {
            summaryPayment.textContent = 'Dividido';
            return;
        }

        const kind = paymentKindRadios.find((radio) => radio.checked)?.value || '';

        if (kind === 'pix') {
            summaryPayment.textContent = 'Pix';
        } else if (kind === 'cash') {
            summaryPayment.textContent = 'Dinheiro';
        } else if (kind === 'card') {
            const card = cardTypeRadios.find((radio) => radio.checked)?.value || 'credit_card';
            summaryPayment.textContent = card === 'debit_card' ? 'Cartão de débito' : 'Cartão de crédito';
        } else {
            summaryPayment.textContent = 'Não selecionado';
        }
    }

    function updateSummary() {
        const services = getSelectedServices();
        const total = services.reduce((sum, service) => sum + service.price, 0);

        if (summaryCount) {
            summaryCount.textContent = fixedCount !== '' ? fixedCount : String(services.length);
        }
        if (summarySubtotal) {
            summarySubtotal.textContent = formatMoney(total);
        }
        if (summaryTotal) {
            summaryTotal.textContent = formatMoney(total);
        }
        if (singleAmount) {
            singleAmount.value = total > 0 ? total.toFixed(2) : '';
        }

        updatePaymentSummary();
    }

    function applySplitState() {
        const split = Boolean(splitToggle?.checked);

        singleSection?.classList.toggle('hidden', split);
        splitSection?.classList.toggle('hidden', !split);
        setContainerDisabled(singleSection, split);
        setContainerDisabled(splitSection, !split);
        updatePaymentSummary();
    }

    function updateAll() {
        renderSelectedServices();
        updateSummary();
    }

    serviceCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', updateAll);
    });

    paymentKindRadios.forEach((radio) => {
        radio.addEventListener('change', () => {
            syncPaymentMethod();
            updatePaymentSummary();
        });
    });

    cardTypeRadios.forEach((radio) => {
        radio.addEventListener('change', () => {
            syncPaymentMethod();
            updatePaymentSummary();
        });
    });

    splitToggle?.addEventListener('change', applySplitState);

    applySplitState();
    syncPaymentMethod();
    updateAll();

    let submitting = false;
    pdvForm.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }

        submitting = true;
        const submitButton = pdvForm.querySelector('[data-pdv-submit]');
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Registrando...';
        }
    });
}
