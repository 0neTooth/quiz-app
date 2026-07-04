<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role_name'] !== 'ringmaster') {
    exit('Доступ запрещён');
}

$roomId = (int) ($_POST['room_id'] ?? 0);

$playMode = $_POST['play_mode'] ?? 'manual';

if (!in_array($playMode, ['manual', 'auto'], true)) {
    $playMode = 'manual';
}

$answerRevealMode = $_POST['answer_reveal_mode'] ?? 'end';

if (!in_array($answerRevealMode, ['instant', 'end'], true)) {
    $answerRevealMode = 'end';
}

$shuffleQuestions = ($_POST['shuffle_questions'] ?? '1') === '1' ? 1 : 0;

if ($roomId <= 0) {
    exit('Неверный код комнаты');
}

$getRoom = $pdo->prepare(
    'select rooms.id, rooms.room_code, rooms.quiz_id
    from rooms
    join quizzes on rooms.quiz_id = quizzes.id
    where rooms.id = :room_id
    and quizzes.creator_id = :creator_id
    and rooms.status = "waiting"
    limit 1'
);

$getRoom->execute([
    ':room_id' => $roomId,
    ':creator_id' => $_SESSION['user_id']
]);

$room = $getRoom->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    exit('Комната не найдена, уже запущена или у вас нет доступа.');
}

$getQuestions = $pdo->prepare(
    'select question_order, time_limit_seconds
    from questions
    where quiz_id = :quiz_id
    order by question_order'
);

$getQuestions->execute([
    ':quiz_id' => $room['quiz_id']
]);

$questions = $getQuestions->fetchAll(PDO::FETCH_ASSOC);

if (!$questions) {
    exit('В этом квизе нет вопросов.');
}

if ($shuffleQuestions === 1) {
    shuffle($questions);
}

$questionSequence = array_map(function ($question) {
    return (int) $question['question_order'];
}, $questions);

$firstQuestion = $questions[0];
$firstQuestionOrder = (int) $firstQuestion['question_order'];
$firstQuestionTimeLimit = max(1, (int) $firstQuestion['time_limit_seconds']);

$startRoom = $pdo->prepare(
    'update rooms
    join quizzes on rooms.quiz_id = quizzes.id
    set rooms.status = "active",
    rooms.started_at = now(),
    rooms.question_started_at = now(),
    rooms.current_question_order = :question_order,
    rooms.current_question_index = 0,
    rooms.question_ends_at = DATE_ADD(now(), INTERVAL ' . ($firstQuestionTimeLimit + 5) . ' SECOND),
    rooms.play_mode = :play_mode,
    rooms.answer_reveal_mode = :answer_reveal_mode,
    rooms.shuffle_questions = :shuffle_questions,
    rooms.question_sequence = :question_sequence
    where rooms.id = :room_id
    and quizzes.creator_id = :creator_id
    and rooms.status = "waiting"'
);

$startRoom->execute([
    ':question_order' => $firstQuestionOrder,
    ':play_mode' => $playMode,
    ':answer_reveal_mode' => $answerRevealMode,
    ':shuffle_questions' => $shuffleQuestions,
    ':question_sequence' => json_encode($questionSequence, JSON_UNESCAPED_UNICODE),
    ':room_id' => $roomId,
    ':creator_id' => $_SESSION['user_id']
]);

if ($startRoom->rowCount() === 0) {
    exit('Квиз уже был запущен или комната недоступна.');
}

$ch = curl_init('http://localhost:3001/quizStarted');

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

header('Location: host_quiz.php?room_id=' . $roomId);
exit;