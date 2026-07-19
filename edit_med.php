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
$inventory_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$step = 'до обробки POST';

if ($inventory_id === 0) {
    header("Location: inventory.php");
    exit;
}

// --- ОБРОБКА ЗБЕРЕЖЕННЯ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $step = 'ініціалізація збереження';
    
    $custom_name = trim($_POST['custom_name'] ?? '');
    $dosage = trim($_POST['dosage'] ?? '');
    $form_id = (int)($_POST['form_id'] ?? 1);
    $quantity = (int)($_POST['quantity'] ?? 0);
    $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
    $selected_tags = json_decode($_POST['selected_tags'] ?? '[]');

    try {
        // 1. Оновлюємо дані в інвентарі
        $step = 'оновлення inventory';
        $stmt_upd = $pdo->prepare("
            UPDATE inventory 
            SET custom_name = ?, dosage = ?, form_id = ?, quantity = ?, expiry_date = ? 
            WHERE inventory_id = ? AND family_id = ?
        ");
        $stmt_upd->execute([$custom_name, $dosage, $form_id, $quantity, $expiry_date, $inventory_id, $family_id]);

        // 2. Видаляємо старі теги
        $step = 'видалення старих тегів';
        $pdo->prepare("DELETE FROM inventory_tags WHERE inventory_id = ?")->execute([$inventory_id]);

        // 3. Записуємо нові теги
        if (!empty($selected_tags) && is_array($selected_tags)) {
            $step = 'додавання нових тегів';
            $stmt_tag_ins = $pdo->prepare("INSERT INTO inventory_tags (inventory_id, tag_id) VALUES (?, ?)");
            foreach ($selected_tags as $t_id) {
                $stmt_tag_ins->execute([$inventory_id, (int)$t_id]);
            }
        }

        // Якщо все успішно - повертаємось на сторінку препарату
        header("Location: med_details.php?id=" . $inventory_id);
        exit;
        
    } catch (Exception $e) {
        $error = "Помилка на кроці «$step»: " . $e->getMessage();
        error_log("=== EDIT_MED SAVE ERROR === step=$step | message=" . $e->getMessage());
    }
}

