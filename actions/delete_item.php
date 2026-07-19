<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'];
    $id = $_POST['id'];

    try {
        $pdo->beginTransaction();

        if ($type === 'log') {
            // Видаляємо конкретний запланований прийом
            $stmt = $pdo->prepare("DELETE FROM schedule_log WHERE log_id = ?");
            $stmt->execute([$id]);
            
        } elseif ($type === 'course') {
            // Якщо каскадне видалення не налаштоване, спочатку видаляємо всі записи з розкладу
            $stmt1 = $pdo->prepare("DELETE FROM schedule_log WHERE course_id = ?");
            $stmt1->execute([$id]);
            
            // Потім сам курс
            $stmt2 = $pdo->prepare("DELETE FROM courses WHERE course_id = ?");
            $stmt2->execute([$id]);
            
        } elseif ($type === 'quick_log') {
            // 1. Дістаємо дані про швидкий прийом
            $stmt = $pdo->prepare("
                SELECT il.inventory_id, il.quantity, md.form_release, i.form_id 
                FROM intake_log il
                JOIN inventory i ON il.inventory_id = i.inventory_id
                LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
                WHERE il.log_id = ?
            ");
            $stmt->execute([$id]);
            $log_data = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($log_data) {
                $inventory_id = $log_data['inventory_id'];
                $take_qty = floatval($log_data['quantity']);
                
                // 2. Визначаємо форму випуску (з довідника або кастомну)
                $form_name = $log_data['form_release'] ?? ''; 
                if (empty($form_name)) {
                    $forms = [
                        1 => 'Таблетки', 2 => 'Капсули', 3 => 'Порошок', 
                        4 => 'Сироп', 5 => 'Краплі', 6 => 'Спрей', 
                        7 => 'Ампули', 8 => 'Мазь', 9 => 'Інше'
                    ];
                    $form_name = $forms[$log_data['form_id']] ?? '';
                }
                
                // 3. Перевіряємо, чи це лічильна форма
                $countable_keywords = ['таблет', 'капсул', 'ампул', 'порош', 'свічк', 'супозитор', 'драже', 'пакетик', 'шприц', 'шт'];
                $is_countable = false;
                foreach ($countable_keywords as $keyword) {
                    if (mb_strpos(mb_strtolower($form_name, 'UTF-8'), $keyword) !== false) {
                        $is_countable = true;
                        break;
                    }
                }

                // 4. Якщо лічильна - ПОВЕРТАЄМО залишок в аптечку
                if ($is_countable) {
                    $stmt_upd = $pdo->prepare("UPDATE inventory SET quantity = quantity + ? WHERE inventory_id = ?");
                    $stmt_upd->execute([$take_qty, $inventory_id]);
                }
                
                // 5. Видаляємо сам запис швидкого прийому
                $stmt_del = $pdo->prepare("DELETE FROM intake_log WHERE log_id = ?");
                $stmt_del->execute([$id]);
            }
        }

        $pdo->commit();
        echo 'success';
    } catch (Exception $e) {
        $pdo->rollBack();
        echo 'error';
    }
}
?>