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
$current_date = date('Y-m-d');
// Межа "30 днів" для ліків, що скоро зіпсуються
$expiring_soon_date = date('Y-m-d', strtotime('+30 days'));

// ЛОГІКА ДЛЯ КІЛЬКОСТІ
$low_stock_sql = "((COALESCE(i.form_id, 1) IN (4,5,6,7,8) AND i.quantity <= 1) OR (COALESCE(i.form_id, 1) NOT IN (4,5,6,7,8) AND i.quantity <= 5)) AND i.quantity > 0";

// 1. СТАТИСТИКА КАРТОК
$stats_query = "
    SELECT 
        COUNT(*) as total_meds,
        SUM(CASE WHEN i.expiry_date < ? THEN 1 ELSE 0 END) as expired_meds,
        -- Рахуємо як 'Закінчується' ТІЛЬКИ якщо воно ЩЕ НЕ прострочене
        SUM(CASE WHEN ($low_stock_sql) AND (i.expiry_date >= ? OR i.expiry_date IS NULL) THEN 1 ELSE 0 END) as low_meds
    FROM inventory i
    WHERE i.family_id = ?
";
$stmt = $pdo->prepare($stats_query);
$stmt->execute([$current_date, $current_date, $family_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$total_meds = $stats['total_meds'] ?? 0;
$expired_meds = $stats['expired_meds'] ?? 0;
$low_meds = $stats['low_meds'] ?? 0;

// 2. ГРАФІК ТА "ПРИЙНЯТО СЬОГОДНІ"
$days_ua = ['НД', 'ПН', 'ВТ', 'СР', 'ЧТ', 'ПТ', 'СБ'];
$days_labels = [];
$chart_data = [];
$taken_today = 0;
$total_today = 0;

for ($i = 6; $i >= 0; $i--) {
    $target_date = date('Y-m-d', strtotime("-$i days"));
    $day_index = date('w', strtotime($target_date));
    $days_labels[] = $days_ua[$day_index];
    
    $taken = 0;
    $total = 0;
    
    try {
        $log_stmt = $pdo->prepare("
            SELECT COUNT(*) as total, SUM(CASE WHEN sl.status = 'taken' THEN 1 ELSE 0 END) as taken
            FROM schedule_log sl
            JOIN courses c ON sl.course_id = c.course_id
            JOIN inventory i ON c.inventory_id = i.inventory_id
            WHERE i.family_id = ? AND DATE(sl.scheduled_time) = ?
        ");
        $log_stmt->execute([$family_id, $target_date]);
        if ($res = $log_stmt->fetch(PDO::FETCH_ASSOC)) {
            $total = $res['total'] ?? 0;
            $taken = $res['taken'] ?? 0;
        }
    } catch (Exception $e) {}
    
    $percent = $total > 0 ? round(($taken / $total) * 100) : 0;
    $chart_data[] = $percent;
    
    if ($i === 0) {
        $taken_today = $taken;
        $total_today = $total;
    }
}

// 3. СПИСОК "ПОТРЕБУЮТЬ УВАГИ"
$attention_items = [];
$db_error_message = "";

try {
    $attention_query = "
        SELECT i.*, md.name as generic_name 
        FROM inventory i
        LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
        WHERE i.family_id = ? 
          AND (i.expiry_date <= ? OR $low_stock_sql)
        ORDER BY 
          CASE WHEN i.expiry_date < ? THEN 0 ELSE 1 END, -- Прострочені завжди зверху
          i.expiry_date ASC
    ";
    $stmt_att = $pdo->prepare($attention_query);
    $stmt_att->execute([$family_id, $expiring_soon_date, $current_date]);
    $attention_items = $stmt_att->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $db_error_message = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Статистика</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/header-nav.css">
    <link rel="stylesheet" href="css/statistics.css">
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
<div class="app-container stat-page-bg">

    <div class="stat-header-block">
        <h1 class="stat-title">Статистика</h1>
        <div class="stat-subtitle">Ваша аналітика за тиждень</div>
    </div>

    <div class="stat-content">
        <div class="stat-grid">
            <div class="stat-box box-total">
                <div>
                    <div class="stat-number"><?= $total_meds ?></div>
                    <div class="stat-label-main">позицій</div>
                </div>
                <div class="stat-label-sub">Всього ліків</div>
            </div>
            
            <div class="stat-box box-expired">
                <div>
                    <div class="stat-number"><?= $expired_meds ?></div>
                    <div class="stat-label-main">препарати</div>
                </div>
                <div class="stat-label-sub">Прострочено</div>
            </div>
            
            <div class="stat-box box-low">
                <div>
                    <div class="stat-number"><?= $low_meds ?></div>
                    <div class="stat-label-main">до 5 шт. / 1 фл.</div>
                </div>
                <div class="stat-label-sub">Закінчуються</div>
            </div>
            
            <div class="stat-box box-taken">
                <div>
                    <div class="stat-number"><?= $taken_today ?>/<?= $total_today ?: 0 ?></div>
                    <div class="stat-label-main">доз</div>
                </div>
                <div class="stat-label-sub">Прийнято сьогодні</div>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div class="chart-title">Дотримання розкладу</div>
                <div class="chart-badge">Цей тиждень</div>
            </div>
            <div class="chart-bars">
                <?php foreach ($days_labels as $index => $day): ?>
                    <?php $percent = $chart_data[$index]; ?>
                    <div class="chart-col">
                        <div class="bar-track">
                            <div class="bar-fill" style="height: <?= $percent ?>%;"></div>
                        </div>
                        <div class="chart-day"><?= $day ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="attention-card">
            <div class="attention-header">
                <div class="attention-title">
                    <span class="material-symbols-rounded">warning</span> Потребують уваги
                </div>
                <div class="attention-count"><?= count($attention_items) ?></div>
            </div>
            
            <div class="attention-list">
                <?php if ($db_error_message): ?>
                    <div class="error-attention">Помилка БД: <?= htmlspecialchars($db_error_message) ?></div>
                <?php elseif (count($attention_items) > 0): ?>
                    <?php foreach ($attention_items as $item): ?>
                        <?php 
                            $med_name = $item['generic_name'] ?: $item['custom_name'];
                            
                            $is_expired = ($item['expiry_date'] && $item['expiry_date'] < $current_date);
                            $is_expiring_soon = ($item['expiry_date'] && $item['expiry_date'] >= $current_date && $item['expiry_date'] <= $expiring_soon_date);
                            
                            // Перевіряємо, чи мало залишилось
                            $form_id = $item['form_id'] ?? 1;
                            $qty = $item['quantity'];
                            $is_low = (in_array($form_id, [4,5,6,7,8])) ? ($qty <= 1 && $qty > 0) : ($qty <= 10 && $qty > 0);
                            
                            if ($is_expired) {
                                $reason_text = "Прострочено - " . date('d.m.Y', strtotime($item['expiry_date']));
                                $reason_class = "text-danger";
                                $icon_class = "icon-danger";
                                $icon = "error";
                            } elseif ($is_expiring_soon && $is_low) {
                                $reason_text = "Закінчується та спливає термін";
                                $reason_class = "text-warning";
                                $icon_class = "icon-warning";
                                $icon = "event_busy";
                            } elseif ($is_expiring_soon) {
                                $reason_text = "Спливає термін - " . date('d.m.Y', strtotime($item['expiry_date']));
                                $reason_class = "text-warning";
                                $icon_class = "icon-warning";
                                $icon = "event_busy";
                            } else {
                                $reason_text = "Закінчується - залишилось " . $item['quantity'];
                                $reason_class = "text-warning";
                                $icon_class = "icon-warning";
                                $icon = "inventory_2";
                            }
                        ?>
                        <a href="med_details.php?id=<?= $item['inventory_id'] ?>" class="attention-item" style="text-decoration: none; color: inherit;">
                            <div class="att-icon <?= $icon_class ?>">
                                <span class="material-symbols-rounded"><?= $icon ?></span>
                            </div>
                            <div class="att-info">
                                <div class="att-name"><?= htmlspecialchars($med_name) ?></div>
                                <div class="att-reason <?= $reason_class ?>"><?= $reason_text ?></div>
                            </div>
                            <div class="att-qty"><?= intval($item['quantity']) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-attention">Усе в порядку! Немає проблемних ліків.</div>
                <?php endif; ?>
            </div>
        </div>

        <a href="actions/export_audit.php" class="btn-export">
            <div class="export-icon-box">
                <span class="material-symbols-rounded">download</span>
            </div>
            <div class="export-text">
                <div class="export-title">Завантажити аудит аптечки</div>
                <div class="export-sub">Список прострочених та тих, що закінчуються</div>
            </div>
            <span class="material-symbols-rounded">chevron_right</span>
        </a>
    </div>

    <div class="bottom-nav">
        <a href="index.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">home</span></div>
            <span>Розклад</span>
        </a>
        <a href="inventory.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">package_2</span></div>
            <span>Аптечка</span>
        </a>
        <a href="statistics.php" class="nav-item active">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded" style="font-variation-settings: 'FILL' 1;">bar_chart</span></div>
            <span>Статистика</span>
        </a>
        <a href="settings.php" class="nav-item">
            <div class="nav-icon-wrapper"><span class="material-symbols-rounded">settings</span></div>
            <span>Налаштування</span>
        </a>
    </div>

</div>
</body>
</html>