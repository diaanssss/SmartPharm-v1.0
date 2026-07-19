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

// --- ОБРОБКА ДІЙ З БАЗОЮ ДАНИХ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // 1. Зміна імені
    if ($action === 'edit_name') {
        $new_name = trim($_POST['new_name'] ?? '');
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        
        if (!empty($new_name) && $target_user_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET first_name = ? WHERE user_id = ?");
                $stmt->execute([$new_name, $target_user_id]);
            } catch (Exception $e) {}
        }
    }
    
    // 2. Видалення користувача з сім'ї
    if ($action === 'remove_user') {
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        
        if ($target_user_id > 0 && $target_user_id !== $current_user_id) {
            try {
                // Видаляємо зв'язок користувача з сім'єю
                $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ? AND family_id = ?");
                $stmt->execute([$target_user_id, $family_id]);
            } catch (Exception $e) {}
        }
    }
    
    header("Location: settings.php");
    exit;
}

// --- ОТРИМАННЯ РЕАЛЬНИХ ДАНИХ ---
// 1. Теги
$tags_count = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tags WHERE family_id = ?");
    $stmt->execute([$family_id]);
    $tags_count = $stmt->fetchColumn();
} catch (Exception $e) {}

// 2. Користувачі
$users = [];
$current_user_data = null;
$color_palette = ['bg-soft-teal', 'bg-soft-blue', 'bg-soft-rose', 'bg-soft-orange', 'bg-soft-purple'];

try {
    $stmt = $pdo->prepare("SELECT user_id, first_name, email FROM users WHERE family_id = ? ORDER BY user_id ASC");
    $stmt->execute([$family_id]);
    $db_users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Обробляємо користувачів і роздаємо кольори
    foreach ($db_users as $index => $u) {
        $color = $color_palette[$index % count($color_palette)];
        $first_letter = mb_substr($u['first_name'], 0, 1, 'UTF-8');
        $is_me = ($u['user_id'] == $current_user_id);
        
        $user_obj = [
            'id' => $u['user_id'],
            'first_name' => $u['first_name'],
            'email' => $u['email'] ?? 'Не вказано',
            'letter' => mb_strtoupper($first_letter, 'UTF-8'),
            'color' => $color,
            'is_me' => $is_me
        ];
        
        $users[] = $user_obj;
        if ($is_me) {
            $current_user_data = $user_obj;
        }
    }
} catch (Exception $e) {
    // Якщо таблиці users ще немає, показуємо безпечну помилку
    $db_error = true;
}

