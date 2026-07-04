<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json; charset=utf-8');

function jsonResponse(array $data): void
{
    echo json_encode($data);
    exit;
}

function notifyNodeQuestionClosed(string $roomCode): void
{
    $ch = curl_init('http://localhost:3001/questionClosed');

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);

    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'room' => $roomCode
    ]));

    curl_exec($ch);
    curl_close($ch);
}

$isGuest =
    !isset($_SESSION['user_id'])
    && !empty($_SESSION['is_guest'])
    && !empty($_SESSION['guest_participant_id']);

if (!isset($_SESSION['user_id']) && !$isGuest) {
    jsonResponse([
        'success' => false,
        'message' => 'Нет доступа.'
    ]);
}

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    jsonResponse([
        'success' => false,
        'message' => 'Комната не указана.'
    ]);
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.status, rooms.play_mode, rooms.quiz_id, rooms.current_question_order, rooms.question_ends_at
    from rooms
    where rooms.id = :room_id
    limit 1'
);

$roomGet->execute([
    ':room_id' => $roomId
]);

$room = $roomGet->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    jsonResponse([
        'success' => false,
        'message' => 'Комната не найдена.'
    ]);
}

if ($isGuest) {
    $participantGet = $pdo->prepare(
        'select id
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
        'select id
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
    jsonResponse([
        'success' => false,
        'message' => 'Вы не подключены к этой комнате.'
    ]);
}

if ($room['status'] !== 'active') {
    jsonResponse([
        'success' => true,
        'active' => false
    ]);
}

$questionGet = $pdo->prepare(
    'select id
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
    jsonResponse([
        'success' => true,
        'active' => true,
        'all_answered' => false,
        'total' => 0,
        'answered' => 0,
        'remaining' => 0
    ]);
}

$totalGet = $pdo->prepare(
    'select count(*)
    from room_participants
    where room_id = :room_id'
);

$totalGet->execute([
    ':room_id' => $roomId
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
    ':room_id' => $roomId,
    ':question_id' => $currentQuestion['id']
]);

$answered = (int) $answeredGet->fetchColumn();
$remaining = max(0, $total - $answered);
$allAnswered = $total > 0 && $answered >= $total;
$closedNow = false;

if ($allAnswered && $room['play_mode'] === 'auto') {
    $closeQuestion = $pdo->prepare(
        'update rooms
        set question_ends_at = now()
        where id = :room_id
        and status = "active"
        and play_mode = "auto"
        and (question_ends_at is null or question_ends_at > now()
        )'
    );

    $closeQuestion->execute([
        ':room_id' => $roomId
    ]);

    if ($closeQuestion->rowCount() > 0) {
        $closedNow = true;
        notifyNodeQuestionClosed($room['room_code']);
    }
}

jsonResponse([
    'success' => true,
    'active' => true,
    'total' => $total,
    'answered' => $answered,
    'remaining' => $remaining,
    'all_answered' => $allAnswered,
    'closed_now' => $closedNow
]);