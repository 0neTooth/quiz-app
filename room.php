<?php

session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role_name'] !== 'ringmaster') {
    exit('Создавать квизы может только организатор');
}

$roomId = (int) ($_GET['id'] ?? 0);

$getRoom = $pdo->prepare(
    'select rooms.id, rooms.play_mode, rooms.shuffle_questions, rooms.room_code, rooms.status, rooms.quiz_id, quizzes.title, quizzes.creator_id
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.id = :room_id
    and quizzes.creator_id = :creator_id
    limit 1'
);

$getRoom->execute(
    [
        ':room_id' => $roomId,
        ':creator_id' => $_SESSION['user_id']
    ]
);

$room = $getRoom->fetch(PDO::FETCH_ASSOC);

if (!$room){
    exit('Комната не найдена или у вас нет доступа');
}

if ($room['status'] === 'finished') {
    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}

if ($room['status'] === 'active') {
    header('Location: host_quiz.php?room_id=' . $roomId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finish_waiting_room'])) {
    $finishRoom = $pdo->prepare(
        'update rooms
        set status = "finished",
        finished_at = now()
        where id = :room_id
        and status = "waiting"'
    );

    $finishRoom->execute([
        ':room_id' => $roomId
    ]);

    $ch = curl_init('http://localhost:3001/quizFinished');

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'room' => $room['room_code']
    ]));

    curl_exec($ch);
    curl_close($ch);

    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}


$getPuppet = $pdo->prepare(
    'select coalesce(users.username, room_participants.guest_name, "Гость") as username
    from room_participants
    left join users on room_participants.user_id = users.id
    where room_participants.room_id = :room_id
    order by room_participants.joined_at'
);

$getPuppet->execute(
    [
        ':room_id' => $roomId 
    ]
);

$puppets = $getPuppet->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Комната ожидания</title>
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
    <section class="page-panel waiting-room-panel">
        <div class="waiting-room-hero">
            <div>
                <p class="eyebrow-text">Комната ожидания</p>

                <h1 class="page-title">
                    <?= htmlspecialchars($room['title']) ?>
                </h1>

                <p class="page-subtitle">
                    Участники могут подключиться по коду комнаты. Когда все будут готовы, запустите квиз
                </p>
            </div>

            <div class="room-code-box">
                <span>Код комнаты</span>

                <strong id="roomCodeText">
                    <?= htmlspecialchars($room['room_code']) ?>
                </strong>

                <button
                    type="button"
                    class="btn btn-light copy-room-code-button"
                    id="copyRoomCodeButton"
                    data-room-code="<?= htmlspecialchars($room['room_code'], ENT_QUOTES) ?>"
                >
                    Скопировать
                </button>

                <small id="copyRoomCodeMessage" class="copy-room-code-message">
                    Код скопирован
                </small>
            </div>
        </div>

        <div class="waiting-room-grid">
            <div class="waiting-settings-card">
                <h2 class="section-title">Настройки запуска</h2>

                <form action="start_quiz.php" method="post" class="start-quiz-form">
                    <input
                        type="hidden"
                        name="room_id"
                        value="<?= (int) $room['id'] ?>"
                    >

                    <div class="settings-group">
                        <h3>Режим игры</h3>

                        <label class="choice-card">
                            <input type="radio" name="play_mode" value="manual" checked>

                            <span>
                                <strong>Ручной</strong>
                                <small>Организатор сам переключает вопросы</small>
                            </span>
                        </label>

                        <label class="choice-card">
                            <input type="radio" name="play_mode" value="auto">

                            <span>
                                <strong>Автоматический</strong>
                                <small>Вопросы переключаются автоматически после таймера</small>
                            </span>
                        </label>
                    </div>

                    <div class="settings-group">
                        <h3>Показ правильного ответа</h3>

                        <label class="choice-card">
                            <input type="radio" name="answer_reveal_mode" value="instant">

                            <span>
                                <strong>После завершения вопроса</strong>
                                <small>Правильный ответ показывается игрокам после закрытия вопроса</small>
                            </span>
                        </label>

                        <label class="choice-card">
                            <input type="radio" name="answer_reveal_mode" value="end" checked>

                            <span>
                                <strong>Только в конце квиза</strong>
                                <small>Ответы будут доступны только в самом конце</small>
                            </span>
                        </label>
                    </div>

                    <div class="settings-group">
                        <h3>Порядок вопросов</h3>

                        <label class="choice-card">
                            <input type="radio" name="shuffle_questions" value="1" checked>

                            <span>
                                <strong>Перемешать вопросы</strong>
                                <small>Каждый запуск может идти в новом порядке</small>
                            </span>
                        </label>

                        <label class="choice-card">
                            <input type="radio" name="shuffle_questions" value="0">

                            <span>
                                <strong>Оставить порядок из редактора</strong>
                                <small>Вопросы будут идти так, как они стоят в квизе</small>
                            </span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary start-quiz-button">
                        Начать квиз
                    </button>
                </form>
            </div>

            <aside class="participants-card" id="participantsBlock">
                <div class="participants-card-header">
                    <h2 class="section-title">Участники</h2>

                    <span class="participants-count">
                        <?= count($puppets) ?>
                    </span>
                </div>

                <?php if (!$puppets): ?>

                    <div class="empty-participants">
                        <p>Пока никого нет.</p>

                        <small>
                            Отправьте игрокам код комнаты:
                            <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                        </small>
                    </div>

                <?php else: ?>

                    <ol class="participants-list">
                        <?php foreach ($puppets as $puppet): ?>
                            <li>
                                <?= htmlspecialchars($puppet['username']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>

                <?php endif; ?>
            
            <form method="post" class="finish-waiting-room-form">
                <button
                    type="submit"
                    name="finish_waiting_room"
                    class="btn btn-danger finish-waiting-room-button"
                    onclick="return confirm('Точно завершить квиз? Участники больше не смогут играть в этой комнате.')">
                    Отменить квиз
                </button>
            </form>
            </aside>
        </div>
    </section>
</main>

<script src="http://localhost:3001/socket.io/socket.io.js"></script>
<script>
const socket = io("http://localhost:3001");

socket.on("connect", () => {
    socket.emit("joinRoom", "<?= htmlspecialchars($room['room_code'], ENT_QUOTES) ?>");
});

socket.on("quizFinished", () => {
    window.location.href = "leaderboard.php?room_id=<?= (int) $roomId ?>";
});

socket.on("participantJoined", () => {
    fetch(window.location.href, {
        cache: "no-store"
    })
        .then(response => response.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, "text/html");

            const freshBlock = doc.getElementById("participantsBlock");
            const currentBlock = document.getElementById("participantsBlock");

            if (freshBlock && currentBlock) {
                currentBlock.innerHTML = freshBlock.innerHTML;
            }
        })
        .catch(error => {
            console.error("Не удалось обновить список участников:", error);
        });
});

