<?php

session_start();

require_once __DIR__ . '/config/db.php';

$isGuest =
    !isset($_SESSION['user_id'])
    && !empty($_SESSION['is_guest'])
    && !empty($_SESSION['guest_participant_id']);

if (!isset($_SESSION['user_id']) && !$isGuest) {
    header('Location: login.php');
    exit;
}

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    exit('Комната не указана.');
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.status, quizzes.creator_id, quizzes.title as quiz_title
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.id = :room_id
    limit 1'
);

$roomGet->execute([
    ':room_id' => $roomId
]);

$room = $roomGet->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    exit('Комната не найдена');
}

if ($room['status'] !== 'finished') {
    exit('Таблица лидеров будет доступна после завершения квиза');
}

$totalQuestionsGet = $pdo->prepare(
    'select count(*)
    from questions
    join rooms on questions.quiz_id = rooms.quiz_id
    where rooms.id = :room_id'
);

$totalQuestionsGet->execute([
    ':room_id' => $roomId
]);

$totalQuestions = (int) $totalQuestionsGet->fetchColumn();

$participantsGet = $pdo->prepare(
    'select room_participants.id as participant_id, users.id as user_id, coalesce(users.username, room_participants.guest_name, "Гость") as username, room_participants.score, room_participants.joined_at
    from room_participants
    left join users on room_participants.user_id = users.id
    where room_participants.room_id = :room_id
    order by room_participants.score desc,
    room_participants.joined_at asc'
);

$participantsGet->execute([
    ':room_id' => $roomId
]);

$participants = $participantsGet->fetchAll(PDO::FETCH_ASSOC);

$isRingmaster = false;

if (!$isGuest && isset($_SESSION['user_id'])) {
    $isRingmaster = (int) $room['creator_id'] === (int) $_SESSION['user_id'];
}

$currentUserParticipantId = null;

if ($isGuest) {
    $guestParticipantGet = $pdo->prepare(
        'select id
        from room_participants
        where id = :participant_id
        and room_id = :room_id
        and user_id is null
        limit 1'
    );

    $guestParticipantGet->execute([
        ':participant_id' => $_SESSION['guest_participant_id'],
        ':room_id' => $roomId
    ]);

    $currentUserParticipantId = $guestParticipantGet->fetchColumn();

    if ($currentUserParticipantId !== false) {
        $currentUserParticipantId = (int) $currentUserParticipantId;
    } else {
        $currentUserParticipantId = null;
    }
} elseif (isset($_SESSION['user_id'])) {
    $currentUserParticipantGet = $pdo->prepare(
        'select id
        from room_participants
        where room_id = :room_id
        and user_id = :user_id
        limit 1'
    );

    $currentUserParticipantGet->execute([
        ':room_id' => $roomId,
        ':user_id' => $_SESSION['user_id']
    ]);

    $currentUserParticipantId = $currentUserParticipantGet->fetchColumn();

    if ($currentUserParticipantId !== false) {
        $currentUserParticipantId = (int) $currentUserParticipantId;
    } else {
        $currentUserParticipantId = null;
    }
}

$canSeeReviewButton = !$isRingmaster && $currentUserParticipantId !== null;

$winner = $participants[0] ?? null;

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Таблица лидеров</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="<?= $isGuest ? 'index.php' : 'dashboard.php' ?>" class="auth-logo">
        Quiz
    </a>

    <nav class="auth-nav">
        <?php if ($isGuest): ?>
            <a href="index.php" class="btn btn-light">
                Другой квиз
            </a>
        <?php else: ?>
            <a href="dashboard.php" class="btn btn-light">
                Личный кабинет
            </a>

            <a href="quiz_history.php" class="btn btn-light">
                История квизов
            </a>

            <a href="logout.php" class="btn btn-primary">
                Выйти
            </a>
        <?php endif; ?>
    </nav>
</header>

<main class="app-main">
    <section class="page-panel leaderboard-panel">
        <div class="leaderboard-hero">
            <div>
                <p class="eyebrow-text">Результаты квиза</p>

                <h1 class="page-title">Таблица лидеров</h1>

                <p class="page-subtitle">
                    <?= htmlspecialchars($room['quiz_title']) ?>
                </p>
            </div>

            <div class="play-stats">
                <div class="play-stat-card">
                    <span>Код комнаты</span>
                    <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                </div>

                <div class="play-stat-card">
                    <span>Вопросов</span>
                    <strong><?= (int) $totalQuestions ?></strong>
                </div>

                <div class="play-stat-card">
                    <span>Участников</span>
                    <strong><?= count($participants) ?></strong>
                </div>
            </div>
        </div>

        <?php if (!$participants): ?>

            <div class="empty-state">
                <h2>Участников пока нет</h2>

                <p>
                    В этой комнате нет результатов.
                </p>
            </div>

        <?php else: ?>

            <?php if ($winner): ?>
                <div class="winner-card">
                    <div class="winner-icon">🏆</div>

                    <div>
                        <span>Победитель</span>

                        <h2>
                            <?= htmlspecialchars($winner['username']) ?>
                        </h2>

                        <p>
                            Результат:
                            <strong><?= number_format((float) $winner['score'], 2, '.', '') ?></strong>
                            из
                            <strong><?= number_format($totalQuestions * 2, 2, '.', '') ?></strong>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="table-wrap">
                <table class="app-table leaderboard-table">
                    <thead>
                        <tr>
                            <th>Место</th>
                            <th>Игрок</th>
                            <th>Очки</th>
                            <th>Процент</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($participants as $index => $participant): ?>
                            <?php
                            $place = $index + 1;

                            if ($place === 1) {
                                $placeText = '🥇 1';
                            } elseif ($place === 2) {
                                $placeText = '🥈 2';
                            } elseif ($place === 3) {
                                $placeText = '🥉 3';
                            } else {
                                $placeText = (string) $place;
                            }

                            $score = (float) $participant['score'];
                            $maxScore = $totalQuestions * 2;

                            if ($maxScore > 0) {
                                $percent = round(($score / $maxScore) * 100);
                            } else {
                                $percent = 0;
                            }

                            $isCurrentUser = false;

                            if ($currentUserParticipantId !== null) {
                                $isCurrentUser = (int) $participant['participant_id'] === (int) $currentUserParticipantId;
                            }
                            ?>

                            <tr class="<?= $isCurrentUser ? 'current-user-row' : '' ?>">
                                <td>
                                    <span class="place-badge">
                                        <?= htmlspecialchars($placeText) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($participant['username']) ?>
                                    </strong>

                                    <?php if ($isCurrentUser): ?>
                                        <span class="you-badge">
                                            Это вы
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <strong><?= number_format($score, 2, '.', '') ?></strong>
                                    из
                                    <?= number_format($maxScore, 2, '.', '') ?>
                                </td>

                                <td>
                                    <div class="percent-cell">
                                        <span><?= (int) $percent ?>%</span>

                                        <div class="percent-bar">
                                            <div style="width: <?= (int) $percent ?>%;"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <div class="leaderboard-actions">
            <?php if ($canSeeReviewButton): ?>
                <a href="quiz_review.php?room_id=<?= (int) $roomId ?>" class="btn btn-primary">
                    Посмотреть разбор моих ответов
                </a>
            <?php endif; ?>

            <?php if ($isGuest): ?>
                <a href="index.php" class="btn btn-light">
                    Войти в другой квиз
                </a>
            <?php else: ?>
                <a href="dashboard.php" class="btn btn-light">
                    В личный кабинет
                </a>
            <?php endif; ?>
        </div>
    </section>
</main>

</body>
</html>