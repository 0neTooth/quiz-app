<?php 

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role_name'] !== 'ringmaster') {
    exit('Создавать квизы может только организатор');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_quizzes.php');
    exit;
}

$quizId = (int) ($_POST['quiz_id'] ?? 0);

if ($quizId <= 0) {
    exit('Не указан квиз.');
}

$quizCheck = $pdo->prepare(
    'select id, title
    from quizzes
    where id = :quizId
    and creator_id = :creator_id
    limit 1'
);

$quizCheck->execute(
    [
        ':quizId' => $quizId,
        ':creator_id' => $_SESSION['user_id']
    ]
);

$quiz = $quizCheck->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    exit('Квиз не найден или у вас нет доступа.');
}

$questionCheck = $pdo->prepare(
    'select count(*)
    from questions
    where quiz_id = :quiz_id'
);

$questionCheck->execute([
    ':quiz_id' => $quizId
]);

$questionsCount = (int) $questionCheck->fetchColumn();

if ($questionsCount === 0) {
    exit('Нельзя запустить квиз без вопросов.');
}

function generateRoomCode(): string
{
    $symbols = 'QWERTYUIOPASDFGHJKLZXCVBNM1234567890';

    $code = '';

    for ($i = 0; $i < 6; $i++)
    {
        $code .= $symbols[random_int(0, strlen($symbols) - 1)];
    }

    return $code;
}

do 
{
    $roomCode = generateRoomCode();

    $RoomCheck = $pdo->prepare(
        'select id
        from rooms
        where room_code = :room_code
        limit 1'
    );

    $RoomCheck->execute(
        [
            ':room_code' => $roomCode
        ]
    );

    $roomExists = $RoomCheck->fetch(PDO::FETCH_ASSOC);

} while ($roomExists);

$createRoom = $pdo->prepare(
    'insert into rooms (quiz_id, room_code, status)
    values (:quiz_id, :room_code, :status)'
);

$createRoom->execute(
    [
       ':quiz_id' => $quizId,
       ':room_code' => $roomCode,
       ':status' => 'waiting'
    ]
);

$roomId = (int) $pdo->lastInsertId();

header('Location: room.php?id=' . $roomId);
exit;
?>