document.addEventListener('DOMContentLoaded', () => {
    const btnShowAddForm = document.getElementById('btnShowAddForm');
    const addTagFormBox = document.getElementById('addTagFormBox');
    const btnCancelTag = document.getElementById('btnCancelTag');
    const newTagNameInput = document.getElementById('newTagName');

    const colorCircles = document.querySelectorAll('.color-circle');
    const selectedColorInput = document.getElementById('selectedColorInput');

    // Відкрити форму
    if (btnShowAddForm && addTagFormBox) {
        btnShowAddForm.addEventListener('click', () => {
            btnShowAddForm.style.display = 'none';
            addTagFormBox.classList.add('active');
            newTagNameInput.focus();
        });
    }

    // Скасувати (сховати форму)
    if (btnCancelTag) {
        btnCancelTag.addEventListener('click', () => {
            addTagFormBox.classList.remove('active');
            btnShowAddForm.style.display = 'flex';
            newTagNameInput.value = ''; // Очищаємо поле
        });
    }

    // Вибір кольору
    colorCircles.forEach(circle => {
        circle.addEventListener('click', function () {
            // Знімаємо виділення з усіх
            colorCircles.forEach(c => c.classList.remove('selected'));

            // Додаємо виділення на натиснутий
            this.classList.add('selected');

            // Записуємо колір у прихований input
            selectedColorInput.value = this.getAttribute('data-color');
        });
    });
});