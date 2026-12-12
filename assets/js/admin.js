/**
 * Головний клієнтський модуль адміністративної панелі CyberFix.
 * Забезпечує живий пошук, AJAX-пагінацію, валідацію форм, роботу модальних вікон та автозаповнення.
 */

document.addEventListener('DOMContentLoaded', () => {
    initLiveSearch();
    initAjaxPagination();
    initConfirmActions();
    initPasswordValidators();
    initOrderForm();
    initModalBackdropClose();

    const printBtn = document.getElementById('printReceiptBtn');
    if (printBtn) {
        printBtn.addEventListener('click', () => window.print());
    }
});

/**
 * Ініціалізує миттєвий AJAX-пошук із затримкою введення (debounce) та скасуванням попередніх запитів.
 *
 * @returns {void}
 */
function initLiveSearch() {
    const searchInput = document.getElementById('liveSearchInput');
    if (!searchInput) {
        return;
    }

    const pageUrl = searchInput.dataset.searchUrl || window.location.pathname.split('/').pop();
    const containerId = searchInput.dataset.resultsContainer;
    const filterIds = (searchInput.dataset.filters || '')
        .split(',')
        .map((id) => id.trim())
        .filter(Boolean);

    const clearBtn = document.getElementById('clearSearchBtn');
    const resultsContainer = containerId ? document.getElementById(containerId) : null;
    const filterHiddenQ = document.getElementById('filterHiddenQ');

    let activeController = null;
    let debounceTimer = null;

    /**
     * Виконує асинхронний запит із поточними фільтрами та оновлює контейнер результатів.
     *
     * @param {string} queryVal Пошуковий запит користувача.
     * @returns {void}
     */
    function fetchResults(queryVal) {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        if (filterHiddenQ) {
            filterHiddenQ.value = queryVal;
        }
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', queryVal.length === 0);
        }

        const params = new URLSearchParams();
        if (queryVal !== '') {
            params.set('q', queryVal);
        }

        filterIds.forEach((id) => {
            const el = document.getElementById(id);
            if (!el || !el.name) {
                return;
            }
            const val = el.value.trim();
            if (val === '') {
                return;
            }
            if (el.type === 'number' && parseFloat(val) <= 0) {
                return;
            }
            if (el.name === 'engineer_id' && val === '0') {
                return;
            }
            params.set(el.name, val);
        });

        const newUrl = pageUrl + (params.toString() ? '?' + params.toString() : '');
        window.history.replaceState({}, '', newUrl);

        fetch(newUrl, { signal: activeController.signal })
            .then((res) => res.text())
            .then((html) => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newBox = containerId ? doc.getElementById(containerId) : null;
                if (newBox && resultsContainer) {
                    resultsContainer.innerHTML = newBox.innerHTML;
                }
            })
            .catch((err) => {
                if (err.name !== 'AbortError') {
                    console.error('Live search error:', err);
                }
            });
    }

    searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const val = searchInput.value;
        debounceTimer = setTimeout(() => fetchResults(val), 200);
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            searchInput.value = '';
            searchInput.focus();
            fetchResults('');
        });
    }
}

/**
 * Перехоплює кліки по кнопках пагінації та завантажує сторінку таблиці без перезавантаження вікна.
 *
 * @returns {void}
 */
function initAjaxPagination() {
    document.addEventListener('click', (event) => {
        const link = event.target.closest('.pagination-links a');
        if (!link) {
            return;
        }

        const resultsContainer = link.closest('[id$="ResultsContainer"]');
        if (!resultsContainer) {
            return;
        }

        event.preventDefault();
        const targetUrl = link.href;

        fetch(targetUrl)
            .then((res) => res.text())
            .then((html) => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newContainer = doc.getElementById(resultsContainer.id);

                if (newContainer) {
                    resultsContainer.innerHTML = newContainer.innerHTML;
                    window.history.pushState({}, '', targetUrl);
                    resultsContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    window.location.href = targetUrl;
                }
            })
            .catch(() => {
                window.location.href = targetUrl;
            });
    });
}

/**
 * Делегує підтвердження критичних дій (видалення записів) через атрибут data-confirm.
 *
 * @returns {void}
 */
