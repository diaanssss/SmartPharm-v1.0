<?php
session_start();
require_once 'config/db.php';

// Перевіряємо, чи є в сесії ID користувача. Якщо немає - відправляємо на вхід!
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$current_user_id = $_SESSION['user_id'];
$family_id = $_SESSION['family_id'];

// --- ОБРОБКА ФОРМИ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_POST['user_id'];
    $inventory_id = $_POST['inventory_id'];
    $dosage_instruction = $_POST['dosage_instruction'];
    
    // Отримуємо числову кількість для списання
    $dose_quantity = floatval($_POST['dose_quantity'] ?? 1); 
    
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $times = $_POST['times'] ?? []; 

    try {
        $pdo->beginTransaction();

        // Зберігаємо dose_quantity у таблицю courses
        $stmt = $pdo->prepare("INSERT INTO courses (user_id, inventory_id, dosage_instruction, dose_quantity, start_date, end_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $inventory_id, $dosage_instruction, $dose_quantity, $start_date, $end_date]);
        $course_id = $pdo->lastInsertId();

        $begin = new DateTime($start_date);
        $end = new DateTime($end_date);
        $end->modify('+1 day'); 
        $interval = DateInterval::createFromDateString('1 day');
        $daterange = new DatePeriod($begin, $interval, $end);

        $insert_log = $pdo->prepare("INSERT INTO schedule_log (course_id, scheduled_time, status) VALUES (?, ?, 'scheduled')");

        foreach ($daterange as $date) {
            $date_str = $date->format("Y-m-d");
            foreach ($times as $time) {
                if (!empty($time)) {
                    $datetime = $date_str . " " . $time . ":00";
                    $insert_log->execute([$course_id, $datetime]);
                }
            }
        }

        $pdo->commit();
        header("Location: index.php");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Помилка при збереженні: " . $e->getMessage();
    }
}

// --- ОТРИМАННЯ ДАНИХ З БАЗИ ---
// Сім'я
$stmt = $pdo->prepare("SELECT user_id, first_name FROM users WHERE family_id = ?");
$stmt->execute([$family_id]);
$family_members = $stmt->fetchAll();

