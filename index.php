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

// Отримуємо дату з URL або беремо сьогоднішню
$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$timestamp = strtotime($selected_date);

// 1. Дістаємо членів сім'ї
$stmt = $pdo->prepare("SELECT user_id, first_name FROM users WHERE family_id = ?");
$stmt->execute([$family_id]);
$family_members = $stmt->fetchAll();

// 2. Дістаємо розклад (Курси + Швидкі прийоми) за допомогою UNION ALL
$query = "
    SELECT sl.log_id, sl.scheduled_time AS time, sl.status, 
           'course' AS record_type,
           c.course_id, c.dosage_instruction, c.end_date, c.user_id,
           COALESCE(md.name, i.custom_name) AS med_name, 
           md.form_release
    FROM schedule_log sl
    JOIN courses c ON sl.course_id = c.course_id
    JOIN inventory i ON c.inventory_id = i.inventory_id
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE c.user_id IN (SELECT user_id FROM users WHERE family_id = ?) 
      AND DATE(sl.scheduled_time) = ?

    UNION ALL

    SELECT il.log_id, il.taken_at AS time, 'taken' AS status, 
           'quick' AS record_type,
           NULL AS course_id, 'Швидкий прийом' AS dosage_instruction, NULL AS end_date, il.user_id,
           COALESCE(md.name, i.custom_name) AS med_name, 
           md.form_release
    FROM intake_log il
    JOIN inventory i ON il.inventory_id = i.inventory_id
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE il.user_id IN (SELECT user_id FROM users WHERE family_id = ?) 
      AND DATE(il.taken_at) = ?

    ORDER BY time ASC
";
$stmt = $pdo->prepare($query);
// Передаємо параметри двічі: для першої частини UNION і для другої
$stmt->execute([$family_id, $selected_date, $family_id, $selected_date]);
$all_schedules = $stmt->fetchAll();

// --- ЛОГІКА ДЛЯ КАЛЕНДАРЯ ---
// Генеруємо масив з 31 дня (15 днів тому, сьогодні, 15 днів вперед)
$strip_dates = [];
$today_date = date('Y-m-d');
for ($i = -15; $i <= 15; $i++) {
    $strip_dates[] = date('Y-m-d', strtotime($today_date . " $i days"));
}

// Перевіряємо, в які з цих днів є прийоми ліків (курси АБО швидкі прийоми)
$placeholders = implode(',', array_fill(0, count($strip_dates), '?'));
$dots_query = "
    SELECT DISTINCT DATE(scheduled_time) FROM (
        SELECT sl.scheduled_time, c.user_id 
        FROM schedule_log sl 
        JOIN courses c ON sl.course_id = c.course_id
        
        UNION ALL
        
        SELECT il.taken_at AS scheduled_time, il.user_id 
        FROM intake_log il
    ) combined_logs
    WHERE user_id IN (SELECT user_id FROM users WHERE family_id = ?)
      AND DATE(scheduled_time) IN ($placeholders)
";
$params = array_merge([$family_id], $strip_dates);
$stmt = $pdo->prepare($dots_query);
$stmt->execute($params);
$active_dates = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Групуємо дані
$grouped_data = [];
$user_totals = []; 
foreach ($family_members as $member) {
    $uid = $member['user_id'];
    $grouped_data[$uid] = [];
    $user_totals[$uid] = ['taken' => 0, 'total' => 0];
}

foreach ($all_schedules as $item) {
    $uid = $item['user_id'];
    $time = date('H:i', strtotime($item['time']));
    $grouped_data[$uid][$time][] = $item;
    $user_totals[$uid]['total']++;
    if ($item['status'] === 'taken') $user_totals[$uid]['taken']++;
}

// Форматуємо обрану дату для виводу
$months = ["СІЧНЯ", "ЛЮТОГО", "БЕРЕЗНЯ", "КВІТНЯ", "ТРАВНЯ", "ЧЕРВНЯ", "ЛИПНЯ", "СЕРПНЯ", "ВЕРЕСНЯ", "ЖОВТНЯ", "ЛИСТОПАДА", "ГРУДНЯ"];
$days = ["НЕДІЛЯ", "ПОНЕДІЛОК", "ВІВТОРОК", "СЕРЕДА", "ЧЕТВЕР", "П'ЯТНИЦЯ", "СУБОТА"];
$short_days = ["НД", "ПН", "ВТ", "СР", "ЧТ", "ПТ", "СБ"];

