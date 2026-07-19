<?php
session_start();
require_once '../config/db.php';

$family_id = $_SESSION['family_id'];
$selected_date = $_GET['date'] ?? date('Y-m-d');

// Дістаємо членів сім'ї та розклад на обрану дату
$stmt = $pdo->prepare("SELECT user_id, first_name FROM users WHERE family_id = ?");
$stmt->execute([$family_id]);
$family_members = $stmt->fetchAll();

$query = "
    SELECT sl.log_id, sl.scheduled_time, sl.status, 
           c.course_id, c.dosage_instruction, c.end_date, c.user_id,
           COALESCE(md.name, i.custom_name) AS med_name, 
           md.form_release
    FROM schedule_log sl
    JOIN courses c ON sl.course_id = c.course_id
    JOIN inventory i ON c.inventory_id = i.inventory_id
    LEFT JOIN medication_dictionary md ON i.med_id = md.med_id
    WHERE c.user_id IN (SELECT user_id FROM users WHERE family_id = ?) 
      AND DATE(sl.scheduled_time) = ?
    ORDER BY sl.scheduled_time ASC
";
$stmt = $pdo->prepare($query);
$stmt->execute([$family_id, $selected_date]);
$all_schedules = $stmt->fetchAll();

// Групуємо дані
$grouped_data = [];
$user_totals = []; 
foreach ($family_members as $member) {
    $uid = $member['user_id'];
    $grouped_data[$uid] = [];
    $user_totals[$uid] = ['taken' => 0, 'total' => 0];
}

foreach ($all_schedules as $item) {
    $uid = $item['user_id'];
    $time = date('H:i', strtotime($item['scheduled_time']));
    $grouped_data[$uid][$time][] = $item;
    $user_totals[$uid]['total']++;
    if ($item['status'] === 'taken') $user_totals[$uid]['taken']++;
}

// ВИВОДИМО ТІЛЬКИ HTML БЛОКІВ
foreach ($family_members as $member): 
    $uid = $member['user_id']; ?>
    
    <div id="schedule-<?= $uid ?>" class="schedule-container" 
         data-taken="<?= $user_totals[$uid]['taken'] ?>" 
         data-total="<?= $user_totals[$uid]['total'] ?>">
        
        <?php if (empty($grouped_data[$uid])): ?>
            <p style="text-align: center; color: var(--muted-foreground); margin-top: 40px;">Немає ліків на цей день</p>
        <?php else: ?>
            <?php foreach ($grouped_data[$uid] as $time => $pills): ?>
                <?php 
                    $time_total = count($pills);
                    $time_taken = 0;
                    foreach($pills as $p) { if($p['status'] == 'taken') $time_taken++; }
                ?>
                <div class="time-group">
                    <div class="time-header">
                        <div class="time-text"><span class="material-symbols-rounded">schedule</span> <?= $time ?></div>
                        <div class="time-line"></div>
                        <div class="time-fraction"><?= $time_taken ?>/<?= $time_total ?></div>
                    </div>
                    
                    <?php foreach ($pills as $pill): 
                        $is_taken = ($pill['status'] === 'taken'); ?>
                        <div class="med-card <?= $is_taken ? 'taken' : '' ?>" onclick="this.classList.toggle('expanded')">
    
                            <div class="med-card-main">
                                <div class="med-icon">
                                    <span class="material-symbols-rounded"><?= $pill['form_release'] == 'Краплі' ? 'water_drop' : 'pill' ?></span>
                                </div>
                                <div class="med-info" style="flex: 1;">
                                    <div class="med-name"><?= htmlspecialchars($pill['med_name']) ?></div>
                                    <div class="med-dosage" style="font-size: 12px; color: var(--muted-foreground);">
                                        <?= date('H:i', strtotime($pill['scheduled_time'])) ?>
                                    </div>
                                </div>
                                
                                <?php if ($is_taken): ?>
                                    <button class="badge-taken" onclick="toggleStatus(event, <?= $pill['log_id'] ?>, 'scheduled', this, <?= $uid ?>)">
                                        <span class="material-symbols-rounded" style="font-variation-settings: 'wght' 600;">check</span> Прийнято
                                    </button>
                                <?php else: ?>
                                    <button class="btn-take" onclick="toggleStatus(event, <?= $pill['log_id'] ?>, 'taken', this, <?= $uid ?>)">
                                        <span class="material-symbols-rounded" style="font-variation-settings: 'wght' 600;">check</span> Випито
                                    </button>
                                <?php endif; ?>
                            </div>

                            <div class="med-card-details" onclick="event.stopPropagation()">
                                <div class="details-text">
                                    <p><b>Інструкція:</b> <?= htmlspecialchars($pill['dosage_instruction']) ?></p>
                                    <p><b>Кінець курсу:</b> <?= date('d.m.Y', strtotime($pill['end_date'])) ?></p>
                                </div>
                                
                                <div class="delete-actions">
                                    <button class="btn-outline-danger" onclick="deleteItem('log', <?= $pill['log_id'] ?>)">Видалити прийом</button>
                                    <button class="btn-fill-danger" onclick="deleteItem('course', <?= $pill['course_id'] ?>)">Видалити весь курс</button>
                                </div>
                            </div>

                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>