// Аптечка
$stmt = $pdo->prepare("
    SELECT i.inventory_id, COALESCE(md.name, i.custom_name) AS med_name, i.dosage, mf.form_name
    FROM inventory i
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    LEFT JOIN medication_forms mf ON i.form_id = mf.form_id
    WHERE i.family_id = ?
");
$stmt->execute([$family_id]);
$inventory_items = $stmt->fetchAll();

// Функція для визначення іконки та кольору за формою випуску
function getFormStyle($formName) {
    switch($formName) {
        case 'Таблетки': return ['icon' => 'pill', 'bg' => 'bg-green'];
        case 'Капсули': return ['icon' => 'prescriptions', 'bg' => 'bg-pink'];
        case 'Сироп': return ['icon' => 'science', 'bg' => 'bg-orange'];
        case 'Краплі': return ['icon' => 'water_drop', 'bg' => 'bg-blue'];
        case 'Спрей': return ['icon' => 'air', 'bg' => 'bg-blue'];
        default: return ['icon' => 'medication', 'bg' => 'bg-green'];
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Додати курс - Smart Pharma</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/header-nav.css">
    <link rel="stylesheet" href="css/schedule.css">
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

<div class="app-container">
    <div class="page-header">
        <a href="index.php" class="back-btn">
            <span class="material-symbols-rounded">arrow_back</span>
        </a>
        <h1 class="header-title" style="font-size: 20px;">Новий курс</h1>
    </div>

    <div class="form-container">
        <?php if(isset($error)) echo "<p style='color:red;'>$error</p>"; ?>

        <form method="POST" action="">
            
            <div class="form-group">
                <label class="form-label-new">Для кого</label>
                <div class="custom-select-wrapper" data-id="user_select">
                    <?php 
                        $default_user_name = "Оберіть...";
                        foreach($family_members as $m) {
                            if($m['user_id'] == $current_user_id) $default_user_name = $m['first_name'];
                        }
                    ?>
                    <input type="hidden" name="user_id" id="input_user_select" value="<?= $current_user_id ?>" required>
                    
                    <div class="custom-select-trigger" onclick="toggleDropdown('user_select')">
                        <div class="icon-box bg-blue"><span class="material-symbols-rounded">person</span></div>
                        <span class="select-text" id="text_user_select"><?= htmlspecialchars($default_user_name) ?></span>
                        <span class="material-symbols-rounded" style="color: var(--muted-foreground);">expand_more</span>
                    </div>
                    
                    <div class="custom-dropdown-menu" id="menu_user_select">
                        <?php foreach($family_members as $member): 
                            $is_selected = ($member['user_id'] == $current_user_id) ? 'selected' : '';
                        ?>
                            <div class="dropdown-item <?= $is_selected ?>" 
                                 onclick="selectOption('user_select', '<?= $member['user_id'] ?>', '<?= htmlspecialchars($member['first_name']) ?>', this)">
                                <div class="icon-box bg-blue"><span class="material-symbols-rounded">person</span></div>
                                <span class="item-text"><?= htmlspecialchars($member['first_name']) ?></span>
                                <span class="material-symbols-rounded check-icon">check</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label-new">Препарат (з аптечки)</label>
                <div class="custom-select-wrapper" data-id="med_select">
                    <input type="hidden" name="inventory_id" id="input_med_select" required>
                    
                    <div class="custom-select-trigger" onclick="toggleDropdown('med_select')">
                        <div class="icon-box bg-green" id="iconbox_med_select"><span class="material-symbols-rounded" id="icon_med_select">medication</span></div>
                        <span class="select-text" id="text_med_select" style="color: var(--muted-foreground);">Оберіть ліки...</span>
                        <span class="material-symbols-rounded" style="color: var(--muted-foreground);">expand_more</span>
                    </div>
                    
                    <div class="custom-dropdown-menu" id="menu_med_select">
                        <?php foreach($inventory_items as $item): 
                            $details = [];
                            if($item['dosage']) $details[] = $item['dosage'];
                            if($item['form_name']) $details[] = $item['form_name'];
                            $full_name = htmlspecialchars($item['med_name']) . (!empty($details) ? " (" . implode(', ', $details) . ")" : "");
                            
                            $style = getFormStyle($item['form_name']);
                        ?>
                            <div class="dropdown-item" 
                                 onclick="selectOption('med_select', '<?= $item['inventory_id'] ?>', '<?= addslashes($full_name) ?>', this, '<?= $style['icon'] ?>', '<?= $style['bg'] ?>')">
                                <div class="icon-box <?= $style['bg'] ?>"><span class="material-symbols-rounded"><?= $style['icon'] ?></span></div>
                                <span class="item-text"><?= $full_name ?></span>
                                <span class="material-symbols-rounded check-icon">check</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Об'єднаний блок з текстовою інструкцією та кількістю для бази -->
            <div style="display: flex; gap: 12px; margin-bottom: 4px;">
                <div class="form-group" style="flex: 2; margin-bottom: 16px;">
                    <label class="form-label-new">Текст інструкції</label>
                    <input type="text" name="dosage_instruction" class="form-input-custom" placeholder="напр., 1 таб. після їжі" required>
                </div>
                <div class="form-group" style="flex: 1; margin-bottom: 16px;">
                    <label class="form-label-new">Списати (шт)</label>
                    <input type="number" name="dose_quantity" class="form-input-custom" value="1" min="0.1" step="0.1" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label-new">Час прийому (щодня)</label>
                <div class="time-inputs-container" id="time-container">
                    <div class="time-row" style="display: flex; gap: 10px; align-items: center;">
                        <input type="time" name="times[]" class="form-input-custom" required>
                    </div>
                </div>
                <button type="button" class="btn-add-time" onclick="addTimeField()" style="margin-top: 10px; background: none; color: var(--primary); font-weight: 700; padding: 0; border: none; cursor: pointer;">
                    + Додати ще час
                </button>
            </div>

            <div style="display: flex; gap: 12px;">
                <div class="form-group" style="flex: 1;">
                    <label class="form-label-new">Початок</label>
                    <input type="date" name="start_date" class="form-input-custom" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group" style="flex: 1;">
                    <label class="form-label-new">Кінець</label>
                    <input type="date" name="end_date" class="form-input-custom" required>
                </div>
            </div>

            <button type="submit" class="btn-primary" style="margin-top: 10px;">Зберегти розклад</button>
        </form>
    </div>
</div>

<script>
    function toggleDropdown(id) {
        document.querySelectorAll('.custom-dropdown-menu').forEach(menu => {
            if (menu.id !== 'menu_' + id) menu.classList.remove('show');
        });
        document.getElementById('menu_' + id).classList.toggle('show');
    }

    function selectOption(wrapperId, value, text, itemElement, iconName = null, bgClass = null) {
        document.getElementById('input_' + wrapperId).value = value;
        
        const textEl = document.getElementById('text_' + wrapperId);
        textEl.innerText = text;
        textEl.style.color = 'var(--foreground)'; 
        
        if (iconName && bgClass) {
            document.getElementById('icon_' + wrapperId).innerText = iconName;
            document.getElementById('iconbox_' + wrapperId).className = `icon-box ${bgClass}`;
        }

        const menu = document.getElementById('menu_' + wrapperId);
        menu.querySelectorAll('.dropdown-item').forEach(el => el.classList.remove('selected'));
        itemElement.classList.add('selected');

        menu.classList.remove('show');
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.custom-select-wrapper')) {
            document.querySelectorAll('.custom-dropdown-menu').forEach(menu => {
                menu.classList.remove('show');
            });
        }
    });

    function addTimeField() {
        const container = document.getElementById('time-container');
        const newRow = document.createElement('div');
        newRow.className = 'time-row';
        newRow.style.cssText = 'display: flex; gap: 10px; align-items: center; margin-top: 10px;';
        newRow.innerHTML = `
            <input type="time" name="times[]" class="form-input-custom" required>
            <span class="material-symbols-rounded" onclick="this.parentElement.remove()" style="color: var(--muted-foreground); cursor: pointer;">close</span>
        `;
        container.appendChild(newRow);
    }
</script>

</body>
</html>