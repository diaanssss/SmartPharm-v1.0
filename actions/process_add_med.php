<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $family_id = $_SESSION['family_id'] ?? 1;
    
    $custom_name = trim($_POST['custom_name'] ?? '');
    
    // Отримуємо текст з форми
    $form_release_text = $_POST['form_release'] ?? 'Таблетки';
    
    $form_mapping = [
        'Таблетки' => 1,
        'Капсули'  => 2,
        'Порошок'  => 3,
        'Сироп'    => 4,
        'Краплі'   => 5,
        'Спрей'    => 6,
        'Ампули'   => 7,
        'Мазь'     => 8,
        'Інше'     => 9
    ];
    
    // Знаходимо потрібний ID (якщо раптом форми немає в списку, ставимо 1)
    $form_id = $form_mapping[$form_release_text] ?? 1;
    
    $dosage = trim($_POST['dosage'] ?? '');
    if ($dosage === '') $dosage = null;

    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
    
    $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
    
    $selected_tags = trim($_POST['selected_tags'] ?? '');

    try {
        $pdo->beginTransaction();

        // Отримуємо med_id з форми (якщо він порожній - робимо null)
        $med_id = !empty($_POST['med_id']) ? (int)$_POST['med_id'] : null;

        // Запит тепер містить med_id
        $stmt = $pdo->prepare("
            INSERT INTO v_inventory_insert (family_id, med_id, custom_name, form_id, dosage, quantity, expiry_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $family_id, 
            $med_id, // Зберігаємо зв'язок з довідником
            $custom_name, 
            $form_id, 
            $dosage, 
            $quantity, 
            $expiry_date
        ]);

        $inventory_id = $pdo->lastInsertId();

        // Зберігаємо теги, якщо вони є
        if (!empty($selected_tags)) {
            $tag_ids = explode(',', $selected_tags);
            $stmtTag = $pdo->prepare("INSERT INTO inventory_tags (inventory_id, tag_id) VALUES (?, ?)");
            
            foreach ($tag_ids as $tag_id) {
                if (is_numeric($tag_id)) {
                    $stmtTag->execute([$inventory_id, (int)$tag_id]);
                }
            }
        }

        $pdo->commit();

        // Успіх! Повертаємось в Аптечку
        header("Location: ../inventory.php");
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        die("Помилка бази даних: " . $e->getMessage());
    }
} else {
    header("Location: ../add_med.php");
    exit;
}
?>