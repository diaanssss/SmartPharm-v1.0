document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('searchInput');
    const inventoryCards = document.querySelectorAll('.inv-card');
    const filterBtns = document.querySelectorAll('.tag-filter-btn');

    let currentQuery = '';
    let currentFilter = 'all';

    // Головна функція оновлення списку
    function updateDisplay() {
        inventoryCards.forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const tags = card.getAttribute('data-tags') || '';

            // Перевіряємо, чи підходить картка під пошук і під фільтр
            const matchesSearch = name.includes(currentQuery);
            const matchesFilter = (currentFilter === 'all') || tags.includes(currentFilter);

            if (matchesSearch && matchesFilter) {
                card.style.display = 'flex';
            } else {
                card.style.display = 'none';
            }
        });
    }

    // Слухаємо поле пошуку
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            currentQuery = this.value.toLowerCase().trim();
            updateDisplay();
        });
    }

    // Слухаємо кнопки фільтрів
    filterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            // Знімаємо статус "активний" з усіх кнопок
            filterBtns.forEach(b => b.classList.remove('active-filter'));

            // Робимо натиснуту кнопку активною
            btn.classList.add('active-filter');

            // Беремо назву фільтру і оновлюємо екран
            currentFilter = btn.getAttribute('data-filter');
            updateDisplay();
        });
    });
});