$display_date_str = $days[date('w', $timestamp)] . ', ' . date('j', $timestamp) . ' ' . $months[date('n', $timestamp)-1];
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Smart Pharma</title>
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
    <div class="header">
        <div class="header-date-wrapper" onclick="toggleCalendar()">
            <div class="header-date"><?= $display_date_str ?></div>
            <span class="material-symbols-rounded" style="color: var(--primary); font-size: 16px;">calendar_today</span>
        </div>
        
        <div class="header-title-row">
            <h1 class="header-title">Розклад</h1>
            <div class="header-stats">
                <div class="stats-text">
                    <div class="stats-fraction" id="header-stats-text">0/0</div>
                    <div class="stats-label">прийнято</div>
                </div>
                <a href="guide.php" style="text-decoration: none;">
                <div class="bell-icon">
                    <span class="material-symbols-rounded">help</span>
                </div></a>
            </div>
        </div>

        <div class="weekly-strip" id="weekly-calendar">
    <?php foreach ($strip_dates as $date_val): ?>
        <?php 
            $day_name = $short_days[date('w', strtotime($date_val))];
            $day_num = date('j', strtotime($date_val));
            
            $is_active = ($date_val === $selected_date) ? 'active' : '';
            
            $has_dot = in_array($date_val, $active_dates) ? 'has-dot' : '';
            
            $display_str = $days[date('w', strtotime($date_val))] . ', ' . $day_num . ' ' . $months[date('n', strtotime($date_val))-1];
        ?>
        <a href="javascript:void(0)" 
           onclick="loadDate('<?= $date_val ?>', `<?= $display_str ?>`, this)" 
           class="day-card <?= $is_active ?> <?= $has_dot ?>">
            <div class="day-name"><?= $day_name ?></div>
            <div class="day-num"><?= $day_num ?></div>
            <div class="day-dot"></div>
        </a>
    <?php endforeach; ?>
