<?php

session_start();

require_once __DIR__ . '/config/db.php';

$isGuest =
    !isset($_SESSION['user_id'])
    && !empty($_SESSION['is_guest'])
    && !empty($_SESSION['guest_participant_id']);

if (!isset($_SESSION['user_id']) && !$isGuest) {
    header('Location: index.php');
    exit;
}

$roomId = (int) ($_GET['room'] ?? 0);

if ($roomId <= 0) {
    exit('Комната не указана');
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.current_question_index, rooms.status, rooms.play_mode, rooms.answer_reveal_mode, rooms.current_question_order, rooms.question_started_at, rooms.question_ends_at, quizzes.id as quiz_id, quizzes.title as quiz_title, quizzes.description as quiz_description, quizzes.creator_id as quiz_creator_id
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

if (
    !$isGuest
    && (int) $room['quiz_creator_id'] === (int) $_SESSION['user_id']
) {
    header('Location: room.php?id=' . (int) $roomId);
    exit;
}

$shouldShowPlayerScore = ($room['answer_reveal_mode'] ?? 'end') === 'instant';

if ($isGuest) {
    $participantGet = $pdo->prepare(
        'select id, score, guest_name
        from room_participants
        where id = :participant_id
        and room_id = :room_id
        and user_id is null
        limit 1'
    );

    $participantGet->execute([
        ':participant_id' => $_SESSION['guest_participant_id'],
        ':room_id' => $roomId
    ]);
} else {
    $participantGet = $pdo->prepare(
        'select id, score
        from room_participants
        where room_id = :room_id
        and user_id = :user_id
        limit 1'
    );

    $participantGet->execute([
        ':room_id' => $roomId,
        ':user_id' => $_SESSION['user_id']
    ]);
}

$participant = $participantGet->fetch(PDO::FETCH_ASSOC);

if (!$participant) {
    exit('Вы не подключены к этой комнате.');
}

if ($room['status'] === 'finished') {
    header('Location: leaderboard.php?room_id=' . $roomId);
    exit;
}

$currentQuestion = null;
$options = [];
$alreadyAnswered = false;

if ($room['status'] === 'active') {
    $questionGet = $pdo->prepare(
        'select id, question_text, question_type, image_path, question_order, time_limit_seconds
        from questions
        where quiz_id = :quiz_id
        and question_order = :question_order
        limit 1'
    );

    $questionGet->execute([
        ':quiz_id' => $room['quiz_id'],
        ':question_order' => $room['current_question_order']
    ]);

    $currentQuestion = $questionGet->fetch(PDO::FETCH_ASSOC);

    if ($currentQuestion) {
        $optionsGet = $pdo->prepare(
            'select id, option_text, option_order
            from answer_options
            where question_id = :question_id
            order by md5(concat(id, "-", :room_seed, "-", :question_seed))'
        );

        $optionsGet->execute([
            ':question_id' => $currentQuestion['id'],
            ':room_seed' => $roomId,
            ':question_seed' => $currentQuestion['id']
        ]);

        $options = $optionsGet->fetchAll(PDO::FETCH_ASSOC);

        $answerCheck = $pdo->prepare(
            'select count(*)
            from user_answers
            where participant_id = :participant_id
            and question_id = :question_id'
        );

        $answerCheck->execute([
            ':participant_id' => $participant['id'],
            ':question_id' => $currentQuestion['id']
        ]);

        $alreadyAnswered = (int) $answerCheck->fetchColumn() > 0;
    }
}

$displayQuestionNumber = null;

if ($currentQuestion) {
    if ($room['current_question_index'] !== null) {
        $displayQuestionNumber = (int) $room['current_question_index'] + 1;
    } else {
        $displayQuestionNumber = (int) $currentQuestion['question_order'];
    }
}

?>


<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Квиз начался!</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="play-page">

<header class="play-header">
    <a href="<?= $isGuest ? 'index.php' : 'dashboard.php' ?>" class="auth-logo">
        Quiz
    </a>

    <nav class="auth-nav">
        <span class="account-pill">
            <?= $isGuest ? htmlspecialchars($_SESSION['guest_name'] ?? 'Гость') : htmlspecialchars($_SESSION['username'] ?? 'Игрок')
            ?>
        </span>

        <?php if ($isGuest): ?>
            <a href="index.php" class="btn btn-light">
                Другой квиз
            </a>
        <?php else: ?>
            <a href="dashboard.php" class="btn btn-light">
                Личный кабинет
            </a>
        <?php endif; ?>
    </nav>
</header>

<main class="play-main">
    <section class="play-panel">
        <div class="play-hero">
            <div>
                <p class="eyebrow-text">
                    Вы подключены к квизу
                </p>

                <h1 class="page-title">
                    <?= htmlspecialchars($room['quiz_title']) ?>
                </h1>

                <?php if ($room['quiz_description']): ?>
                    <p class="page-subtitle">
                        <?= htmlspecialchars($room['quiz_description']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="play-stats">
                <div class="play-stat-card">
                    <span>Код комнаты</span>
                    <strong><?= htmlspecialchars($room['room_code']) ?></strong>
                </div>

                <?php if ($shouldShowPlayerScore): ?>
                    <div class="play-stat-card">
                        <span>Счёт</span>
                        <strong><?= number_format((float) $participant['score'], 2, '.', '') ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($room['status'] === 'waiting'): ?>

            <div class="player-wait-card">
                <h2>Ожидаем запуск</h2>

                <p>
                    Организатор скоро запустит первый вопрос
                    Оставайтесь на этой странице
                </p>
            </div>

        <?php elseif ($room['status'] === 'active'): ?>

            <?php if (!$currentQuestion): ?>

                <div class="player-wait-card">
                    <h2>Ожидание вопроса</h2>

                    <p>
                        Организатор ещё не открыл вопрос
                    </p>
                </div>

            <?php else: ?>

                <div class="question-play-card">
                    <div class="question-topline">
                        <span class="status-badge status-waiting">
                            Вопрос №<?= (int) $displayQuestionNumber ?>
                        </span>

                        <p id="timerLine" class="timer-line">
                            Осталось времени:
                            <strong id="timer">
                                <?= (int) $currentQuestion['time_limit_seconds'] ?>
                            </strong>
                            секунд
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

                    <div id="prepareScreen" class="prepare-screen is-hidden">
                        <h3>Приготовьтесь</h3>

                        <p>Прочитайте вопрос, ответы скоро откроются</p>

                        <p>
                            Ответы откроются через:
                            <strong id="readingTimer">5</strong>
                        </p>
                    </div>

                    <div id="betweenQuestionScreen" class="between-question-screen is-hidden">
                        <h3 id="betweenQuestionTitle">
                            Следующий вопрос
                        </h3>

                        <p id="betweenQuestionText">
                            Подготовьтесь к следующему вопросу!
                        </p>

                        <p id="betweenQuestionCountdownLine">
                            Продолжение через:
                            <strong id="betweenQuestionTimer">5</strong>
                        </p>
                    </div>

                    <form id="answerForm" class="answer-form is-hidden">
                        <?php foreach ($options as $option): ?>
                            <label class="answer-option-card">
                                <?php if ($currentQuestion['question_type'] === 'multiple'): ?>

                                    <input
                                        type="checkbox"
                                        name="selected_options[]"
                                        value="<?= (int) $option['id'] ?>"
                                    >

                                <?php else: ?>

                                    <input
                                        type="radio"
                                        name="selected_options[]"
                                        value="<?= (int) $option['id'] ?>"
                                    >

                                <?php endif; ?>

                                <span>
                                    <?= htmlspecialchars($option['option_text']) ?>
                                </span>
                            </label>
                        <?php endforeach; ?>

                        <button type="submit" class="btn btn-primary answer-submit-button">
                            Ответить
                        </button>
                    </form>

                    <div
                        id="answeredMessage"
                        class="answer-message <?= $alreadyAnswered ? '' : 'is-hidden' ?>"
                    >
                        <p>Ваш ответ принят</p>
                        <p>Ждите закрытия вопроса</p>
                    </div>
                </div>

            <?php endif; ?>

        <?php endif; ?>
    </section>
</main>

<script src="http://localhost:3001/socket.io/socket.io.js"></script>

<script>
const playMode = <?= json_encode($room['play_mode'] ?? 'manual') ?>;
const hasCurrentQuestion = <?= $currentQuestion ? 'true' : 'false' ?>;
const alreadyAnsweredFromServer = <?= $alreadyAnswered ? 'true' : 'false' ?>;

const questionEndsAt = <?= json_encode(
    ($currentQuestion && !empty($room['question_ends_at']))
        ? strtotime($room['question_ends_at']) * 1000
        : null
) ?>;

const serverNowAtPageLoad = <?= json_encode((int) round(microtime(true) * 1000)) ?>;
const serverTimeOffset = serverNowAtPageLoad - Date.now();

function getServerNow() {
    return Date.now() + serverTimeOffset;
}

const answerTimeLimit = <?= $currentQuestion ? (int) $currentQuestion['time_limit_seconds'] : 0 ?>;

const answerForm = document.getElementById("answerForm");
const timerLine = document.getElementById("timerLine");
const timerElement = document.getElementById("timer");
const prepareScreen = document.getElementById("prepareScreen");
const readingTimerElement = document.getElementById("readingTimer");
const betweenQuestionScreen = document.getElementById("betweenQuestionScreen");
const betweenQuestionTitle = document.getElementById("betweenQuestionTitle");
const betweenQuestionText = document.getElementById("betweenQuestionText");
const betweenQuestionTimer = document.getElementById("betweenQuestionTimer");
const betweenQuestionCountdownLine = document.getElementById("betweenQuestionCountdownLine");
const answeredMessage = document.getElementById("answeredMessage");

let answerSubmitting = false;
let answerSubmitted = alreadyAnsweredFromServer;
let timerInterval = null;
let questionClosedStarted = false;
let questionResultShown = false;
let questionResultWasShown = false;
let playerAutoNextStarted = false;
let playerProgressInterval = null;

function wait(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

function showElement(element, displayValue = "block") {
    if (element) {
        element.classList.remove("is-hidden");
        element.style.display = displayValue;
    }
}

function hideElement(element) {
    if (element) {
        element.classList.add("is-hidden");
        element.style.display = "none";
    }
}

function hasSelectedAnswer() {
    if (!answerForm) {
        return false;
    }

    return answerForm.querySelectorAll("input[name='selected_options[]']:checked").length > 0;
}

function setAnswerInputsDisabled(disabled) {
    if (!answerForm) {
        return;
    }

    answerForm
        .querySelectorAll("input, button")
        .forEach(element => {
            element.disabled = disabled;
        });
}

function showAcceptedMessage() {
    if (!answeredMessage) {
        return;
    }

    answeredMessage.innerHTML = "<p>Ответ принят.</p><p>Ждите закрытия вопроса.</p>";
    showElement(answeredMessage);
}

function showAnswerResult(result) {
    if (!answerForm) {
        return;
    }

    showElement(answerForm);
    setAnswerInputsDisabled(true);

    const correctIds = (result.correct_option_ids || []).map(Number);
    const selectedIds = (result.selected_option_ids || []).map(Number);

    answerForm
        .querySelectorAll("input[name='selected_options[]']")
        .forEach(input => {
            const optionId = Number(input.value);
            const label = input.closest("label");

            if (!label) {
                return;
            }

            if (correctIds.includes(optionId)) {
                label.classList.add("answer-option-correct");

                if (!label.dataset.correctMarked) {
                    label.insertAdjacentHTML("beforeend", "<em>✓ правильный ответ</em>");
                    label.dataset.correctMarked = "1";
                }
            }

            if (
                selectedIds.includes(optionId) &&
                !correctIds.includes(optionId)
            ) {
                label.classList.add("answer-option-wrong");

                if (!label.dataset.wrongMarked) {
                    label.insertAdjacentHTML("beforeend", "<em>✕ ваш выбор</em>");
                    label.dataset.wrongMarked = "1";
                }
            }
        });

    if (answeredMessage) {
        answeredMessage.innerHTML = result.is_correct
            ? "<p><strong>Правильно!</strong></p>"
            : "<p><strong>Неправильно.</strong></p>";

        showElement(answeredMessage);
    }
}

async function sendAnswer(silent = false, autoSubmitOnClose = false) {
    if (!answerForm) {
        return false;
    }

    if (answerSubmitting) {
        return false;
    }

    if (answerSubmitted) {
        return true;
    }

    if (!hasSelectedAnswer()) {
        return false;
    }

    answerSubmitting = true;

    try {
        const formData = new FormData(answerForm);

        if (autoSubmitOnClose) {
            formData.append("auto_submit_on_close", "1");
        }

        const response = await fetch(
            "submit_answer.php?room=<?= (int) $roomId ?>",
            {
                method: "POST",
                body: formData
            }
        );

        const result = await response.json();

        if (result.success) {
            answerSubmitted = true;
            hideElement(answerForm);
            setAnswerInputsDisabled(true);
            showAcceptedMessage();
            checkPlayerQuestionProgress();
            return true;
        }

        if (!silent && result.message) {
            alert(result.message);
        }

        return false;
    } catch (error) {
        console.error("Ошибка отправки ответа:", error);
        return false;
    } finally {
        answerSubmitting = false;
    }
}

async function waitUntilAnswerSubmittingFinished() {
    while (answerSubmitting) {
        await wait(100);
    }
}

if (answerForm) {
    answerForm.addEventListener("submit", function(e) {
        e.preventDefault();
        sendAnswer(false);
    });
}

async function showQuestionResultAfterClose() {
    if (questionResultShown) {
        return questionResultWasShown;
    }

    if (answerForm && !answerSubmitted && hasSelectedAnswer()) {
        await sendAnswer(true, true);
    }

    await waitUntilAnswerSubmittingFinished();

    questionResultShown = true;

    try {
        const response = await fetch(
            "question_result.php?room_id=<?= (int) $roomId ?>",
            { cache: "no-store" }
        );

        const result = await response.json();

        if (result.success && result.reveal) {
            showAnswerResult(result);
            questionResultWasShown = true;
            return true;
        }

        questionResultWasShown = false;
        return false;
    } catch (error) {
        console.error("Не удалось получить результат вопроса:", error);
        questionResultWasShown = false;
        return false;
    }
}

function startAutoBetweenQuestionCountdown() {
    let seconds = 5;

    if (betweenQuestionTimer) {
        betweenQuestionTimer.textContent = seconds;
    }

    const interval = setInterval(() => {
        seconds--;

        if (betweenQuestionTimer) {
            betweenQuestionTimer.textContent = Math.max(0, seconds);
        }

        if (seconds <= 0) {
            clearInterval(interval);
        }
    }, 1000);
}

async function checkPlayerQuestionProgress() {
    if (!hasCurrentQuestion || questionClosedStarted || playMode !== "auto") {
        return;
    }

    try {
        const response = await fetch(
            "player_question_progress.php?room_id=<?= (int) $roomId ?>",
            { cache: "no-store" }
        );

        const data = await response.json();

        if (!data.success || !data.active) {
            return;
        }

        if (data.all_answered) {
            handleQuestionClosed();
        }
    } catch (error) {
        console.error("Не удалось проверить прогресс вопроса:", error);
    }
}

function schedulePlayerAutoNextQuestion() {
    if (playMode !== "auto" || playerAutoNextStarted) {
        return;
    }

    playerAutoNextStarted = true;

    setTimeout(runPlayerAutoNextQuestion, 5200);
}

async function runPlayerAutoNextQuestion() {
    try {
        const response = await fetch(
            "auto_next_question.php?room_code=<?= urlencode($room['room_code']) ?>",
            { cache: "no-store" }
        );

        const text = await response.text();

        let data;

        try {
            data = JSON.parse(text);
        } catch (error) {
            console.error("Сервер вернул не JSON", error);
            playerAutoNextStarted = false;
            setTimeout(schedulePlayerAutoNextQuestion, 1000);
            return;
        }

        if (!data.success) {
            playerAutoNextStarted = false;
            setTimeout(schedulePlayerAutoNextQuestion, 1000);
            return;
        }

        if (data.finished) {
            window.location.href = "leaderboard.php?room_id=<?= (int) $roomId ?>";
            return;
        }

        location.reload();
    } catch (error) {
        console.error("Не удалось переключить вопрос", error);
        playerAutoNextStarted = false;
        setTimeout(schedulePlayerAutoNextQuestion, 1000);
    }
}

function showAfterQuestionScreen(revealShown = false) {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }

    if (playerProgressInterval) {
        clearInterval(playerProgressInterval);
        playerProgressInterval = null;
    }

    hideElement(timerLine);
    hideElement(prepareScreen);

    setAnswerInputsDisabled(true);

    if (!revealShown && answerForm) {
        hideElement(answerForm);
    }

    showElement(betweenQuestionScreen);

    if (playMode === "manual") {
        if (betweenQuestionTitle) {
            betweenQuestionTitle.textContent = revealShown ? "Показ правильного ответа" : "Ждите организатора";
        }

        if (betweenQuestionText) {
            betweenQuestionText.textContent = revealShown ? "Правильный ответ отмечен. Организатор переключит вопрос." : "Организатор переключит вопрос.";
        }

        hideElement(betweenQuestionCountdownLine);
        return;
    }

    if (betweenQuestionTitle) {
        betweenQuestionTitle.textContent = revealShown ? "Показ правильного ответа" : "Следующий вопрос";
    }

    if (betweenQuestionText) {
        betweenQuestionText.textContent = revealShown ? "Посмотрите правильный ответ. Скоро продолжим" : "Подготовьтесь к следующему вопросу";
    }

    showElement(betweenQuestionCountdownLine);
    startAutoBetweenQuestionCountdown();
    schedulePlayerAutoNextQuestion();
}

async function handleQuestionClosed() {
    if (questionClosedStarted) {
        return;
    }

    questionClosedStarted = true;

    if (answerForm && !answerSubmitted && hasSelectedAnswer()) {
        await sendAnswer(true, true);
    }

    const revealShown = await showQuestionResultAfterClose();
    showAfterQuestionScreen(revealShown);
}

function updateTimer() {
    if (!hasCurrentQuestion || questionClosedStarted || !timerElement) {
        return;
    }

    if (!questionEndsAt) {
        showElement(timerLine);
        timerElement.textContent = "Таймер не запущен";
        return;
    }

    const now = getServerNow();
    const answerStartAt = questionEndsAt - answerTimeLimit * 1000;

    if (now < answerStartAt) {
        const readingLeft = Math.ceil((answerStartAt - now) / 1000);

        hideElement(timerLine);

        if (readingTimerElement) {
            readingTimerElement.textContent = readingLeft;
        }

        showElement(prepareScreen);
        hideElement(answerForm);
        setAnswerInputsDisabled(true);
        return;
    }

    hideElement(prepareScreen);
    showElement(timerLine);

    if (!answerSubmitted && answerForm) {
        showElement(answerForm);
        setAnswerInputsDisabled(false);
    }

    const timeLeft = Math.max(0, Math.ceil((questionEndsAt - now) / 1000));
    timerElement.textContent = timeLeft;


    if (timeLeft <= 0) {
        handleQuestionClosed();
    }
}

if (hasCurrentQuestion) {
    updateTimer();
    timerInterval = setInterval(updateTimer, 250);

    if (playMode === "auto") {
        checkPlayerQuestionProgress();
        playerProgressInterval = setInterval(checkPlayerQuestionProgress, 1000);
    }
}

const socket = io("http://localhost:3001", {
    transports: ["polling"]
});

socket.on("connect", () => {
    socket.emit("joinRoom", "<?= htmlspecialchars($room['room_code'], ENT_QUOTES) ?>");
});

socket.on("forceSubmitAnswer", async () => {
    if (answerForm && !answerSubmitted && hasSelectedAnswer()) {
        await sendAnswer(true, true);
    }
});

socket.on("questionClosed", () => {
    handleQuestionClosed();
});

socket.on("questionChanged", () => {
    location.reload();
});

socket.on("quizStarted", () => {
    location.reload();
});

socket.on("quizFinished", () => {
    window.location.href = "leaderboard.php?room_id=<?= (int) $roomId ?>";
});
</script>

</body>
</html>