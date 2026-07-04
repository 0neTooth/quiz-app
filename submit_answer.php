<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json');

$isGuest =
    !isset($_SESSION['user_id'])
    && !empty($_SESSION['is_guest'])
    && !empty($_SESSION['guest_participant_id']);

if (!isset($_SESSION['user_id']) && !$isGuest) {
    echo json_encode([
        'success' => false,
        'message' => 'Вы не авторизованы'
    ]);
    exit;
}

$roomId = (int) ($_GET['room'] ?? 0);

if ($roomId <= 0) {
    echo json_encode([
        'success' => false
    ]);
    exit;
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.status, rooms.current_question_order, rooms.question_ends_at, rooms.answer_reveal_mode, quizzes.id as quiz_id
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.id = :room_id
    limit 1'
);

$roomGet->execute([
    ':room_id' => $roomId
]);

$room = $roomGet->fetch(PDO::FETCH_ASSOC);

if (!$room || $room['status'] !== 'active') {
    echo json_encode([
        'success' => false
    ]);
    exit;
}

if ($isGuest) {
    $participantGet = $pdo->prepare(
        'select id, score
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
    echo json_encode([
        'success' => false
    ]);
    exit;
}

$questionGet = $pdo->prepare(
    'select id, question_type, time_limit_seconds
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

if (!$currentQuestion) {
    echo json_encode([
        'success' => false
    ]);
    exit;
}

$isAutoSubmitOnClose = ($_POST['auto_submit_on_close'] ?? '') === '1';
$questionEndTimestamp = !empty($room['question_ends_at']) ? strtotime($room['question_ends_at']) : null;

if ($questionEndTimestamp !== null && time() >= $questionEndTimestamp) {
    $secondsAfterEnd = time() - $questionEndTimestamp;

    if (!$isAutoSubmitOnClose || $secondsAfterEnd > 5) {
        echo json_encode([
            'success' => false,
            'message' => 'Время вышло'
        ]);

        exit;
    }
}

$answerStartAt = strtotime($room['question_ends_at']) - (int) $currentQuestion['time_limit_seconds'];

if (!empty($room['question_ends_at']) && time() < $answerStartAt) {

    echo json_encode([
        'success' => false,
        'message' => 'Ответы ещё закрыты'
    ]);

    exit;
}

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

if ((int)$answerCheck->fetchColumn() > 0) {

    echo json_encode([
        'success' => false
    ]);

    exit;
}

$selectedOptions = $_POST['selected_options'] ?? [];

if (!is_array($selectedOptions)) {
    $selectedOptions = [$selectedOptions];
}

$selectedOptions = array_map('intval', $selectedOptions);

$selectedOptions = array_values(array_unique(array_filter($selectedOptions, function ($optionId) {
    return $optionId > 0;
})));

if (!$selectedOptions) {

    echo json_encode([
        'success' => false,
        'message' => 'Ответ не выбран'
    ]);

    exit;
}

if ($currentQuestion['question_type'] !== 'multiple' && count($selectedOptions) > 1) {

    echo json_encode([
        'success' => false,
        'message' => 'Для этого вопроса можно выбрать только один вариант'
    ]);

    exit;
}

$placeholders = implode(',', array_fill(0, count($selectedOptions), '?'));

$validOptionsGet = $pdo->prepare(
    'select id
    from answer_options
    where question_id = ?
    and id in (' . $placeholders . ')'
);

$validOptionsGet->execute(array_merge(
    [(int) $currentQuestion['id']],
    $selectedOptions
));

$validOptionIds = array_map(
    'intval',
    $validOptionsGet->fetchAll(PDO::FETCH_COLUMN)
);

sort($selectedOptions);
sort($validOptionIds);

if ($selectedOptions !== $validOptionIds) {

    echo json_encode([
        'success' => false,
        'message' => 'Некорректный вариант ответа'
    ]);

    exit;
}

$pdo->beginTransaction();

try {

    $insertAnswer = $pdo->prepare(
        'insert into user_answers
        (participant_id, question_id, option_id)
        values
        (:participant_id, :question_id, :option_id)'
    );

    foreach ($selectedOptions as $optionId) {

        $insertAnswer->execute([
            ':participant_id' => $participant['id'],
            ':question_id' => $currentQuestion['id'],
            ':option_id' => $optionId
        ]);

    }

    $getCorrectOptions = $pdo->prepare(
        'select id
        from answer_options
        where question_id = :question_id
        and is_correct = 1
        order by id'
    );

    $getCorrectOptions->execute([
        ':question_id' => $currentQuestion['id']
    ]);

    $correctOptions = array_map(
        'intval',
        $getCorrectOptions->fetchAll(PDO::FETCH_COLUMN)
    );

    sort($selectedOptions);
    sort($correctOptions);

    $isCorrect = ($selectedOptions === $correctOptions);


    $pointsEarned = 0.0;

    if ($isCorrect) {
        $timeLimit = max(1, (int) $currentQuestion['time_limit_seconds']);

        $questionEndTimestamp = !empty($room['question_ends_at']) ? strtotime($room['question_ends_at']) : time();

        $answerStartTimestamp = $questionEndTimestamp - $timeLimit;

        $answerTimestamp = time();

        $secondsUsed = $answerTimestamp - $answerStartTimestamp;

        if ($secondsUsed < 0) {
            $secondsUsed = 0;
        }

        if ($secondsUsed > $timeLimit) {
            $secondsUsed = $timeLimit;
        }

        $remainingRatio = ($timeLimit - $secondsUsed) / $timeLimit;

        if ($remainingRatio < 0) {
            $remainingRatio = 0;
        }
        
        if ($remainingRatio > 1) {
            $remainingRatio = 1;
        }
        
        $curvePower = 4;
        
        $speedBonus = log(1 + $curvePower * $remainingRatio) / log(1 + $curvePower);
        
        if ($speedBonus < 0) {
            $speedBonus = 0;
        }
        
        if ($speedBonus > 1) {
            $speedBonus = 1;
        }
        
        $pointsEarned = round(1 + $speedBonus, 3);
    }
    if ($pointsEarned > 0) {
        $scoreUpdate = $pdo->prepare(
            'update room_participants
            set score = score + :points
            where id = :participant_id'
        );

        $scoreUpdate->execute([
            ':points' => $pointsEarned,
            ':participant_id' => $participant['id']
        ]);
    }

    $pdo->commit();

    $response = [
        'success' => true,
        'reveal' => false,
        'answer_reveal_mode' => $room['answer_reveal_mode'] ?? 'end',
        'points_earned' => $pointsEarned
    ];

    echo json_encode($response);

} catch (Throwable $e) {

    $pdo->rollBack();

    echo json_encode([
        'success' => false
    ]);

}