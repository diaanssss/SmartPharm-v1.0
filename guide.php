<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Довідка - SmartPharm</title>
    <link rel="stylesheet" href="css/guide.css">
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/header-nav.css">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet" />
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#00897B">
</head>
<body>
<div class="app-container">
    <!-- Шапка (header) -->
    <header class="header">
        <a href="index.php" class="header-icon-btn">
            <span class="material-symbols-rounded">arrow_back</span>
        </a>
        <h1 class="header-title">Довідка</h1>
        <div style="width: 40px;"></div>
    </header>

    <main class="guide-container">
        
        <!-- Зміст -->
        <div class="guide-toc">
            <div class="guide-toc-title">Зміст</div>
            <ul class="guide-toc-list">
                <li><a href="#install"><span class="material-symbols-rounded">install_mobile</span> Встановлення додатка</a></li>
                <li><a href="#family"><span class="material-symbols-rounded">diversity_3</span> Логіка сім'ї</a></li>
                <li><a href="#inventory"><span class="material-symbols-rounded">medication</span> Аптечка та Теги</a></li>
                <li><a href="#courses"><span class="material-symbols-rounded">calendar_month</span> Курси прийому</a></li>
                <li><a href="#quick-intake"><span class="material-symbols-rounded">bolt</span> Швидкий прийом</a></li>
                <li><a href="#statistics"><span class="material-symbols-rounded">bar_chart</span> Статистика</a></li>
            </ul>
        </div>

        <!-- 1. Встановлення -->
        <section id="install" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">install_mobile</span>
                <h2 class="guide-section-title">Як зробити повноцінний додаток</h2>
            </div>
            <div class="guide-section-content">
                <p>SmartPharm можна встановити на екран вашого смартфона для зручного та швидкого доступу без адресного рядка браузера.</p>
                <ul>
                    <li><strong>На Android (Chrome):</strong> Натисніть три крапки у правому верхньому куті браузера та оберіть <strong>"Додати на головний екран"</strong>.</li>
                    <li><strong>На iPhone (Safari):</strong> Натисніть кнопку "Поділитися" (квадрат зі стрілочкою вгору) внизу екрана та оберіть <strong>"На початковий екран"</strong>.</li>
                </ul>
                <p>Після цього на робочому столі з'явиться іконка додатку.</p>
            </div>
        </section>

        <!-- 2. Логіка сім'ї -->
        <section id="family" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">diversity_3</span>
                <h2 class="guide-section-title">Логіка сім'ї</h2>
            </div>
            <div class="guide-section-content">
                <p>Аптечка у SmartPharm — це спільний простір. Усі члени однієї сім'ї бачать однакові ліки, залишки та розклади.</p>
                <p>Перший користувач при реєстрації автоматично створює нову сім'ю. Щоб додати інших, перейдіть до налаштувань і згенеруйте <strong>Код запрошення</strong>.</p>
                <p>Інша людина під час своєї реєстрації (або входу) має ввести цей код, після чого ваші аптечки синхронізуються.</p>
            </div>
        </section>

        <!-- 3. Аптечка та Теги -->
        <section id="inventory" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">medication</span>
                <h2 class="guide-section-title">Аптечка та Теги</h2>
            </div>
            <div class="guide-section-content">
                <p>Розділ <strong>Аптечка</strong> — це ваш віртуальний склад. Тут ви додаєте всі препарати, які є у вас вдома, вказуєте їх кількість та термін придатності.</p>
                <p><strong>Робота з тегами:</strong><br> 
                Для зручного пошуку використовуйте теги (наприклад: <em>"Від болю", "Вітаміни", "Для подорожі"</em>). Це дозволяє миттєво відфільтрувати ліки за симптомом або призначенням, не згадуючи їх складних назв.</p>
            </div>
        </section>

        <!-- 4. Курси прийому -->
        <section id="courses" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">calendar_month</span>
                <h2 class="guide-section-title">Курси прийому</h2>
            </div>
            <div class="guide-section-content">
                <p>Якщо лікар призначив вам лікування на кілька днів чи тижнів, створіть <strong>Курс</strong>.</p>
                <p>Виберіть препарат з Аптечки, вкажіть дозування, частоту прийому та тривалість. SmartPharm автоматично розрахує необхідну кількість таблеток і створить розклад на головній сторінці.</p>
                <p>При відмітці "Випито", залишок препарату в Аптечці автоматично зменшується.</p>
            </div>
        </section>

        <!-- 5. Швидкий прийом -->
        <section id="quick-intake" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">bolt</span>
                <h2 class="guide-section-title">Швидкий прийом</h2>
            </div>
            <div class="guide-section-content">
                <p>Що робити, якщо раптом заболіла голова і ви просто випили таблетку? Для цього не потрібно створювати цілий "Курс".</p>
                <p>Скористайтеся функцією <strong>Швидкого прийому</strong>. Знайдіть ліки в Аптечці та натисніть на відповідну кнопку. Програма просто спише одну дозу із загального залишку, щоб ваш облік завжди був точним.</p>
            </div>
        </section>

        <!-- 6. Статистика -->
        <section id="statistics" class="guide-section">
            <div class="guide-section-header">
                <span class="material-symbols-rounded">bar_chart</span>
                <h2 class="guide-section-title">Статистика</h2>
            </div>
            <div class="guide-section-content">
                <p>Розділ статистики допомагає тримати здоров'я та фінанси під контролем.</p>
                <ul>
                    <li><strong>Контроль запасів:</strong> Система попередить, якщо ліки закінчуються (залишилось менше 5 шт.) або якщо їх термін придатності минув.</li>
                    <li><strong>Дисципліна:</strong> Графік показує відсоток успішно випитих ліків за курсами.</li>
                    <li><strong>Аудит:</strong> Можливість вивантажити звіт про проблемні позиції, щоб знати, що саме потрібно докупити в аптеці.</li>
                </ul>
            </div>
        </section>

    </main>

    <div class="bottom-nav">
        <a href="index.php" class="nav-item active">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded" style="font-variation-settings: 'FILL' 1;">home</span>
            </div>
            <span>Розклад</span>
        </a>
        
        <a href="inventory.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">package_2</span>
            </div>
            <span>Аптечка</span>
        </a>
        
        <a href="statistics.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">bar_chart</span>
            </div>
            <span>Статистика</span>
        </a>
        
        <a href="settings.php" class="nav-item">
            <div class="nav-icon-wrapper">
                <span class="material-symbols-rounded">settings</span>
            </div>
            <span>Налаштування</span>
        </a>
    </div>
</div>
</body>
</html>