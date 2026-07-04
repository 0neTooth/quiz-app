<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role_name'] ?? '') !== 'ringmaster') {
    exit('Создавать квизы может только организатор');
}

$quizId = (int) ($_GET['id'] ?? 0);

if ($quizId <= 0) {
    exit('Квиз не указан.');
}

$quizGet = $pdo->prepare(
    'select id, title, description
    from quizzes
    where id = :quiz_id
    and creator_id = :creator_id
    limit 1'
);

$quizGet->execute([
    ':quiz_id' => $quizId,
    ':creator_id' => $_SESSION['user_id']
]);

$quiz = $quizGet->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    exit('Квиз не найден или у вас нет доступа');
}

$activeRoomsGet = $pdo->prepare(
    'select count(*)
    from rooms
    where quiz_id = :quiz_id
    and status = "active"'
);

$activeRoomsGet->execute([
    ':quiz_id' => $quizId
]);

$hasActiveRoom = (int) $activeRoomsGet->fetchColumn() > 0;

$error = '';
$success = $_SESSION['success_message'] ?? '';

unset($_SESSION['success_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_quiz'])) {
    if ($hasActiveRoom) {
        $error = 'Нельзя редактировать квиз, пока идёт активная игра.';
    }

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($error === '' && $title === '') {
        $error = 'Введите название квиза.';
    }

    if ($error === '') {
        $quizUpdate = $pdo->prepare(
            'update quizzes
            set title = :title,
            description = :description
            where id = :quiz_id
            and creator_id = :creator_id'
        );

        $quizUpdate->execute([
            ':title' => $title,
            ':description' => $description !== '' ? $description : null,
            ':quiz_id' => $quizId,
            ':creator_id' => $_SESSION['user_id']
        ]);

        $_SESSION['success_message'] = 'Квиз обновлён.';

        header('Location: edit_quiz.php?id=' . $quizId);
        exit;
    }

    $quiz['title'] = $title;
    $quiz['description'] = $description;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_question_id'])) {
    if ($hasActiveRoom) {
        $error = 'Нельзя удалить вопрос, пока идёт активная игра.';
    } else {
        $questionId = (int) $_POST['delete_question_id'];

        $questionGet = $pdo->prepare(
            'select id
            from questions
            where id = :question_id
            and quiz_id = :quiz_id
            limit 1'
        );

        $questionGet->execute([
            ':question_id' => $questionId,
            ':quiz_id' => $quizId
        ]);

        $question = $questionGet->fetch(PDO::FETCH_ASSOC);

        if (!$question) {
            $error = 'Вопрос не найден.';
        } else {
            try {
                $pdo->beginTransaction();

                $answersDelete = $pdo->prepare(
                    'delete from user_answers
                    where question_id = :question_id'
                );

                $answersDelete->execute([
                    ':question_id' => $questionId
                ]);

                $optionsDelete = $pdo->prepare(
                    'delete from answer_options
                    where question_id = :question_id'
                );

                $optionsDelete->execute([
                    ':question_id' => $questionId
                ]);

                $questionDelete = $pdo->prepare(
                    'delete from questions
                    where id = :question_id
                    and quiz_id = :quiz_id'
                );

                $questionDelete->execute([
                    ':question_id' => $questionId,
                    ':quiz_id' => $quizId
                ]);

                $pdo->commit();

                $_SESSION['success_message'] = 'Вопрос удалён.';

                header('Location: edit_quiz.php?id=' . $quizId);
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();

                $error = 'Ошибка при удалении вопроса.';
            }
        }
    }
}

$questionsGet = $pdo->prepare(
    'select id, question_text, image_path, question_type, question_order, time_limit_seconds
    from questions
    where quiz_id = :quiz_id
    order by question_order'
);

$questionsGet->execute([
    ':quiz_id' => $quizId
]);

$questions = $questionsGet->fetchAll(PDO::FETCH_ASSOC);

