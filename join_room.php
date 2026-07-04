<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

function redirectJoinError(string $message): void
{
    $_SESSION['join_error'] = $message;

    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

unset($_SESSION['is_guest']);
unset($_SESSION['guest_participant_id']);
unset($_SESSION['guest_room_id']);
unset($_SESSION['guest_name']);

$roomCode = strtoupper(trim($_POST['room_code'] ?? ''));

if ($roomCode === '') {
    redirectJoinError('Введите код комнаты.');
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.quiz_id, rooms.status, quizzes.creator_id
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.room_code = :room_code
    limit 1'
);

$roomGet->execute([
    ':room_code' => $roomCode
]);

$room = $roomGet->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    redirectJoinError('Комната с таким кодом не найдена');
}

if ($room['status'] === 'finished') {
    redirectJoinError('Этот квиз уже завершён');
}

if ((int) $room['creator_id'] === (int) $_SESSION['user_id']) {
    redirectJoinError('Организатор не может участвовать в своём квизе.');
}

$participantGet = $pdo->prepare(
    'select id
    from room_participants
    where room_id = :room_id
    and user_id = :user_id
    limit 1'
);

$participantGet->execute([
    ':room_id' => $room['id'],
    ':user_id' => $_SESSION['user_id']
]);

$participant = $participantGet->fetch(PDO::FETCH_ASSOC);

if (!$participant) {
    $participantAdd = $pdo->prepare(
        'insert into room_participants (room_id, user_id)
        values (:room_id, :user_id)'
    );

    $participantAdd->execute([
        ':room_id' => $room['id'],
        ':user_id' => $_SESSION['user_id']
    ]);

    $ch = curl_init('http://localhost:3001/participantJoined');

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

header('Location: play_quiz.php?room=' . (int) $room['id']);
exit;