<?php
session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$roleName = $_SESSION['role_name'] ?? '';

$roleText = $roleName === 'ringmaster' ? 'Организатор' : 'Участник';

$joinError = $_SESSION['join_error'] ?? '';

unset($_SESSION['join_error']);

$hostRooms = [];

if ($roleName === 'ringmaster') {
    $hostRoomsGet = $pdo->prepare(
        'select rooms.id, rooms.room_code, rooms.status, rooms.play_mode, quizzes.title, count(room_participants.id) as participants_count
        from rooms
        join quizzes on rooms.quiz_id = quizzes.id
        left join room_participants on room_participants.room_id = rooms.id
        where quizzes.creator_id = :user_id
        and rooms.status in ("waiting", "active")
        group by rooms.id,
        rooms.room_code,
        rooms.status,
        rooms.play_mode,
        quizzes.title
        order by rooms.created_at desc'
    );

    $hostRoomsGet->execute([
        ':user_id' => $userId
    ]);

    $hostRooms = $hostRoomsGet->fetchAll(PDO::FETCH_ASSOC);
}

$playerRoomsGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.status, quizzes.title, room_participants.score
    from room_participants
    join rooms on room_participants.room_id = rooms.id
    join quizzes on rooms.quiz_id = quizzes.id
    where room_participants.user_id = :user_id
    and rooms.status in ("waiting", "active")
    order by rooms.created_at desc'
);

$playerRoomsGet->execute([
    ':user_id' => $userId
]);

$playerRooms = $playerRoomsGet->fetchAll(PDO::FETCH_ASSOC);

function roomStatusText(string $status): string
{
    if ($status === 'waiting') {
        return 'Ожидание';
    }

    if ($status === 'active') {
        return 'Идёт игра';
    }

    return $status;
}

function playModeText(?string $playMode): string
{
    if ($playMode === 'auto') {
        return 'Автоматический';
    }

    return 'Ручной';
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Личный кабинет</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="home-page">

<header class="home-header dashboard-header">
    <a href="dashboard.php" class="auth-logo">Quiz</a>

    <nav class="home-nav dashboard-nav">
        <span class="account-pill">
            <?= htmlspecialchars($_SESSION['username']) ?>
        </span>

        <span class="role-pill">
            <?= htmlspecialchars($roleText) ?>
        </span>

        <a href="quiz_history.php" class="btn btn-light">
            История квизов
        </a>

        <a href="logout.php" class="btn btn-primary">
            Выйти
        </a>
    </nav>
</header>

<main class="home-main dashboard-main">
    <section class="home-card dashboard-card">
        <h1 class="home-title">Quiz</h1>

        <p class="home-subtitle">
            Введите код комнаты, чтобы присоединиться к квизу!
        </p>

        <?php if ($joinError !== ''): ?>
            <div class="alert alert-error home-alert">
                <?= htmlspecialchars($joinError) ?>
            </div>
        <?php endif; ?>

        <form class="home-join-form" action="join_room.php" method="post">
            <input
                class="home-code-input"
                type="text"
                name="room_code"
                placeholder="Код комнаты"
                maxlength="6"
                required
                oninput="this.value = this.value.toUpperCase()"
            >

            <button class="btn btn-primary home-start-button" type="submit">
                Начать
            </button>
        </form>

        <?php if ($roleName === 'ringmaster'): ?>
            <div class="dashboard-actions">

                <a href="my_quizzes.php" class="btn btn-primary">
                    Мои квизы
                </a>
            </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-rooms">
        <h2>Активные комнаты</h2>

        <?php if ($roleName === 'ringmaster'): ?>
            <div class="room-section">
                <h3>Вы организатор</h3>

                <?php if (!$hostRooms): ?>
                    <p class="muted-text">У вас нет активных комнат как у организатора</p>
                <?php else: ?>
                    <div class="room-grid">
                        <?php foreach ($hostRooms as $room): ?>
                            <article class="room-card">
                                <div>
                                    <h4><?= htmlspecialchars($room['title']) ?></h4>

                                    <p>
                                        Код:
                                        <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                                    </p>

                                    <p>
                                        Статус:
                                        <?= htmlspecialchars(roomStatusText($room['status'])) ?>
                                    </p>

                                    <p>
                                        Режим:
                                        <?= htmlspecialchars(playModeText($room['play_mode'])) ?>
                                    </p>

                                    <p>
                                        Участников:
                                        <?= (int) $room['participants_count'] ?>
                                    </p>
                                </div>

                                <?php if ($room['status'] === 'waiting'): ?>
                                    <a href="room.php?id=<?= (int) $room['id'] ?>" class="btn btn-primary">
                                        Вернуться в комнату
                                    </a>
                                <?php else: ?>
                                    <a href="host_quiz.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-primary">
                                        Вернуться к управлению
                                    </a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="room-section">
            <h3>Вы игрок</h3>

            <?php if (!$playerRooms): ?>
                <p class="muted-text">Вы сейчас не участвуете в активных комнатах</p>
            <?php else: ?>
                <div class="room-grid">
                    <?php foreach ($playerRooms as $room): ?>
                        <article class="room-card">
                            <div>
                                <h4><?= htmlspecialchars($room['title']) ?></h4>

                                <p>
                                    Код:
                                    <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                                </p>

                                <p>
                                    Статус:
                                    <?= htmlspecialchars(roomStatusText($room['status'])) ?>
                                </p>

                            </div>

                            <a href="play_quiz.php?room=<?= (int) $room['id'] ?>" class="btn btn-primary">
                                Вернуться в игру
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

</body>
</html>