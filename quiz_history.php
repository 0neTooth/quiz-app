<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$roleName = $_SESSION['role_name'] ?? '';

$hostHistory = [];

if ($roleName === 'ringmaster') {
    $hostHistoryGet = $pdo->prepare(
        'select rooms.id, rooms.room_code, rooms.finished_at, quizzes.title, count(room_participants.id) as participants_count, max(room_participants.score) as best_score
        from rooms
        join quizzes on rooms.quiz_id = quizzes.id
        left join room_participants on room_participants.room_id = rooms.id
        where quizzes.creator_id = :user_id
        and rooms.status = "finished"
        group by rooms.id, rooms.room_code, rooms.finished_at, quizzes.title
        order by rooms.finished_at desc'
    );

    $hostHistoryGet->execute([
        ':user_id' => $userId
    ]);

    $hostHistory = $hostHistoryGet->fetchAll(PDO::FETCH_ASSOC);
}

$playerHistoryGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.finished_at, quizzes.title,
    room_participants.score,
    (
    select count(*)
    from questions
    where questions.quiz_id = rooms.quiz_id
    ) as total_questions,
    (
    select count(*)
    from room_participants as rp2
    where rp2.room_id = rooms.id
    ) as participants_count
    from room_participants
    join rooms on room_participants.room_id = rooms.id
    join quizzes on rooms.quiz_id = quizzes.id
    where room_participants.user_id = :user_id
    and rooms.status = "finished"
    order by rooms.finished_at desc'
);

$playerHistoryGet->execute([
    ':user_id' => $userId
]);

$playerHistory = $playerHistoryGet->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>История</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="dashboard.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
        <a href="dashboard.php" class="btn btn-light">
            Личный кабинет
        </a>

        <?php if ($roleName === 'ringmaster'): ?>
            <a href="my_quizzes.php" class="btn btn-light">
                Мои квизы
            </a>
        <?php endif; ?>

        <a href="logout.php" class="btn btn-primary">
            Выйти
        </a>
    </nav>
</header>

<main class="app-main">
    <section class="page-panel history-panel">
        <div class="page-title-row">
            <div>
                <p class="eyebrow-text">История</p>

                <h1 class="page-title">
                    История квизов
                </h1>

                <p class="page-subtitle">
                    Здесь хранятся результаты завершенный игр
                </p>
            </div>
        </div>

        <?php if ($roleName === 'ringmaster'): ?>
            <div class="page-section">
                <div class="section-title-row">
                    <div>
                        <h2 class="section-title">Проведённые квизы</h2>

                        <p class="section-subtitle">
                            Квизы, которые вы запускали как организатор
                        </p>
                    </div>
                </div>

                <?php if (!$hostHistory): ?>

                    <div class="empty-state">
                        <h2>Пока нет проведённых квизов</h2>

                        <p>
                            После завершения игры она появится здесь
                        </p>
                    </div>

                <?php else: ?>

                    <div class="table-wrap">
                        <table class="app-table">
                            <thead>
                                <tr>
                                    <th>Квиз</th>
                                    <th>Код комнаты</th>
                                    <th>Участников</th>
                                    <th>Лучший счёт</th>
                                    <th>Завершён</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($hostHistory as $room): ?>
                                    <tr>
                                        <td>
                                            <strong>
                                                <?= htmlspecialchars($room['title']) ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <span class="code-badge">
                                                <?= htmlspecialchars($room['room_code']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= (int) $room['participants_count'] ?>
                                        </td>

                                        <td>
                                            <?= $room['best_score'] !== null ? (int) $room['best_score'] : 0 ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars($room['finished_at'] ?? '') ?>
                                        </td>

                                        <td>
                                            <div class="table-actions">
                                                <a href="leaderboard.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-primary btn-small">
                                                    Таблица лидеров
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="page-section">
            <div class="section-title-row">
                <div>
                    <h2 class="section-title">Мои завершённые игры</h2>

                    <p class="section-subtitle">
                        Квизы, в которых вы участвовали как игрок
                    </p>
                </div>
            </div>

            <?php if (!$playerHistory): ?>

                <div class="empty-state">
                    <h2>Пока нет завершённых игр</h2>

                    <p>
                        После участия в завершённом квизе результат появится здесь
                    </p>
                </div>

            <?php else: ?>

                <div class="table-wrap">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th>Квиз</th>
                                <th>Код комнаты</th>
                                <th>Счёт</th>
                                <th>Участников</th>
                                <th>Завершён</th>
                                <th>Действия</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($playerHistory as $room): ?>
                                <tr>
                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($room['title']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <span class="code-badge">
                                            <?= htmlspecialchars($room['room_code']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong><?= (int) $room['score'] ?></strong>
                                        из
                                        <?= (int) $room['total_questions'] ?>
                                    </td>

                                    <td>
                                        <?= (int) $room['participants_count'] ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($room['finished_at'] ?? '') ?>
                                    </td>

                                    <td>
                                        <div class="table-actions">
                                            <a href="leaderboard.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-light btn-small">
                                                Лидеры
                                            </a>

                                            <a href="quiz_review.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-primary btn-small">
                                                Разбор
                                            </a>
                                        </div>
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