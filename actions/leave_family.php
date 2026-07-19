<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    try {
        $pdo->beginTransaction();
        
        // 1. Створюємо нову порожню сім'ю
        $stmt_fam = $pdo->prepare("INSERT INTO families DEFAULT VALUES");
        $stmt_fam->execute();
        $new_family_id = $pdo->lastInsertId();
        
        // 2. Призначаємо користувачу нову сім'ю
        $stmt_user = $pdo->prepare("UPDATE users SET family_id = ? WHERE user_id = ?");
        $stmt_user->execute([$new_family_id, $user_id]);
        
        $pdo->commit();
        
        // Оновлюємо сесію і відправляємо на головну
        $_SESSION['family_id'] = $new_family_id;
        header("Location: ../index.php");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        die("Помилка: " . $e->getMessage());
    }
} else {
    header("Location: ../settings.php");
}
?>