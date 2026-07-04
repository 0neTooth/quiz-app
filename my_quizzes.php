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

$allquizzes = $pdo->prepare(
    'select quizzes.id, quizzes.title, quizzes.description, quizzes.created_at,
    count(questions.id) as question_count,
    rooms.id as room_id, rooms.room_code, rooms.status as room_status
    from quizzes
    left join questions on questions.quiz_id = quizzes.id
    left join rooms on rooms.id = (
    select r.id
    from rooms r
    where r.quiz_id = quizzes.id
    and r.status in ("waiting", "active")
    order by r.id desc
    limit 1
    )
    where quizzes.creator_id = :creator_id
    group by quizzes.id, quizzes.title, quizzes.description, quizzes.created_at,
    rooms.id, rooms.room_code, rooms.status
    order by quizzes.id desc'
);

$allquizzes->execute([
    ':creator_id' => $_SESSION['user_id']
]);

$quizzes = $allquizzes->fetchAll(PDO::FETCH_ASSOC);

function quizRoomStatusText(?string $status): string
{
    if ($status === 'waiting') {
        return 'Ожидание';
    }

    if ($status === 'active') {
        return 'Идёт игра';
    }

    return 'Нет активной комнаты';
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мои квизы</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="dashboard.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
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
                <h1 class="page-title">Мои квизы</h1>

                <p class="page-subtitle">
                    Создавайте, редактируйте или запускайте свои квизы
                </p>
            </div>

            <a href="create_quiz.php" class="btn btn-primary">
                Создать новый квиз
            </a>
        </div>

        <?php if (!empty($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($_SESSION['success_message']) ?>
            </div>

            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (!$quizzes): ?>

            <div class="empty-state">
                <h2>Тут слишком пусто...</h2>

                <p>
                    У вас пока нет квизов. Создайте первый квиз, чтобы начать игру.
                </p>

                <a href="create_quiz.php" class="btn btn-primary">
                    Создать квиз
                </a>
            </div>

        <?php else: ?>

            <div class="table-wrap">
                <table class="app-table">
                    <thead>
                        <tr>
                            <th>Квиз</th>
                            <th>Вопросов</th>
                            <th>Комната</th>
                            <th>Статус</th>
                            <th>Создан</th>
                            <th>Действия</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($quizzes as $quiz): ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?= htmlspecialchars($quiz['title']) ?>
                                    </strong>

                                    <?php if (!empty($quiz['description'])): ?>
                                        <div class="table-description">
                                            <?= htmlspecialchars($quiz['description']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= (int) $quiz['question_count'] ?>
                                </td>

                                <td>
                                    <?php if ($quiz['room_id']): ?>
                                        <span class="code-badge">
                                            <?= htmlspecialchars($quiz['room_code']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="muted-text">
                                            —
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if ($quiz['room_status'] === 'active'): ?>
                                        <span class="status-badge status-active">
                                            <?= htmlspecialchars(quizRoomStatusText($quiz['room_status'])) ?>
                                        </span>
                                    <?php elseif ($quiz['room_status'] === 'waiting'): ?>
                                        <span class="status-badge status-waiting">
                                            <?= htmlspecialchars(quizRoomStatusText($quiz['room_status'])) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge status-empty">
                                            <?= htmlspecialchars(quizRoomStatusText($quiz['room_status'])) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($quiz['created_at']) ?>
                                </td>

                                <td>
                                    <div class="table-actions">
                                        <a
                                            href="edit_quiz.php?id=<?= (int) $quiz['id'] ?>"
                                            class="btn btn-light btn-small"
                                        >
                                            Редактировать
                                        </a>

                                        <?php if ((int) $quiz['question_count'] > 0): ?>

                                            <?php if ($quiz['room_id']): ?>

                                                <?php if ($quiz['room_status'] === 'waiting'): ?>
                                                    <a
                                                        href="room.php?id=<?= (int) $quiz['room_id'] ?>"
                                                        class="btn btn-primary btn-small"
                                                    >
                                                        Открыть комнату
                                                    </a>
                                                <?php else: ?>
                                                    <a
                                                        href="host_quiz.php?room_id=<?= (int) $quiz['room_id'] ?>"
                                                        class="btn btn-primary btn-small"
                                                    >
                                                        Продолжить
                                                    </a>
                                                <?php endif; ?>

                                            <?php else: ?>

                                                <form action="create_room.php" method="post">
                                                    <input
                                                        type="hidden"
                                                        name="quiz_id"
                                                        value="<?= (int) $quiz['id'] ?>"
                                                    >

                                                    <button type="submit" class="btn btn-primary btn-small">
                                                        Запустить
                                                    </button>
                                                </form>

                                            <?php endif; ?>

                                        <?php else: ?>

                                            <span class="small-muted">
                                                Квиз пустой
                                            </span>

                                        <?php endif; ?>

                                        <?php if (!$quiz['room_id']): ?>

                                            <form action="delete_quiz.php" method="post">
                                                <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">

                                                <button type="submit" class="btn btn-danger btn-small" onclick="return confirm('Удалить квиз полностью? Все вопросы, комнаты, ответы и результаты этого квиза будут удалены.');">
                                                    Удалить
                                                </button>
                                            </form>

                                        <?php else: ?>

                                            <span class="small-muted">
                                                Удаление недоступно
                                            </span>

                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </section>
</main>

</body>
</html>