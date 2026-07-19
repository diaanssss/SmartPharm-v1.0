<?php
session_start();
require_once 'config/db.php';

// Перевіряємо сесію та дістаємо ID користувача
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$current_user_id = $_SESSION['user_id'];
$family_id = $_SESSION['family_id'];
$inventory_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($inventory_id === 0) {
    header("Location: inventory.php");
    exit;
}

// 1. Отримуємо список членів сім'ї для випадаючого списку
$stmt_fam = $pdo->prepare("SELECT user_id, first_name FROM users WHERE family_id = ?");
$stmt_fam->execute([$family_id]);
$family_members = $stmt_fam->fetchAll(PDO::FETCH_ASSOC);

// Обробка видалення
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    try {
        $stmt = $pdo->prepare("DELETE FROM inventory WHERE inventory_id = ? AND family_id = ?");
        $stmt->execute([$inventory_id, $family_id]);
        header("Location: inventory.php");
        exit;
    } catch (Exception $e) {
        $error = "Помилка видалення.";
    }
}

// Обробка форми "Допоможіть нам"
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'contribute') {
    $active_sub = trim($_POST['active_sub'] ?? '');
    $category = trim($_POST['category'] ?? '');

    if (!empty($active_sub) && !empty($category)) {
        try {
            $stmt_get = $pdo->prepare("SELECT custom_name FROM inventory WHERE inventory_id = ? AND family_id = ?");
            $stmt_get->execute([$inventory_id, $family_id]);
            $inv_item = $stmt_get->fetch(PDO::FETCH_ASSOC);

            if ($inv_item && !empty($inv_item['custom_name'])) {
                $stmt_ins = $pdo->prepare("INSERT INTO medication_dictionary (name, active_substance, description) VALUES (?, ?, ?)");
                $stmt_ins->execute([$inv_item['custom_name'], $active_sub, $category]);
                
                $new_med_id = $pdo->lastInsertId();

                $stmt_upd = $pdo->prepare("UPDATE inventory SET med_id = ? WHERE inventory_id = ? AND family_id = ?");
                $stmt_upd->execute([$new_med_id, $inventory_id, $family_id]);
                
                header("Location: med_details.php?id=" . $inventory_id);
                exit;
            }
        } catch (Exception $e) {
            $error = "Помилка при додаванні до довідника: " . $e->getMessage();
        }
    }
}

