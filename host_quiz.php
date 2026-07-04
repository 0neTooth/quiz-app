<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role_name'] !== 'ringmaster') {
    exit('Доступ запрещён');
}

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    exit('Некорректный идентификатор комнаты.');
}

$getRoom = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.shuffle_questions, rooms.question_sequence, rooms.current_question_index, rooms.play_mode, rooms.answer_reveal_mode, rooms.status, rooms.quiz_id, rooms.started_at, rooms.current_question_order, rooms.question_started_at, rooms.question_ends_at, quizzes.title, quizzes.creator_id
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.id = :room_id
    and quizzes.creator_id = :creator_id
    limit 1'
);

$getRoom->execute([
    ':room_id' => $roomId,
    ':creator_id' => $_SESSION['user_id']
]);

$room = $getRoom->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    exit('Комната не найдена или у вас нет доступа.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finish_quiz'])) {
    $finishRoom = $pdo->prepare(
        'update rooms
        set status = "finished",
        finished_at = now()
        where id = :room_id
        and status = "active"'
    );

    $finishRoom->execute([
        ':room_id' => $roomId
    ]);

    $data = [
        'room' => $room['room_code']
    ];

    $ch = curl_init('http://localhost:3001/quizFinished');

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

    curl_exec($ch);
    curl_close($ch);

    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['go_to_question'])) {
    $newQuestionIndex = (int) ($_POST['question_index'] ?? 0);

    if ($newQuestionIndex < 0) {
        $newQuestionIndex = 0;
    }

    $orderedQuestions = getOrderedQuestionsForRoom($pdo, $room);

    if (!$orderedQuestions || !isset($orderedQuestions[$newQuestionIndex])) {
        exit('Такого вопроса нет.');
    }

    $newQuestion = $orderedQuestions[$newQuestionIndex];

    if (!$newQuestion) {
        exit('Такого вопроса нет.');
    }

    $newQuestionOrder = (int) $newQuestion['question_order'];
    $newQuestionTimeLimit = max(1, (int) $newQuestion['time_limit_seconds']);

    $updateCurrentQuestion = $pdo->prepare(
        'update rooms
        set current_question_order = :question_order,
        current_question_index = :question_index,
        question_started_at = now(),
        question_ends_at = DATE_ADD(now(), INTERVAL ' . ($newQuestionTimeLimit + 5) . ' SECOND)
        where id = :room_id
        and status = "active"'
    );

    $updateCurrentQuestion->execute([
        ':question_order' => (int) $newQuestionOrder,
        ':question_index' => $newQuestionIndex,
        ':room_id' => $roomId
    ]);

    $data = [
        'room' => $room['room_code'],
        'questionOrder' => (int) $newQuestionOrder,
        'questionIndex' => (int) $newQuestionIndex
    ];

    $ch = curl_init('http://localhost:3001/questionChanged');

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

    curl_exec($ch);
    curl_close($ch);

    header('Location: host_quiz.php?room_id=' . $roomId);
    exit;
}

if ($room['status'] === 'waiting') {
    header('Location: room.php?id=' . $roomId);
    exit;
}

if ($room['status'] === 'finished') {
    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}

$questions = getOrderedQuestionsForRoom($pdo, $room);

if (!$questions) {
    exit('В этом квизе нет вопросов.');
}

if ($room['current_question_index'] !== null) {
    $currentQuestionIndex = (int) $room['current_question_index'];
} else {
    $currentQuestionIndex = 0;

    foreach ($questions as $index => $question) {
        if ((int) $question['question_order'] === (int) $room['current_question_order']) {
            $currentQuestionIndex = (int) $index;
            break;
        }
    }
}

if ($currentQuestionIndex < 0) {
    $currentQuestionIndex = 0;
}

if ($currentQuestionIndex >= count($questions)) {

    $finishRoom = $pdo->prepare(
        'update rooms
        set status = "finished",
        finished_at = now()
        where id = :room_id'
    );

    $finishRoom->execute([
        ':room_id' => $roomId
    ]);

    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}

$currentQuestion = $questions[$currentQuestionIndex];

$getOptions = $pdo->prepare(
    'select id, option_text, is_correct, option_order
    from answer_options
    where question_id = :question_id
    order by md5(concat(id, "-", :room_seed, "-", :question_seed))'
);

$getOptions->execute([
    ':question_id' => $currentQuestion['id'],
    ':room_seed' => $roomId,
    ':question_seed' => $currentQuestion['id']
]);