function initConfirmActions() {
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-confirm]');
        if (!trigger) {
            return;
        }

        let message = trigger.getAttribute('data-confirm') || '';
        if (message.includes('{order_id}')) {
            const orderId = document.getElementById('edit_order_id')?.value || '';
            message = message.replace('{order_id}', orderId);
        }

        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });
}

/**
 * Перевіряє пароль на відповідність політиці безпеки (мін. 8 символів, регістр, цифра, спецсимвол).
 *
 * @param {string} pwd Пароль для перевірки.
 * @returns {boolean}
 */
function checkPasswordStrength(pwd) {
    return (
        pwd.length >= 8 &&
        /[A-Z]/.test(pwd) &&
        /[a-z]/.test(pwd) &&
        /[0-9]/.test(pwd) &&
        /[^A-Za-z0-9]/.test(pwd)
    );
}

/**
 * Прив'язує інтерактивну перевірку складності пароля до поля вводу та форми відправки.
 *
 * @param {string} inputId Ідентифікатор поля пароля.
 * @param {string} hintId Ідентифікатор текстової підказки.
 * @param {string} formId Ідентифікатор форми.
 * @returns {void}
 */
function attachPasswordValidator(inputId, hintId, formId) {
    const input = document.getElementById(inputId);
    const hint = document.getElementById(hintId);
    const form = document.getElementById(formId);
    if (!input || !hint || !form) {
        return;
    }

    input.addEventListener('input', () => {
        const val = input.value;
        hint.classList.remove('text-success', 'text-danger', 'text-muted');

        if (val === '') {
            hint.classList.add('text-muted');
            hint.textContent = 'Must contain: 8+ chars, uppercase, lowercase, digit, special symbol.';
            return;
        }

        if (checkPasswordStrength(val)) {
            hint.classList.add('text-success');
            hint.textContent = 'Strong password ✓';
        } else {
            hint.classList.add('text-danger');
            hint.textContent = 'Weak password: needs 8+ chars, A-Z, a-z, 0-9 and symbol (!@#$...).';
        }
    });

    form.addEventListener('submit', (event) => {
        const val = input.value;
        if (val !== '' && !checkPasswordStrength(val)) {
            event.preventDefault();
            window.alert('Please enter a strong password (at least 8 characters, uppercase & lowercase letters, a digit, and a special character).');
            input.focus();
        }
    });
}

/**
 * Ініціалізує валідатори паролів для форм додавання та редагування працівників.
 *
 * @returns {void}
 */
function initPasswordValidators() {
    attachPasswordValidator('add_password', 'add_pass_hint', 'addEmployeeForm');
    attachPasswordValidator('edit_password', 'edit_pass_hint', 'editEmployeeForm');
}

/**
 * Ініціалізує обробники подій для форми оформлення та модального вікна редагування замовлень.
 *
 * @returns {void}
 */
function initOrderForm() {
    const clientSelect = document.getElementById('existing_client_select');
    const deviceSelect = document.getElementById('existing_device_select');
    const serviceSelect = document.getElementById('initial_service_select');
    const engineerSelect = document.getElementById('lead_employee_select');
    const payStatusSelect = document.getElementById('edit_payment_status');

    if (clientSelect) {
        clientSelect.addEventListener('change', autoFillClientData);
    }
    if (deviceSelect) {
        deviceSelect.addEventListener('change', autoFillDeviceData);
    }
    if (serviceSelect) {
        serviceSelect.addEventListener('change', updateOrderEstimate);
    }
    if (engineerSelect) {
        engineerSelect.addEventListener('change', updateOrderEstimate);
    }
    if (payStatusSelect) {
        payStatusSelect.addEventListener('change', togglePaymentMethodField);
    }

    document.addEventListener('click', (event) => {
        const editBtn = event.target.closest('.js-edit-order-btn');
        if (!editBtn) {
            return;
        }

        openEditOrderModal(
            editBtn.dataset.orderId || '',
            editBtn.dataset.status || 'Accepted',
            editBtn.dataset.employeeId || '',
            editBtn.dataset.cost || '0.00',
            editBtn.dataset.paymentStatus || 'Unpaid',
            editBtn.dataset.paymentMethod || '',
            editBtn.dataset.deadline || ''
        );
    });

    document.querySelectorAll('.js-close-order-modal').forEach((btn) => {
        btn.addEventListener('click', closeEditOrderModal);
    });

    if (serviceSelect || engineerSelect) {
        updateOrderEstimate();
    }
}

