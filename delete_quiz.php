<?php

session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role_name'] ?? '') !== 'ringmaster') {
    exit('Доступ запрещён.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_quizzes.php');
    exit;
}

$quizId = (int) ($_POST['quiz_id'] ?? 0);

if ($quizId <= 0) {
    exit('Квиз не указан.');
}

$quizGet = $pdo->prepare(
    'select id, title
    from quizzes
    where id = :quiz_id
    and creator_id = :creator_id
    limit 1'
);

$quizGet->execute([
    ':quiz_id' => $quizId,
    ':creator_id' => $_SESSION['user_id']
]);

$quiz = $quizGet->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    exit('Квиз не найден или у вас нет доступа.');
}

$activeRoomsGet = $pdo->prepare(
    'select count(*)
    from rooms
    where quiz_id = :quiz_id
    and status in ("waiting", "active")'
);

$activeRoomsGet->execute([
    ':quiz_id' => $quizId
]);

$activeRoomsCount = (int) $activeRoomsGet->fetchColumn();

if ($activeRoomsCount > 0) {
    $_SESSION['success_message'] = 'Нельзя удалить квиз, пока есть комната в ожидании или активная игра.';
    header('Location: my_quizzes.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $deleteAnswersByQuestions = $pdo->prepare(
        'delete user_answers
        from user_answers
        join questions on user_answers.question_id = questions.id
        where questions.quiz_id = :quiz_id'
    );

    $deleteAnswersByQuestions->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteAnswersByParticipants = $pdo->prepare(
        'delete user_answers
        from user_answers
        join room_participants on user_answers.participant_id = room_participants.id
        join rooms on room_participants.room_id = rooms.id
        where rooms.quiz_id = :quiz_id'
    );

    $deleteAnswersByParticipants->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteOptions = $pdo->prepare(
        'delete answer_options
        from answer_options
        join questions on answer_options.question_id = questions.id
        where questions.quiz_id = :quiz_id'
    );

    $deleteOptions->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteParticipants = $pdo->prepare(
        'delete room_participants
        from room_participants
        join rooms on room_participants.room_id = rooms.id
        where rooms.quiz_id = :quiz_id'
    );

    $deleteParticipants->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteRooms = $pdo->prepare(
        'delete from rooms
        where quiz_id = :quiz_id'
    );

    $deleteRooms->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteQuestions = $pdo->prepare(
        'delete from questions
        where quiz_id = :quiz_id'
    );

    $deleteQuestions->execute([
        ':quiz_id' => $quizId
    ]);

    $deleteQuiz = $pdo->prepare(
        'delete from quizzes
        where id = :quiz_id
        and creator_id = :creator_id'
    );

    $deleteQuiz->execute([
        ':quiz_id' => $quizId,
        ':creator_id' => $_SESSION['user_id']
    ]);

    $pdo->commit();

    $_SESSION['success_message'] = 'Квиз удалён.';
    header('Location: my_quizzes.php');
    exit;

} catch (Throwable $e) {
    $pdo->rollBack();

    exit('Ошибка при удалении квиза.');
}