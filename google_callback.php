<?php
session_start();
require_once 'config/db.php'; // Підключаємося до бази

$client_id = getenv('GOOGLE_CLIENT_ID');
$client_secret = getenv('GOOGLE_CLIENT_SECRET');
$redirect_uri = 'https://smartpharm-o6ai.onrender.com/google_callback.php';

if (isset($_GET['code'])) {
    $code = $_GET['code'];

    // 1. Обмінюємо код на токен доступу
    $token_url = 'https://oauth2.googleapis.com/token';
    $data = [
        'code' => $code,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri' => $redirect_uri,
        'grant_type' => 'authorization_code'
    ];

    $options = [
        'http' => [
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data)
        ]
    ];
    
    $context  = stream_context_create($options);
    $response = file_get_contents($token_url, false, $context);
    
    if ($response) {
        $token_data = json_decode($response, true);
        $access_token = $token_data['access_token'];

        // 2. Використовуємо токен, щоб отримати email та ім'я
        $user_info_url = 'https://www.googleapis.com/oauth2/v2/userinfo';
        $options = [
            'http' => [
                'header' => "Authorization: Bearer $access_token\r\n"
            ]
        ];
        $context = stream_context_create($options);
        $user_response = file_get_contents($user_info_url, false, $context);
        $google_user = json_decode($user_response, true);

        $google_id = $google_user['id'];
        $email = $google_user['email'];
        $first_name = $google_user['given_name'] ?? 'Користувач'; // Беремо ім'я з Google

       // 3. Перевіряємо, чи є такий користувач у базі
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Якщо користувач є, але заходить через Google вперше - записуємо йому google_id
            if (empty($user['google_id'])) {
                $update_stmt = $pdo->prepare("UPDATE users SET google_id = ? WHERE user_id = ?");
                $update_stmt->execute([$google_id, $user['user_id']]);
            }
            
            // Авторизуємо існуючого користувача
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['family_id'] = $user['family_id'];
            
            header('Location: index.php');
            exit();
            
        } else {
            // 4. РЕЄСТРАЦІЯ НОВОГО КОРИСТУВАЧА ЧЕРЕЗ GOOGLE
            
            // Крок 4.1: Створюємо нову сім'ю 
            $stmt_fam = $pdo->prepare("INSERT INTO families (family_name) VALUES (?) RETURNING family_id");
            $stmt_fam->execute(['Аптечка (' . $first_name . ')']);
            $new_family_id = $stmt_fam->fetchColumn();

            // Крок 4.2: Створюємо користувача та прив'язуємо його до новоствореної сім'ї
            $insert_stmt = $pdo->prepare("
                INSERT INTO users (first_name, email, google_id, family_id) 
                VALUES (?, ?, ?, ?) RETURNING user_id
            ");
            $insert_stmt->execute([$first_name, $email, $google_id, $new_family_id]);
            $new_user_id = $insert_stmt->fetchColumn();
            
            // Крок 4.3: Записуємо правильні дані в сесію
            $_SESSION['user_id'] = $new_user_id;
            $_SESSION['family_id'] = $new_family_id;
            
            // Крок 4.4: Відправляємо на сторінку генерації коду запрошення
            header('Location: setup.php'); 
            exit();
        }
    }
}

// Якщо хтось зайшов на файл напряму або виникла помилка
header('Location: login.php?error=google_failed');
exit();
?>