$options = $getOptions->fetchAll(PDO::FETCH_ASSOC);

$countParticipants = $pdo->prepare(
    'select count(*)
    from room_participants
    where room_id = :room_id'
);

$countParticipants->execute([
    ':room_id' => $roomId
]);

$participantsCount = (int) $countParticipants->fetchColumn();

function getOrderedQuestionsForRoom(PDO $pdo, array $room): array
{
    $questionsGet = $pdo->prepare(
        'select id, question_text, image_path, question_type, question_order, time_limit_seconds
        from questions
        where quiz_id = :quiz_id
        order by question_order'
    );

    $questionsGet->execute([
        ':quiz_id' => $room['quiz_id']
    ]);

    $questions = $questionsGet->fetchAll(PDO::FETCH_ASSOC);

    if (!$questions) {
        return [];
    }

    $sequence = json_decode((string) ($room['question_sequence'] ?? ''), true);

    if (!is_array($sequence) || !$sequence) {
        $sequence = array_map(function ($question) {
            return (int) $question['question_order'];
        }, $questions);
    }

    $questionsByOrder = [];

    foreach ($questions as $question) {
        $questionsByOrder[(int) $question['question_order']] = $question;
    }

    $orderedQuestions = [];
    $usedQuestionIds = [];

    foreach ($sequence as $questionOrder) {
        $questionOrder = (int) $questionOrder;

        if (!isset($questionsByOrder[$questionOrder])) {
            continue;
        }

        $question = $questionsByOrder[$questionOrder];
        $orderedQuestions[] = $question;
        $usedQuestionIds[(int) $question['id']] = true;
    }

    foreach ($questions as $question) {
        if (!isset($usedQuestionIds[(int) $question['id']])) {
            $orderedQuestions[] = $question;
        }
    }

    return $orderedQuestions;
}

