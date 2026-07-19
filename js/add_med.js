document.addEventListener('DOMContentLoaded', () => {
    // 1. Кастомний Dropdown
    const selectWrapper = document.querySelector('.custom-select-wrapper');
    const trigger = document.querySelector('.custom-select-trigger');
    const options = document.querySelectorAll('.custom-option');
    const hiddenInput = document.getElementById('form_release');
    const triggerIcon = document.getElementById('trigger-icon');
    const triggerText = document.getElementById('trigger-text');
    const qtyUnitDisplay = document.getElementById('qty-unit');

    trigger.addEventListener('click', () => {
        selectWrapper.classList.toggle('open');
    });

    // Закриття при кліку поза списком
    document.addEventListener('click', (e) => {
        if (!selectWrapper.contains(e.target)) {
            selectWrapper.classList.remove('open');
        }
    });

    options.forEach(option => {
        option.addEventListener('click', function () {
            // Очищаємо старий вибір
            options.forEach(opt => opt.classList.remove('selected'));
            this.classList.add('selected');

            // Оновлюємо значення
            const value = this.getAttribute('data-value');
            const icon = this.getAttribute('data-icon');
            const unit = this.getAttribute('data-unit');

            hiddenInput.value = value;
            triggerText.innerText = value;
            triggerIcon.innerText = icon;
            qtyUnitDisplay.innerText = unit;

            // Логіка: Якщо це флакони/туби, ставимо кількість 1, інакше 10
            if (unit === 'фл.' || unit === 'туба' || unit === 'амп.') {
                updateQuantity(1);
            } else {
                updateQuantity(10);
            }

            selectWrapper.classList.remove('open');
        });
    });

    // 2. Логіка кількості
    let currentQty = 10;
    const qtyInput = document.getElementById('quantity_val');
    const qtyDisplay = document.getElementById('qty-val');
    const btnMinus = document.getElementById('btn-minus');
    const btnPlus = document.getElementById('btn-plus');
    const presetBtns = document.querySelectorAll('.preset-btn');

    function updateQuantity(newVal) {
        if (newVal < 1) newVal = 1; // Менше 1 не буває
        currentQty = newVal;
        qtyInput.value = currentQty;
        qtyDisplay.innerText = currentQty;

        // Перевіряємо, чи збігається з шаблонами
        presetBtns.forEach(btn => {
            if (parseInt(btn.getAttribute('data-val')) === currentQty) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }

    btnMinus.addEventListener('click', () => updateQuantity(currentQty - 1));
    btnPlus.addEventListener('click', () => updateQuantity(currentQty + 1));

    presetBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            updateQuantity(parseInt(this.getAttribute('data-val')));
        });
    });

    // 3. Логіка вибору тегів
    const tagChips = document.querySelectorAll('.tag-chip');
    const selectedTagsInput = document.getElementById('selected_tags_input');
    let selectedTagsArr = [];

    tagChips.forEach(chip => {
        chip.addEventListener('click', function () {
            const tagId = this.getAttribute('data-id');

            // Перемикаємо візуальний клас
            this.classList.toggle('selected');

            // Додаємо або видаляємо з масиву
            if (this.classList.contains('selected')) {
                selectedTagsArr.push(tagId);
            } else {
                selectedTagsArr = selectedTagsArr.filter(id => id !== tagId);
            }

            // Записуємо в прихований input для відправки форми (наприклад: "1,4,5")
            selectedTagsInput.value = selectedTagsArr.join(',');
        });
    });

    // 4. Логіка пошуку ліків у довіднику
    const nameInput = document.getElementById('med_name_input');
    const medIdInput = document.getElementById('med_id_input');
    const autocompleteList = document.getElementById('autocomplete-list');
    let searchTimeout = null;

    nameInput.addEventListener('input', function () {
        clearTimeout(searchTimeout);
        const query = this.value.trim();

        // Якщо користувач почав редагувати текст, скидаємо med_id (це тепер кастомний препарат)
        medIdInput.value = '';

        if (query.length < 2) {
            autocompleteList.style.display = 'none';
            return;
        }

        // Чекаємо 300мс після останнього натискання клавіші
        searchTimeout = setTimeout(async () => {
            try {
                const response = await fetch(`actions/api_search_meds.php?q=${encodeURIComponent(query)}`);
                const data = await response.json();

                autocompleteList.innerHTML = ''; // Очищаємо старі результати

                if (data.length > 0) {
                    data.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'autocomplete-item';
                        div.innerHTML = `
                            <div class="autocomplete-name">${item.name}</div>
                            <div class="autocomplete-form">${item.form_release || 'Форма не вказана'}</div>
                        `;

                        // Що відбувається при кліку на препарат з бази
                        div.addEventListener('click', () => {
                            nameInput.value = item.name; // Заповнюємо поле
                            medIdInput.value = item.med_id; // Зберігаємо ID бази
                            autocompleteList.style.display = 'none'; // Ховаємо список

                            // Шукаємо таку саму форму випуску і клікаємо на неї
                            if (item.form_release) {
                                const options = document.querySelectorAll('.custom-option');
                                options.forEach(opt => {
                                    if (opt.getAttribute('data-value').toLowerCase() === item.form_release.toLowerCase()) {
                                        opt.click(); // Імітуємо клік користувача по формі
                                    }
                                });
                            }
                        });
                        autocompleteList.appendChild(div);
                    });
                    autocompleteList.style.display = 'flex';
                } else {
                    autocompleteList.style.display = 'none';
                }
            } catch (error) {
                console.error("Помилка пошуку:", error);
            }
        }, 300);
    });

    // Ховати список, якщо клікнули десь в іншому місці
    document.addEventListener('click', (e) => {
        if (!nameInput.contains(e.target) && !autocompleteList.contains(e.target)) {
            autocompleteList.style.display = 'none';
        }
    });
});
