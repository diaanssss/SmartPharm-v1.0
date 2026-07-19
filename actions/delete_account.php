<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    try {
        // Видаляємо користувача 
        $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
        $stmt->execute([$user_id]);
        
        // Знищуємо сесію
        session_unset();
        session_destroy();
        
        // Відправляємо на сторінку входу
        header("Location: ../login.php");
        exit;
    } catch (Exception $e) {
        die("Помилка видалення: " . $e->getMessage());
    }
} else {
    header("Location: ../settings.php");
}
?>