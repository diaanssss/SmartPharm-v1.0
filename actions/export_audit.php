<?php
session_start();
require_once '../config/db.php';

$family_id = $_SESSION['family_id'] ?? 1;
$current_date = date('Y-m-d');
$expiring_soon_date = date('Y-m-d', strtotime('+30 days'));

$low_stock_sql = "((COALESCE(i.form_id, 1) IN (4,5,6,7,8) AND i.quantity <= 1) OR (COALESCE(i.form_id, 1) NOT IN (4,5,6,7,8) AND i.quantity <= 10)) AND i.quantity > 0";

$query = "
    SELECT 
        COALESCE(md.name, i.custom_name) as med_name,
        i.quantity,
        i.expiry_date,
        CASE 
            WHEN i.expiry_date < ? THEN 'Прострочено'
            WHEN i.expiry_date >= ? AND i.expiry_date <= ? THEN 'Спливає термін'
            ELSE 'Закінчується'
        END as status
    FROM inventory i
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE i.family_id = ? AND (i.expiry_date <= ? OR $low_stock_sql)
    ORDER BY 
        CASE WHEN i.expiry_date < ? THEN 0 ELSE 1 END,
        i.expiry_date ASC
";

$stmt = $pdo->prepare($query);
$stmt->execute([
    $current_date, 
    $current_date, $expiring_soon_date, 
    $family_id, 
    $expiring_soon_date, 
    $current_date
]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=pharmacy_audit_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

fputcsv($output, ['Назва препарату', 'Кількість', 'Термін придатності', 'Статус'], ';');

foreach ($items as $item) {
    fputcsv($output, [
        $item['med_name'],
        $item['quantity'],
        $item['expiry_date'] ? date('d.m.Y', strtotime($item['expiry_date'])) : 'Не вказано',
        $item['status']
    ], ';');
}
fclose($output);
exit;
?>