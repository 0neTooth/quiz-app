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

if ($isGuest) {
    $participantGet = $pdo->prepare(
        'select room_participants.id, room_participants.score, room_participants.guest_name, rooms.id as room_id, rooms.status, rooms.question_sequence, quizzes.id as quiz_id, quizzes.title as quiz_title
        from room_participants
        join rooms on room_participants.room_id = rooms.id
        join quizzes on rooms.quiz_id = quizzes.id
        where room_participants.id = :participant_id
        and room_participants.room_id = :room_id
        and room_participants.user_id is null
        limit 1'
    );

    $participantGet->execute([
        ':participant_id' => $_SESSION['guest_participant_id'],
        ':room_id' => $roomId
    ]);
} else {
    $participantGet = $pdo->prepare(
        'select room_participants.id, room_participants.score, rooms.id as room_id, rooms.status, rooms.question_sequence, quizzes.id as quiz_id, quizzes.title as quiz_title
        from room_participants
        join rooms on room_participants.room_id = rooms.id
        join quizzes on rooms.quiz_id = quizzes.id
        where room_participants.room_id = :room_id
        and room_participants.user_id = :user_id
        limit 1'
    );

    $participantGet->execute([
        ':room_id' => $roomId,
        ':user_id' => $_SESSION['user_id']
    ]);
}

$participant = $participantGet->fetch(PDO::FETCH_ASSOC);

if (!$participant) {
    exit('Вы не участвовали в этой комнате.');
}

if ($participant['status'] !== 'finished') {
    exit('Разбор будет доступен после завершения квиза.');
}

$questionsGet = $pdo->prepare(
    'select id, question_text, image_path, question_type, question_order
    from questions
    where quiz_id = :quiz_id
    order by question_order'
);

$questionsGet->execute([
    ':quiz_id' => $participant['quiz_id']
]);

$questions = $questionsGet->fetchAll(PDO::FETCH_ASSOC);

$sequence = json_decode((string) ($participant['question_sequence'] ?? ''), true);

if (is_array($sequence) && $sequence) {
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

    $questions = $orderedQuestions;
}

$totalQuestions = count($questions);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Разбор квиза</title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="<?= $isGuest ? 'index.php' : 'dashboard.php' ?>" class="auth-logo">
        Quiz
    </a>

    <nav class="auth-nav">
        <a href="leaderboard.php?room_id=<?= (int) $roomId ?>" class="btn btn-light">
            Таблица лидеров
        </a>

        <?php if ($isGuest): ?>
            <a href="index.php" class="btn btn-primary">
                Другой квиз
            </a>
        <?php else: ?>
            <a href="dashboard.php" class="btn btn-light">
                Личный кабинет
            </a>

            <a href="logout.php" class="btn btn-primary">
                Выйти
            </a>
        <?php endif; ?>
    </nav>
</header>

<main class="app-main">
    <section class="page-panel review-panel">
        <div class="leaderboard-hero">
            <div>
                <p class="eyebrow-text">Разбор ответов</p>

                <h1 class="page-title">
                    <?= htmlspecialchars($participant['quiz_title']) ?>
                </h1>

                <p class="page-subtitle">
                    Посмотрите свои ответы и правильные варианты
                </p>
            </div>

            <div class="play-stats">
                <div class="play-stat-card">
                    <span>Ваш счёт</span>
                    <strong><?= number_format((float) $participant['score'], 2, '.', '') ?></strong>
                </div>

                <div class="play-stat-card">
                    <span>Максимум</span>
                    <strong><?= number_format($totalQuestions * 2, 2, '.', '') ?></strong>
                </div>
            </div>
        </div>

        <div class="review-list">
            <?php foreach ($questions as $questionIndex => $question): ?>

                <?php
                $optionsGet = $pdo->prepare(
                    'select id, option_text, is_correct, option_order
                    from answer_options
                    where question_id = :question_id
                    order by option_order'
                );

                $optionsGet->execute([
                    ':question_id' => $question['id']
                ]);

                $options = $optionsGet->fetchAll(PDO::FETCH_ASSOC);

                $userAnswersGet = $pdo->prepare(
                    'select option_id
                    from user_answers
                    where participant_id = :participant_id
                    and question_id = :question_id'
                );

                $userAnswersGet->execute([
                    ':participant_id' => $participant['id'],
                    ':question_id' => $question['id']
                ]);

                $userAnswerIds = array_map(
                    'intval',
                    $userAnswersGet->fetchAll(PDO::FETCH_COLUMN)
                );

                $correctIds = [];

                foreach ($options as $option) {
                    if ((int) $option['is_correct'] === 1) {
                        $correctIds[] = (int) $option['id'];
                    }
                }

                sort($userAnswerIds);
                sort($correctIds);

                $isCorrect = ($userAnswerIds === $correctIds);
                ?>

                <article class="review-card">
                    <div class="review-card-header">
                        <span class="status-badge status-waiting">
                            Вопрос <?= (int) $questionIndex + 1 ?> из <?= (int) $totalQuestions ?>
                        </span>

                        <?php if ($isCorrect): ?>
                            <span class="review-result review-correct">
                                Правильно
                            </span>
                        <?php else: ?>
                            <span class="review-result review-wrong">
                                Неправильно
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (trim((string) $question['question_text']) !== ''): ?>
                        <h2>
                            <?= htmlspecialchars($question['question_text']) ?>
                        </h2>
                    <?php endif; ?>
                    
                    <?php if (!empty($question['image_path'])): ?>
                        <div class="question-image-box">
                            <img
                                src="<?= htmlspecialchars($question['image_path']) ?>"
                                alt="Изображение к вопросу"
                            >
                        </div>
                    <?php endif; ?>

                    <div class="review-options">
                        <?php foreach ($options as $option): ?>
                            <?php
                            $optionId = (int) $option['id'];
                            $isUserSelected = in_array($optionId, $userAnswerIds, true);
                            $isOptionCorrect = (int) $option['is_correct'] === 1;

                            $optionClass = 'review-option';

                            if ($isOptionCorrect) {
                                $optionClass .= ' review-option-correct';
                            }

                            if ($isUserSelected && !$isOptionCorrect) {
                                $optionClass .= ' review-option-wrong';
                            }

                            if ($isUserSelected && $isOptionCorrect) {
                                $optionClass .= ' review-option-selected-correct';
                            }
                            ?>

                            <div class="<?= $optionClass ?>">
                                <span>
                                    <?= htmlspecialchars($option['option_text']) ?>
                                </span>

                                <div class="review-option-labels">
                                    <?php if ($isOptionCorrect): ?>
                                        <strong>Правильный ответ</strong>
                                    <?php endif; ?>

                                    <?php if ($isUserSelected): ?>
                                        <em>Ваш выбор</em>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>

            <?php endforeach; ?>
        </div>

        <div class="leaderboard-actions">
            <a href="leaderboard.php?room_id=<?= (int) $roomId ?>" class="btn btn-primary">
                Таблица лидеров
            </a>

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