<?php
session_start();

$client_id = getenv('GOOGLE_CLIENT_ID');
$redirect_uri = 'https://smartpharm-o6ai.onrender.com/google_callback.php';
$scope = 'email profile';

// Генеруємо посилання на авторизацію
$auth_url = "https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query([
    'client_id' => $client_id,
    'redirect_uri' => $redirect_uri,
    'response_type' => 'code',
    'scope' => $scope,
    'prompt' => 'select_account' // Змушує Google завжди показувати вікно вибору акаунта
]);

// Перенаправляємо користувача
header('Location: ' . $auth_url);
exit();
?>