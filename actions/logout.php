<?php
session_start();
// Очищаємо всі змінні сесії
session_unset();
// Знищуємо сесію
session_destroy();
// Перекидаємо на сторінку входу
header("Location: ../login.php");
exit;
?>