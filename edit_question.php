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

function getQuestionImageUploadInfo(array $file): ?array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Не удалось загрузить изображение.');
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Максимальный размер изображения — 5 МБ.');
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedTypes[$mimeType])) {
        throw new RuntimeException('Можно загрузить только JPG, PNG или WEBP.');
    }

    return [
        'extension' => $allowedTypes[$mimeType]
    ];
}

function storeQuestionImage(array $file, int $questionId, string $extension): string
{
    $uploadDir = __DIR__ . '/uploads/questions';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'question_' . $questionId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $targetPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new RuntimeException('Не удалось сохранить изображение.');
    }

    return 'uploads/questions/' . $fileName;
}

function deleteQuestionImageFile(?string $imagePath): void
{
    if (!$imagePath) {
        return;
    }

    $uploadsRoot = realpath(__DIR__ . '/uploads/questions');
    $filePath = realpath(__DIR__ . '/' . ltrim($imagePath, '/'));

    if ($uploadsRoot && $filePath && strpos($filePath, $uploadsRoot) === 0 && is_file($filePath)) {
        unlink($filePath);
    }
}

$questionId = (int) ($_GET['id'] ?? $_POST['question_id'] ?? 0);
$quizId = (int) ($_GET['quiz_id'] ?? $_POST['quiz_id'] ?? 0);

$isNewQuestion = $questionId <= 0;

if ($isNewQuestion && $quizId <= 0) {
    exit('Квиз не указан.');
}