?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Управление квизом</title>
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
    <section class="page-panel host-panel">
        <div class="host-hero">
            <div>
                <p class="eyebrow-text">Управление квизом</p>

                <h1 class="page-title">
                    <?= htmlspecialchars($room['title']) ?>
                </h1>

                <p class="page-subtitle">
                    Следите за прогрессом игроков и переключайте вопросы.
                </p>
            </div>

            <div class="host-stats">
                <div class="play-stat-card">
                    <span>Код комнаты</span>
                    <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                </div>

                <div class="play-stat-card">
                    <span>Участников</span>
                    <strong><?= (int) $participantsCount ?></strong>
                </div>
            </div>
        </div>

        <div class="host-progress-row">
            <p id="answerProgress" class="host-progress">
                Ответили: 0 из <?= (int) $participantsCount ?>
            </p>

            <p id="allAnsweredNotice" class="host-notice is-hidden">
                <strong>Все игроки ответили</strong>
            </p>
        </div>

        <div id="hostTransitionScreen" class="between-question-screen is-hidden">
            <h3 id="hostTransitionTitle">Следующий вопрос</h3>

            <p id="hostTransitionText">
                Готовимся продолжить
            </p>

            <p>
                Продолжение через:
                <strong id="hostTransitionTimer">5</strong>
            </p>
        </div>

        <div class="host-question-layout">
            <article class="host-current-question">
                <div class="question-topline">
                    <span class="status-badge status-waiting">
                        Вопрос <?= (int) ($currentQuestionIndex + 1) ?> из <?= count($questions) ?>
                    </span>

                    <p class="timer-line">
                        Осталось времени:
                        <strong id="timer">
                            <?= (int) $currentQuestion['time_limit_seconds'] ?>
                        </strong>
                    </p>
                </div>

                <?php if (trim((string) $currentQuestion['question_text']) !== ''): ?>
                    <h2 class="play-question-title">
                        <?= htmlspecialchars($currentQuestion['question_text']) ?>
                    </h2>
                <?php endif; ?>
                
                <?php if (!empty($currentQuestion['image_path'])): ?>
                    <div class="question-image-box">
                        <img
                            src="<?= htmlspecialchars($currentQuestion['image_path']) ?>"
                            alt="Изображение к вопросу"
                        >
                    </div>
                <?php endif; ?>

                <p class="question-type-text">
                    Тип вопроса:
                    <strong>
                        <?= $currentQuestion['question_type'] === 'multiple'
                            ? 'несколько правильных ответов'
                            : 'один правильный ответ'
                        ?>
                    </strong>
                </p>

                <div class="host-options-list">
                    <?php foreach ($options as $option): ?>
                        <div class="<?= (int) $option['is_correct'] === 1 ? 'host-option-card host-option-correct' : 'host-option-card' ?>">
                            <span>
                                <?= htmlspecialchars($option['option_text']) ?>
                            </span>

                            <?php if ((int) $option['is_correct'] === 1): ?>
                                <strong>Правильный</strong>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </article>

            <aside class="host-side-card">
                <?php
                $nextQuestionPreview = $questions[$currentQuestionIndex + 1] ?? null;
                ?>

                <?php if ($nextQuestionPreview): ?>
                    <h2>Следующий вопрос</h2>

                    <span class="status-badge status-empty">
                        Вопрос <?= (int) ($currentQuestionIndex + 2) ?> из <?= count($questions) ?>
                    </span>

                    <p class="next-question-text">
                        <?= trim((string) $nextQuestionPreview['question_text']) !== ''
                            ? htmlspecialchars($nextQuestionPreview['question_text'])
                            : 'Вопрос с изображением'
                        ?>
                    </p>
                    
                    <?php if (!empty($nextQuestionPreview['image_path'])): ?>
                        <div class="question-image-box question-image-box-small">
                            <img
                                src="<?= htmlspecialchars($nextQuestionPreview['image_path']) ?>"
                                alt="Изображение к следующему вопросу"
                            >
                        </div>
                    <?php endif; ?>

                    <p class="small-muted">
                        Время на ответ:
                        <strong><?= (int) $nextQuestionPreview['time_limit_seconds'] ?></strong>
                        сек.
                    </p>
                <?php else: ?>
                    <h2>Последний вопрос</h2>

                    <p class="next-question-text">
                        Это последний вопрос квиза. После него можно завершить игру
                    </p>
                <?php endif; ?>

                <div class="host-actions">
                    <?php if ($room['play_mode'] === 'manual' && $currentQuestionIndex < count($questions) - 1): ?>
                        <form method="post" id="nextQuestionForm">
                            <input
                                type="hidden"
                                name="question_index"
                                value="<?= (int) ($currentQuestionIndex + 1) ?>"
                            >

                            <button type="submit" name="go_to_question" class="btn btn-primary">
                                Следующий вопрос
                            </button>
                        </form>
                    <?php endif; ?>

                    <form method="post" id="finishQuizForm">
                        <button
                            type="submit"
                            name="finish_quiz"
                            class="btn btn-danger"
                            onclick="return confirm('Точно завершить квиз?')"
                        >
                            Завершить квиз
                        </button>
                    </form>
                </div>
            </aside>
        </div>
    </section>
</main>
<script src="http://localhost:3001/socket.io/socket.io.js"></script>
<script>

const answerRevealMode = <?= json_encode($room['answer_reveal_mode'] ?? 'end') ?>;

const questionEndsAt = <?= json_encode(
    !empty($room['question_ends_at'])
        ? strtotime($room['question_ends_at']) * 1000
        : null
) ?>;

const serverNowAtPageLoad = <?= json_encode((int) round(microtime(true) * 1000)) ?>;
const serverTimeOffset = serverNowAtPageLoad - Date.now();

function getServerNow() {
    return Date.now() + serverTimeOffset;
}

const answerTimeLimit = <?= (int) $currentQuestion['time_limit_seconds'] ?>;
const playMode = <?= json_encode($room['play_mode'] ?? 'manual') ?>;
const roomCode = <?= json_encode($room['room_code']) ?>;
const roomId = <?= (int) $roomId ?>;
const hasNextQuestion = <?= $currentQuestionIndex < count($questions) - 1 ? 'true' : 'false' ?>;

const timerElement = document.getElementById("timer");
const answerProgressElement = document.getElementById("answerProgress");
const allAnsweredNoticeElement = document.getElementById("allAnsweredNotice");
const hostTransitionScreen = document.getElementById("hostTransitionScreen");
const hostTransitionTitle = document.getElementById("hostTransitionTitle");
const hostTransitionText = document.getElementById("hostTransitionText");
const hostTransitionTimer = document.getElementById("hostTransitionTimer");

let timerInterval = null;
let answerProgressInterval = null;
let autoNextStarted = false;
let allAnsweredHandled = false;
let closeQuestionPromise = null;
let questionClosed = false;

