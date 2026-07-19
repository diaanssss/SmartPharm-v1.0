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

// --- ОБРОБКА ФОРМ (Додавання та Видалення) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ДОДАВАННЯ ТЕГУ
    if ($action === 'add') {
        $tag_name = trim($_POST['tag_name'] ?? '');
        $color_hex = $_POST['color_hex'] ?? '#E0F2FE'; // За замовчуванням блакитний

        if (!empty($tag_name)) {
            $stmt = $pdo->prepare("INSERT INTO tags (family_id, tag_name, color_hex) VALUES (?, ?, ?)");
            $stmt->execute([$family_id, $tag_name, $color_hex]);
        }
        // Перезавантажуємо сторінку, щоб уникнути повторної відправки форми
        header("Location: tags_manager.php");
        exit;
    }

    // ВИДАЛЕННЯ ТЕГУ
    if ($action === 'delete') {
        $tag_id = (int)($_POST['tag_id'] ?? 0);
        if ($tag_id > 0) {
            $stmt = $pdo->prepare("DELETE FROM tags WHERE tag_id = ? AND family_id = ?");
            $stmt->execute([$tag_id, $family_id]);
        }
        header("Location: tags_manager.php");
        exit;
    }
}

// Отримуємо існуючі теги
$stmt = $pdo->prepare("SELECT tag_id, tag_name, color_hex FROM tags WHERE family_id = ? ORDER BY tag_id ASC");
$stmt->execute([$family_id]);
$tags = $stmt->fetchAll(PDO::FETCH_ASSOC);

// палітра кольорів
$tag_palette = ['#FCE4EC', '#E0F2FE', '#E8F5E9', '#FFF3E0', '#F3E5F5', '#FFFDE7', '#E0F7FA'];
?>

<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Налаштування тегів</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/tags.css">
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
<div class="tags-container">

    <div class="tags-header">
        <button class="btn-back" onclick="history.back()" style="width:40px; height:40px; border-radius:16px; background:var(--muted); border:none; display:flex; align-items:center; justify-content:center; cursor:pointer;">
            <span class="material-symbols-rounded">arrow_back</span>
        </button>
        <div class="tags-title">Налаштування тегів</div>
    </div>
    
    <div class="tags-description">
        Теги допомагають організувати аптечку та швидко знаходити потрібні ліки
    </div>

    <div class="tags-list">
        <?php foreach ($tags as $tag): ?>
            <div class="tag-list-item">
                
                <div class="tag-list-info">
                    <div class="tag-color-indicator" style="background-color: <?= $tag['color_hex'] ?>;"></div>
                    <span class="tag-name-text"><?= htmlspecialchars($tag['tag_name']) ?></span>
                </div>
                
                <form method="POST" style="margin: 0;" onsubmit="return confirm('Ви впевнені, що хочете видалити цей тег?');">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="tag_id" value="<?= $tag['tag_id'] ?>">
                    <button type="submit" class="btn-delete-tag">
                        <span class="material-symbols-rounded">delete</span>
                    </button>
                </form>
                
            </div>
        <?php endforeach; ?>

        <button type="button" class="btn-show-add-form" id="btnShowAddForm">
            <span class="material-symbols-rounded" style="font-size: 18px;">add</span> Додати тег
        </button>

        <form method="POST" class="add-tag-form-wrapper" id="addTagFormBox">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="color_hex" id="selectedColorInput" value="<?= $tag_palette[0] ?>">
            
            <input type="text" name="tag_name" id="newTagName" class="add-tag-input" placeholder="Назва тегу..." required autocomplete="off">
            
            <div class="color-palette">
                <?php foreach ($tag_palette as $index => $color): ?>
                    <div class="color-circle <?= $index === 0 ? 'selected' : '' ?>" 
                         data-color="<?= $color ?>" 
                         style="background-color: <?= $color ?>;"></div>
                <?php endforeach; ?>
            </div>
            
            <div class="form-actions">
                <button type="button" class="btn-cancel" id="btnCancelTag">Скасувати</button>
                <button type="submit" class="btn-save">Зберегти тег</button>
            </div>
        </form>
    </div>

</div>

<script src="js/tags.js"></script>
</body>
</html>