if (!$isNewQuestion) {
    $questionGet = $pdo->prepare(
        'select questions.id,
        questions.quiz_id,
        questions.question_text,
        questions.image_path,
        questions.question_type,
        questions.question_order,
        questions.time_limit_seconds,
        quizzes.title as quiz_title,
        quizzes.creator_id
        from questions
        join quizzes on questions.quiz_id = quizzes.id
        where questions.id = :question_id
        and quizzes.creator_id = :creator_id
        limit 1'
    );

    $questionGet->execute([
        ':question_id' => $questionId,
        ':creator_id' => $_SESSION['user_id']
    ]);

    $question = $questionGet->fetch(PDO::FETCH_ASSOC);

    if (!$question) {
        exit('Вопрос не найден или у вас нет доступа.');
    }

    $quizId = (int) $question['quiz_id'];
} else {
    $quizGet = $pdo->prepare(
        'select id,
        title,
        creator_id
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

    $question = [
        'id' => 0,
        'quiz_id' => $quizId,
        'question_text' => '',
        'image_path' => null,
        'question_type' => 'single',
        'question_order' => 0,
        'time_limit_seconds' => 20,
        'quiz_title' => $quiz['title'],
        'creator_id' => $_SESSION['user_id']
    ];
}

$activeRoomsGet = $pdo->prepare(
    'select count(*)
    from rooms
    where quiz_id = :quiz_id
    and status = "active"'
);

$activeRoomsGet->execute([
    ':quiz_id' => $quizId
]);

$hasActiveRoom = (int) $activeRoomsGet->fetchColumn() > 0;

if (!$isNewQuestion) {
    $optionsGet = $pdo->prepare(
        'select id,
        option_text,
        is_correct,
        option_order
        from answer_options
        where question_id = :question_id
        order by option_order'
    );

    $optionsGet->execute([
        ':question_id' => $questionId
    ]);

    $options = $optionsGet->fetchAll(PDO::FETCH_ASSOC);
} else {
    $options = [
        [
            'id' => 0,
            'option_text' => '',
            'is_correct' => 1,
            'option_order' => 1
        ],
        [
            'id' => 0,
            'option_text' => '',
            'is_correct' => 0,
            'option_order' => 2
        ]
    ];
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($hasActiveRoom) {
        $error = 'Нельзя редактировать вопрос, пока по этому квизу идёт активная игра.';
    }

    $questionText = trim($_POST['question_text'] ?? '');
    $timeLimit = (int) ($_POST['time_limit'] ?? 20);
    $questionType = $_POST['question_type'] ?? 'single';

    $removeQuestionImage = ($_POST['remove_question_image'] ?? '') === '1';
    $newQuestionImageUpload = null;
    
    if ($error === '') {
        try {
            $newQuestionImageUpload = getQuestionImageUploadInfo($_FILES['question_image'] ?? []);
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
    
    if (!in_array($questionType, ['single', 'multiple'], true)) {
        $questionType = 'single';
    }

    $hasQuestionImageAfterSave = (
        $newQuestionImageUpload !== null
        || (!$removeQuestionImage && !empty($question['image_path']))
    );
    
    if ($error === '' && $questionText === '' && !$hasQuestionImageAfterSave) {
        $error = 'Введите текст вопроса или добавьте изображение';
    }
    
    if ($error === '' && mb_strlen($questionText, 'UTF-8') > 500) {
        $error = 'Текст вопроса не должен быть длиннее 500 символов.';
    }

    if ($error === '' && ($timeLimit < 5 || $timeLimit > 300)) {
        $error = 'Время на вопрос должно быть от 5 до 300 секунд';
    }

    $optionIds = $_POST['option_ids'] ?? [];
    $optionTexts = $_POST['options'] ?? [];

    if (!is_array($optionIds)) {
        $optionIds = [];
    }

    if (!is_array($optionTexts)) {
        $optionTexts = [];
    }

    if ($questionType === 'single') {
        $correctOptions = [
            (int) ($_POST['correct_option'] ?? -1)
        ];
    } else {
        $correctOptions = $_POST['correct_options'] ?? [];

        if (!is_array($correctOptions)) {
            $correctOptions = [];
        }

        $correctOptions = array_map('intval', $correctOptions);
    }

    $submittedOptions = [];

    foreach ($optionTexts as $index => $optionText) {
        $optionText = trim((string) $optionText);
    
        if ($optionText === '') {
            continue;
        }
    
        if (mb_strlen($optionText, 'UTF-8') > 180) {
            $error = 'Вариант ответа не должен быть длиннее 180 символов.';
            break;
        }
    
        $submittedOptions[$index] = [
            'id' => (int) ($optionIds[$index] ?? 0),
            'text' => $optionText
        ];
    }

    if ($error === '' && count($submittedOptions) < 2) {
        $error = 'Добавьте минимум два варианта ответа.';
    }

    if ($error === '' && count($correctOptions) === 0) {
        $error = 'Выберите хотя бы один правильный вариант.';
    }

    foreach ($correctOptions as $correctOptionIndex) {
        if (!array_key_exists($correctOptionIndex, $submittedOptions)) {
            $error = 'Выбран некорректный правильный вариант.';
            break;
        }
    }

    if ($error === '' && $questionType === 'single' && count($correctOptions) !== 1) {
        $error = 'Для вопроса с одним выбором нужно выбрать ровно один правильный вариант.';
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();

            if ($isNewQuestion) {
                $maxOrderGet = $pdo->prepare(
                    'select coalesce(max(question_order), 0)
                    from questions
                    where quiz_id = :quiz_id'
                );

                $maxOrderGet->execute([
                    ':quiz_id' => $quizId
                ]);

                $nextQuestionOrder = (int) $maxOrderGet->fetchColumn() + 1;

                $questionInsert = $pdo->prepare(
                    'insert into questions (quiz_id, question_text, question_type, question_order, time_limit_seconds)
                    values (:quiz_id, :question_text, :question_type, :question_order, :time_limit)'
                );

                $questionInsert->execute([
                    ':quiz_id' => $quizId,
                    ':question_text' => $questionText,
                    ':question_type' => $questionType,
                    ':question_order' => $nextQuestionOrder,
                    ':time_limit' => $timeLimit
                ]);

                $questionId = (int) $pdo->lastInsertId();
                $question['id'] = $questionId;
                $question['question_order'] = $nextQuestionOrder;
            } else {
                $questionUpdate = $pdo->prepare(
                    'update questions
                    set question_text = :question_text,
                    question_type = :question_type,
                    time_limit_seconds = :time_limit
                    where id = :question_id
                    and quiz_id = :quiz_id'
                );

                $questionUpdate->execute([
                    ':question_text' => $questionText,
                    ':question_type' => $questionType,
                    ':time_limit' => $timeLimit,
                    ':question_id' => $questionId,
                    ':quiz_id' => $quizId
                ]);
            }

            if ($isNewQuestion) {
                $existingOptionIds = [];
                $existingOptionIdsMap = [];
            } else {
                $existingOptionsGet = $pdo->prepare(
                    'select id
                    from answer_options
                    where question_id = :question_id'
                );

                $existingOptionsGet->execute([
                    ':question_id' => $questionId
                ]);

                $existingOptionIds = array_map(
                    'intval',
                    $existingOptionsGet->fetchAll(PDO::FETCH_COLUMN)
                );

                $existingOptionIdsMap = array_fill_keys($existingOptionIds, true);
            }

            $optionUpdate = $pdo->prepare(
                'update answer_options
                set option_text = :option_text,
                is_correct = :is_correct,
                option_order = :option_order
                where id = :option_id
                and question_id = :question_id'
            );

            $optionInsert = $pdo->prepare(
                'insert into answer_options (question_id, option_text, is_correct, option_order)
                values (:question_id, :option_text, :is_correct, :option_order)'
            );

            $keptOptionIds = [];
            $optionOrder = 1;

            foreach ($submittedOptions as $index => $optionData) {
                $optionId = (int) $optionData['id'];
                $isCorrect = in_array((int) $index, $correctOptions, true) ? 1 : 0;

                if ($optionId > 0 && isset($existingOptionIdsMap[$optionId])) {
                    $optionUpdate->execute([
                        ':option_text' => $optionData['text'],
                        ':is_correct' => $isCorrect,
                        ':option_order' => $optionOrder,
                        ':option_id' => $optionId,
                        ':question_id' => $questionId
                    ]);

                    $keptOptionIds[] = $optionId;
                } else {
                    $optionInsert->execute([
                        ':question_id' => $questionId,
                        ':option_text' => $optionData['text'],
                        ':is_correct' => $isCorrect,
                        ':option_order' => $optionOrder
                    ]);

                    $keptOptionIds[] = (int) $pdo->lastInsertId();
                }

                $optionOrder++;
            }

            $optionIdsToDelete = array_values(array_diff($existingOptionIds, $keptOptionIds));

            if ($optionIdsToDelete) {
                $placeholders = implode(',', array_fill(0, count($optionIdsToDelete), '?'));

                $answersDelete = $pdo->prepare(
                    'delete from user_answers
                    where option_id in (' . $placeholders . ')'
                );

                $answersDelete->execute($optionIdsToDelete);

                $optionsDelete = $pdo->prepare(
                    'delete from answer_options
                    where question_id = ?
                    and id in (' . $placeholders . ')'
                );

                $optionsDelete->execute(array_merge(
                    [$questionId],
                    $optionIdsToDelete
                ));
            }
            $currentQuestionImagePath = $question['image_path'] ?? null;

            if ($newQuestionImageUpload !== null) {
                $newQuestionImagePath = storeQuestionImage(
                    $_FILES['question_image'],
                    $questionId,
                    $newQuestionImageUpload['extension']
                );

                $questionImageUpdate = $pdo->prepare(
                    'update questions
                     set image_path = :image_path
                     where id = :question_id
                     and quiz_id = :quiz_id'
                );

                $questionImageUpdate->execute([
                    ':image_path' => $newQuestionImagePath,
                    ':question_id' => $questionId,
                    ':quiz_id' => $quizId
                ]);

                deleteQuestionImageFile($currentQuestionImagePath);
            } elseif ($removeQuestionImage && $currentQuestionImagePath) {
                $questionImageUpdate = $pdo->prepare(
                    'update questions
                     set image_path = null
                     where id = :question_id
                     and quiz_id = :quiz_id'
                );

                $questionImageUpdate->execute([
                    ':question_id' => $questionId,
                    ':quiz_id' => $quizId
                ]);

                deleteQuestionImageFile($currentQuestionImagePath);
            }
            
            $pdo->commit();

            $_SESSION['success_message'] = $isNewQuestion ? 'Вопрос добавлен.' : 'Вопрос обновлён.';

            header('Location: edit_quiz.php?id=' . (int) $quizId);
            exit;

        } catch (Throwable $e) {
            $pdo->rollBack();

            $error = 'Ошибка при сохранении вопроса.';
        }
    }

    $question['question_text'] = $questionText;
    $question['question_type'] = $questionType;
    $question['time_limit_seconds'] = $timeLimit;

    $options = [];

    foreach ($submittedOptions as $index => $optionData) {
        $options[] = [
            'id' => $optionData['id'],
            'option_text' => $optionData['text'],
            'is_correct' => in_array((int) $index, $correctOptions, true) ? 1 : 0,
            'option_order' => $index + 1
        ];
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= $isNewQuestion ? 'Добавление вопроса' : 'Редактирование вопроса' ?></title>
    <link rel="stylesheet" href="/quiz-app/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<header class="app-header">
    <a href="dashboard.php" class="auth-logo">Quiz</a>

    <nav class="auth-nav">
        <a href="edit_quiz.php?id=<?= (int) $quizId ?>" class="btn btn-light">
            Назад к квизу
        </a>

        <a href="my_quizzes.php" class="btn btn-light">
            Мои квизы
        </a>

        <a href="logout.php" class="btn btn-primary">
            Выйти
        </a>
    </nav>
</header>

<main class="app-main">
    <section class="page-panel question-panel">
        <div class="page-title-row">
            <div>
                <h1 class="page-title">
                    <?= $isNewQuestion ? 'Добавление вопроса' : 'Редактирование вопроса' ?>
                </h1>

                <p class="page-subtitle">
                    Квиз:
                    <strong><?= htmlspecialchars($question['quiz_title']) ?></strong>
                </p>
            </div>
        </div>

        <?php if ($hasActiveRoom): ?>
            <div class="alert alert-error">
                Сейчас по этому квизу идёт активная игра. Редактирование заблокировано до завершения игры
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="question-form" enctype="multipart/form-data">
            <input
                type="hidden"
                name="question_id"
                value="<?= (int) $question['id'] ?>"
            >

            <input
                type="hidden"
                name="quiz_id"
                value="<?= (int) $quizId ?>"
            >

            <div class="question-form-grid">
                <div class="question-main-fields">
                    <label class="form-field">
                        <span>Текст вопроса</span>

                        <textarea name="question_text" rows="5" maxlength="500" placeholder="До 500 символов"
                            <?= $hasActiveRoom ? 'disabled' : '' ?>
                        ><?= htmlspecialchars($question['question_text']) ?></textarea>
                    </label>
                    <label class="form-field">
                        <span>Изображение к вопросу</span>

                        <input
                            type="file"
                            name="question_image"
                            accept="image/jpeg,image/png,image/webp"
                            <?= $hasActiveRoom ? 'disabled' : '' ?>
                        >
                    </label>

                    <?php if (!empty($question['image_path'])): ?>
                        <div class="question-image-preview">
                            <img
                                src="<?= htmlspecialchars($question['image_path']) ?>"
                                alt="Изображение к вопросу"
                            >

                            <?php if (!$hasActiveRoom): ?>
                                <label class="question-image-remove">
                                    <input type="checkbox" name="remove_question_image" value="1">
                                    <span>Удалить изображение</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="form-row">
                        <label class="form-field">
                            <span>Время на ответ</span>

                            <input
                                type="number"
                                name="time_limit"
                                value="<?= (int) $question['time_limit_seconds'] ?>"
                                min="5"
                                max="300"
                                placeholder="От 5 до 300"
                                required
                                <?= $hasActiveRoom ? 'disabled' : '' ?>
                            >
                        </label>

                        <label class="form-field">
                            <span>Тип вопроса</span>

                            <select
                                name="question_type"
                                id="questionType"
                                <?= $hasActiveRoom ? 'disabled' : '' ?>
                            >
                                <option value="single" <?= $question['question_type'] === 'single' ? 'selected' : '' ?>>
                                    Один правильный ответ
                                </option>

                                <option value="multiple" <?= $question['question_type'] === 'multiple' ? 'selected' : '' ?>>
                                    Несколько правильных ответов
                                </option>
                            </select>
                        </label>
                    </div>
                </div>
            </div>

            <div class="page-section">
                <div class="section-title-row">
                    <div>
                        <h2 class="section-title">Варианты ответа</h2>

                        <p class="section-subtitle">
                            Минимум два варианта. Правильный ответ отметьте справа
                        </p>
                    </div>

                    <?php if (!$hasActiveRoom): ?>
                        <button type="button" id="addOptionButton" class="btn btn-light">
                            Добавить вариант
                        </button>
                    <?php endif; ?>
                </div>

                <div id="optionsContainer" class="question-options">
                    <?php foreach ($options as $index => $option): ?>
                        <div class="option-row">
                            <input
                                type="hidden"
                                name="option_ids[]"
                                value="<?= (int) $option['id'] ?>"
                            >

                            <label class="option-text-field">
                                <span>Вариант <?= (int) $index + 1 ?></span>

                                <input type="text" name="options[]" maxlength="180" placeholder="До 180 символов"
                                    value="<?= htmlspecialchars($option['option_text']) ?>"
                                    required
                                    <?= $hasActiveRoom ? 'disabled' : '' ?>
                                >
                            </label>

                            <label class="option-correct-field">
                                <input
                                    type="<?= $question['question_type'] === 'multiple' ? 'checkbox' : 'radio' ?>"
                                    class="correct-option"
                                    name="<?= $question['question_type'] === 'multiple' ? 'correct_options[]' : 'correct_option' ?>"
                                    value="<?= (int) $index ?>"
                                    <?= (int) $option['is_correct'] === 1 ? 'checked' : '' ?>
                                    <?= $hasActiveRoom ? 'disabled' : '' ?>
                                >

                                <span>Правильный</span>
                            </label>

                            <?php if (!$hasActiveRoom): ?>
                                <button
                                    type="button"
                                    class="btn btn-danger btn-small deleteOptionButton"
                                >
                                    Удалить
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!$hasActiveRoom): ?>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $isNewQuestion ? 'Добавить вопрос' : 'Сохранить изменения' ?>
                    </button>

                    <a href="edit_quiz.php?id=<?= (int) $quizId ?>" class="btn btn-light">
                        Отмена
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </section>
</main>

<script>
const optionsContainer = document.getElementById("optionsContainer");
const addOptionButton = document.getElementById("addOptionButton");
const questionType = document.getElementById("questionType");

function updateIndexes() {
    const type = questionType.value;
    const rows = optionsContainer.querySelectorAll(".option-row");

    rows.forEach((row, index) => {
        const correctInput = row.querySelector(".correct-option");
        const optionLabel = row.querySelector(".option-text-field span");

        if (optionLabel) {
            optionLabel.textContent = "Вариант " + (index + 1);
        }

        correctInput.value = index;

        if (type === "single") {
            correctInput.type = "radio";
            correctInput.name = "correct_option";
        } else {
            correctInput.type = "checkbox";
            correctInput.name = "correct_options[]";
        }

        correctInput.required = false;
    });

    if (type === "single" && rows.length > 0) {
        rows[0].querySelector(".correct-option").required = true;
    }
}

function setupDeleteButton(row) {
    const deleteButton = row.querySelector(".deleteOptionButton");

    if (!deleteButton) {
        return;
    }

    deleteButton.addEventListener("click", () => {
        const rows = optionsContainer.querySelectorAll(".option-row");

        if (rows.length <= 2) {
            alert("Должно остаться минимум два варианта.");
            return;
        }

        row.remove();
        updateIndexes();
    });
}

function createOptionRow(index) {
    const row = document.createElement("div");

    row.className = "option-row";

    row.innerHTML = `
        <input type="hidden" name="option_ids[]" value="0">

        <label class="option-text-field">
            <span>Вариант ${index + 1}</span>
            <input type="text" name="options[]" maxlength="180" placeholder="До 180 символов" required>
        </label>

        <label class="option-correct-field">
            <input type="radio" class="correct-option" name="correct_option" value="${index}">
            <span>Правильный</span>
        </label>

        <button type="button" class="btn btn-danger btn-small deleteOptionButton">
            Удалить
        </button>
    `;

    setupDeleteButton(row);

    return row;
}

if (questionType) {
    questionType.addEventListener("change", () => {
        document.querySelectorAll(".correct-option").forEach((input) => {
            input.checked = false;
        });

        updateIndexes();
    });
}

if (addOptionButton) {
    addOptionButton.addEventListener("click", () => {
        const index = optionsContainer.querySelectorAll(".option-row").length;
        const row = createOptionRow(index);

        optionsContainer.appendChild(row);

        updateIndexes();
    });
}

document.querySelectorAll(".option-row").forEach((row) => {
    setupDeleteButton(row);
});

updateIndexes();
</script>

</body>
</html>