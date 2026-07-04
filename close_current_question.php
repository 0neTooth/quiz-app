<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false]);
    exit;
}

$roomId = (int) ($_POST['room_id'] ?? 0);

if ($roomId <= 0) {
    echo json_encode(['success' => false]);
    exit;
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.status, quizzes.creator_id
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
    echo json_encode(['success' => false]);
    exit;
}

if ((int) $room['creator_id'] !== (int) $_SESSION['user_id']) {
    echo json_encode(['success' => false]);
    exit;
}

$closeQuestion = $pdo->prepare(
    'update rooms
    set question_ends_at = now()
    where id = :room_id
    and status = "active"'
);

$closeQuestion->execute([
    ':room_id' => $roomId
]);

$ch = curl_init('http://localhost:3001/questionClosed');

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

echo json_encode([
    'success' => true
]);