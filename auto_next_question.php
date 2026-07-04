<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json');

function jsonResponse(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function notifyNode(string $endpoint, array $payload): void
{
    $ch = curl_init('http://localhost:3001/' . $endpoint);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);

    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));

    curl_exec($ch);
    curl_close($ch);
}

function getOrderedQuestionsForRoom(PDO $pdo, array $room): array
{
    $questionsGet = $pdo->prepare(
        'select id, question_text, question_type, question_order, time_limit_seconds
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

$roomCode = strtoupper(trim($_GET['room_code'] ?? ''));

if ($roomCode === '') {
    jsonResponse([
        'success' => false,
        'error' => 'room code is required'
    ]);
}

$force = ($_GET['force'] ?? '') === '1';

$roomGet = $pdo->prepare(
    'select rooms.id,
    rooms.room_code,
    rooms.quiz_id,
    rooms.status,
    rooms.current_question_order,
    rooms.current_question_index,
    rooms.question_ends_at,
    rooms.question_sequence,
    rooms.play_mode
    from rooms
    where rooms.room_code = :room_code
    limit 1'
);

$roomGet->execute([
    ':room_code' => $roomCode
]);

$room = $roomGet->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    jsonResponse([
        'success' => false,
        'error' => 'room not found'
    ]);
}

if ($room['status'] !== 'active') {
    jsonResponse([
        'success' => false,
        'error' => 'room is not active'
    ]);
}

$orderedQuestions = getOrderedQuestionsForRoom($pdo, $room);

if (!$orderedQuestions) {
    jsonResponse([
        'success' => false,
        'error' => 'no questions'
    ]);
}

$currentQuestionIndex = null;

if ($room['current_question_index'] !== null) {
    $currentQuestionIndex = (int) $room['current_question_index'];
} else {
    foreach ($orderedQuestions as $index => $question) {
        if ((int) $question['question_order'] === (int) $room['current_question_order']) {
            $currentQuestionIndex = (int) $index;
            break;
        }
    }
}

if ($currentQuestionIndex === null || !isset($orderedQuestions[$currentQuestionIndex])) {
    jsonResponse([
        'success' => false,
        'error' => 'current question not found'
    ]);
}

$currentQuestion = $orderedQuestions[$currentQuestionIndex];

$timeNotFinished = !empty($room['question_ends_at'])
    && strtotime($room['question_ends_at']) > time();

if ($timeNotFinished) {

    if (!$force) {
        jsonResponse([
            'success' => false,
            'error' => 'not finished'
        ]);
    }

    $totalGet = $pdo->prepare(
        'select count(*)
        from room_participants
        where room_id = :room_id'
    );

    $totalGet->execute([
        ':room_id' => $room['id']
    ]);

    $total = (int) $totalGet->fetchColumn();

    $answeredGet = $pdo->prepare(
        'select count(distinct user_answers.participant_id)
        from user_answers
        join room_participants on user_answers.participant_id = room_participants.id
        where room_participants.room_id = :room_id
        and user_answers.question_id = :question_id'
    );

    $answeredGet->execute([
        ':room_id' => $room['id'],
        ':question_id' => $currentQuestion['id']
    ]);

    $answered = (int) $answeredGet->fetchColumn();

    if ($total <= 0 || $answered < $total) {
        jsonResponse([
            'success' => false,
            'error' => 'not all answered',
            'total' => $total,
            'answered' => $answered
        ]);
    }
}

$nextQuestionIndex = $currentQuestionIndex + 1;

if (!isset($orderedQuestions[$nextQuestionIndex])) {

    $finishRoom = $pdo->prepare(
        'update rooms
        set status = "finished",
        finished_at = now(),
        question_ends_at = now()
        where id = :room_id
        and status = "active"'
    );

    $finishRoom->execute([
        ':room_id' => $room['id']
    ]);

    notifyNode('quizFinished', [
        'room' => $room['room_code']
    ]);

    jsonResponse([
        'success' => true,
        'finished' => true,
        'room' => $room['room_code']
    ]);
}

$nextQuestion = $orderedQuestions[$nextQuestionIndex];

$nextQuestionOrder = (int) $nextQuestion['question_order'];
$nextQuestionTimeLimit = max(1, (int) $nextQuestion['time_limit_seconds']);

$updateRoom = $pdo->prepare(
    'update rooms
    set current_question_order = :question_order,
    current_question_index = :question_index,
    question_started_at = now(),
    question_ends_at = DATE_ADD(now(), INTERVAL ' . ($nextQuestionTimeLimit + 5) . ' SECOND)
    where id = :room_id
    and status = "active"
    and current_question_order = :current_question_order'
);

$updateRoom->execute([
    ':question_order' => $nextQuestionOrder,
    ':question_index' => $nextQuestionIndex,
    ':room_id' => $room['id'],
    ':current_question_order' => $room['current_question_order']
]);

if ($updateRoom->rowCount() === 0) {
    jsonResponse([
        'success' => false,
        'error' => 'question was already changed'
    ]);
}

notifyNode('questionChanged', [
    'room' => $room['room_code'],
    'questionOrder' => $nextQuestionOrder,
    'questionIndex' => $nextQuestionIndex
]);

jsonResponse([
    'success' => true,
    'finished' => false,
    'next_question_order' => $nextQuestionOrder,
    'next_question_index' => $nextQuestionIndex,
    'time_limit' => $nextQuestionTimeLimit,
    'room' => $room['room_code']
]);