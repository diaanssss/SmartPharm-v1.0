<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $log_id = $_POST['log_id'] ?? null;
    $status = $_POST['status'] ?? null;

    if ($log_id && $status) {
        try {
            // Починаємо транзакцію (щоб статус і кількість оновлювались одночасно)
            $pdo->beginTransaction();

            // 1. Оновлюємо статус запису в розкладі
            $stmt = $pdo->prepare("UPDATE schedule_log SET status = ? WHERE log_id = ?");
            $stmt->execute([$status, $log_id]);
            
            // 2. Дістаємо дані про курс та форму випуску
            $stmt_info = $pdo->prepare("
                SELECT c.inventory_id, c.dose_quantity, md.form_release, i.form_id
                FROM schedule_log sl
                JOIN courses c ON sl.course_id = c.course_id
                JOIN inventory i ON c.inventory_id = i.inventory_id
                LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
                WHERE sl.log_id = ?
            ");
            $stmt_info->execute([$log_id]);
            $info = $stmt_info->fetch(PDO::FETCH_ASSOC);

            if ($info) {
                $inventory_id = $info['inventory_id'];
                // Беремо дозу (якщо бази ще не оновлені і там NULL, ставимо 1)
                $dose_qty = floatval($info['dose_quantity'] ?? 1); 
                
                // Визначаємо форму випуску
                $form_name = $info['form_release'] ?? ''; 
                if (empty($form_name)) {
                    $forms = [
                        1 => 'Таблетки', 2 => 'Капсули', 3 => 'Порошок', 
                        4 => 'Сироп', 5 => 'Краплі', 6 => 'Спрей', 
                        7 => 'Ампули', 8 => 'Мазь', 9 => 'Інше'
                    ];
                    $form_name = $forms[$info['form_id']] ?? '';
                }
                
                // Перевіряємо, чи це лічильна форма
                $countable_keywords = ['таблет', 'капсул', 'ампул', 'порош', 'свічк', 'супозитор', 'драже', 'пакетик', 'шприц', 'шт'];
                $is_countable = false;
                foreach ($countable_keywords as $keyword) {
                    if (mb_strpos(mb_strtolower($form_name, 'UTF-8'), $keyword) !== false) {
                        $is_countable = true;
                        break;
                    }
                }

                // 3. Змінюємо залишок в аптечці (тільки для лічильних форм)
                if ($is_countable) {
                    if ($status === 'taken') {
                        // Якщо випили - віднімаємо (не менше нуля)
                        $stmt_upd = $pdo->prepare("UPDATE inventory SET quantity = GREATEST(0, quantity - ?) WHERE inventory_id = ?");
                        $stmt_upd->execute([$dose_qty, $inventory_id]);
                    } elseif ($status === 'scheduled') {
                        // Якщо скасували - повертаємо назад
                        $stmt_upd = $pdo->prepare("UPDATE inventory SET quantity = quantity + ? WHERE inventory_id = ?");
                        $stmt_upd->execute([$dose_qty, $inventory_id]);
                    }
                }
            }

            $pdo->commit();
            // Віддаємо чистий успіх
            echo 'success';
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Невірні дані']);
    }
}
?>