const hostSocket = io("http://localhost:3001", {
    transports: ["polling"]
});

hostSocket.on("connect", () => {
    hostSocket.emit("joinRoom", roomCode);
});

hostSocket.on("questionClosed", () => {
    handleExternalQuestionClosed();
});

hostSocket.on("questionChanged", () => {
    window.location.href = "host_quiz.php?room_id=" + roomId;
});

hostSocket.on("quizFinished", () => {
    window.location.href = "leaderboard.php?room_id=" + roomId;
});

function wait(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

function addHiddenSubmitMarker(form, name) {
    if (!form.querySelector("input[name='" + name + "']")) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = "1";
        form.appendChild(input);
    }
}

function askPlayersToSubmitSelectedAnswer(reason) {
    if (hostSocket && hostSocket.connected) {
        hostSocket.emit("forceSubmitAnswers", {
            room: roomCode,
            reason: reason
        });
    }
}

async function closeCurrentQuestion() {
    try {
        const response = await fetch("close_current_question.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "room_id=" + encodeURIComponent(roomId)
        });

        const data = await response.json();

        return data.success === true;
    } catch (error) {
        console.error("Ошибка закрытия вопроса:", error);
        return false;
    }
}

function getManualActionText() {
    return hasNextQuestion
        ? 'Нажмите “Следующий вопрос”.'
        : 'Нажмите “Завершить квиз”.';
}

function setNotice(html) {
    if (!allAnsweredNoticeElement) {
        return;
    }

    allAnsweredNoticeElement.innerHTML = html;
    allAnsweredNoticeElement.style.display = "block";
}

async function showHostAutoPause() {
    if (hostTransitionScreen) {
        hostTransitionScreen.style.display = "block";
    }

    if (hostTransitionTitle) {
        hostTransitionTitle.textContent =
            answerRevealMode === "instant" ? "Показ правильного ответа" : "Следующий вопрос";
    }

    if (hostTransitionText) {
        hostTransitionText.textContent =
            answerRevealMode === "instant" ? "Игроки смотрят правильный ответ. Скоро будет следующий вопрос." : "Пауза перед следующим вопросом.";
    }

    for (let seconds = 5; seconds >= 1; seconds--) {
        if (hostTransitionTimer) {
            hostTransitionTimer.textContent = seconds;
        }

        await wait(1000);
    }

    if (hostTransitionTimer) {
        hostTransitionTimer.textContent = "0";
    }
}

async function handleExternalQuestionClosed() {
    if (questionClosed || closeQuestionPromise) {
        return;
    }

    allAnsweredHandled = true;
    questionClosed = true;

    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }

    if (answerProgressInterval) {
        clearInterval(answerProgressInterval);
        answerProgressInterval = null;
    }

    if (timerElement) {
        timerElement.textContent = "Вопрос закрыт";
    }

    if (playMode === "auto") {
        setNotice("<strong>Вопрос закрыт. Готовимся к следующему вопросу</strong>");

        await showHostAutoPause();

        runAutoNext();
        return;
    }

    setNotice("<strong>Вопрос закрыт. " + getManualActionText() + "</strong>");
}

async function closeQuestionFlow(reason, shouldWaitBeforeAutoMove = false) {
    if (closeQuestionPromise) {
        return closeQuestionPromise;
    }

    closeQuestionPromise = (async () => {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }

        if (answerProgressInterval) {
            clearInterval(answerProgressInterval);
            answerProgressInterval = null;
        }

        askPlayersToSubmitSelectedAnswer(reason);

        await wait(1200);

        await closeCurrentQuestion();
        questionClosed = true;

        if (timerElement) {
            timerElement.textContent = "Вопрос закрыт";
        }

        if (shouldWaitBeforeAutoMove) {
            await showHostAutoPause();
        }
    })();

    return closeQuestionPromise;
}

async function runAutoNext() {
    if (autoNextStarted) {
        return;
    }

    autoNextStarted = true;

    try {
        const response = await fetch(
            "auto_next_question.php?room_code=" + encodeURIComponent(roomCode),
            { cache: "no-store" }
        );

        const text = await response.text();

        let data;

        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error("PHP вернул не JSON", e);
            autoNextStarted = false;
            setTimeout(runAutoNext, 1000);
            return;
        }

        if (!data.success) {
            console.warn("Сервер пока не переключил вопрос", data);
            autoNextStarted = false;
            setTimeout(runAutoNext, 1000);
            return;
        }

        if (data.finished) {
            window.location.href = "leaderboard.php?room_id=" + roomId;
            return;
        }

        window.location.href = "host_quiz.php?room_id=" + roomId;
    } catch (error) {
        console.error("Ошибка fetch", error);
        autoNextStarted = false;
        setTimeout(runAutoNext, 1000);
    }
}

