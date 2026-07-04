<?php

session_start();

require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json');

$isGuest =
    !isset($_SESSION['user_id'])
    && !empty($_SESSION['is_guest'])
    && !empty($_SESSION['guest_participant_id']);

if (!isset($_SESSION['user_id']) && !$isGuest) {
    echo json_encode(['success' => false]);
    exit;
}

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    echo json_encode(['success' => false]);
    exit;
}

if ($isGuest) {
    $participantGet = $pdo->prepare(
        'select room_participants.id as participant_id, rooms.id as room_id, rooms.status, rooms.quiz_id, rooms.current_question_order, rooms.question_ends_at, rooms.answer_reveal_mode
        from room_participants
        join rooms on room_participants.room_id = rooms.id
        where room_participants.id = :participant_id
        and room_participants.room_id = :room_id
        and room_participants.user_id is null
        limit 1'
    );

    $participantGet->execute([
        ':participant_id' => $_SESSION['guest_participant_id'],
        ':room_id' => $roomId
    ]);
} else {
    $participantGet = $pdo->prepare(
        'select room_participants.id as participant_id, rooms.id as room_id, rooms.status, rooms.quiz_id, rooms.current_question_order, rooms.question_ends_at, rooms.answer_reveal_mode
        from room_participants
        join rooms on room_participants.room_id = rooms.id
        where room_participants.room_id = :room_id
        and room_participants.user_id = :user_id
        limit 1'
    );

    $participantGet->execute([
        ':room_id' => $roomId,
        ':user_id' => $_SESSION['user_id']
    ]);
}

$data = $participantGet->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    echo json_encode(['success' => false]);
    exit;
}

if (($data['answer_reveal_mode'] ?? 'end') !== 'instant') {
    echo json_encode([
        'success' => true,
        'reveal' => false
    ]);
    exit;
}

if (!empty($data['question_ends_at']) && strtotime($data['question_ends_at']) > time()) {
    echo json_encode([
        'success' => true,
        'reveal' => false,
        'message' => 'question still active'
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
    ':quiz_id' => $data['quiz_id'],
    ':question_order' => $data['current_question_order']
]);

$questionId = (int) $questionGet->fetchColumn();

if ($questionId <= 0) {
    echo json_encode(['success' => false]);
    exit;
}

$correctGet = $pdo->prepare(
    'select id
    from answer_options
    where question_id = :question_id
    and is_correct = 1
    order by id'
);

$correctGet->execute([
    ':question_id' => $questionId
]);

$correctOptionIds = array_map(
    'intval',
    $correctGet->fetchAll(PDO::FETCH_COLUMN)
);

$userAnswersGet = $pdo->prepare(
    'select option_id
    from user_answers
    where participant_id = :participant_id
    and question_id = :question_id
    order by option_id'
);

$userAnswersGet->execute([
    ':participant_id' => $data['participant_id'],
    ':question_id' => $questionId
]);

$selectedOptionIds = array_map(
    'intval',
    $userAnswersGet->fetchAll(PDO::FETCH_COLUMN)
);

$selectedSorted = $selectedOptionIds;
$correctSorted = $correctOptionIds;

sort($selectedSorted);
sort($correctSorted);

echo json_encode([
    'success' => true,
    'reveal' => true,
    'is_correct' => $selectedSorted === $correctSorted,
    'selected_option_ids' => $selectedOptionIds,
    'correct_option_ids' => $correctOptionIds
]);