const copyRoomCodeButton = document.getElementById("copyRoomCodeButton");
const copyRoomCodeMessage = document.getElementById("copyRoomCodeMessage");

function copyTextToClipboard(text) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }

    return new Promise((resolve, reject) => {
        const textarea = document.createElement("textarea");

        textarea.value = text;
        textarea.setAttribute("readonly", "");
        textarea.style.position = "fixed";
        textarea.style.left = "-9999px";
        textarea.style.top = "-9999px";

        document.body.appendChild(textarea);

        textarea.focus();
        textarea.select();

        try {
            const successful = document.execCommand("copy");

            document.body.removeChild(textarea);

            if (successful) {
                resolve();
            } else {
                reject(new Error("copy failed"));
            }
        } catch (error) {
            document.body.removeChild(textarea);
            reject(error);
        }
    });
}

if (copyRoomCodeButton) {
    copyRoomCodeButton.addEventListener("click", async () => {
        const roomCode = copyRoomCodeButton.dataset.roomCode;

        try {
            await copyTextToClipboard(roomCode);

            copyRoomCodeButton.textContent = "Скопировано";

            if (copyRoomCodeMessage) {
                copyRoomCodeMessage.textContent = "Код скопирован";
                copyRoomCodeMessage.style.display = "block";
            }

            setTimeout(() => {
                copyRoomCodeButton.textContent = "Скопировать";

                if (copyRoomCodeMessage) {
                    copyRoomCodeMessage.style.display = "none";
                }
            }, 1800);
        } catch (error) {
            console.error("Не удалось скопировать код:", error);

            if (copyRoomCodeMessage) {
                copyRoomCodeMessage.textContent = "Не удалось скопировать. Выделите код вручную.";
                copyRoomCodeMessage.style.display = "block";
            }
        }
    });
}

window.addEventListener("pageshow", function(event) {
    if (event.persisted) {
        window.location.reload();
    }
});
</script>

</body>
</html>