$optionsGet = $pdo->prepare(
    'select option_text, is_correct
    from answer_options
    where question_id = :question_id
    order by option_order'
);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактирование квиза</title>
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
    <section class="page-panel">
        <div class="page-title-row">
            <div>
                <h1 class="page-title">Редактирование квиза</h1>

                <p class="page-subtitle">
                    Изменяйте название, описание и вопросы квиза
                </p>
            </div>
        </div>

        <?php if ($hasActiveRoom): ?>
            <div class="alert alert-error">
                Сейчас по этому квизу идёт активная игра. Редактирование заблокировано
            </div>
        <?php endif; ?>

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

        <div class="page-section">
            <h2 class="section-title">Основная информация</h2>

            <form method="post" class="quiz-edit-form">
                <input type="hidden" name="update_quiz" value="1">

                <label class="form-field">
                    <span>Название квиза</span>

                    <input
                        type="text"
                        name="title"
                        value="<?= htmlspecialchars($quiz['title']) ?>"
                        required
                        maxlength="255"
                        <?= $hasActiveRoom ? 'disabled' : '' ?>
                    >
                </label>

                <label class="form-field">
                    <span>Описание</span>

                    <textarea
                        name="description"
                        rows="5"
                        <?= $hasActiveRoom ? 'disabled' : '' ?>
                    ><?= htmlspecialchars($quiz['description'] ?? '') ?></textarea>
                </label>

                <?php if (!$hasActiveRoom): ?>
                    <button type="submit" class="btn btn-primary">
                        Сохранить квиз
                    </button>
                <?php endif; ?>
            </form>
        </div>

        <div class="page-section">
            <div class="section-title-row">
                <div>
                    <h2 class="section-title">Вопросы квиза</h2>

                    <p class="section-subtitle">
                        Список всех вопросов и вариантов ответов
                    </p>
                </div>

                <?php if (!$hasActiveRoom): ?>
                    <a href="edit_question.php?quiz_id=<?= (int) $quizId ?>" class="btn btn-light">
                        Добавить вопрос
                    </a>
                <?php endif; ?>
            </div>

            <?php if (!$questions): ?>

                <div class="empty-state">
                    <h2>Вопросов пока нет</h2>

                    <p>
                        Добавьте первый вопрос, чтобы этот квиз можно было запустить
                    </p>

                    <?php if (!$hasActiveRoom): ?>
                        <a href="edit_question.php?quiz_id=<?= (int) $quizId ?>" class="btn btn-primary">
                            Добавить вопрос
                        </a>
                    <?php endif; ?>
                </div>

            <?php else: ?>

                <div class="table-wrap">
                    <table class="app-table questions-table">
                        <thead>
                            <tr>
                                <th>№</th>
                                <th>Вопрос</th>
                                <th>Тип</th>
                                <th>Время</th>
                                <th>Ответы</th>
                                <th>Действия</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($questions as $question): ?>
                                <?php
                                $optionsGet->execute([
                                    ':question_id' => $question['id']
                                ]);

                                $questionOptions = $optionsGet->fetchAll(PDO::FETCH_ASSOC);
                                ?>

                                <tr>
                                    <td>
                                        <?= (int) $question['question_order'] ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= trim((string) $question['question_text']) !== ''
                                                ? htmlspecialchars($question['question_text'])
                                                : 'Вопрос с изображением'
                                            ?>
                                        </strong>
                                    
                                        <?php if (!empty($question['image_path'])): ?>
                                            <div class="question-table-image">
                                                <img
                                                    src="<?= htmlspecialchars($question['image_path']) ?>"
                                                    alt="Изображение к вопросу"
                                                >
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td class="question-type-cell">
                                        <span class="question-type-badge <?= $question['question_type'] === 'multiple' ? 'is-multiple' : 'is-single' ?>">
                                            <?= $question['question_type'] === 'multiple'
                                                ? 'Много'
                                                : '1 ответ' ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= (int) $question['time_limit_seconds'] ?> сек.
                                    </td>

                                    <td>
                                        <?php if ($questionOptions): ?>
                                            <div class="options-list">
                                                <?php foreach ($questionOptions as $option): ?>
                                                    <span class="<?= (int) $option['is_correct'] === 1 ? 'option-pill option-correct' : 'option-pill' ?>">
                                                        <?= htmlspecialchars($option['option_text']) ?>

                                                        <?php if ((int) $option['is_correct'] === 1): ?>
                                                            ✓
                                                        <?php endif; ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small-muted">
                                                Нет вариантов
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="question-actions-cell">
                                        <?php if (!$hasActiveRoom): ?>
                                            <div class="question-actions">
                                                <a href="edit_question.php?id=<?= (int) $question['id'] ?>" class="btn btn-light btn-small">
                                                    Редактировать
                                                </a>
                                    
                                                <form method="post" class="question-delete-form">
                                                    <input type="hidden" name="delete_question_id" value="<?= (int) $question['id'] ?>">
                                    
                                                    <button type="submit" class="btn btn-danger btn-small" onclick="return confirm('Удалить этот вопрос?');">
                                                        Удалить
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="small-muted">
                                                Заблокировано
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>
        </div>
    </section>
</main>

</body>
</html>