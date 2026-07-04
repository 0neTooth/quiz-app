<?php

session_start();

require_once __DIR__ . '/config/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login === '' || $password === '') {
        $error = 'Не все поля заполнены';
    } else {
        $enter = $pdo->prepare(
            'select users.id, users.username, users.email, users.password_hash, users.role_id, roles.name as role_name
            from users
            join roles on users.role_id = roles.id
            where users.username = :login
            or users.email = :login
            limit 1'
        );

        $enter->execute([
            ':login' => $login
        ]);

        $user = $enter->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Неверный логин или пароль';
        } else {
            unset($_SESSION['is_guest']);
            unset($_SESSION['guest_participant_id']);
            unset($_SESSION['guest_room_id']);
            unset($_SESSION['guest_name']);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role_id'] = $user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];

            header('Location: dashboard.php');
            exit;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Вход</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="auth-page">

<header class="auth-header">
    <a href="index.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
        <a href="index.php" class="btn btn-light">На главную</a>
        <a href="register.php" class="btn btn-primary">Регистрация</a>
    </nav>
</header>

<main class="auth-main">
    <section class="auth-card">
        <h1 class="auth-title">Вход</h1>

        <p class="auth-subtitle">
            Войдите в аккаунт, чтобы создавать квизы или участвовать как игрок
        </p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <label class="form-field">
                <span>Логин или почта</span>

                <input
                    type="text"
                    name="login"
                    required
                    autocomplete="username"
                >
            </label>

            <label class="form-field">
                <span>Пароль</span>

                <input type="password" name="password" required minlength="6" maxlength="16" autocomplete="current-password">
            </label>

            <button type="submit" class="btn btn-primary auth-submit">
                Войти
            </button>
        </form>

        <p class="auth-bottom-text">
            Нет аккаунта?
            <a href="register.php">Зарегистрироваться</a>
        </p>
    </section>
</main>

</body>
</html>