<?php
session_start();
require_once 'config/db.php';

// Якщо користувач вже авторизований - відправляємо в аптечку
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';
$success = '';
$active_tab = 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // --- АВТОРИЗАЦІЯ ---
    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            $error = 'Будь ласка, заповніть всі поля.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Перевірка пароля
                if ($user && password_verify($password, $user['password'])) {
                    // Успішний вхід - записуємо сесію
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['family_id'] = $user['family_id'];
                    
                    header("Location: index.php");
                    exit;
                } else {
                    $error = 'Невірна пошта або пароль.';
                }
            } catch (Exception $e) {
                $error = 'Помилка бази даних: ' . $e->getMessage();
            }
        }
    }
    
    // --- РЕЄСТРАЦІЯ ---
    elseif ($action === 'register') {
        $active_tab = 'register';
        $name = trim($_POST['first_name'] ?? $_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($name) || empty($email) || empty($password)) {
            $error = 'Будь ласка, заповніть всі поля.';
        } elseif (strlen($password) < 6) {
            $error = 'Пароль має містити мінімум 6 символів.';
        } else {
            try {
                // Перевіряємо чи є вже такий email
                $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $error = 'Користувач з такою поштою вже існує.';
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    // 1. Створюємо нову сім'ю
                    $stmt_fam = $pdo->prepare("INSERT INTO families (family_name) VALUES (?) RETURNING family_id");
                    $stmt_fam->execute(['Аптечка (' . $name . ')']);
                    $new_family_id = $stmt_fam->fetchColumn();
                    
                    // 2. Створюємо користувача
                    $stmt_ins = $pdo->prepare("
                        INSERT INTO users (first_name, email, password, family_id) 
                        VALUES (?, ?, ?, ?) RETURNING user_id
                    ");
                    $stmt_ins->execute([$name, $email, $hashed_password, $new_family_id]);
                    $new_user_id = $stmt_ins->fetchColumn();
                    
                    // 3. Записуємо дані в сесію
                    $_SESSION['user_id'] = $new_user_id;
                    $_SESSION['family_id'] = $new_family_id;
                    
                    header("Location: setup.php");
                    exit;
                }
            } catch (Exception $e) {
                $error = 'Помилка при реєстрації: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Вхід - SmartPharm</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/auth.css">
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
    <div class="auth-container">
        
        <!-- Логотип -->
        <div class="auth-logo-box">
            <span class="material-symbols-rounded">stethoscope</span>
        </div>
        
        <h1 class="auth-title">SmartPharm</h1>
        <p class="auth-subtitle">Сімейна аптечка у вашому<br>телефоні</p>
        
        <?php if ($error): ?>
            <div class="alert-msg alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert-msg alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- Перемикач -->
        <div class="auth-toggle">
            <div class="toggle-btn <?= $active_tab === 'login' ? 'active' : '' ?>" onclick="switchTab('login')">Вхід</div>
            <div class="toggle-btn <?= $active_tab === 'register' ? 'active' : '' ?>" onclick="switchTab('register')">Реєстрація</div>
        </div>

        <!-- ФОРМА ВХОДУ -->
        <form method="POST" id="form-login" class="auth-form <?= $active_tab === 'login' ? 'active' : '' ?>">
            <input type="hidden" name="action" value="login">
            
            <div class="form-group">
                <label class="form-label">Електронна пошта</label>
                <input type="email" name="email" class="form-input" placeholder="example@email.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Пароль</label>
                <input type="password" name="password" class="form-input" placeholder="••••••••" required>
            </div>
            
            <a href="#" class="forgot-link" onclick="alert('Функція відновлення паролю буде додана згодом!'); return false;">Забули пароль?</a>
            
            <button type="submit" class="btn-submit">Увійти</button>
        </form>

        <!-- ФОРМА РЕЄСТРАЦІЇ -->
        <form method="POST" id="form-register" class="auth-form <?= $active_tab === 'register' ? 'active' : '' ?>">
            <input type="hidden" name="action" value="register">
            
            <div class="form-group">
                <label class="form-label">Ім'я</label>
                <input type="text" name="first_name" class="form-input" placeholder="Ваше ім'я" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Електронна пошта</label>
                <input type="email" name="email" class="form-input" placeholder="example@email.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Пароль</label>
                <input type="password" name="password" class="form-input" placeholder="••••••••" required minlength="6">
            </div>
            
            <button type="submit" class="btn-submit">Зареєструватись</button>
        </form>

        <!-- Вхід через соцмережі -->
        <div class="divider">або продовжити через</div>
        
        <div class="social-login">
            <!-- Кнопка Google -->
            <a href="google_login.php" class="btn-social">
                <svg class="google-icon" viewBox="0 0 24 24">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    <path fill="none" d="M1 1h22v22H1z"/>
                </svg>
                Google
        </a>
        </div>

    </div>
</div>

<script>
    // JS для перемикання вкладок
    function switchTab(tab) {
        // Оновлюємо кнопки
        document.querySelectorAll('.toggle-btn').forEach(btn => btn.classList.remove('active'));
        event.target.classList.add('active');
        
        // Оновлюємо форми
        document.querySelectorAll('.auth-form').forEach(form => form.classList.remove('active'));
        document.getElementById('form-' + tab).classList.add('active');
        
        // Очищаємо помилки при перемиканні
        const alertBox = document.querySelector('.alert-msg');
        if (alertBox) alertBox.style.display = 'none';
    }
</script>
</body>
</html>