/**
 * Зчитує JSON-масив усіх пристроїв клієнтів із прихованого DOM-елемента.
 *
 * @returns {Array<Object>}
 */
function getAllClientDevices() {
    const dataEl = document.getElementById('clientDevicesData');
    if (!dataEl) {
        return [];
    }

    try {
        return JSON.parse(dataEl.textContent || '[]');
    } catch {
        return [];
    }
}

/**
 * Автоматично заповнює поля контактів клієнта та формує список його пристроїв при виборі зі списку.
 *
 * @returns {void}
 */
function autoFillClientData() {
    const select = document.getElementById('existing_client_select');
    if (!select) {
        return;
    }

    const selectedOption = select.options[select.selectedIndex];
    const nameInput = document.getElementById('client_name');
    const phoneInput = document.getElementById('client_phone');
    const emailInput = document.getElementById('client_email');
    const deviceSelect = document.getElementById('existing_device_select');

    deviceSelect.innerHTML = '<option value="">-- New Device (fill fields below) --</option>';

    if (select.value !== '') {
        const clientId = parseInt(select.value, 10);
        nameInput.value = selectedOption.getAttribute('data-name') || '';
        phoneInput.value = selectedOption.getAttribute('data-phone') || '';
        emailInput.value = selectedOption.getAttribute('data-email') || '';

        nameInput.readOnly = true;
        phoneInput.readOnly = true;
        emailInput.readOnly = true;

        const allDevices = getAllClientDevices();
        const clientDevices = allDevices.filter((d) => parseInt(d.client_id, 10) === clientId);

        if (clientDevices.length > 0) {
            deviceSelect.disabled = false;
            clientDevices.forEach((dev) => {
                const opt = document.createElement('option');
                opt.value = dev.device_id;
                opt.textContent = `#${dev.device_id} — ${dev.brand} ${dev.model} (S/N: ${dev.serial_number || 'N/A'})`;
                opt.setAttribute('data-type', dev.type_id);
                opt.setAttribute('data-brand', dev.brand);
                opt.setAttribute('data-model', dev.model);
                opt.setAttribute('data-serial', dev.serial_number || '');
                deviceSelect.appendChild(opt);
            });
        } else {
            deviceSelect.disabled = true;
        }
    } else {
        nameInput.value = '';
        phoneInput.value = '';
        emailInput.value = '';

        nameInput.readOnly = false;
        phoneInput.readOnly = false;
        emailInput.readOnly = false;
        deviceSelect.disabled = true;
    }

    autoFillDeviceData();
}

/**
 * Автоматично заповнює або розблоковує поля характеристик пристрою залежно від вибору в селекті.
 *
 * @returns {void}
 */
function autoFillDeviceData() {
    const deviceSelect = document.getElementById('existing_device_select');
    if (!deviceSelect) {
        return;
    }

    const selectedOption = deviceSelect.options[deviceSelect.selectedIndex];
    const typeSelect = document.getElementById('device_type_id');
    const brandInput = document.getElementById('device_brand');
    const modelInput = document.getElementById('device_model');
    const serialInput = document.getElementById('device_serial');

    if (deviceSelect.value !== '') {
        typeSelect.value = selectedOption.getAttribute('data-type') || '';
        brandInput.value = selectedOption.getAttribute('data-brand') || '';
        modelInput.value = selectedOption.getAttribute('data-model') || '';
        serialInput.value = selectedOption.getAttribute('data-serial') || '';

        typeSelect.disabled = true;
        brandInput.readOnly = true;
        modelInput.readOnly = true;
        serialInput.readOnly = true;
    } else {
        brandInput.value = '';
        modelInput.value = '';
        serialInput.value = '';

        typeSelect.disabled = false;
        brandInput.readOnly = false;
        modelInput.readOnly = false;
        serialInput.readOnly = false;
    }
}

/**
 * Розраховує попередню вартість замовлення та орієнтовну дату дедлайну з урахуванням черги майстра.
 *
 * @returns {void}
 */
