<?php
session_start();
require_once 'config/db.php';

// Перевірка авторизації
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$family_id = $_SESSION['family_id'];
$error = '';

// 1. Отримуємо або генеруємо код для поточної сім'ї
$stmt = $pdo->prepare("SELECT invite_code FROM families WHERE family_id = ?");
$stmt->execute([$family_id]);
$fam = $stmt->fetch(PDO::FETCH_ASSOC);

$my_code = $fam['invite_code'] ?? null;

// Якщо коду ще немає, генеруємо надійний 6-значний код (напр. A8F-9X2)
if (!$my_code) {
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $random_string = substr(str_shuffle($characters), 0, 6);
    $my_code = substr($random_string, 0, 3) . '-' . substr($random_string, 3, 3);
    
    $stmt_upd = $pdo->prepare("UPDATE families SET invite_code = ? WHERE family_id = ?");
    $stmt_upd->execute([$my_code, $family_id]);
}

// 2. Обробка форми приєднання
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'join') {
    $input_code = mb_strtoupper(trim($_POST['invite_code'] ?? ''), 'UTF-8');
    
    if (empty($input_code)) {
        $error = "Введіть код запрошення.";
    } else {
        // Шукаємо сім'ю за кодом
        $stmt_search = $pdo->prepare("SELECT family_id FROM families WHERE invite_code = ?");
        $stmt_search->execute([$input_code]);
        $found_family = $stmt_search->fetch(PDO::FETCH_ASSOC);
        
        if ($found_family) {
            $new_family_id = $found_family['family_id'];
            
            // Оновлюємо family_id користувача
            $stmt_user_upd = $pdo->prepare("UPDATE users SET family_id = ? WHERE user_id = ?");
            $stmt_user_upd->execute([$new_family_id, $user_id]);
            
            // Оновлюємо сесію та йдемо в аптечку
            $_SESSION['family_id'] = $new_family_id;
            header("Location: index.php");
            exit;
        } else {
            $error = "Сім'ю з таким кодом не знайдено. Перевірте код.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Налаштування аптечки</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/setup.css">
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
    <div class="setup-container">
        
        <h1 class="setup-title">Спільний доступ</h1>
        <p class="setup-subtitle">Створіть аптечку для родини або приєднайтесь до існуючої за кодом. Для використання наодинці — просто натисніть «Продовжити».</p>
        
        <?php if ($error): ?>
            <div style="background: rgba(239, 68, 68, 0.1); color: #ef4444; padding: 12px; border-radius: 12px; font-size: 13px; margin-bottom: 20px; text-align: center;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Абстрактна ілюстрація -->
        <div class="setup-illustration">
            <div class="avatar-circle">
                <div class="avatar-icon">Я</div>
                <div class="avatar-label">Я</div>
            </div>
            <div class="avatar-circle">
                <div class="avatar-icon">М</div>
                <div class="avatar-label">Мама</div>
            </div>
            <div class="avatar-circle">
                <div class="avatar-icon">Б</div>
                <div class="avatar-label">Брат</div>
            </div>
        </div>

        <!-- Картка 1: Створити (активна за замовчуванням) -->
        <div class="setup-card active" id="card-create" onclick="selectCard('create')">
            <div class="card-header">
                <div class="card-icon"><span class="material-symbols-rounded">add</span></div>
                <div class="card-text">
                    <div class="card-title">Створити спільну аптечку</div>
                    <div class="card-desc">Отримайте код для запрошення родини</div>
                </div>
                <div class="radio-circle"></div>
            </div>
            
            <div class="card-content">
                <div class="invite-code-box">
                    <div>
                        <div class="code-label">Ваш код запрошення</div>
                        <div class="code-value" id="myCode"><?= htmlspecialchars($my_code) ?></div>
                    </div>
                    <button class="btn-copy" onclick="copyCode(event)">
                        <span class="material-symbols-rounded" style="font-size: 16px;">content_copy</span> Копіювати
                    </button>
                </div>
            </div>
        </div>

        <!-- Картка 2: Приєднатись -->
        <div class="setup-card" id="card-join" onclick="selectCard('join')">
            <div class="card-header">
                <div class="card-icon"><span class="material-symbols-rounded">group</span></div>
                <div class="card-text">
                    <div class="card-title">Приєднатись до аптечки</div>
                    <div class="card-desc">Введіть код від члена родини</div>
                </div>
                <div class="radio-circle"></div>
            </div>
            
            <div class="card-content">
                <form method="POST" id="joinForm" style="margin:0;" onclick="event.stopPropagation()">
                    <input type="hidden" name="action" value="join">
                    <div class="join-input-wrapper">
                        <input type="text" name="invite_code" class="join-input" placeholder="XXX-XXX" required>
                        <button type="submit" class="btn-ok">Ок</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Нижня кнопка -->
        <div class="bottom-btn-wrapper">
            <button class="btn-continue" onclick="proceed()">
                Продовжити <span class="material-symbols-rounded">arrow_right_alt</span>
            </button>
        </div>

    </div>
</div>

<script>
    let currentMode = 'create'; // За замовчуванням

    function selectCard(mode) {
        currentMode = mode;
        document.getElementById('card-create').classList.remove('active');
        document.getElementById('card-join').classList.remove('active');
        
        document.getElementById('card-' + mode).classList.add('active');
    }

    function copyCode(e) {
        e.stopPropagation(); // Щоб не спрацьовував клік на картку
        const code = document.getElementById('myCode').innerText;
        navigator.clipboard.writeText(code).then(() => {
            const btn = e.currentTarget;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<span class="material-symbols-rounded" style="font-size: 16px;">check</span> Скопійовано';
            btn.style.backgroundColor = '#00695C';
            setTimeout(() => {
                btn.innerHTML = originalHTML;
                btn.style.backgroundColor = '';
            }, 2000);
        });
    }

    function proceed() {
        if (currentMode === 'create') {
            // Якщо користувач створює свою (або буде сам) - просто йдемо на головну
            window.location.href = 'index.php';
        } else {
            // Якщо приєднується - сабмітимо форму
            document.getElementById('joinForm').submit();
        }
    }
</script>

</body>
</html>