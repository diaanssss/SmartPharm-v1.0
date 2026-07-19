<?php
require_once '../config/db.php';

// Отримуємо запит
$q = $_GET['q'] ?? '';

// Якщо текст коротший за 2 символи, нічого не шукаємо
if (mb_strlen($q, 'UTF-8') < 2) {
    echo json_encode([]);
    exit;
}

try {
    // Шукаємо в базі без урахування регістру 
    // Витягуємо ID, назву та форму випуску
    $stmt = $pdo->prepare("
        SELECT med_id, name, form_release 
        FROM medication_dictionary 
        WHERE name ILIKE ? 
        LIMIT 15
    ");
    
    // Додаємо % з обох боків, щоб шукало і всередині слова
    $stmt->execute(['%' . $q . '%']);
    
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/json');
    echo json_encode($results);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
