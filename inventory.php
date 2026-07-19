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

// Функція для визначення іконки
function getMedicationFormat($form) {
    if (!$form) return ['icon' => 'pill', 'unit' => 'шт.'];
    $form = mb_strtolower(trim($form), 'UTF-8');
    $formats = [
        'таблетки' => ['icon' => 'pill', 'unit' => 'шт.'],
        'капсули'  => ['icon' => 'pill', 'unit' => 'шт.'],
        'порошок'  => ['icon' => 'medical_services', 'unit' => 'пак.'],
        'сироп'    => ['icon' => 'medication_liquid', 'unit' => 'фл.'],
        'краплі'   => ['icon' => 'water_drop', 'unit' => 'фл.'],
        'спрей'    => ['icon' => 'air_freshener', 'unit' => 'фл.'],
        'ампули'   => ['icon' => 'vaccines', 'unit' => 'амп.'],
        'мазь'     => ['icon' => 'healing', 'unit' => 'туба']
    ];
    return $formats[$form] ?? ['icon' => 'pill', 'unit' => 'шт.'];
}

$months_ua = ['', 'січ.', 'лют.', 'бер.', 'квіт.', 'трав.', 'черв.', 'лип.', 'серп.', 'вер.', 'жовт.', 'лист.', 'груд.'];

// 1. Отримуємо ВСІ теги родини для фільтрів зверху
$tags_stmt = $pdo->prepare("SELECT tag_id, tag_name, color_hex FROM tags WHERE family_id = ? ORDER BY tag_name ASC");
$tags_stmt->execute([$family_id]);
$all_tags = $tags_stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Отримуємо ліки РАЗОМ з їхніми тегами
$query = "
    SELECT i.inventory_id, i.expiry_date, i.quantity, i.dosage, i.custom_name, i.form_id,
           md.name AS generic_name, md.form_release,
           COALESCE(
               json_agg(
                   json_build_object('name', t.tag_name, 'color', t.color_hex)
               ) FILTER (WHERE t.tag_id IS NOT NULL), '[]'
           ) AS tags
    FROM inventory i
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    LEFT JOIN inventory_tags it ON i.inventory_id = it.inventory_id
    LEFT JOIN tags t ON it.tag_id = t.tag_id
    WHERE i.family_id = ?
    GROUP BY i.inventory_id, md.name, md.form_release
    ORDER BY i.expiry_date ASC
