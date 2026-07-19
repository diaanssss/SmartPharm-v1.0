// Ми більше не оголошуємо CURRENT_USER_ID тут, бо вона вже є в index.php!

function switchUser(userId) {
    // 1. Скидаємо активні класи
    document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.schedule-container').forEach(el => el.classList.remove('active'));

    // 2. Шукаємо нові активні елементи
    const selectedTab = document.querySelector(`.tab[data-user-id="${userId}"]`);
    const selectedContainer = document.getElementById(`schedule-${userId}`);

    // 3. Якщо елементи існують, оновлюємо візуал
    if (selectedTab && selectedContainer) {
        selectedTab.classList.add('active');
        selectedContainer.classList.add('active');

        const taken = parseInt(selectedContainer.getAttribute('data-taken')) || 0;
        const total = parseInt(selectedContainer.getAttribute('data-total')) || 0;

        document.getElementById('header-stats-text').innerText = `${taken}/${total}`;

        const progressPercent = total === 0 ? 0 : (taken / total) * 100;
        document.getElementById('header-progress-bar').style.width = `${progressPercent}%`;
    }
}

// Запускаємо перемикання при першому завантаженні сторінки
document.addEventListener('DOMContentLoaded', () => {
    switchUser(CURRENT_USER_ID);
});

async function toggleStatus(event, logId, status, btnElement, userId) {
    // 1. Зупиняємо розгортання картки
    if (event) {
        event.stopPropagation();
    }

    try {
        const response = await fetch('actions/update_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `log_id=${logId}&status=${status}`
        });

        const text = await response.text();
        let isSuccess = false;

        try {
            const data = JSON.parse(text);
            isSuccess = (data.success === true);
        } catch {
            isSuccess = (text.trim() === 'success');
        }

        if (isSuccess) {
            const card = btnElement.closest('.med-card');
            const container = document.getElementById(`schedule-${userId}`);

            // Беремо поточну кількість випитих ліків
            let currentTaken = 0;
            if (container) {
                currentTaken = parseInt(container.getAttribute('data-taken')) || 0;
            }

            if (status === 'taken') {
                btnElement.className = 'badge-taken';
                btnElement.innerHTML = '<span class="material-symbols-rounded" style="font-variation-settings: \'wght\' 600;">check</span> Прийнято';
                btnElement.onclick = function (e) { toggleStatus(e, logId, 'scheduled', this, userId); };

                if (card) card.classList.add('taken');
                // Додаємо +1 до прогресу
                if (container) container.setAttribute('data-taken', currentTaken + 1);

            } else {
                btnElement.className = 'btn-take';
                btnElement.innerHTML = '<span class="material-symbols-rounded" style="font-variation-settings: \'wght\' 600;">check</span> Випито';
                btnElement.onclick = function (e) { toggleStatus(e, logId, 'taken', this, userId); };

                if (card) card.classList.remove('taken');
                // Віднімаємо -1 від прогресу
                if (container) container.setAttribute('data-taken', Math.max(0, currentTaken - 1));
            }

            // Оновлюємо візуал смуги прогресу
            switchUser(userId);
        } else {
            console.error("Помилка бази даних:", text);
            alert("Помилка! База даних не оновилася.");
        }
    } catch (error) {
        console.error("Помилка JS:", error);
    }
}

window.addEventListener('DOMContentLoaded', () => {
    if (typeof CURRENT_USER_ID !== 'undefined') {
        switchUser(CURRENT_USER_ID);
    }
});

// Відкриття / закриття календаря
function toggleCalendar() {
    const calendar = document.getElementById('weekly-calendar');
    calendar.classList.toggle('show');
}

// Автоматична прокрутка календаря до активного дня при відкритті
function toggleCalendar() {
    const calendar = document.getElementById('weekly-calendar');
    calendar.classList.toggle('show');

    if (calendar.classList.contains('show')) {
        const activeDay = calendar.querySelector('.day-card.active');
        if (activeDay) {
            // Плавна прокрутка до активної дати, щоб вона була по центру
            activeDay.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    }
}

// Завантаження розкладу на іншу дату без перезавантаження сторінки (AJAX)
async function loadDate(dateString, displayDateStr, btnElement) {
    // 1. Оновлюємо візуал календаря
    document.querySelectorAll('.day-card').forEach(el => el.classList.remove('active'));
    btnElement.classList.add('active');

    // 2. Оновлюємо текст дати в шапці
    document.querySelector('.header-date').innerText = displayDateStr;

    try {
        // 3. Фоновий запит за розкладом
        const response = await fetch(`actions/get_schedule.php?date=${dateString}`);
        const html = await response.text();

        // 4. Вставляємо новий розклад у контейнер
        document.querySelector('.schedules-wrapper').innerHTML = html;

        // 5. визначаємо, чия вкладка зараз активна
        const activeTab = document.querySelector('.tab.active');
        let activeUserId = CURRENT_USER_ID;

        if (activeTab && activeTab.hasAttribute('data-user-id')) {
            activeUserId = activeTab.getAttribute('data-user-id');
        }

        // 6. Перемикаємось на цього користувача (щоб оновити зелену полосу прогресу і дроби)
        switchUser(activeUserId);

    } catch (error) {
        console.error("Помилка завантаження розкладу:", error);
    }
}

// Видалення прийому або курсу
async function deleteItem(type, id) {
    const message = type === 'course'
        ? 'Ви впевнені, що хочете назавжди видалити цей курс лікування для всіх днів?'
        : 'Видалити цей конкретний прийом ліків на сьогодні?';

    if (confirm(message)) {
        try {
            const response = await fetch('actions/delete_item.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `type=${type}&id=${id}`
            });

            const result = await response.text();
            if (result === 'success') {
                location.reload(); // Перезавантажуємо сторінку після успішного видалення
            } else {
                alert('Помилка при видаленні.');
            }
        } catch (error) {
            console.error('Помилка:', error);
        }
    }
}

