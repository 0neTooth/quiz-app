<?php
session_start();

$guestJoinError = $_SESSION['guest_join_error'] ?? '';

unset($_SESSION['guest_join_error']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Quiz App</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="home-page">

<header class="home-header">
    <a href="index.php" class="auth-logo">Quiz</a>

    <nav class="home-nav">
        <a href="login.php" class="btn btn-light">Войти</a>
        <a href="register.php" class="btn btn-primary">Регистрация</a>
    </nav>
</header>

<main class="home-main">
    <section class="home-card">
        <h1 class="home-title">Quiz</h1>

        <p class="home-subtitle">
            Введите код комнаты, чтобы начать квиз
        </p>
        <?php if ($guestJoinError !== ''): ?>
            <div class="alert alert-error home-alert">
                <?= htmlspecialchars($guestJoinError) ?>
            </div>
        <?php endif; ?>
        <form class="home-join-form" action="guest_join.php" method="post">
            <input class="home-code-input" type="text" name="room_code" placeholder="Код комнаты" maxlength="6" required oninput="this.value = this.value.toUpperCase()">

            <button class="btn btn-primary home-start-button" type="submit">
                Начать
            </button>
        </form>
    </section>
</main>

</body>
</html>