<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role_name'] !== 'ringmaster') {
    exit('Создавать квизы может только организатор');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $title = trim($_POST['title'] ?? '');

    $description = trim($_POST['description'] ?? '');

    if ($title === ''){
        
        $error = 'Введите название квиза';

    } else {

        $add_quiz = $pdo->prepare(
            'insert into quizzes (title, description, creator_id)
            values (:title, :description, :creator_id)'
        );

        $add_quiz->execute(
            [
                ':title' => $title,
                ':description' => $description !== '' ? $description : null,
                ':creator_id' => $_SESSION['user_id']
            ]
        );

        $quizId = $pdo->lastInsertId();

        header('Location: edit_quiz.php?id=' . $quizId);
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Создать квиз</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="dashboard.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
        <a href="my_quizzes.php" class="btn btn-light">
            Мои квизы
        </a>

        <a href="dashboard.php" class="btn btn-light">
            Личный кабинет
        </a>

        <a href="logout.php" class="btn btn-primary">
            Выйти
        </a>
    </nav>
</header>

<main class="app-main">
    <section class="page-panel create-quiz-panel">
        <div class="page-title-row">
            <div>
                <p class="eyebrow-text">Новый квиз</p>

                <h1 class="page-title">
                    Создание квиза
                </h1>

                <p class="page-subtitle">
                    Введите название и описание
                </p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="quiz-edit-form">
            <label class="form-field">
                <span>Название квиза</span>

                <input
                    type="text"
                    name="title"
                    required
                    maxlength="255"
                >
            </label>

            <label class="form-field">
                <span>Описание</span>

                <textarea
                    name="description"
                    rows="5"
                    placeholder="Коротко опишите тему квиза"
                ></textarea>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    Создать квиз
                </button>

                <a href="my_quizzes.php" class="btn btn-light">
                    Отмена
                </a>
            </div>
        </form>
    </section>
</main>

</body>
</html>