</div>

        <div class="progress-container">
            <div class="progress-bar" id="header-progress-bar" style="width: 0%;"></div>
        </div>
    </div>

    <div class="family-tabs">
        <?php foreach ($family_members as $member): ?>
            <?php 
                $is_active = ($member['user_id'] == $current_user_id) ? 'active' : '';
                $initial = mb_substr($member['first_name'], 0, 1, "UTF-8");
            ?>
            <button class="tab <?= $is_active ?>" data-user-id="<?= $member['user_id'] ?>" onclick="switchUser(<?= $member['user_id'] ?>)">
                <div class="tab-avatar"><?= mb_strtoupper($initial, "UTF-8") ?></div>
                <?= htmlspecialchars($member['first_name']) ?>
            </button>
        <?php endforeach; ?>

        <a href="setup.php" class="tab-add-family">
            <span class="material-symbols-rounded">add</span>
        </a>
    </div>

    <div class="schedules-wrapper" style="flex: 1; overflow: hidden; display: flex; flex-direction: column;">
        <?php foreach ($family_members as $member): ?>
            <?php $uid = $member['user_id']; ?>
            
            <div id="schedule-<?= $uid ?>" class="schedule-container" 
                 data-taken="<?= $user_totals[$uid]['taken'] ?>" 
                 data-total="<?= $user_totals[$uid]['total'] ?>">
                
                <?php if (empty($grouped_data[$uid])): ?>
                    <p style="text-align: center; color: var(--muted-foreground); margin-top: 40px;">Немає ліків на сьогодні</p>
                <?php else: ?>
                    <?php foreach ($grouped_data[$uid] as $time => $pills): ?>
                        <?php 
                            $time_total = count($pills);
                            $time_taken = 0;
                            foreach($pills as $p) { if($p['status'] == 'taken') $time_taken++; }
                        ?>
                        <div class="time-group">
                            <div class="time-header">
                                <div class="time-text">
                                    <span class="material-symbols-rounded">schedule</span> <?= $time ?>
                                </div>
                                <div class="time-line"></div>
                                <div class="time-fraction"><?= $time_taken ?>/<?= $time_total ?></div>
                            </div>
                            
                            <?php foreach ($pills as $pill): ?>
                                <?php 
                                    $is_course = ($pill['record_type'] === 'course');
                                    $is_taken = ($pill['status'] === 'taken'); 
                                    $display_time = date('H:i', strtotime($pill['time']));
                                ?>
                                
                                <div class="med-card <?= $is_taken ? 'taken' : '' ?>" onclick="this.classList.toggle('expanded')">
    
                                    <div class="med-card-main">
                                        <div class="med-icon">
                                            <span class="material-symbols-rounded"><?= $pill['form_release'] == 'Краплі' ? 'water_drop' : 'pill' ?></span>
                                        </div>
                                        <div class="med-info" style="flex: 1;">
                                            <div class="med-name"><?= htmlspecialchars($pill['med_name']) ?></div>
                                            <div class="med-dosage" style="font-size: 12px; color: var(--muted-foreground);">
                                                <?= $display_time ?>
                                                <?php if (!$is_course): ?>
                                                    • <span>Одноразово</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <?php if ($is_course): ?>
                                            <!-- Логіка для запланованого курсу -->
                                            <?php if ($is_taken): ?>
                                                <button class="badge-taken" onclick="toggleStatus(event, <?= $pill['log_id'] ?>, 'scheduled', this, <?= $uid ?>)">
                                                    <span class="material-symbols-rounded" style="font-variation-settings: 'wght' 600;">check</span> Прийнято
                                                </button>
                                            <?php else: ?>
                                                <button class="btn-take" onclick="toggleStatus(event, <?= $pill['log_id'] ?>, 'taken', this, <?= $uid ?>)">
                                                    <span class="material-symbols-rounded" style="font-variation-settings: 'wght' 600;">check</span> Випито
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <!-- Для швидкого прийому кнопка статична -->
                                            <div class="badge-taken" style="cursor: default;" onclick="event.stopPropagation()">
                                                <span class="material-symbols-rounded" style="font-variation-settings: 'wght' 600;">check</span> Записано
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="med-card-details" onclick="event.stopPropagation()">
                                        <div class="details-text">
                                            <p><b>Інструкція:</b> <?= htmlspecialchars($pill['dosage_instruction']) ?></p>
                                            <!-- Показуємо кінець курсу ТІЛЬКИ якщо це курс -->
                                            <?php if ($is_course && !empty($pill['end_date'])): ?>
                                                <p><b>Кінець курсу:</b> <?= date('d.m.Y', strtotime($pill['end_date'])) ?></p>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="delete-actions">
                                            <?php if ($is_course): ?>
                                                <button class="btn-outline-danger" onclick="deleteItem('log', <?= $pill['log_id'] ?>)">Скасувати прийом</button>
                                                <button class="btn-fill-danger" onclick="deleteItem('course', <?= $pill['course_id'] ?>)">Видалити весь курс</button>
                                            <?php else: ?>
                                                <!-- Для швидкого прийому залишаємо лише одну кнопку -->
                                                <button class="btn-outline-danger" style="width: 100%" onclick="deleteItem('quick_log', <?= $pill['log_id'] ?>)">Видалити цей запис</button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="bottom-nav">
        <a href="index.php" class="nav-item active">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded" style="font-variation-settings: 'FILL' 1;">home</span>
            </div>
            <span>Розклад</span>
        </a>
        
        <a href="inventory.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">package_2</span>
            </div>
            <span>Аптечка</span>
        </a>
        
        <a href="statistics.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">bar_chart</span>
            </div>
            <span>Статистика</span>
        </a>
        
        <a href="settings.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">settings</span>
            </div>
            <span>Налаштування</span>
        </a>
    </div>
<a href="add_course.php" class="fab">
        <span class="material-symbols-rounded">add</span>
    </a>
</div>

<script>const CURRENT_USER_ID = <?= $current_user_id ?>;</script>
<script src="js/schedule.js"></script>

</body>
</html>