// Отримання даних препарату
$query = "
    SELECT i.*, 
           md.name as db_name, md.active_substance, md.form_release as db_form_release, md.description as db_description,
           (SELECT json_agg(json_build_object('name', t.tag_name, 'color', t.color_hex))
            FROM inventory_tags it
            JOIN tags t ON it.tag_id = t.tag_id
            WHERE it.inventory_id = i.inventory_id) as tags_json
    FROM inventory i
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE i.inventory_id = ? AND i.family_id = ?
";
$stmt = $pdo->prepare($query);
$stmt->execute([$inventory_id, $family_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    header("Location: inventory.php");
    exit;
}

$is_db = !empty($item['med_id']);
$med_name = $is_db ? $item['db_name'] : $item['custom_name'];

// Підзаголовок
$med_subtitle = '';
if ($is_db) {
    if (!empty($item['custom_name']) && mb_strtolower($item['custom_name'], 'UTF-8') !== mb_strtolower($item['db_name'], 'UTF-8')) {
        $med_subtitle = $item['custom_name'];
    }
} else {
    $med_subtitle = 'Додано вручну';
}

// Маппінг форм випуску
$forms = [
    1 => ['name' => 'Таблетки', 'icon' => 'pill', 'unit' => 'шт.'],
    2 => ['name' => 'Капсули', 'icon' => 'pill', 'unit' => 'шт.'],
    3 => ['name' => 'Порошок', 'icon' => 'medication', 'unit' => 'шт.'],
    4 => ['name' => 'Сироп', 'icon' => 'water_drop', 'unit' => 'фл.'],
    5 => ['name' => 'Краплі', 'icon' => 'water_drop', 'unit' => 'фл.'],
    6 => ['name' => 'Спрей', 'icon' => 'air_freshener', 'unit' => 'фл.'],
    7 => ['name' => 'Ампули', 'icon' => 'vaccines', 'unit' => 'шт.'],
    8 => ['name' => 'Мазь', 'icon' => 'healing', 'unit' => 'туб.'],
    9 => ['name' => 'Інше', 'icon' => 'category', 'unit' => 'шт.']
];

$form_id = $item['form_id'] ?? 1;
$form_info = $forms[$form_id] ?? $forms[1];
$form_name = $is_db && !empty($item['db_form_release']) ? $item['db_form_release'] : $form_info['name'];
$icon = $form_info['icon'];
$unit = $form_info['unit'];

// Теги
$tags = $item['tags_json'] ? json_decode($item['tags_json'], true) : [];

// Термін придатності
$current_date_obj = new DateTime();
if ($item['expiry_date']) {
    $exp_date = new DateTime($item['expiry_date']);
    $interval = $current_date_obj->diff($exp_date);
    $months_left = ($interval->y * 12) + $interval->m;
    $is_past = $interval->invert == 1;

    $formatted_date = $exp_date->format('d.m.Y');

    if ($is_past) {
        $exp_class = 'exp-danger';
    } elseif ($months_left < 3) {
        $exp_class = 'exp-warning';
    } else {
        $exp_class = 'exp-safe';
    }
} else {
    $formatted_date = 'Не вказано';
    $exp_class = 'exp-safe';
}

// 2. Визначаємо, чи лічильний препарат
$countable_keywords = ['таблет', 'капсул', 'ампул', 'порош', 'свічк', 'супозитор', 'драже', 'пакетик', 'шприц', 'шт'];
$is_countable = false;
$med_form_lower = mb_strtolower($form_name, 'UTF-8');

foreach ($countable_keywords as $keyword) {
    if (mb_strpos($med_form_lower, $keyword) !== false) {
        $is_countable = true;
        break;
    }
}

// 3. Обробка форми швидкого прийому
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_take') {
    $taken_by = $_POST['taken_by'];
    $taken_at = $_POST['taken_at']; 
    $take_qty = floatval($_POST['take_quantity'] ?? 1);
    
    $pdo->beginTransaction();
    try {
        $stmt_log = $pdo->prepare("INSERT INTO intake_log (inventory_id, user_id, taken_at, quantity) VALUES (?, ?, ?, ?)");
        $stmt_log->execute([$inventory_id, $taken_by, $taken_at, $take_qty]);
        
        // Віднімаємо залишок
        if ($is_countable) {
            $new_qty = max(0, $item['quantity'] - $take_qty); 
            $stmt_upd = $pdo->prepare("UPDATE inventory SET quantity = ? WHERE inventory_id = ? AND family_id = ?");
            $stmt_upd->execute([$new_qty, $inventory_id, $family_id]);
        }
        
        $pdo->commit();
        
        header("Location: med_details.php?id=" . $inventory_id . "&success=quick_take");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Помилка при збереженні: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars($med_name) ?></title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/med_details.css">
    <!-- Підключення маніфесту для Android/Chrome -->
    <link rel="manifest" href="manifest.json">

    <!-- Колір верхньої панелі телефону -->
    <meta name="theme-color" content="#00897b">

    <!-- Підтримка для iOS (iPhone) -->
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="SmartPharm">
    <link rel="apple-touch-icon" href="assets/icon-192.png">
</head>
<body>

<div class="app-container">

    <!-- Шапка -->
    <div class="med-header">
        <a href="inventory.php" class="btn-header-icon">
            <span class="material-symbols-rounded">arrow_back</span>
        </a>
        
        <div class="header-title-container">
            <h1 class="header-title"><?= htmlspecialchars($med_name) ?></h1>
        </div>
        
        <div class="header-actions">
            <!-- Редагування -->
            <a href="edit_med.php?id=<?= $inventory_id ?>" class="btn-header-icon">
                <span class="material-symbols-rounded" style="font-size: 20px;">edit</span>
            </a>
            <!-- Видалення -->
            <form method="POST" style="margin: 0;" onsubmit="return confirm('Ви впевнені, що хочете видалити цей препарат з аптечки?');">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="btn-header-icon danger">
                    <span class="material-symbols-rounded" style="font-size: 20px;">delete</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Основний контент -->
    <div class="med-content">
        
        <!-- Геро-картка -->
        <div class="hero-card">
            <div class="hero-icon-box">
                <span class="material-symbols-rounded icon-filled"><?= $icon ?></span>
            </div>
            <div class="hero-info">
                <div class="hero-med-title">
                    <?= htmlspecialchars($med_name) ?>
                    <?php if ($is_db): ?>
                        <span class="badge-db"><span class="material-symbols-rounded">shield</span> У базі</span>
                    <?php endif; ?>
                </div>
                
                <?php if ($med_subtitle): ?>
                    <div class="hero-med-subtitle"><?= htmlspecialchars($med_subtitle) ?></div>
                <?php endif; ?>
                
                <div class="hero-tags">
                    <?php if (!empty($tags)): ?>
                        <?php foreach ($tags as $tag): ?>
                            <div class="tag-chip" style="background-color: <?= $tag['color'] ?>; color: color-mix(in srgb, <?= $tag['color'] ?> 40%, black);">
                                <?= htmlspecialchars($tag['name']) ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Сітка характеристик -->
        <div class="info-grid">
            <div class="info-card">
                <div class="info-label">Форма випуску</div>
                <div class="info-val"><?= htmlspecialchars($form_name) ?></div>
            </div>
            
            <div class="info-card">
                <div class="info-label">Дозування</div>
                <div class="info-val"><?= !empty($item['dosage']) ? htmlspecialchars($item['dosage']) : 'Не вказано' ?></div>
            </div>
            
            <?php if ($is_db && !empty($item['active_substance'])): ?>
                <div class="info-card" style="grid-column: span 2;">
                    <div class="info-label">Діюча речовина</div>
                    <div class="info-val"><?= htmlspecialchars($item['active_substance']) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Опис -->
        <?php if ($is_db && !empty($item['db_description'])): ?>
            <div class="desc-card">
                <div class="info-label" style="margin-bottom: 8px;">Опис</div>
                <div class="desc-text"><?= nl2br(htmlspecialchars($item['db_description'])) ?></div>
            </div>
        <?php endif; ?>

        <!-- Залишки -->
        <div class="stock-card">
            <div class="stock-header">Ваші залишки</div>
            <div class="stock-row">
                <span class="stock-label">Кількість</span>
                <span class="stock-val"><?= floatval($item['quantity']) ?> <?= $unit ?></span>
            </div>
            <div class="stock-row">
                <span class="stock-label">Придатний до</span>
                <div class="inv-card-date-badge <?= $exp_class ?>">
                    <?= $formatted_date ?>
                </div>
            </div>
        </div>

        <!-- Форма для кастомних ліків -->
        <?php if (!$is_db): ?>
            <div class="contribute-card">
                <div class="contribute-header">
                    <span class="material-symbols-rounded">volunteer_activism</span> Допоможіть нам
                </div>
                <div class="contribute-desc">
                    Цих ліків немає в базі. Заповніть дані нижче, і ваш внесок допоможе іншим сім'ям швидко знаходити препарати!
                </div>
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="contribute">
                    <input type="text" name="active_sub" class="contribute-input" placeholder="Діюча речовина (напр., Ібупрофен 400 мг)" required autocomplete="off">
                    <input type="text" name="category" class="contribute-input" placeholder="Категорія або опис (напр., Жарознижувальне)" required autocomplete="off">
                    <button type="submit" class="btn-contribute">Зберегти та надіслати</button>
                </form>
            </div>
        <?php endif; ?>

    </div>

    <!-- Нижня фіксована кнопка -->
    <div class="bottom-action-bar">
        <button class="btn-quick-take" onclick="openQuickTake()">
            <span class="material-symbols-rounded">vaccines</span> Швидкий прийом
        </button>
    </div>

</div>

<!-- МОДАЛЬНЕ ВІКНО ШВИДКОГО ПРИЙОМУ -->
<div class="modal-overlay" id="quickTakeModal" onclick="closeModal(event)">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Швидкий прийом</h3>
            <button type="button" class="close-btn" onclick="closeModal()">
                <span class="material-symbols-rounded">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="quick_take">
            
            <div class="form-group">
                <label class="form-label">Хто приймає?</label>
                
                <div class="custom-select-container" id="familySelectContainer">
                    <div class="custom-select-trigger" onclick="toggleSelect(event)">
                        <?php 
                        // Шукаємо ім'я користувача за замовчуванням
                        $default_name = '';
                        foreach($family_members as $member) {
                            if($member['user_id'] == $current_user_id) {
                                $default_name = $member['first_name'];
                            }
                        }
                        ?>
                        <span id="selected-user-text"><?= htmlspecialchars($default_name) ?></span>
                        <span class="material-symbols-rounded">expand_more</span>
                    </div>
                    
                    <div class="custom-select-options">
                        <?php foreach($family_members as $member): ?>
                            <div class="custom-option <?= $member['user_id'] == $current_user_id ? 'selected' : '' ?>" 
                                 onclick="selectUser(<?= $member['user_id'] ?>, '<?= htmlspecialchars($member['first_name']) ?>', this, event)">
                                <?= htmlspecialchars($member['first_name']) ?>
                                <span class="material-symbols-rounded check-icon">check</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Прихований інпут -->
                <input type="hidden" name="taken_by" id="taken_by_input" value="<?= $current_user_id ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Час прийому</label>
                <input type="datetime-local" name="taken_at" id="taken_at_input" class="form-input" required>
            </div>
            
            <?php if ($is_countable): ?>
                <div class="form-group" style="margin-bottom: 24px;">
                    <label class="form-label">Скільки прийнято? (шт)</label>
                    <input type="number" name="take_quantity" class="form-input" value="1" min="0.5" step="0.5" required>
                </div>
            <?php else: ?>
                <input type="hidden" name="take_quantity" value="1">
                <div style="background-color: #F8FAFC; padding: 12px; border-radius: 12px; font-size: 12px; color: var(--muted-foreground); margin-bottom: 24px; line-height: 1.4;">
                    <span class="material-symbols-rounded" style="font-size: 16px; vertical-align: middle; margin-right: 4px; color: var(--primary);">info</span>
                    Форма випуску (<?= htmlspecialchars($form_name) ?>) не передбачає поштучного віднімання від залишків аптечки. Прийом буде просто записано в історію.
                </div>
            <?php endif; ?>
            
            <button type="submit" class="btn-submit" style="margin-bottom: 0;">Підтвердити прийом</button>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('quickTakeModal');
    const datetimeInput = document.getElementById('taken_at_input');

    function openQuickTake() {
        modal.classList.add('active');
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        datetimeInput.value = now.toISOString().slice(0, 16);
    }

    function closeModal(event) {
        if (event && event.target !== modal && !event.currentTarget.classList.contains('close-btn')) {
            return; 
        }
        modal.classList.remove('active');
    }

    // --- Логіка кастомного випадаючого списку ---
    
    function toggleSelect(event) {
        event.stopPropagation(); // Зупиняємо клік, щоб він не закрив вікно
        const container = document.getElementById('familySelectContainer');
        const trigger = container.querySelector('.custom-select-trigger');
        
        container.classList.toggle('open');
        trigger.classList.toggle('open');
    }

    function selectUser(userId, userName, optionElement, event) {
        event.stopPropagation();
        
        // Оновлюємо текст і прихований інпут
        document.getElementById('selected-user-text').innerText = userName;
        document.getElementById('taken_by_input').value = userId;
        
        // Знімаємо виділення з усіх варіантів і ставимо на обраний
        const allOptions = document.querySelectorAll('.custom-option');
        allOptions.forEach(opt => opt.classList.remove('selected'));
        optionElement.classList.add('selected');
        
        // Закриваємо список
        const container = document.getElementById('familySelectContainer');
        container.classList.remove('open');
        container.querySelector('.custom-select-trigger').classList.remove('open');
    }

    // Закриваємо список, якщо клікнули будь-де в іншому місці
    document.addEventListener('click', function(event) {
        const container = document.getElementById('familySelectContainer');
        if (container && !container.contains(event.target)) {
            container.classList.remove('open');
            const trigger = container.querySelector('.custom-select-trigger');
            if (trigger) trigger.classList.remove('open');
        }
    });
</script>
</body>
</html>