";
$stmt = $pdo->prepare($query);
$stmt->execute([$family_id]);
$inventory_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$current_date = new DateTime();
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Аптечка</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/header-nav.css">
    <link rel="stylesheet" href="css/inventory.css">
    <link rel="stylesheet" href="css/forms.css">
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
<div class="app-container" style="background-color: #F8F9FA;">

    <div class="inventory-header-block">
        <div class="inventory-title-row">
            <h1>Аптечка</h1>
            <a href="tags_manager.php" class="btn-tag-settings">
                <span class="material-symbols-rounded">sell</span>
            </a>
        </div>
        
        <div class="search-container">
            <span class="material-symbols-rounded">search</span>
            <input type="text" id="searchInput" class="search-input-field" placeholder="Пошук ліків...">
        </div>
        
        <div class="filter-tags-row">
            <button class="tag-filter-btn active-filter" data-filter="all">Всі (<?= count($inventory_items) ?>)</button>
            <?php foreach ($all_tags as $tag): ?>
                <button class="tag-filter-btn" 
                        data-filter="<?= htmlspecialchars(mb_strtolower($tag['tag_name'], 'UTF-8')) ?>"
                        style="background-color: <?= $tag['color_hex'] ?>; color: color-mix(in srgb, <?= $tag['color_hex'] ?> 40%, black);">
                    <?= htmlspecialchars($tag['tag_name']) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="inventory-cards-container" id="inventoryList">
        <?php foreach ($inventory_items as $item): ?>
            <?php 
                $med_name = $item['generic_name'] ?: $item['custom_name'];
                
                $subtitle_parts = [];
                if ($item['generic_name'] && $item['custom_name'] && mb_strtolower($item['generic_name'], 'UTF-8') !== mb_strtolower($item['custom_name'], 'UTF-8')) {
                    $subtitle_parts[] = htmlspecialchars($item['custom_name']);
                }
                if (!empty($item['dosage'])) {
                    $subtitle_parts[] = htmlspecialchars($item['dosage']);
                }
                $subtitle = empty($subtitle_parts) ? 'Стандартне дозування' : implode(' · ', $subtitle_parts);

                // Зворотний масив для доданих вручну ліків
                $reverse_form_mapping = [
                    1 => 'Таблетки', 2 => 'Капсули', 3 => 'Порошок',
                    4 => 'Сироп', 5 => 'Краплі', 6 => 'Спрей',
                    7 => 'Ампули', 8 => 'Мазь', 9 => 'Інше'
                ];
                
                // Якщо є форма зі словника - беремо її. Якщо ні - розшифровуємо цифру form_id
                $form_name = $item['form_release'] ?: ($reverse_form_mapping[$item['form_id']] ?? 'Таблетки');
                $format = getMedicationFormat($form_name);
                
                $exp_date = new DateTime($item['expiry_date']);
                $interval = $current_date->diff($exp_date);
                $months_left = ($interval->y * 12) + $interval->m;
                $is_past = $interval->invert == 1;

                $formatted_date = $months_ua[(int)$exp_date->format('n')] . ' ' . $exp_date->format('Y') . ' р.';

                if ($is_past) {
                    $exp_class = 'exp-danger';
                    $exp_icon = 'warning';
                } elseif ($months_left < 3) {
                    $exp_class = 'exp-warning';
                    $exp_icon = 'warning';
                } else {
                    $exp_class = 'exp-safe';
                    $exp_icon = '';
                }

                $item_tags = json_decode($item['tags'], true);
                
                $tag_names = array_map(function($t) { return mb_strtolower($t['name'], 'UTF-8'); }, $item_tags);
                $tags_string = implode(',', $tag_names);
            ?>
            
            <a href="med_details.php?id=<?= $item['inventory_id'] ?>" class="inv-card" data-name="<?= mb_strtolower($med_name . ' ' . $subtitle, 'UTF-8') ?>" data-tags="<?= htmlspecialchars($tags_string) ?>" style="text-decoration: none; color: inherit;">
                <div class="inv-card-icon-box">
                    <span class="material-symbols-rounded"><?= $format['icon'] ?></span>
                </div>
                
                <div class="inv-card-main-info">
                    <div class="inv-card-title"><?= htmlspecialchars($med_name) ?></div>
                    <div class="inv-card-subtitle"><?= $subtitle ?></div>
                    
                    <div class="inv-card-tags-row">
                        <?php foreach ($item_tags as $tag): ?>
                            <span class="inv-card-tag-item" style="background-color: <?= $tag['color'] ?>; color: color-mix(in srgb, <?= $tag['color'] ?> 40%, black);">
                                <?= htmlspecialchars($tag['name']) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="inv-card-right-side">
                    <div class="inv-card-qty-text">
                        <?= intval($item['quantity']) ?> <span style="font-size: 12px; color: var(--muted-foreground); font-weight: 500;"><?= $format['unit'] ?></span>
                    </div>
                    <div class="inv-card-date-badge <?= $exp_class ?>">
                        <?php if ($exp_icon): ?>
                            <span class="material-symbols-rounded"><?= $exp_icon ?></span>
                        <?php endif; ?>
                        <?= $formatted_date ?>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

    <a href="add_med.php" class="fab">
        <span class="material-symbols-rounded">add</span>
    </a>

    <div class="bottom-nav">
        <a href="index.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">home</span></div>
            <span>Розклад</span>
        </a>
        <a href="inventory.php" class="nav-item active">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded" style="font-variation-settings: 'FILL' 1;">package_2</span></div>
            <span>Аптечка</span>
        </a>
        <a href="statistics.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">bar_chart</span></div>
            <span>Статистика</span>
        </a>
        <a href="settings.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">settings</span></div>
            <span>Налаштування</span>
        </a>
    </div>

</div>

<script src="js/inventory.js"></script>
</body>
</html>