// --- ЗАВАНТАЖЕННЯ ДАНИХ ---
$stmt = $pdo->prepare("
    SELECT i.*, md.name as db_name
    FROM inventory i
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE i.inventory_id = ? AND i.family_id = ?
");
$stmt->execute([$inventory_id, $family_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    header("Location: inventory.php");
    exit;
}

$is_db = !empty($item['med_id']);
$med_name = $item['custom_name'] ?: ($is_db ? $item['db_name'] : '');

$stmt_tags = $pdo->prepare("SELECT * FROM tags WHERE family_id = ? ORDER BY tag_name ASC");
$stmt_tags->execute([$family_id]);
$all_tags = $stmt_tags->fetchAll(PDO::FETCH_ASSOC);

$stmt_inv_tags = $pdo->prepare("SELECT tag_id FROM inventory_tags WHERE inventory_id = ?");
$stmt_inv_tags->execute([$inventory_id]);
$current_tag_ids = $stmt_inv_tags->fetchAll(PDO::FETCH_COLUMN);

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

$current_form_id = $item['form_id'] ?? 1;
$current_unit = $forms[$current_form_id]['unit'];
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Редагувати препарат</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/edit_med.css">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#00897b">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="SmartPharm">
    <link rel="apple-touch-icon" href="assets/icon-192.png">
</head>
<body>

<div class="app-container add-med-container">

    <div class="add-header">
        <button type="button" class="btn-back" onclick="history.back()">
            <span class="material-symbols-rounded">arrow_back</span>
        </button>
        <div class="add-title">Редагування</div>
    </div>

    <?php if (!empty($error)): ?>
        <div style="margin: 0 20px 16px; padding: 12px 16px; background: rgba(239, 68, 68, 0.1); color: #ef4444; border-radius: 12px; font-size: 13px; font-weight: 500; text-align: center;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="editForm" class="scroll-area" action="edit_med.php?id=<?= $inventory_id ?>" onsubmit="prepareSubmit()">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="form_id" id="hiddenFormId" value="<?= $current_form_id ?>">
        <input type="hidden" name="selected_tags" id="hiddenTags" value="[]">

        <div class="form-group">
            <label class="form-label">Назва препарату</label>
            <div class="input-wrapper">
                <span class="material-symbols-rounded">medication</span>
                <input type="text" name="custom_name" class="form-input" value="<?= htmlspecialchars($med_name) ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Дозування <span>(необов'язково)</span></label>
            <div class="input-wrapper">
                <span class="material-symbols-rounded">science</span>
                <input type="text" name="dosage" class="form-input" placeholder="напр. 500 мг" value="<?= htmlspecialchars($item['dosage'] ?? '') ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Форма випуску</label>
            <div class="custom-select-wrapper" id="formSelect">
                <div class="custom-select-trigger" onclick="toggleDropdown()">
                    <div class="selected-option" id="selectedOption">
                        <div class="icon-box">
                            <span class="material-symbols-rounded" id="selectedIcon"><?= $forms[$current_form_id]['icon'] ?></span>
                        </div>
                        <span id="selectedText"><?= $forms[$current_form_id]['name'] ?></span>
                    </div>
                    <span class="material-symbols-rounded">expand_more</span>
                </div>
                
                <div class="custom-options">
                    <?php foreach ($forms as $id => $form): ?>
                        <div class="custom-option <?= $id === $current_form_id ? 'selected' : '' ?>" onclick="selectForm(<?= $id ?>, '<?= $form['name'] ?>', '<?= $form['icon'] ?>', '<?= $form['unit'] ?>')">
                            <div class="selected-option">
                                <div class="icon-box" style="background: transparent;">
                                    <span class="material-symbols-rounded"><?= $form['icon'] ?></span>
                                </div>
                                <span><?= $form['name'] ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Кількість залишка</label>
            <div class="qty-control">
                <button type="button" class="btn-qty" onclick="changeQty(-1)"><span class="material-symbols-rounded">remove</span></button>
                <div class="qty-display">
                    <span id="qtyValue"><?= intval($item['quantity']) ?></span>
                    <span class="qty-unit" id="qtyUnitLabel"><?= $current_unit ?></span>
                </div>
                <input type="hidden" name="quantity" id="hiddenQty" value="<?= intval($item['quantity']) ?>">
                <button type="button" class="btn-qty plus" onclick="changeQty(1)"><span class="material-symbols-rounded">add</span></button>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Термін придатності <span>(необов'язково)</span></label>
            <div class="input-wrapper">
                <span class="material-symbols-rounded">calendar_month</span>
                <input type="date" name="expiry_date" class="form-input" value="<?= $item['expiry_date'] ? date('Y-m-d', strtotime($item['expiry_date'])) : '' ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Теги <span>(необов'язково)</span></label>
            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                <?php foreach ($all_tags as $tag): ?>
                    <?php 
                        $is_selected = in_array($tag['tag_id'], $current_tag_ids); 
                        $dark_color = 'color-mix(in srgb, ' . $tag['color_hex'] . ' 40%, black)';
                    ?>
                    <div class="tag-chip <?= $is_selected ? 'selected' : '' ?>" 
                         data-id="<?= $tag['tag_id'] ?>"
                         data-bg="<?= $tag['color_hex'] ?>"
                         data-color="<?= $dark_color ?>"
                         style="<?= !$is_selected ? 'background-color: ' . $tag['color_hex'] . '; color: ' . $dark_color . ';' : '' ?>"
                         onclick="toggleTag(this)">
                        <?= htmlspecialchars($tag['tag_name']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <br><br><br>
    </form>

    <div class="bottom-action-bar">
        <button type="submit" form="editForm" class="btn-main">Зберегти зміни</button>
    </div>

</div>

<script>
    function toggleDropdown() {
        document.getElementById('formSelect').classList.toggle('open');
    }

    function selectForm(id, name, icon, unit) {
        document.getElementById('hiddenFormId').value = id;
        document.getElementById('selectedText').innerText = name;
        document.getElementById('selectedIcon').innerText = icon;
        document.getElementById('qtyUnitLabel').innerText = unit;
        
        document.querySelectorAll('.custom-option').forEach(el => el.classList.remove('selected'));
        event.currentTarget.classList.add('selected');
        
        toggleDropdown();
    }

    let qty = <?= intval($item['quantity']) ?>;
    function changeQty(amount) {
        qty += amount;
        if (qty < 0) qty = 0;
        document.getElementById('qtyValue').innerText = qty;
        document.getElementById('hiddenQty').value = qty;
    }

    let selectedTags = <?= json_encode($current_tag_ids) ?>;

    function toggleTag(el) {
        const tagId = parseInt(el.getAttribute('data-id'));
        const bg = el.getAttribute('data-bg');
        const color = el.getAttribute('data-color');
        const index = selectedTags.indexOf(tagId);
        
        if (index > -1) {
            selectedTags.splice(index, 1);
            el.classList.remove('selected');
            el.style.backgroundColor = bg;
            el.style.color = color;
        } else {
            selectedTags.push(tagId);
            el.classList.add('selected');
            el.style.backgroundColor = ''; 
            el.style.color = '';
        }
    }

    function prepareSubmit() {
        document.getElementById('hiddenTags').value = JSON.stringify(selectedTags);
    }
    
    // Примусове оновлення сторінки після кнопки "Назад" (щоб скинути кеш форми)
    window.addEventListener('pageshow', function(event) {
        if (event.persisted) {
            window.location.reload();
        }
    });
</script>

</body>
</html>