if (!$current_user_data) {
    // Якщо немає даних
    error_log("Помилка: не знайдено дані користувача для ID: " . $_SESSION['user_id']);
    header("Location: login.php?error=no_user");
    exit;
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Налаштування</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/header-nav.css">
    <link rel="stylesheet" href="css/settings.css">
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
<div class="app-container settings-page-bg">

    <div class="settings-header-block">
        <h1 class="settings-title">Налаштування</h1>
    </div>

    <div class="settings-content">
        
        <div class="section-label">Профіль</div>
        <div class="settings-card">
            <?php if ($current_user_data): ?>
                <button class="settings-item" onclick="openEditModal(<?= $current_user_data['id'] ?>, '<?= htmlspecialchars($current_user_data['first_name']) ?>')">
                    <div class="item-info">
                        <div class="avatar avatar-lg <?= $current_user_data['color'] ?>"><?= $current_user_data['letter'] ?></div>
                        <div class="item-text">
                            <div class="item-title" style="display:flex; align-items:center; gap:6px;">
                                <?= htmlspecialchars($current_user_data['first_name']) ?> 
                                <span class="material-symbols-rounded" style="font-size:14px; color:var(--muted-foreground);">edit</span>
                            </div>
                            <div class="item-subtitle"><?= htmlspecialchars($current_user_data['email']) ?></div>
                        </div>
                    </div>
                </button>
            <?php else: ?>
                <div class="settings-item"><div class="item-info"><div class="item-text"><div class="item-title">Користувачів не знайдено</div></div></div></div>
            <?php endif; ?>
        </div>

        <div class="section-label">Дім</div>
        <div class="settings-card">
            <?php foreach ($users as $u): ?>
                <div class="settings-item">
                    <div class="item-info">
                        <div class="avatar avatar-md <?= $u['color'] ?>"><?= $u['letter'] ?></div>
                        <div class="item-text">
                            <div class="item-title">
                                <?= htmlspecialchars($u['first_name']) ?> 
                                <?= $u['is_me'] ? '<span style="color:var(--muted-foreground); font-weight:500;">(Я)</span>' : '' ?>
                            </div>
                            <div class="item-subtitle"><?= $u['is_me'] ? 'Власник' : 'Учасник' ?></div>
                        </div>
                    </div>
                    
                    <?php if (!$u['is_me']): ?>
                        <form method="POST" style="margin: 0;" onsubmit="return confirm('Ви впевнені, що хочете видалити цього учасника?');">
                            <input type="hidden" name="action" value="remove_user">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button type="submit" class="btn-icon-soft">
                                <span class="material-symbols-rounded">close</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            
            <a href="setup.php" class="settings-item" style="text-decoration: none;">
                <div class="item-info">
                    <div class="avatar avatar-md avatar-dashed">
                        <span class="material-symbols-rounded" style="font-size: 20px;">add</span>
                    </div>
                    <div class="item-text">
                        <div class="item-title text-primary">Запросити</div>
                    </div>
                </div>
            </a>
            
            <button class="settings-item" onclick="if(confirm('Ви впевнені, що хочете вийти з поточної сім\'ї?')) window.location.href='actions/leave_family.php'">
                <div class="item-title text-danger" style="width: 100%; text-align: left; font-size: 14px;">Вийти з сім'ї</div>
            </button>
        </div>

        <div class="section-label">Додаток</div>
        <div class="settings-card">
            <!--<div class="settings-item" style="cursor: default;">
                <div class="item-info">
                    <div class="item-icon-wrapper" style="background-color: rgba(0, 137, 123, 0.1); color: var(--primary);">
                        <span class="material-symbols-rounded">notifications</span>
                    </div>
                    <div class="item-text">
                        <div class="item-title">Сповіщення</div>
                        <div class="item-subtitle">Увімкнено</div>
                    </div>
                </div>
                <label class="toggle-switch">
                    <input type="checkbox" checked>
                    <span class="toggle-slider"></span>
                </label>
            </div>-->
            
            <a href="tags_manager.php" class="settings-item">
                <div class="item-info">
                    <div class="item-icon-wrapper">
                        <span class="material-symbols-rounded">sell</span>
                    </div>
                    <div class="item-text">
                        <div class="item-title">Теги аптечки</div>
                    </div>
                </div>
                <div class="item-action" style="gap: 8px;">
                    <span style="font-size: 13px; font-weight: 600;"><?= $tags_count ?></span>
                    <span class="material-symbols-rounded">chevron_right</span>
                </div>
            </a>
        </div>

        <div class="section-label">Акаунт</div>
        <div class="settings-card">
            <a href="actions/logout.php" class="settings-item" style="text-decoration: none; color: inherit;">
                <div class="item-info">
                    <div class="item-icon-wrapper"><span class="material-symbols-rounded">logout</span></div>
                    <div class="item-text"><div class="item-title">Вийти з профілю</div></div>
                </div>
                <div class="item-action"><span class="material-symbols-rounded">chevron_right</span></div>
            </a>
            
            <button class="settings-item" onclick="if(confirm('Ви дійсно хочете назавжди видалити свій акаунт? Цю дію неможливо скасувати.')) window.location.href='actions/delete_account.php'">
                <div class="item-info">
                    <div class="item-icon-wrapper icon-danger-soft"><span class="material-symbols-rounded">person_remove</span></div>
                    <div class="item-text"><div class="item-title text-danger">Видалити акаунт</div></div>
                </div>
                <div class="item-action"><span class="material-symbols-rounded">chevron_right</span></div>
            </button>
        </div>

        <div class="app-version">Smart Pharma v1.0.0</div>
    </div>

    <div class="modal-overlay" id="editModal">
        <div class="modal-content">
            <div class="modal-title">Змінити ім'я</div>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="edit_name">
                <input type="hidden" name="user_id" id="editUserId" value="">
                <input type="text" name="new_name" id="editNameInput" class="modal-input" required autocomplete="off">
                <div class="modal-actions">
                    <button type="button" class="btn-modal btn-cancel" onclick="closeEditModal()">Скасувати</button>
                    <button type="submit" class="btn-modal btn-confirm">Зберегти</button>
                </div>
            </form>
        </div>
    </div>

    <div class="bottom-nav">
        <a href="index.php" class="nav-item"><div class="nav-icon-wrapper"><span class="material-symbols-rounded">home</span></div><span>Розклад</span></a>
        <a href="inventory.php" class="nav-item"><div class="nav-icon-wrapper"><span class="material-symbols-rounded">package_2</span></div><span>Аптечка</span></a>
        <a href="statistics.php" class="nav-item"><div class="nav-icon-wrapper"><span class="material-symbols-rounded">bar_chart</span></div><span>Статистика</span></a>
        <a href="settings.php" class="nav-item active"><div class="nav-icon-wrapper"><span class="material-symbols-rounded" style="font-variation-settings: 'FILL' 1;">settings</span></div><span>Налаштування</span></a>
    </div>

</div>

<script>
    const modal = document.getElementById('editModal');
    const input = document.getElementById('editNameInput');
    const idInput = document.getElementById('editUserId');

    function openEditModal(userId, currentName) {
        idInput.value = userId;
        input.value = currentName;
        modal.classList.add('active');
        setTimeout(() => input.focus(), 100); // Фокус на поле вводу
    }

    function closeEditModal() {
        modal.classList.remove('active');
    }

    // Закриття по кліку на темний фон
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeEditModal();
    });
</script>
</body>
</html>