<?php
session_start();
require_once 'config/db.php';

// Перевіряємо, чи є в сесії ID користувача. Якщо немає - відправляємо на вхід
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$current_user_id = $_SESSION['user_id'];
$family_id = $_SESSION['family_id'];

// Масив форм випуску
$formats = [
    'Таблетки' => ['icon' => 'pill', 'unit' => 'шт.'],
    'Капсули'  => ['icon' => 'pill', 'unit' => 'шт.'],
    'Порошок'  => ['icon' => 'medical_services', 'unit' => 'пак.'],
    'Сироп'    => ['icon' => 'medication_liquid', 'unit' => 'фл.'],
    'Краплі'   => ['icon' => 'water_drop', 'unit' => 'фл.'],
    'Спрей'    => ['icon' => 'air_freshener', 'unit' => 'фл.'],
    'Ампули'   => ['icon' => 'vaccines', 'unit' => 'амп.'],
    'Мазь'     => ['icon' => 'healing', 'unit' => 'туба'],
    'Інше'     => ['icon' => 'medication', 'unit' => 'шт.']
];

// Отримуємо теги родини
$tags_stmt = $pdo->prepare("SELECT tag_id, tag_name, color_hex FROM tags WHERE family_id = ? ORDER BY tag_name ASC");
$tags_stmt->execute([$family_id]);
$all_tags = $tags_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Додати ліки</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/add_med.css">
</head>
<body>
<div class="add-med-container">

    <div class="add-header">
        <button class="btn-back" onclick="history.back()">
            <span class="material-symbols-rounded">arrow_back</span>
        </button>
        <div class="add-title">Додати ліки</div>
    </div>

    <div class="scroll-area">
        <form id="addMedForm" action="actions/process_add_med.php" method="POST">
            
            <div class="form-group">
                <label class="form-label">Назва препарату</label>
                <div class="input-wrapper" style="position: relative;">
                    <span class="material-symbols-rounded">search</span>
                    
                    <input type="text" name="custom_name" id="med_name_input" class="form-input" placeholder="напр., Парацетамол" required autocomplete="off">
                    
                    <input type="hidden" name="med_id" id="med_id_input" value="">
                    
                    <div id="autocomplete-list" class="autocomplete-list"></div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Форма випуску</label>
                <input type="hidden" name="form_release" id="form_release" value="Таблетки">
                
                <div class="custom-select-wrapper">
                    <div class="custom-select-trigger">
                        <div class="selected-option">
                            <div class="icon-box"><span class="material-symbols-rounded" id="trigger-icon">pill</span></div>
                            <span id="trigger-text">Таблетки</span>
                        </div>
                        <span class="material-symbols-rounded text-muted">expand_more</span>
                    </div>
                    
                    <div class="custom-options">
                        <?php foreach ($formats as $name => $data): ?>
                            <div class="custom-option <?= $name === 'Таблетки' ? 'selected' : '' ?>" 
                                 data-value="<?= $name ?>" 
                                 data-icon="<?= $data['icon'] ?>" 
                                 data-unit="<?= $data['unit'] ?>">
                                <div class="selected-option">
                                    <div class="icon-box" style="background: transparent;"><span class="material-symbols-rounded"><?= $data['icon'] ?></span></div>
                                    <span><?= $name ?></span>
                                </div>
                                <?php if ($name === 'Таблетки'): ?>
                                    <span class="material-symbols-rounded" style="color: var(--primary);">check</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Дозування <span>(опціонально)</span></label>
                <div class="input-wrapper">
                    <input type="text" name="dosage" class="form-input" placeholder="напр., 400 мг">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Кількість</label>
                <input type="hidden" name="quantity" id="quantity_val" value="10">
                
                <div class="qty-control">
                    <button type="button" class="btn-qty" id="btn-minus"><span class="material-symbols-rounded">remove</span></button>
                    <div class="qty-display">
                        <span id="qty-val">10</span> 
                        <span id="qty-unit" class="qty-unit">шт.</span>
                    </div>
                    <button type="button" class="btn-qty plus" id="btn-plus"><span class="material-symbols-rounded">add</span></button>
                </div>
                
                <div class="qty-presets">
                    <button type="button" class="preset-btn" data-val="5">5</button>
                    <button type="button" class="preset-btn active" data-val="10">10</button>
                    <button type="button" class="preset-btn" data-val="20">20</button>
                    <button type="button" class="preset-btn" data-val="30">30</button>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Термін придатності</label>
                <div class="input-wrapper">
                    <input type="text" name="expiry_date" class="form-input" 
                           placeholder="дд.мм.рррр" 
                           onfocus="(this.type='date')" 
                           onblur="if(!this.value) this.type='text'" 
                           style="width: 100%;">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" style="display: flex; justify-content: space-between;">Теги <span>(опціонально)</span></label>
                <input type="hidden" name="selected_tags" id="selected_tags_input" value="">
                
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <?php foreach ($all_tags as $tag): ?>
                        <div class="tag-chip" data-id="<?= $tag['tag_id'] ?>" style="background-color: <?= $tag['color_hex'] ?>; color: color-mix(in srgb, <?= $tag['color_hex'] ?> 50%, black);">
                            <?= htmlspecialchars($tag['tag_name']) ?>
                        </div>
                    <?php endforeach; ?>
                    
                    <a href="tags_manager.php" style="padding: 6px 14px; border-radius: 9999px; font-size: 13px; font-weight: 700; border: 1.5px dashed var(--primary); color: var(--primary); text-decoration: none; display: flex; align-items: center; gap: 4px;">
                        <span class="material-symbols-rounded" style="font-size: 16px;">add</span> Створити тег
                    </a>
                </div>
            </div>

        </form>
    </div>

    <div class="bottom-action-bar">
        <button type="submit" form="addMedForm" class="btn-main">Зберегти</button>
    </div>

</div>

<script src="js/add_med.js"></script>
<script>
    // 1. Примусове оновлення сторінки після кнопки "Назад"
    window.addEventListener('pageshow', function(event) {
        if (event.persisted) {
            window.location.reload();
        }
    });

    // 2. Зберігаємо дані в кеш при кожному введенні
    document.querySelectorAll('input, select, textarea').forEach(field => {
        field.addEventListener('input', () => {
            if (field.name) {
                sessionStorage.setItem('med_draft_' + field.name, field.value);
            }
        });
    });

    // 3. Відновлюємо дані при завантаженні сторінки
    window.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('input, select, textarea').forEach(field => {
            let savedValue = sessionStorage.getItem('med_draft_' + field.name);
            if (savedValue !== null) {
                field.value = savedValue;
            }
        });
    });

    // 4. Очищаємо кеш, коли натискаємо "Зберегти" (щоб наступний препарат був чистим)
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', () => {
            Object.keys(sessionStorage).forEach(key => {
                if (key.startsWith('med_draft_')) {
                    sessionStorage.removeItem(key);
                }
            });
        });
    }
</script>
</body>
</html>