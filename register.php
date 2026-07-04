<?php

require_once __DIR__ . '/config/db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = trim($_POST['role'] ?? '0');

    if ($username === '' || $email === '' || $password === '' || $role === '0') {
        $error = 'Не все поля заполнены';
    } else {
        $checkUser = $pdo->prepare(
            'select id
            from users
            where username = :username
            or email = :email
            limit 1'
        );

        $checkUser->execute([
            ':username' => $username,
            ':email' => $email
        ]);

        if ($checkUser->fetch()) {
            $error = 'Пользователь с таким логином или почтой уже существует';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $addUser = $pdo->prepare(
                'insert into users(username, email, password_hash, role_id)
                values (:username, :email, :password_hash, :role)'
            );

            $addUser->execute([
                ':username' => $username,
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':role' => $role
            ]);

            $success = 'Вы успешно зарегистрировались. Теперь можно войти';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Регистрация</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="auth-page">

<header class="auth-header">
    <a href="index.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
        <a href="index.php" class="btn btn-light">На главную</a>
        <a href="login.php" class="btn btn-primary">Войти</a>
    </nav>
</header>

<main class="auth-main">
    <section class="auth-card">
        <h1 class="auth-title">Регистрация</h1>

        <p class="auth-subtitle">
            Создайте аккаунт, чтобы проводить квизы или участвовать в них
        </p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <label class="form-field">
                <span>Логин</span>

                <input type="text" name="username" required autocomplete="username">
            </label>

            <label class="form-field">
                <span>Почта</span>

                <input type="email" name="email" required autocomplete="email">
            </label>

            <label class="form-field">
                <span>Пароль</span>

                <input type="password" name="password" required minlength="6" maxlength="16" autocomplete="new-password">
            </label>

            <label class="form-field">
                <span>Роль</span>

                <select name="role" required>
                    <option value="" selected disabled>Выберите роль</option>
                    <option value="1">Организатор</option>
                    <option value="2">Участник</option>
                </select>
            </label>

            <button type="submit" class="btn btn-primary auth-submit">
                Зарегистрироваться
            </button>
        </form>

        <p class="auth-bottom-text">
            Уже есть аккаунт?
            <a href="login.php">Войти</a>
        </p>
    </section>
</main>

</body>
</html>