function updateOrderEstimate() {
    const srvSelect = document.getElementById('initial_service_select');
    const engSelect = document.getElementById('lead_employee_select');
    const priceInput = document.getElementById('total_cost_input');
    const hint = document.getElementById('deadline_preview_hint');

    let serviceHours = 1.0;
    if (srvSelect) {
        const opt = srvSelect.options[srvSelect.selectedIndex];
        const price = opt?.getAttribute('data-price');
        serviceHours = parseFloat(opt?.getAttribute('data-hours') || '1.0');
        if (priceInput) {
            priceInput.value = (price !== null && price !== '') ? parseFloat(price).toFixed(2) : '10.00';
        }
    }

    if (engSelect && hint) {
        const engOpt = engSelect.options[engSelect.selectedIndex];
        const queuedHours = parseFloat(engOpt?.getAttribute('data-queued-hours') || '0');
        const totalDays = Math.max(1, Math.ceil((queuedHours + serviceHours) / 6.0));
        const estDate = new Date();
        estDate.setDate(estDate.getDate() + totalDays);

        const yyyy = estDate.getFullYear();
        const mm = String(estDate.getMonth() + 1).padStart(2, '0');
        const dd = String(estDate.getDate()).padStart(2, '0');
        hint.textContent = `Auto-deadline: ${yyyy}-${mm}-${dd} 18:00 (${totalDays} work day${totalDays > 1 ? 's' : ''} incl. queue)`;
    }
}

/**
 * Керує доступністю поля способу оплати залежно від обраного статусу оплати замовлення.
 *
 * @returns {void}
 */
function togglePaymentMethodField() {
    const payStatus = document.getElementById('edit_payment_status');
    const payMethod = document.getElementById('edit_payment_method');
    if (!payStatus || !payMethod) {
        return;
    }

    if (payStatus.value === 'Unpaid') {
        payMethod.value = '';
        payMethod.disabled = true;
    } else {
        payMethod.disabled = false;
        if (payMethod.value === '') {
            payMethod.value = 'Card';
        }
    }
}

/**
 * Відкриває модальне вікно редагування замовлення та заповнює його поточними даними наряду.
 *
 * @param {string} orderId Ідентифікатор замовлення.
 * @param {string} status Поточний статус замовлення.
 * @param {string} employeeId Ідентифікатор відповідального інженера.
 * @param {string} totalCost Поточна вартість ремонту.
 * @param {string} paymentStatus Статус оплати.
 * @param {string} paymentMethod Спосіб оплати.
 * @param {string} deadlineVal Дедлайн виконання у форматі datetime-local.
 * @returns {void}
 */
function openEditOrderModal(orderId, status, employeeId, totalCost, paymentStatus, paymentMethod, deadlineVal) {
    const modal = document.getElementById('editOrderModal');
    if (!modal) {
        return;
    }

    document.getElementById('modal_order_title').textContent = 'Edit Order #' + orderId;
    document.getElementById('edit_order_id').value = orderId;
    document.getElementById('edit_order_status').value = status;

    const empField = document.getElementById('edit_lead_employee_id');
    const costField = document.getElementById('edit_total_cost');
    const payStatusField = document.getElementById('edit_payment_status');
    const payMethodField = document.getElementById('edit_payment_method');
    const deadlineField = document.getElementById('edit_deadline');

    if (empField) {
        empField.value = employeeId;
    }
    if (costField) {
        costField.value = totalCost;
    }
    if (deadlineField) {
        deadlineField.value = deadlineVal || '';
    }
    if (payStatusField) {
        payStatusField.value = paymentStatus || 'Unpaid';
    }
    if (payMethodField) {
        payMethodField.value = paymentMethod || '';
    }

    togglePaymentMethodField();
    modal.classList.add('active');
}

/**
 * Закриває модальне вікно редагування замовлення.
 *
 * @returns {void}
 */
function closeEditOrderModal() {
    const modal = document.getElementById('editOrderModal');
    if (modal) {
        modal.classList.remove('active');
    }
}

/**
 * Додає закриття модального вікна при кліку на затемнений фон або натисканні клавіші Escape.
 *
 * @returns {void}
 */
function initModalBackdropClose() {
    const editOrderModal = document.getElementById('editOrderModal');
    if (editOrderModal) {
        editOrderModal.addEventListener('click', (event) => {
            if (event.target === editOrderModal) {
                closeEditOrderModal();
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && editOrderModal?.classList.contains('active')) {
            closeEditOrderModal();
        }
    });
}