async function updateAnswerProgress() {
    if (questionClosed) {
        return;
    }

    try {
        const response = await fetch(
            "question_progress.php?room_id=" + roomId,
            { cache: "no-store" }
        );

        const data = await response.json();

        if (!data.success || !data.active) {
            return;
        }

        if (answerProgressElement) {
            answerProgressElement.textContent =
                "Ответили: " + data.answered +
                " из " + data.total +
                ". Осталось: " + data.remaining;
        }

        if (!data.all_answered || allAnsweredHandled) {
            return;
        }

        allAnsweredHandled = true;

        if (playMode === "auto") {
            setNotice("<strong>Все игроки ответили. Готовимся к следующему вопросу</strong>");
            await closeQuestionFlow("all_answered", true);
            runAutoNext();
        } else {
            setNotice("<strong>Все игроки ответили. Ждём организатора</strong>");
            await closeQuestionFlow("all_answered", false);
            setNotice("<strong>Все игроки ответили. " + getManualActionText() + "</strong>");
        }
    } catch (error) {
        console.error("Ошибка получения прогресса ответов:", error);
    }
}

function updateTimer() {
    if (!timerElement || questionClosed) {
        return;
    }

    if (!questionEndsAt) {
        timerElement.textContent = "Таймер не запущен";
        return;
    }

    const now = getServerNow();
    const answerStartAt = questionEndsAt - answerTimeLimit * 1000;

    if (now < answerStartAt) {
        const readingLeft = Math.ceil((answerStartAt - now) / 1000);
        timerElement.textContent = "Подготовка: " + readingLeft;
        return;
    }

    const timeLeft = Math.max(0, Math.ceil((questionEndsAt - now) / 1000));
    timerElement.textContent = timeLeft;

    if (timeLeft > 0 || allAnsweredHandled) {
        return;
    }

    allAnsweredHandled = true;

    if (playMode === "auto") {
        setNotice("<strong>Время вышло. Готовимся к следующему вопросу</strong>");
        closeQuestionFlow("time_up", true).then(runAutoNext);
    } else {
        setNotice("<strong>Время вышло. Ждём организатора</strong>");
        closeQuestionFlow("time_up", false).then(() => {
            setNotice("<strong>Время вышло. " + getManualActionText() + "</strong>");
        });
    }
}

function submitHostForm(form, markerName) {
    addHiddenSubmitMarker(form, markerName);
    form.submit();
}

const manualNextForm = document.getElementById("nextQuestionForm");
let manualNextAllowed = false;

if (manualNextForm) {
    manualNextForm.addEventListener("submit", function(e) {
        if (manualNextAllowed) {
            return;
        }

        e.preventDefault();

        const button = manualNextForm.querySelector("button");

        if (button) {
            button.disabled = true;
            button.textContent = "Переключаем...";
        }

        const finishSwitch = () => {
            manualNextAllowed = true;
            submitHostForm(manualNextForm, "go_to_question");
        };

        if (questionClosed) {
            finishSwitch();
            return;
        }

        closeQuestionFlow("next_question", false).then(finishSwitch);
    });
}

const finishQuizForm = document.getElementById("finishQuizForm");
let finishQuizAllowed = false;

if (finishQuizForm) {
    finishQuizForm.addEventListener("submit", function(e) {
        if (finishQuizAllowed) {
            return;
        }

        e.preventDefault();

        const button = finishQuizForm.querySelector("button");

        if (button) {
            button.disabled = true;
            button.textContent = "Завершаем...";
        }

        const finishQuiz = () => {
            finishQuizAllowed = true;
            submitHostForm(finishQuizForm, "finish_quiz");
        };

        if (questionClosed) {
            finishQuiz();
            return;
        }

        closeQuestionFlow("finish_quiz", false).then(finishQuiz);
    });
}



updateAnswerProgress();
answerProgressInterval = setInterval(updateAnswerProgress, 1000);

timerInterval = setInterval(updateTimer, 250);
updateTimer();

</script>
</body>
</html>
