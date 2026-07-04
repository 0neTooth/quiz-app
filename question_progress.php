<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'error' => 'not authorized'
    ]);
    exit;
}

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    echo json_encode([
        'success' => false,
        'error' => 'bad room'
    ]);
    exit;
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.quiz_id, rooms.status, rooms.current_question_order, quizzes.creator_id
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
    echo json_encode([
        'success' => false,
        'error' => 'room not found'
    ]);
    exit;
}

if ((int) $room['creator_id'] !== (int) $_SESSION['user_id']) {
    echo json_encode([
        'success' => false,
        'error' => 'access denied'
    ]);
    exit;
}

if ($room['status'] !== 'active') {
    echo json_encode([
        'success' => true,
        'active' => false,
        'total' => 0,
        'answered' => 0,
        'remaining' => 0,
        'all_answered' => false
    ]);
    exit;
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

$questionId = (int) $questionGet->fetchColumn();

if ($questionId <= 0) {
    echo json_encode([
        'success' => false,
        'error' => 'question not found'
    ]);
    exit;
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
    ':question_id' => $questionId
]);

$answered = (int) $answeredGet->fetchColumn();

$remaining = max(0, $total - $answered);

echo json_encode([
    'success' => true,
    'active' => true,
    'total' => $total,
    'answered' => $answered,
    'remaining' => $remaining,
    'all_answered' => $total > 0 && $answered >= $total
]);