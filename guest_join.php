<?php

session_start();

require_once __DIR__ . '/config/db.php';

function redirectGuestJoinError(string $message): void
{
    $_SESSION['guest_join_error'] = $message;

    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$roomCode = strtoupper(trim($_POST['room_code'] ?? ''));

if ($roomCode === '') {
    redirectGuestJoinError('Введите код комнаты.');
}

$roomGet = $pdo->prepare(
    'select rooms.id, rooms.status, quizzes.creator_id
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
    redirectGuestJoinError('Комната не найдена.');
}

if ($room['status'] === 'finished') {
    redirectGuestJoinError('Этот квиз уже завершён.');
}

if (
    isset($_SESSION['user_id'])
    && (int) $room['creator_id'] === (int) $_SESSION['user_id']
) {
    redirectGuestJoinError('Организатор не может участвовать в своём квизе.');
}

$existingGuestParticipantId = (int) ($_SESSION['guest_participant_id'] ?? 0);
$existingGuestRoomId = (int) ($_SESSION['guest_room_id'] ?? 0);

if ($existingGuestParticipantId > 0 && $existingGuestRoomId === (int) $room['id']) {
    $existingGuestGet = $pdo->prepare(
        'select id, guest_name
         from room_participants
         where id = :participant_id
         and room_id = :room_id
         and user_id is null
         limit 1'
    );

    $existingGuestGet->execute([
        ':participant_id' => $existingGuestParticipantId,
        ':room_id' => $room['id']
    ]);

    $existingGuest = $existingGuestGet->fetch(PDO::FETCH_ASSOC);

    if ($existingGuest) {
        $_SESSION['is_guest'] = 1;
        $_SESSION['guest_participant_id'] = (int) $existingGuest['id'];
        $_SESSION['guest_room_id'] = (int) $room['id'];
        $_SESSION['guest_name'] = $existingGuest['guest_name'];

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

        header('Location: play_quiz.php?room=' . (int) $room['id']);
        exit;
    }
}

unset($_SESSION['user_id']);
unset($_SESSION['username']);
unset($_SESSION['role_id']);
unset($_SESSION['role_name']);

$guestName = 'Гость' . random_int(1000, 9999);

$participantAdd = $pdo->prepare(
    'insert into room_participants (room_id, user_id, guest_name, score)
    values (:room_id, null, :guest_name, 0)'
);

$participantAdd->execute([
    ':room_id' => $room['id'],
    ':guest_name' => $guestName
]);

$participantId = (int) $pdo->lastInsertId();

$_SESSION['is_guest'] = 1;
$_SESSION['guest_participant_id'] = $participantId;
$_SESSION['guest_room_id'] = (int) $room['id'];
$_SESSION['guest_name'] = $guestName;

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

header('Location: play_quiz.php?room=' . (int) $room['id']);
exit;