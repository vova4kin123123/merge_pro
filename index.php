<?php
session_start();

// МЭҤЭ-ТҮҺҮЛ — Единая платформа дополнительного образования

$db_file = __DIR__ . '/mege_tusul_v2.sqlite';
$init_db = !file_exists($db_file);

try {
    $pdo = new PDO("sqlite:$db_file");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Ошибка подключения к базе данных: " . htmlspecialchars($e->getMessage()));
}

// --- Справочник направлений и траекторий ---
$trajectories_meta = [
    '5–7 лет' => [
        'range' => [5, 7],
        'logic' => 'Знакомство, игра, творчество, развитие логики',
        'steps' => ['«Цифровой мир»', '«Робототехника для начинающих»', '«Анимация»']
    ],
    '8–10 лет' => [
        'range' => [8, 10],
        'logic' => 'Первые навыки, проектная деятельность',
        'steps' => ['«Алгоритмика»', '«Scratch»', '«3D-моделирование»']
    ],
    '11–13 лет' => [
        'range' => [11, 13],
        'logic' => 'Выбор направления, командные проекты',
        'steps' => ['«Python»', '«Мобильная разработка»', '«Разработка игр»']
    ],
    '14–16 лет' => [
        'range' => [14, 16],
        'logic' => 'Профессиональные пробы, конкурсы, предпрофильная подготовка',
        'steps' => ['«Веб-разработка»', '«ИИ»', '«Кибербезопасность»', 'Конкурс «Моя профессия — ИТ»']
    ],
    '17–18 лет' => [
        'range' => [17, 18],
        'logic' => 'Профессиональное самоопределение, портфолио, стажировки',
        'steps' => ['«Анализ данных»', '«Разработка цифрового продукта»', 'Хакатон и портфолио']
    ],
];

$all_directions = [
    'Технологии и робототехника',
    'Программирование и ИИ',
    'Медиа и креативные индустрии',
    'Кибербезопасность и цифровая грамотность',
    'Наука и инженерия',
    'Спорт, здоровье и туризм',
    'Культура, языки и искусство',
    'Профессиональные пробы',
];

$settlement_coords = [
    'Майя' => [62.0435, 129.7588],
    'Покровка' => [62.1012, 129.8995],
    'Борогонцы' => [62.4990, 130.4015],
    'Табага' => [62.4210, 130.2530],
    'Телиги' => [62.2800, 130.1000],
    'Нерюктяй' => [62.6000, 130.5500],
];

// --- Вспомогательные функции ---
function normalize_email(string $email): string {
    return mb_strtolower(trim($email));
}

function normalize_phone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === null || $digits === '') {
        return '';
    }
    if (strlen($digits) === 11 && $digits[0] === '8') {
        $digits = '7' . substr($digits, 1);
    } elseif (strlen($digits) === 10) {
        $digits = '7' . $digits;
    }
    return '+' . $digits;
}

function is_valid_phone(string $normalizedPhone): bool {
    $digits = preg_replace('/\D+/', '', $normalizedPhone);
    return strlen($digits) >= 10 && strlen($digits) <= 15;
}

function ai_generate_description(string $title, string $direction, int $ageMin, int $ageMax, string $format, string $level = 'новичок'): string {
    $cleanTitle = trim($title, "«»\" ");
    return "Программа «{$cleanTitle}» в направлении «{$direction}» рассчитана на ребят {$ageMin}–{$ageMax} лет (уровень: {$level}, формат: {$format}). "
         . "Участники освоят практические инструменты через мини-проекты, научатся работать в команде и подготовят основу для следующей ступени образовательной траектории.";
}

function ai_recommend_programs(array $programs, array $criteria): array {
    $age = $criteria['age'] ?? null;
    $interest = trim($criteria['interest'] ?? '');
    $settlement = trim($criteria['settlement'] ?? '');
    $timeSlot = trim($criteria['time_slot'] ?? '');
    $level = trim($criteria['level'] ?? '');
    $freeText = mb_strtolower(trim($criteria['free_text'] ?? ''));

    $scored = [];
    foreach ($programs as $p) {
        $score = 0;
        $reasons = [];

        if ($age !== null) {
            if ($age >= (int)$p['age_min'] && $age <= (int)$p['age_max']) {
                $score += 35;

$reasons[] = "подходит по возрасту ({$p['age_min']}–{$p['age_max']} лет)";
            } elseif (abs($age - (int)$p['age_min']) <= 1 || abs($age - (int)$p['age_max']) <= 1) {
                $score += 12;
                $reasons[] = "близкий возрастной диапазон";
            }
        }

        if ($interest !== '' && mb_strtolower($p['direction']) === mb_strtolower($interest)) {
            $score += 35;
            $reasons[] = "совпадает направление";
        }

        if ($settlement !== '' && mb_strtolower($p['settlement']) === mb_strtolower($settlement)) {
            $score += 15;
            $reasons[] = "рядом в с. {$p['settlement']}";
        }

        if ($timeSlot !== '') {
            $sched = mb_strtolower($p['schedule']);
            if ($timeSlot === 'утро' && (str_contains($sched, '09:') || str_contains($sched, '10:') || str_contains($sched, '11:'))) {
                $score += 10;
                $reasons[] = "утреннее расписание";
            } elseif ($timeSlot === 'день' && (str_contains($sched, '12:') || str_contains($sched, '13:') || str_contains($sched, '14:') || str_contains($sched, '15:') || str_contains($sched, '16:'))) {
                $score += 10;
                $reasons[] = "дневное расписание";
            } elseif ($timeSlot === 'вечер' && (str_contains($sched, '17:') || str_contains($sched, '18:') || str_contains($sched, '19:'))) {
                $score += 10;
                $reasons[] = "вечернее время";
            } elseif ($timeSlot === 'выходные' && (str_contains($sched, 'сб') || str_contains($sched, 'вс'))) {
                $score += 10;
                $reasons[] = "занятия в выходной";
            }
        }

        if ($level !== '' && mb_strtolower($p['level']) === mb_strtolower($level)) {
            $score += 10;
            $reasons[] = "уровень «{$p['level']}»";
        }

        if ($freeText !== '') {
            $haystack = mb_strtolower($p['title'] . ' ' . $p['direction'] . ' ' . $p['description'] . ' ' . $p['next_step']);
            $words = preg_split('/[\s,.;:!?]+/u', $freeText, -1, PREG_SPLIT_NO_EMPTY);
            $matchedWords = 0;
            foreach ($words as $w) {
                if (mb_strlen($w) >= 3 && str_contains($haystack, $w)) {
                    $matchedWords++;
                }
            }
            if ($matchedWords > 0) {
                $score += min(25, $matchedWords * 10);
                $reasons[] = "совпадение по запросу";
            }
        }

        if ((int)$p['places'] > 0) {
            $score += 5;
        }

        $p['_score'] = min(100, $score);
        $p['_reasons'] = $reasons;
        $scored[] = $p;
    }

    usort($scored, fn($a, $b) => $b['_score'] <=> $a['_score']);
    return array_values(array_filter($scored, fn($item) => $item['_score'] > 0));
}

function ai_answer_question(
    string $question,
    array $programs,
    array $trajectoriesMeta,
    array $allDirections,
    ?array $currentUser,
    array $myEnrollments
): array {
    $q = mb_strtolower(trim($question));
    $tips = [];
    $matchedPrograms = [];

    // Поиск релевантных программ по словам из вопроса
    $tokens = preg_split('/[\s,.;:!?()«»"–-]+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
    $stopWords = ['как', 'что', 'где', 'когда', 'сколько', 'для', 'или', 'на', 'по', 'в', 'и', 'с', 'у', 'мне', 'ребёнку', 'ребенку', 'есть', 'ли', 'можно', 'нужно', 'какие', 'какой'];
    $keywords = array_values(array_filter($tokens, fn($t) => mb_strlen($t) >= 3 && !in_array($t, $stopWords, true)));

    foreach ($programs as $p) {
        $hay = mb_strtolower($p['title'] . ' ' . $p['direction'] . ' ' . $p['settlement'] . ' ' . $p['org'] . ' ' . $p['schedule'] . ' ' . $p['format'] . ' ' . $p['description']);
        $hits = 0;
        foreach ($keywords as $kw) {
            if (str_contains($hay, $kw)) {
                $hits++;
            }
        }
        if ($hits > 0) {
            $matchedPrograms[] = ['prog' => $p, 'hits' => $hits];
        }
    }

usort($matchedPrograms, fn($a, $b) => $b['hits'] <=> $a['hits']);
    $topPrograms = array_slice(array_map(fn($x) => $x['prog'], $matchedPrograms), 0, 3);

    // Проверка упоминания возраста
    $mentionedAge = null;
    if (preg_match('/\b(5|6|7|8|9|10|11|12|13|14|15|16|17|18)\s*(лет|год|года)?\b/u', $q, $m)) {
        $mentionedAge = (int)$m[1];
    }

    // 1. Вопросы о записи, кабинете, регистрации и входе
    if (str_contains($q, 'запис') || str_contains($q, 'кабинет') || str_contains($q, 'регистр') || str_contains($q, 'войт') || str_contains($q, 'аккаунт') || str_contains($q, 'телефон') || str_contains($q, 'email') || str_contains($q, 'e-mail')) {
        $answer = "Чтобы записаться на программу, сначала зарегистрируйтесь или войдите в шапке сайта по **E-mail**, **номеру телефона** или **имени** (достаточно хотя бы одного контакта). "
                . "После входа нажмите **«Записаться»** на карточке выбранного кружка — свободное место забронируется, а запись появится во вкладке **«Личный кабинет»** (`cabinet.php`), где можно отслеживать прогресс, менять интересы и при необходимости отменить запись.";
        $tips[] = "Откройте вкладку «Личный кабинет», чтобы проверить текущие записи и контактные данные.";
        $tips[] = "Если передумаете ходить на кружок, в личном кабинете можно нажать «Отменить» — место вернётся в каталог.";
        return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
    }

    // 2. Вопросы о возрасте и траекториях
    if ($mentionedAge !== null || str_contains($q, 'возраст') || str_contains($q, 'траектор') || str_contains($q, 'с какого')) {
        $answer = "Платформа рассчитана на детей и подростков **от 5 до 18 лет** и выстраивает поэтапную траекторию: от первых игровых и базовых занятий к проектным работам, конкурсам и портфолио.";
        if ($mentionedAge !== null) {
            foreach ($trajectoriesMeta as $group => $info) {
                if ($mentionedAge >= $info['range'][0] && $mentionedAge <= $info['range'][1]) {
                    $answer .= "\n\nДля возраста **{$mentionedAge} лет** относится ступень **{$group}**: *{$info['logic']}*. Рекомендуемые шаги: **" . implode(' → ', $info['steps']) . "**";
                    break;
                }
            }
            $ageProgs = array_values(array_filter($programs, fn($p) => $mentionedAge >= (int)$p['age_min'] && $mentionedAge <= (int)$p['age_max']));
            if (!empty($ageProgs)) {
                $topPrograms = array_slice($ageProgs, 0, 3);
            }
        }
        $tips[] = "Используйте блок «Умный подбор», указав возраст, направление и удобное время.";
        return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
    }

    // 3. Вопросы о стоимости, формате и расписании
    if (str_contains($q, 'бесплат') || str_contains($q, 'стоим') || str_contains($q, 'цен') || str_contains($q, 'очно') || str_contains($q, 'дистанц') || str_contains($q, 'расписан')) {
        $freeCount = count(array_filter($programs, fn($p) => mb_strtolower($p['price']) === 'бесплатно'));
        $answer = "В каталоге сейчас **" . count($programs) . " программ** (из них **{$freeCount}** с пометкой «Бесплатно»). Доступны **очный**, **дистанционный** и **смешанный** форматы в разных населённых пунктах улуса. Точное расписание и количество свободных мест указаны на каждой карточке программы и на карте.";
        $tips[] = "Отфильтруйте каталог по формату («очно», «дистанционно», «смешанно») и населённому пункту.";
        return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
    }

    // 4. Вопросы о направлениях
    if (str_contains($q, 'направлен') || str_contains($q, 'кружк') || str_contains($q, 'секц') || str_contains($q, 'чем занят')) {
        $answer = "На платформе представлено **8 основных направлений**: " . implode(', ', array_map(fn($d) => "**{$d}**", $allDirections)) . ". Вы можете выбрать одно направление для углублённого развития или совмещать смежные кружки.";

$tips[] = "В личном кабинете можно отметить любимые направления, чтобы не забывать о целях развития.";
        return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
    }

    // 5. Вопросы педагогов и администрации
    if (str_contains($q, 'педагог') || str_contains($q, 'добав') || str_contains($q, 'администр') || str_contains($q, 'аналит') || str_contains($q, 'дефицит')) {
        $answer = "В разделе **«Педагогам, организациям и администрации улуса»** можно опубликовать новую программу (с автогенерацией описания через ИИ), а также посмотреть сводку по спросу на направления и программам с дефицитом свободных мест (≤ 2 мест).";
        return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
    }

    // 6. Общий ответ с учётом найденных программ и профиля пользователя
    $prefix = "";
    if ($currentUser) {
        $prefix = "Для профиля **{$current_user['name']}** (возраст ребёнка: {$current_user['child_age']} лет, активных записей: " . count($myEnrollments) . "): ";
    }

    if (!empty($topPrograms)) {
        $names = array_map(fn($p) => "**{$p['title']}** (с. {$p['settlement']}, {$p['age_min']}–{$p['age_max']} лет)", $topPrograms);
        $answer = $prefix . "По вашему запросу я нашёл подходящие программы в каталоге: " . implode(', ', $names) . ". Нажмите «Записаться» на нужной карточке или уточните возраст и населённый пункт для более точного подбора.";
    } else {
        $answer = $prefix . "Я помогу сориентироваться в программах, возрасте (5–18 лет), расписании, записи и личном кабинете. Уточните ваш вопрос — например, напишите интересующее направление (робототехника, Python, анимация, язык, туризм), возраст ребёнка или село.";
    }

    $tips[] = "Попробуйте вопрос вроде: «Куда записать ребёнка 10 лет в Майя?» или «Как отменить запись в личном кабинете?»";
    return ['answer' => $answer, 'programs' => $topPrograms, 'tips' => $tips];
}

// --- Инициализация БД ---
if ($init_db) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS programs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            direction TEXT NOT NULL,
            age_min INTEGER NOT NULL,
            age_max INTEGER NOT NULL,
            settlement TEXT NOT NULL,
            org TEXT NOT NULL,
            teacher TEXT NOT NULL,
            schedule TEXT NOT NULL,
            price TEXT NOT NULL DEFAULT 'Бесплатно',
            format TEXT NOT NULL,
            level TEXT NOT NULL DEFAULT 'новичок',
            places INTEGER NOT NULL DEFAULT 10,
            total_places INTEGER NOT NULL DEFAULT 12,
            next_step TEXT NOT NULL DEFAULT 'Переход на следующий уровень траектории',
            description TEXT NOT NULL,
            lat REAL NOT NULL,
            lng REAL NOT NULL
        );
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL DEFAULT '',
            phone TEXT NOT NULL DEFAULT '',
            role TEXT NOT NULL DEFAULT 'parent_child',
            interests TEXT NOT NULL DEFAULT '',
            child_age INTEGER NOT NULL DEFAULT 10,
            achievements TEXT NOT NULL DEFAULT 'Участник платформы МЭҤЭ-ТҮҺҮЛ'
        );
        CREATE TABLE IF NOT EXISTS enrollments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            program_id INTEGER NOT NULL,
            attendance_pct INTEGER NOT NULL DEFAULT 90,
            progress_note TEXT NOT NULL DEFAULT 'Начало обучения',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(user_id) REFERENCES users(id),
            FOREIGN KEY(program_id) REFERENCES programs(id)
        );
    ");

    $demo = [

['«Робототехника для начинающих»', 'Технологии и робототехника', 6, 10, 'Майя', 'ЦДОД «Кэскил»', 'Егоров П.Н.', 'Вт, Чт 15:00', 'Бесплатно', 'очно', 'новичок', 3, 12, '«3D-моделирование» или «Конструирование дронов»', 'Основы конструирования, датчики и логика для младших школьников.', 62.0435, 129.7588],
        ['«Алгоритмика»', 'Программирование и ИИ', 8, 10, 'Майя', 'ЦДОД «Кэскил»', 'Иванова С.Р.', 'Пн, Ср 16:00', 'Бесплатно', 'очно', 'новичок', 2, 12, '«Scratch — первые игры»', 'Развитие алгоритмического мышления и логики через игровые задачи.', 62.0435, 129.7588],
        ['«Scratch — первые игры»', 'Программирование и ИИ', 8, 12, 'Покровка', 'ЦДТТ', 'Николаев А.В.', 'Ср, Пт 15:30', 'Бесплатно', 'очно', 'новичок', 4, 10, '«Python для школьников»', 'Создание интерактивных игр, историй и анимации в визуальной среде.', 62.1012, 129.8995],
        ['«Python для школьников»', 'Программирование и ИИ', 11, 15, 'Майя', 'УПЦ', 'Степанов Д.Е.', 'Вт, Чт 17:00', 'Бесплатно', 'смешанно', 'есть база', 5, 15, '«Веб-разработка» или «Анализ данных»', 'Переменные, функции, работа с данными и первые прикладные проекты.', 62.0435, 129.7588],
        ['«3D-моделирование»', 'Технологии и робототехника', 10, 16, 'Телиги', 'ЦДТТ', 'Гаврильева М.И.', 'Пн 16:00', 'Бесплатно', 'очно', 'новичок', 1, 8, '«Разработка цифрового продукта»', 'Моделирование объектов и подготовка моделей к 3D-печати.', 62.2800, 130.1000],
        ['«Анимация»', 'Медиа и креативные индустрии', 6, 14, 'Майя', 'ЦДОД «Кэскил»', 'Петрова Л.К.', 'Сб 12:00', 'Бесплатно', 'очно', 'новичок', 6, 12, '«Видеопроизводство и цифровой дизайн»', 'Покадровая и цифровая анимация, сценарий и озвучка.', 62.0435, 129.7588],
        ['«Безопасность в сети»', 'Кибербезопасность и цифровая грамотность', 10, 16, 'Борогонцы', 'ЦПМСС', 'Алексеева Н.Т.', 'Чт 16:00', 'Бесплатно', 'дистанционно', 'новичок', 8, 20, '«Кибербезопасность и защита данных»', 'Цифровая гигиена, защита аккаунтов и противодействие угрозам в сети.', 62.4990, 130.4015],
        ['«Юный инженер»', 'Наука и инженерия', 7, 13, 'Табага', 'ЦДОД «Кэскил»', 'Дьяконов В.Г.', 'Пт 15:00', 'Бесплатно', 'очно', 'новичок', 2, 10, '«Профессиональные пробы: инженерия»', 'Простые механизмы, физические эксперименты и инженерные задачи.', 62.4210, 130.2530],
        ['«Якутский язык и фольклор»', 'Культура, языки и искусство', 6, 18, 'Майя', 'ЦДОД «Кэскил»', 'Софронова Е.П.', 'Ср 17:00', 'Бесплатно', 'очно', 'новичок', 7, 15, 'Участие в республиканских конкурсах и фестивалях', 'Разговорная речь, фольклор, традиции и сценическая культура.', 62.0435, 129.7588],
        ['«Туризм и краеведение»', 'Спорт, здоровье и туризм', 6, 18, 'Нерюктяй', 'ЦДТТ', 'Кузьмин О.С.', 'Сб 11:00', 'Бесплатно', 'очно', 'новичок', 5, 14, 'Экспедиции и районные слёты юных туристов', 'Топография, маршруты, история родного края и выносливость.', 62.6000, 130.5500],
        ['«Веб-разработка»', 'Программирование и ИИ', 14, 18, 'Майя', 'УПЦ', 'Фёдоров И.А.', 'Вт, Чт 18:00', 'Бесплатно', 'смешанно', 'есть база', 4, 12, 'Хакатон и создание портфолио проектов', 'Верстка, интерактивные интерфейсы и запуск собственного веб-проекта.', 62.0435, 129.7588],
        ['«Профессиональные пробы: ИТ и предпринимательство»', 'Профессиональные пробы', 12, 18, 'Майя', 'УПЦ', 'Григорьев Т.М.', 'Пн 17:00', 'Бесплатно', 'очно', 'продвинутый', 3, 10, 'Стажировка и конкурс «Моя профессия — ИТ»', 'Знакомство с профессиями, проектные роли и подготовка портфолио.', 62.0435, 129.7588],
    ];

    $st = $pdo->prepare("
        INSERT INTO programs (
            title, direction, age_min, age_max, settlement, org, teacher,
            schedule, price, format, level, places, total_places, next_step, description, lat, lng
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $pdo->beginTransaction();
    try {
        foreach ($demo as $row) {
            $st->execute($row);
        }

$pdo->prepare("INSERT OR IGNORE INTO users (name, email, phone, role, interests, child_age, achievements) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute(['Семья Семёновых', 'semenovy@example.ru', '+79142701122', 'parent_child', 'Программирование и ИИ, Технологии и робототехника', 11, 'Призёр школьного этапа по логике • Пройдено 4 занятия']);
        $pdo->prepare("INSERT INTO enrollments (user_id, program_id, attendance_pct, progress_note) VALUES (1, 4, 95, 'Сделан первый проект на Python')")
            ->execute();
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        die("Ошибка наполнения БД: " . htmlspecialchars($e->getMessage()));
    }
} else {
    $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll();
    $colNames = array_column($cols, 'name');
    if (!in_array('email', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN email TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('phone', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN phone TEXT NOT NULL DEFAULT ''");
    }
}

// --- Обработка POST-действий ---
$action = $_POST['action'] ?? '';
$msg_success = null;
$msg_error = null;
$generated_desc = null;
$ai_question_text = '';
$ai_reply = null;

if ($action === 'register') {
    $name = trim($_POST['name'] ?? '');
    $rawEmail = trim($_POST['email'] ?? '');
    $rawPhone = trim($_POST['phone'] ?? '');
    $role = $_POST['role'] ?? 'parent_child';
    $childAge = max(5, min(18, (int)($_POST['child_age'] ?? 10)));

    $email = $rawEmail !== '' ? normalize_email($rawEmail) : '';
    $phone = $rawPhone !== '' ? normalize_phone($rawPhone) : '';

    if ($name === '') {
        $msg_error = "Укажите имя пользователя или семьи.";
    } elseif ($email === '' && $phone === '') {
        $msg_error = "Для регистрации укажите E-mail или номер телефона.";
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg_error = "Введите корректный E-mail адрес.";
    } elseif ($phone !== '' && !is_valid_phone($phone)) {
        $msg_error = "Введите корректный номер телефона (например, +7 914 000-00-00).";
    } else {
        $dupStmt = $pdo->prepare("SELECT id FROM users WHERE (email != '' AND email = ?) OR (phone != '' AND phone = ?) OR name = ?");
        $dupStmt->execute([$email, $phone, $name]);
        if ($dupStmt->fetch()) {
            $msg_error = "Аккаунт с таким именем, E-mail или телефоном уже зарегистрирован. Нажмите «Вход».";
        } else {
            $ins = $pdo->prepare("INSERT INTO users (name, email, phone, role, child_age) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$name, $email, $phone, $role, $childAge]);
            $newId = (int)$pdo->lastInsertId();

            $_SESSION['user_id'] = $newId;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_role'] = $role;
            $msg_success = "Аккаунт «{$name}» зарегистрирован! Вы вошли в систему.";
        }
    }
}

if ($action === 'login') {
    $loginInput = trim($_POST['login_contact'] ?? '');
    if ($loginInput === '') {
        $msg_error = "Введите E-mail, номер телефона или имя для входа.";
    } else {
        $normEmail = normalize_email($loginInput);
        $normPhone = normalize_phone($loginInput);
        $hasPhone = is_valid_phone($normPhone);

        if ($hasPhone) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE phone = ? OR email = ? OR name = ? LIMIT 1");
            $stmt->execute([$normPhone, $normEmail, $loginInput]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR name = ? LIMIT 1");
            $stmt->execute([$normEmail, $loginInput]);
        }
        $u = $stmt->fetch();

        if ($u) {
            $_SESSION['user_id'] = $u['id'];
            $_SESSION['user_name'] = $u['name'];
            $_SESSION['user_role'] = $u['role'];
            $msg_success = "Вы вошли как «{$u['name']}».";
        } else {

$msg_error = "Пользователь не найден. Переключитесь на «Регистрация», чтобы создать аккаунт.";
        }
    }
}

if ($action === 'logout') {
    session_unset();
    session_destroy();
    session_start();
    $msg_success = "Вы вышли из аккаунта.";
}

$user_id = $_SESSION['user_id'] ?? null;
$current_user = null;
if ($user_id) {
    $stUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stUser->execute([$user_id]);
    $current_user = $stUser->fetch() ?: null;
    if (!$current_user) {
        $user_id = null;
    }
}

if ($action === 'enroll' && isset($_POST['program_id'])) {
    if (!$user_id) {
        $msg_error = "Сначала зарегистрируйтесь или войдите в шапке страницы, чтобы записаться на программу.";
    } else {
        $prog_id = (int)$_POST['program_id'];
        $pdo->beginTransaction();
        try {
            $chk = $pdo->prepare("SELECT id FROM enrollments WHERE user_id = ? AND program_id = ?");
            $chk->execute([$user_id, $prog_id]);
            if ($chk->fetch()) {
                $pdo->rollBack();
                $msg_error = "Вы уже записаны на эту программу.";
            } else {
                $upd = $pdo->prepare("UPDATE programs SET places = places - 1 WHERE id = ? AND places > 0");
                $upd->execute([$prog_id]);
                if ($upd->rowCount() === 0) {
                    $pdo->rollBack();
                    $msg_error = "К сожалению, свободных мест не осталось.";
                } else {
                    $pdo->prepare("INSERT INTO enrollments (user_id, program_id, attendance_pct, progress_note) VALUES (?, ?, 100, 'Записан на курс')")
                        ->execute([$user_id, $prog_id]);
                    $pdo->commit();
                    $msg_success = "Запись оформлена! Просмотрите её во вкладке «Личный кабинет».";
                }
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $msg_error = "Ошибка при записи: " . $e->getMessage();
        }
    }
}

if ($action === 'add_program') {
    $title = trim($_POST['title'] ?? '');
    $direction = trim($_POST['direction'] ?? 'Программирование и ИИ');
    $ageMin = max(5, min(18, (int)($_POST['age_min'] ?? 8)));
    $ageMax = max($ageMin, min(18, (int)($_POST['age_max'] ?? 14)));
    $settlement = trim($_POST['settlement'] ?? 'Майя');
    $org = trim($_POST['org'] ?? 'ЦДОД «Кэскил»');
    $teacher = trim($_POST['teacher'] ?? 'Новый педагог');
    $schedule = trim($_POST['schedule'] ?? 'Ср, Пт 16:00');
    $price = trim($_POST['price'] ?? 'Бесплатно');
    $format = trim($_POST['format'] ?? 'очно');
    $level = trim($_POST['level'] ?? 'новичок');
    $places = max(1, (int)($_POST['places'] ?? 12));
    $nextStep = trim($_POST['next_step'] ?? 'Переход на углублённый уровень');
    $description = trim($_POST['description'] ?? '');

    if ($description === '') {
        $description = ai_generate_description($title !== '' ? $title : 'Новая программа', $direction, $ageMin, $ageMax, $format, $level);
    }

    if ($title !== '') {
        $coords = $settlement_coords[$settlement] ?? [62.0435, 129.7588];
        $stmt = $pdo->prepare("
            INSERT INTO programs (
                title, direction, age_min, age_max, settlement, org, teacher,
                schedule, price, format, level, places, total_places, next_step, description, lat, lng
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $title, $direction, $ageMin, $ageMax, $settlement, $org, $teacher,
            $schedule, $price, $format, $level, $places, $places, $nextStep, $description, $coords[0], $coords[1]
        ]);
        $msg_success = "Программа «{$title}» добавлена в каталог и на карту улуса.";
    } else {
        $msg_error = "Укажите название программы.";
    }
}

if ($action === 'ai_desc_preview') {
    $generated_desc = ai_generate_description(
        $_POST['title'] ?? 'Программа развития',

$_POST['direction'] ?? 'Программирование и ИИ',
        max(5, (int)($_POST['age_min'] ?? 8)),
        max(5, (int)($_POST['age_max'] ?? 14)),
        $_POST['format'] ?? 'очно',
        $_POST['level'] ?? 'новичок'
    );
}

// --- Выборка всех программ ---
$all_programs = $pdo->query("SELECT * FROM programs ORDER BY id DESC")->fetchAll();
$settlements = array_unique(array_merge(
    array_keys($settlement_coords),
    $pdo->query("SELECT DISTINCT settlement FROM programs ORDER BY settlement")->fetchAll(PDO::FETCH_COLUMN)
));

// --- Записи пользователя (для контекста ИИ-ассистента) ---
$my_enrollments = [];
if ($user_id) {
    $stMy = $pdo->prepare("
        SELECT e.id AS enroll_id, e.attendance_pct, e.progress_note, e.created_at,
               p.title, p.direction, p.schedule, p.settlement, p.next_step
        FROM enrollments e
        JOIN programs p ON e.program_id = p.id
        WHERE e.user_id = ?
        ORDER BY e.created_at DESC
    ");
    $stMy->execute([$user_id]);
    $my_enrollments = $stMy->fetchAll();
}

// --- Обработка вопроса ИИ-ассистенту ---
if ($action === 'ask_ai') {
    $ai_question_text = trim($_POST['ai_question'] ?? '');
    if ($ai_question_text !== '') {
        $ai_reply = ai_answer_question(
            $ai_question_text,
            $all_programs,
            $trajectories_meta,
            $all_directions,
            $current_user,
            $my_enrollments
        );
    } else {
        $msg_error = "Напишите вопрос для ИИ-ассистента.";
    }
}

// --- Умный подбор (5 вопросов) ---
$smart_criteria = [
    'age' => (isset($_REQUEST['q_age']) && $_REQUEST['q_age'] !== '') ? (int)$_REQUEST['q_age'] : null,
    'interest' => trim($_REQUEST['q_interest'] ?? ''),
    'settlement' => trim($_REQUEST['q_settlement'] ?? ''),
    'time_slot' => trim($_REQUEST['q_time'] ?? ''),
    'level' => trim($_REQUEST['q_level'] ?? ''),
    'free_text' => trim($_REQUEST['q_text'] ?? ''),
];
$has_smart_filter = $smart_criteria['age'] !== null
    || $smart_criteria['interest'] !== ''
    || $smart_criteria['settlement'] !== ''
    || $smart_criteria['time_slot'] !== ''
    || $smart_criteria['level'] !== ''
    || $smart_criteria['free_text'] !== '';
$smart_results = $has_smart_filter ? ai_recommend_programs($all_programs, $smart_criteria) : [];

// --- Фильтры каталога ---
$f_dir = trim($_GET['f_dir'] ?? '');
$f_loc = trim($_GET['f_loc'] ?? '');
$f_age = (isset($_GET['f_age']) && $_GET['f_age'] !== '') ? (int)$_GET['f_age'] : null;
$f_format = trim($_GET['f_format'] ?? '');

$catalog_programs = array_values(array_filter($all_programs, function ($p) use ($f_dir, $f_loc, $f_age, $f_format) {
    if ($f_dir !== '' && $p['direction'] !== $f_dir) return false;
    if ($f_loc !== '' && $p['settlement'] !== $f_loc) return false;
    if ($f_format !== '' && $p['format'] !== $f_format) return false;
    if ($f_age !== null && ($f_age < (int)$p['age_min'] || $f_age > (int)$p['age_max'])) return false;
    return true;
}));

// --- Фильтры карты ---
$m_dir = trim($_GET['m_dir'] ?? '');
$m_age = (isset($_GET['m_age']) && $_GET['m_age'] !== '') ? (int)$_GET['m_age'] : null;
$map_programs = array_values(array_filter($all_programs, function ($p) use ($m_dir, $m_age) {
    if ($m_dir !== '' && $p['direction'] !== $m_dir) return false;
    if ($m_age !== null && ($m_age < (int)$p['age_min'] || $m_age > (int)$p['age_max'])) return false;
    return true;
}));

// --- Аналитика для администрации ---
$enroll_counts = [];
foreach ($pdo->query("SELECT program_id, COUNT(*) AS cnt, AVG(attendance_pct) AS avg_att FROM enrollments GROUP BY program_id") as $r) {
    $enroll_counts[(int)$r['program_id']] = $r;
}

$total_places_capacity = 0;
$total_free_places = 0;
$by_direction = [];
$deficit_programs = [];

foreach ($all_programs as $p) {
    $cap = (int)$p['total_places'];
    $free = (int)$p['places'];
    $taken = max(0, $cap - $free) + (int)($enroll_counts[(int)$p['id']]['cnt'] ?? 0);
    $total_places_capacity += $cap;

$total_free_places += $free;

    $dir = $p['direction'];
    $by_direction[$dir] = ($by_direction[$dir] ?? 0) + $taken;

    if ($free <= 2) {
        $deficit_programs[] = $p;
    }
}
arsort($by_direction);
$covered_children_est = max(1, array_sum($by_direction));

// Логотип с живой пластикой штриха
$logo_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 104" width="46" height="38" role="img" aria-label="Логотип МЭҤЭ-ТҮҺҮЛ">'
    . '<path d="M10 74 C28 69 47 73 63 83 C46 79 27 79 12 85 Z" fill="#bae6fd"/>'
    . '<path d="M118 74 C100 69 81 73 65 83 C82 79 101 79 116 85 Z" fill="#93c5fd"/>'
    . '<path d="M15 65 C33 61 49 66 63 77 C48 73 32 72 17 76 Z" fill="#e0f2fe"/>'
    . '<path d="M113 65 C95 61 79 66 65 77 C80 73 96 72 111 76 Z" fill="#bae6fd"/>'
    . '<path d="M12 85 C31 80 48 83 64 92 C80 83 97 80 116 85" fill="none" stroke="#ffffff" stroke-width="2.4" stroke-linecap="round"/>'
    . '<path d="M61 74 C57 56 44 41 24 27 C37 29 49 36 58 47 C52 34 43 22 31 13 C46 18 59 29 66 44 C70 34 79 28 93 29 C88 33 85 37 86 41 C93 41 100 39 107 36 C100 46 89 52 76 55 C72 62 68 68 64 74 Z" fill="#ffffff"/>'
    . '<path d="M59 49 C51 39 41 31 29 25" fill="none" stroke="#bae6fd" stroke-width="2" stroke-linecap="round"/>'
    . '<path d="M64 46 C57 34 48 24 37 17" fill="none" stroke="#93c5fd" stroke-width="1.8" stroke-linecap="round"/>'
    . '<path d="M72 52 C78 46 86 43 96 42" fill="none" stroke="#bae6fd" stroke-width="1.8" stroke-linecap="round"/>'
    . '</svg>';
$logo_data_uri = 'data:image/svg+xml;base64,' . base64_encode($logo_svg);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>МЭҤЭ-ТҮҺҮЛ — Навигатор дополнительного образования</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --bg: #f3f6fb;
            --card: #ffffff;
            --ink: #1e293b;
            --muted: #64748b;
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --accent: #0ea5e9;
            --brand-grad: linear-gradient(135deg, var(--primary), var(--accent));
            --ok: #15803d;
            --ok-bg: #dcfce7;
            --warn: #b45309;
            --warn-bg: #fef3c7;
            --err: #b91c1c;
            --err-bg: #fee2e2;
            --border: #e2e8f0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background: var(--bg);
            color: var(--ink);
            line-height: 1.45;
        }
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            background: var(--brand-grad);
            color: #ffffff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            box-shadow: 0 4px 16px rgba(37, 99, 235, 0.25);
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #ffffff;
        }
        .brand-logo {
            height: 44px;
            width: auto;
            object-fit: contain;
            display: block;
            background: rgba(255, 255, 255, 0.16);
            border-radius: 10px;
            padding: 4px 6px;
        }
        .brand-title { font-weight: 700; font-size: 18px; letter-spacing: 0.3px; color: #ffffff; }
        .brand-sub { font-size: 12px; color: rgba(255, 255, 255, 0.88); }
        nav { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        nav a {
            text-decoration: none;
            color: #ffffff;
            font-size: 13px;

font-weight: 500;
            padding: 6px 10px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.12);
            transition: background 0.15s;
        }
        nav a:hover { background: rgba(255, 255, 255, 0.25); }
        nav a.cabinet-tab-link {
            background: #ffffff;
            color: var(--primary-dark);
            font-weight: 700;
        }
        .auth-panel { display: flex; flex-direction: column; gap: 6px; color: #ffffff; }
        .auth-tabs { display: flex; gap: 6px; }
        .tab-btn {
            border: 1px solid rgba(255, 255, 255, 0.45);
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            padding: 4px 10px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .tab-btn.active {
            background: #ffffff;
            color: var(--primary-dark);
        }
        .auth-box { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; color: #ffffff; }
        header input, header select {
            background: rgba(255, 255, 255, 0.96);
            color: var(--ink);
            border: 1px solid rgba(255, 255, 255, 0.5);
            padding: 6px 9px;
            font-size: 13px;
        }
        header .btn {
            background: #ffffff;
            color: var(--primary-dark);
            padding: 6px 12px;
            font-size: 13px;
        }
        header .btn-secondary {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }
        input, select, textarea {
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
            color: var(--ink);
        }
        textarea { width: 100%; min-height: 76px; resize: vertical; }
        .btn {
            background: var(--brand-grad);
            color: #fff;
            border: none;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn:hover { opacity: 0.94; }
        .btn-secondary {
            background: #e2e8f0;
            color: var(--ink);
        }
        .container { max-width: 1280px; margin: 24px auto; padding: 0 20px; }
        .section {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        }
        h2 { margin: 0 0 16px; font-size: 20px; display: flex; align-items: center; gap: 10px; }
        h3 { margin: 0 0 12px; font-size: 16px; }
        .alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-weight: 500; }
        .alert-ok { background: var(--ok-bg); color: var(--ok); }
        .alert-err { background: var(--err-bg); color: var(--err); }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; }
        .grid-3 { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 18px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 18px; }
        .kpi {
            background: #f8fafc;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px;
        }
        .kpi-val { font-size: 26px; font-weight: 700; color: var(--primary-dark); }
        .kpi-lbl { font-size: 13px; color: var(--muted); margin-top: 4px; }
        .card {
            border: 1px solid var(--border);
            border-radius: 12px;
            background: #fff;
            display: flex;

flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }
        .card-body { padding: 16px; }
        .badge {
            display: inline-block;
            font-size: 12px;
            padding: 3px 8px;
            border-radius: 999px;
            background: #eff6ff;
            color: var(--primary-dark);
            font-weight: 600;
            margin-bottom: 8px;
        }
        .badge-ok { background: var(--ok-bg); color: var(--ok); }
        .badge-warn { background: var(--warn-bg); color: var(--warn); }
        .meta { font-size: 13px; color: var(--muted); display: grid; gap: 4px; margin: 10px 0; }
        .next-step {
            font-size: 12px;
            background: #f8fafc;
            border-left: 3px solid var(--accent);
            padding: 8px 10px;
            border-radius: 6px;
            margin-top: 10px;
        }
        .card-foot {
            padding: 12px 16px;
            background: #f8fafc;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .filters-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; align-items: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid var(--border); padding: 9px 12px; text-align: left; font-size: 14px; }
        th { background: #f8fafc; }
        #map { width: 100%; height: 420px; border-radius: 12px; border: 1px solid var(--border); }
        .traj-step {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 8px;
            background: #eef2ff;
            color: #1e3a8a;
            font-size: 13px;
            margin: 3px 2px;
        }
        .ai-box {
            background: #f8fafc;
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            padding: 16px;
            margin-top: 14px;
        }
        .chip-btn {
            border: 1px solid var(--border);
            background: #f8fafc;
            color: var(--ink);
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            cursor: pointer;
        }
        .chip-btn:hover { background: #eff6ff; border-color: #93c5fd; }
        .hidden { display: none; }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="brand">
        <img src="<?= htmlspecialchars($logo_data_uri) ?>" alt="Логотип МЭҤЭ-ТҮҺҮЛ" class="brand-logo">
        <div>
            <div class="brand-title">МЭҤЭ-ТҮҺҮЛ</div>
            <div class="brand-sub">Единый навигатор дополнительного образования улуса</div>
        </div>
    </a>

    <nav>
        <a href="#ai-assistant"><i class="fas fa-comments"></i> ИИ-ассистент</a>
        <a href="#smart-match">Умный подбор</a>
        <a href="#catalog">Каталог</a>
        <a href="#trajectories">Траектории</a>
        <a href="#map-section">Карта</a>
        <a href="#teacher-admin">Педагогам и администрации</a>
        <a href="cabinet.php" target="_blank" rel="noopener noreferrer" class="cabinet-tab-link">
            <i class="fas fa-user-check"></i> Личный кабинет
        </a>
    </nav>

    <div class="auth-panel">
        <?php if ($current_user): ?>
            <div class="auth-box">
                <span>
                    <strong><?= htmlspecialchars($current_user['name']) ?></strong>
                    <?php if ($current_user['email']): ?> • <?= htmlspecialchars($current_user['email']) ?><?php endif; ?>
                    <?php if ($current_user['phone']): ?> • <?= htmlspecialchars($current_user['phone']) ?><?php endif; ?>
                </span>
                <a href="cabinet.php" target="_blank" rel="noopener noreferrer" class="btn">Открыть кабинет</a>
                <form method="post" style="display:inline;">

<input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-secondary">Выйти</button>
                </form>
            </div>
        <?php else: ?>
            <div class="auth-tabs">
                <button type="button" id="tab-reg" class="tab-btn active" onclick="switchAuthTab('reg')">Регистрация</button>
                <button type="button" id="tab-login" class="tab-btn" onclick="switchAuthTab('login')">Вход</button>
            </div>

            <form method="post" id="form-reg" class="auth-box">
                <input type="hidden" name="action" value="register">
                <input type="text" name="name" placeholder="Имя / семья" required style="width:130px;">
                <input type="email" name="email" placeholder="E-mail" style="width:150px;">
                <input type="tel" name="phone" placeholder="Телефон (+7...)" style="width:140px;">
                <select name="role">
                    <option value="parent_child">Ребёнок / Родитель</option>
                    <option value="teacher">Педагог</option>
                    <option value="admin">Администрация</option>
                </select>
                <input type="number" name="child_age" min="5" max="18" value="10" style="width:62px;" title="Возраст ребёнка">
                <button type="submit" class="btn">Создать</button>
            </form>

            <form method="post" id="form-login" class="auth-box hidden">
                <input type="hidden" name="action" value="login">
                <input type="text" name="login_contact" placeholder="E-mail, телефон или имя" required style="width:210px;">
                <button type="submit" class="btn">Войти</button>
            </form>
        <?php endif; ?>
    </div>
</header>

<div class="container">
    <?php if ($msg_success): ?>
        <div class="alert alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg_success) ?></div>
    <?php endif; ?>
    <?php if ($msg_error): ?>
        <div class="alert alert-err"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($msg_error) ?></div>
    <?php endif; ?>

    <!-- ИИ-ассистент по вопросам -->
    <section id="ai-assistant" class="section">
        <h2><i class="fas fa-comment-dots"></i> ИИ-ассистент по вопросам</h2>
        <p style="font-size:14px; color:var(--muted); margin-top:0;">
            Задайте вопрос о записи, возрасте, направлениях, расписании, населённых пунктах или личном кабинете — ассистент подскажет и покажет подходящие варианты.
        </p>

        <div class="filters-row" style="margin-bottom:12px;">
            <button type="button" class="chip-btn" onclick="fillAiQuestion('Как записаться на программу и посмотреть записи в личном кабинете?')">Как записаться и открыть кабинет?</button>
            <button type="button" class="chip-btn" onclick="fillAiQuestion('Какие кружки подходят ребёнку 10 лет?')">Кружки для ребёнка 10 лет</button>
            <button type="button" class="chip-btn" onclick="fillAiQuestion('Есть ли бесплатные занятия и дистанционный формат?')">Бесплатно и дистанционно</button>
            <button type="button" class="chip-btn" onclick="fillAiQuestion('Какие есть направления развития на платформе?')">Все направления</button>
        </div>

        <form method="post" action="#ai-assistant" class="filters-row" style="margin-bottom:0;">
            <input type="hidden" name="action" value="ask_ai">
            <input type="text" id="ai-question-input" name="ai_question" placeholder="Например: Как записаться на кружок по робототехнике в Майя?" value="<?= htmlspecialchars($ai_question_text) ?>" required style="flex:1; min-width:260px;">
            <button type="submit" class="btn"><i class="fas fa-paper-plane"></i> Спросить ассистента</button>
        </form>

        <?php if ($ai_reply): ?>
            <div class="ai-box">

<div style="font-size:15px; white-space:pre-line;"><?= nl2br(htmlspecialchars(strip_tags($ai_reply['answer']))) ?></div>

                <?php if (!empty($ai_reply['programs'])): ?>
                    <div style="margin-top:12px;">
                        <strong style="font-size:13px;">Подходящие программы из каталога:</strong>
                        <ul style="margin:6px 0 0; padding-left:18px; font-size:13px;">
                            <?php foreach ($ai_reply['programs'] as $rp): ?>
                                <li>
                                    <strong><?= htmlspecialchars($rp['title']) ?></strong> — <?= htmlspecialchars($rp['direction']) ?> (с. <?= htmlspecialchars($rp['settlement']) ?>, <?= (int)$rp['age_min'] ?>–<?= (int)$rp['age_max'] ?> лет, расписание: <?= htmlspecialchars($rp['schedule']) ?>, мест: <?= (int)$rp['places'] ?>)
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if (!empty($ai_reply['tips'])): ?>
                    <div style="margin-top:10px; font-size:12px; color:#0369a1;">
                        <?php foreach ($ai_reply['tips'] as $tip): ?>
                            <div><i class="fas fa-lightbulb"></i> <?= htmlspecialchars($tip) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 2 & 6. Умный подбор и ИИ-рекомендации -->
    <section id="smart-match" class="section">
        <h2><i class="fas fa-wand-magic-sparkles"></i> Умный подбор и ИИ-навигатор (5 вопросов)</h2>
        <form method="post" action="#smart-match">
            <input type="hidden" name="action" value="smart_match">
            <div class="filters-row">
                <input type="number" name="q_age" min="5" max="18" placeholder="1. Возраст (5–18)" value="<?= $smart_criteria['age'] !== null ? (int)$smart_criteria['age'] : '' ?>">

                <select name="q_interest">
                    <option value="">2. Интерес / направление...</option>
                    <?php foreach ($all_directions as $d): ?>
                        <option value="<?= htmlspecialchars($d) ?>" <?= $smart_criteria['interest'] === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="q_settlement">
                    <option value="">3. Населённый пункт...</option>
                    <?php foreach ($settlements as $s): ?>
                        <option value="<?= htmlspecialchars($s) ?>" <?= $smart_criteria['settlement'] === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="q_time">
                    <option value="">4. Удобное время...</option>
                    <option value="утро" <?= $smart_criteria['time_slot'] === 'утро' ? 'selected' : '' ?>>Утро (09:00–11:59)</option>
                    <option value="день" <?= $smart_criteria['time_slot'] === 'день' ? 'selected' : '' ?>>День (12:00–16:59)</option>
                    <option value="вечер" <?= $smart_criteria['time_slot'] === 'вечер' ? 'selected' : '' ?>>Вечер (17:00+)</option>
                    <option value="выходные" <?= $smart_criteria['time_slot'] === 'выходные' ? 'selected' : '' ?>>Выходные (Сб/Вс)</option>
                </select>

                <select name="q_level">
                    <option value="">5. Опыт...</option>
                    <option value="новичок" <?= $smart_criteria['level'] === 'новичок' ? 'selected' : '' ?>>Новичок</option>
                    <option value="есть база" <?= $smart_criteria['level'] === 'есть база' ? 'selected' : '' ?>>Есть база</option>

<option value="продвинутый" <?= $smart_criteria['level'] === 'продвинутый' ? 'selected' : '' ?>>Продвинутый</option>
                </select>

                <input type="text" name="q_text" placeholder="Пожелание (например: игры, дроны, язык)" value="<?= htmlspecialchars($smart_criteria['free_text']) ?>" style="min-width:230px;">

                <button type="submit" class="btn"><i class="fas fa-robot"></i> Подобрать с ИИ</button>
                <a href="index.php" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>

        <?php if ($has_smart_filter): ?>
            <h3>Подобранные программы (<?= count($smart_results) ?>):</h3>
            <?php if (count($smart_results) > 0): ?>
                <div class="grid-3">
                    <?php foreach ($smart_results as $p): ?>
                        <div class="card">
                            <div class="card-body">
                                <span class="badge">Совпадение: <?= (int)$p['_score'] ?>%</span>
                                <span class="badge badge-ok"><?= htmlspecialchars($p['direction']) ?></span>
                                <h3><?= htmlspecialchars($p['title']) ?></h3>
                                <p style="font-size:14px;"><?= htmlspecialchars($p['description']) ?></p>
                                <?php if (!empty($p['_reasons'])): ?>
                                    <p style="font-size:12px; color:#0369a1;"><strong>Почему подходит:</strong> <?= htmlspecialchars(implode(', ', $p['_reasons'])) ?></p>
                                <?php endif; ?>
                                <div class="meta">
                                    <span><strong>Возраст:</strong> <?= (int)$p['age_min'] ?>–<?= (int)$p['age_max'] ?> лет</span>
                                    <span><strong>Село:</strong> <?= htmlspecialchars($p['settlement']) ?> • <?= htmlspecialchars($p['org']) ?></span>
                                    <span><strong>Расписание:</strong> <?= htmlspecialchars($p['schedule']) ?> (<?= htmlspecialchars($p['format']) ?>)</span>
                                    <span><strong>Стоимость:</strong> <?= htmlspecialchars($p['price']) ?> • <strong>Мест:</strong> <?= (int)$p['places'] ?></span>
                                </div>
                                <div class="next-step"><strong>Следующий шаг:</strong> <?= htmlspecialchars($p['next_step']) ?></div>
                            </div>
                            <div class="card-foot">
                                <span>Педагог: <?= htmlspecialchars($p['teacher']) ?></span>
                                <?php if ((int)$p['places'] > 0): ?>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="enroll">
                                        <input type="hidden" name="program_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn">Записаться</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge badge-warn">Мест нет</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>По заданным параметрам программ не найдено — попробуйте расширить возраст или убрать один фильтр.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- 1. Единый каталог программ -->
    <section id="catalog" class="section">
        <h2><i class="fas fa-layer-group"></i> Единый каталог программ (<?= count($catalog_programs) ?>)</h2>
        <form method="get" action="#catalog" class="filters-row">
            <select name="f_dir">
                <option value="">Все направления (8)</option>

<?php foreach ($all_directions as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $f_dir === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="f_loc">
                <option value="">Все населённые пункты</option>
                <?php foreach ($settlements as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= $f_loc === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="f_format">
                <option value="">Любой формат</option>
                <option value="очно" <?= $f_format === 'очно' ? 'selected' : '' ?>>Очно</option>
                <option value="дистанционно" <?= $f_format === 'дистанционно' ? 'selected' : '' ?>>Дистанционно</option>
                <option value="смешанно" <?= $f_format === 'смешанно' ? 'selected' : '' ?>>Смешанно</option>
            </select>
            <input type="number" name="f_age" min="5" max="18" placeholder="Возраст" value="<?= $f_age !== null ? (int)$f_age : '' ?>" style="width:105px;">
            <button type="submit" class="btn">Фильтровать</button>
            <a href="#catalog" class="btn btn-secondary">Сброс</a>
        </form>

        <div class="grid-3">
            <?php foreach ($catalog_programs as $p): ?>
                <div class="card">
                    <div class="card-body">
                        <span class="badge"><?= htmlspecialchars($p['direction']) ?></span>
                        <h3><?= htmlspecialchars($p['title']) ?></h3>
                        <p style="font-size:14px;"><?= htmlspecialchars($p['description']) ?></p>
                        <div class="meta">
                            <span><i class="fas fa-child"></i> Возраст: <strong><?= (int)$p['age_min'] ?>–<?= (int)$p['age_max'] ?> лет</strong></span>
                            <span><i class="fas fa-location-dot"></i> Нас. пункт: <strong><?= htmlspecialchars($p['settlement']) ?></strong></span>
                            <span><i class="fas fa-building"></i> Организация: <strong><?= htmlspecialchars($p['org']) ?></strong></span>
                            <span><i class="fas fa-chalkboard-user"></i> Педагог: <strong><?= htmlspecialchars($p['teacher']) ?></strong></span>
                            <span><i class="fas fa-clock"></i> Расписание: <strong><?= htmlspecialchars($p['schedule']) ?></strong></span>
                            <span><i class="fas fa-wifi"></i> Формат: <strong><?= htmlspecialchars($p['format']) ?></strong> • Стоимость: <strong><?= htmlspecialchars($p['price']) ?></strong></span>
                            <span><i class="fas fa-chair"></i> Свободных мест: <strong><?= (int)$p['places'] ?></strong> из <?= (int)$p['total_places'] ?></span>
                        </div>
                        <div class="next-step"><strong>Траектория дальше:</strong> <?= htmlspecialchars($p['next_step']) ?></div>
                    </div>
                    <div class="card-foot">
                        <span style="font-size:12px; color:var(--muted);">Уровень: <?= htmlspecialchars($p['level']) ?></span>
                        <?php if ((int)$p['places'] > 0): ?>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="action" value="enroll">
                                <input type="hidden" name="program_id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="btn">Записаться</button>
                            </form>
                        <?php else: ?>
                            <span class="badge badge-warn">Мест нет</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

<!-- Возрастные траектории развития -->
    <section id="trajectories" class="section">
        <h2><i class="fas fa-route"></i> Возрастные траектории развития ребёнка</h2>
        <div class="grid-2">
            <?php foreach ($trajectories_meta as $ageGroup => $info): ?>
                <div class="card">
                    <div class="card-body">
                        <span class="badge"><?= htmlspecialchars($ageGroup) ?></span>
                        <h3><?= htmlspecialchars($info['logic']) ?></h3>
                        <div style="margin-top:8px;">
                            <?php foreach ($info['steps'] as $idx => $step): ?>
                                <span class="traj-step"><?= htmlspecialchars($step) ?></span>
                                <?php if ($idx < count($info['steps']) - 1): ?>
                                    <span>→</span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 3. Карта района с фильтрами по направлению и возрасту -->
    <section id="map-section" class="section">
        <h2><i class="fas fa-map-location-dot"></i> Карта кружков и организаций улуса (<?= count($map_programs) ?>)</h2>
        <form method="get" action="#map-section" class="filters-row">
            <select name="m_dir">
                <option value="">Все направления</option>
                <?php foreach ($all_directions as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $m_dir === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="m_age" min="5" max="18" placeholder="Возраст ребёнка" value="<?= $m_age !== null ? (int)$m_age : '' ?>" style="width:165px;">
            <button type="submit" class="btn">Обновить карту</button>
            <a href="#map-section" class="btn btn-secondary">Сброс</a>
        </form>
        <div id="map"></div>
    </section>

    <!-- 5 & 6. Кабинет педагога/организации и аналитический дашборд администрации -->
    <section id="teacher-admin" class="section">
        <h2><i class="fas fa-chart-line"></i> Педагогам, организациям и администрации улуса</h2>

        <div class="kpi-grid">
            <div class="kpi">
                <div class="kpi-val"><?= count($all_programs) ?></div>
                <div class="kpi-lbl">Программ в каталоге</div>
            </div>
            <div class="kpi">
                <div class="kpi-val"><?= (int)$covered_children_est ?></div>
                <div class="kpi-lbl">Записей / охваченных детей</div>
            </div>
            <div class="kpi">
                <div class="kpi-val"><?= (int)$total_free_places ?></div>
                <div class="kpi-lbl">Свободных мест всего</div>
            </div>
            <div class="kpi">
                <div class="kpi-val"><?= count($deficit_programs) ?></div>
                <div class="kpi-lbl">Программ с дефицитом мест (≤ 2)</div>
            </div>
        </div>

        <div class="grid-2">
            <!-- Добавление программы + ИИ-генерация описания -->
            <div class="card">
                <div class="card-body">
                    <h3><i class="fas fa-plus-circle"></i> Добавить программу (для педагога / организации)</h3>
                    <form method="post">
                        <input type="hidden" name="action" value="add_program">
                        <div class="filters-row">
                            <input type="text" name="title" placeholder="Название программы" required value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" style="flex:1; min-width:200px;">
                            <select name="direction">
                                <?php foreach ($all_directions as $d): ?>

<option value="<?= htmlspecialchars($d) ?>" <?= (($_POST['direction'] ?? '') === $d) ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filters-row">
                            <input type="number" name="age_min" min="5" max="18" value="<?= (int)($_POST['age_min'] ?? 8) ?>" style="width:90px;" title="Возраст от">
                            <input type="number" name="age_max" min="5" max="18" value="<?= (int)($_POST['age_max'] ?? 14) ?>" style="width:90px;" title="Возраст до">
                            <select name="settlement">
                                <?php foreach ($settlements as $s): ?>
                                    <option value="<?= htmlspecialchars($s) ?>" <?= (($_POST['settlement'] ?? '') === $s) ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="format">
                                <option value="очно">очно</option>
                                <option value="дистанционно">дистанционно</option>
                                <option value="смешанно">смешанно</option>
                            </select>
                        </div>
                        <div class="filters-row">
                            <input type="text" name="org" placeholder="Организация" value="<?= htmlspecialchars($_POST['org'] ?? 'ЦДОД «Кэскил»') ?>" style="flex:1;">
                            <input type="text" name="teacher" placeholder="Педагог" value="<?= htmlspecialchars($_POST['teacher'] ?? '') ?>" style="flex:1;">
                        </div>
                        <div class="filters-row">
                            <input type="text" name="schedule" placeholder="Расписание (например: Вт, Чт 16:00)" value="<?= htmlspecialchars($_POST['schedule'] ?? 'Вт, Чт 16:00') ?>" style="flex:1;">
                            <input type="text" name="price" placeholder="Стоимость" value="<?= htmlspecialchars($_POST['price'] ?? 'Бесплатно') ?>" style="width:120px;">
                            <input type="number" name="places" min="1" max="100" value="<?= (int)($_POST['places'] ?? 12) ?>" style="width:85px;" title="Мест">
                        </div>
                        <div class="filters-row">
                            <select name="level">
                                <option value="новичок">новичок</option>
                                <option value="есть база">есть база</option>
                                <option value="продвинутый">продвинутый</option>
                            </select>
                            <input type="text" name="next_step" placeholder="Следующий шаг траектории" value="<?= htmlspecialchars($_POST['next_step'] ?? 'Переход на проектную ступень') ?>" style="flex:1;">
                        </div>
                        <textarea name="description" placeholder="Описание программы (если оставить пустым или нажать «Сгенерировать ИИ», описание заполнится автоматически)"><?= htmlspecialchars($generated_desc ?? ($_POST['description'] ?? '')) ?></textarea>
                        <div class="filters-row" style="margin-top:10px; margin-bottom:0;">
                            <button type="submit" name="action" value="ai_desc_preview" class="btn btn-secondary"><i class="fas fa-sparkles"></i> Сгенерировать ИИ-описание</button>
                            <button type="submit" name="action" value="add_program" class="btn"><i class="fas fa-save"></i> Опубликовать программу</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Аналитика администрации по направлениям и дефициту мест -->
            <div class="card">
                <div class="card-body">

<h3><i class="fas fa-chart-pie"></i> Аналитический дашборд администрации</h3>
                    <p style="font-size:13px; color:var(--muted);">Популярность направлений по спросу и записям:</p>
                    <table>
                        <thead>
                            <tr><th>Направление</th><th>Спрос / записей</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($by_direction as $dirName => $cnt): ?>
                                <tr>
                                    <td><?= htmlspecialchars($dirName) ?></td>
                                    <td><strong><?= (int)$cnt ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <p style="font-size:13px; color:var(--muted); margin-top:14px;">Зоны дефицита мест (осталось ≤ 2 мест — кандидат на открытие доп. групп):</p>
                    <?php if (count($deficit_programs) > 0): ?>
                        <ul style="padding-left:18px; margin:6px 0; font-size:13px;">
                            <?php foreach ($deficit_programs as $dp): ?>
                                <li><strong><?= htmlspecialchars($dp['title']) ?></strong> (<?= htmlspecialchars($dp['settlement']) ?>) — свободно мест: <strong><?= (int)$dp['places'] ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p style="font-size:13px;">Критичного дефицита мест сейчас нет.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
function switchAuthTab(mode) {
    var regForm = document.getElementById('form-reg');
    var loginForm = document.getElementById('form-login');
    var tabReg = document.getElementById('tab-reg');
    var tabLogin = document.getElementById('tab-login');
    if (!regForm || !loginForm || !tabReg || !tabLogin) return;

    if (mode === 'login') {
        regForm.classList.add('hidden');
        loginForm.classList.remove('hidden');
        tabLogin.classList.add('active');
        tabReg.classList.remove('active');
    } else {
        loginForm.classList.add('hidden');
        regForm.classList.remove('hidden');
        tabReg.classList.add('active');
        tabLogin.classList.remove('active');
    }
}

function fillAiQuestion(text) {
    var input = document.getElementById('ai-question-input');
    if (!input) return;
    input.value = text;
    input.focus();
}
</script>
<script src="https://api-maps.yandex.ru/2.1/?lang=ru_RU&apikey=cbf598a5-3c9f-497f-88b0-9e6137d7f6b6" type="text/javascript"></script>
<script>
if (typeof ymaps !== "undefined") {
    ymaps.ready(function () {
        var myMap = new ymaps.Map("map", {
            center: [62.25, 130.05],
            zoom: 9,
            controls: ["zoomControl", "fullscreenControl"]
        });

        <?php foreach ($map_programs as $p): ?>
        var pm<?= (int)$p['id'] ?> = new ymaps.Placemark(
            [<?= (float)$p['lat'] ?>, <?= (float)$p['lng'] ?>],
            {
                balloonContentHeader: <?= json_encode($p['title'] . ' (' . (int)$p['age_min'] . '–' . (int)$p['age_max'] . ' лет)', JSON_UNESCAPED_UNICODE) ?>,
                balloonContentBody: <?= json_encode($p['direction'] . ' • с. ' . $p['settlement'] . ' • ' . $p['org'] . '<br>Расписание: ' . $p['schedule'] . ' (' . $p['format'] . ')', JSON_UNESCAPED_UNICODE) ?>,
                balloonContentFooter: <?= json_encode('Педагог: ' . $p['teacher'] . ' | Свободно мест: ' . (int)$p['places'], JSON_UNESCAPED_UNICODE) ?>
            },
            {
                preset: 'islands#blueEducationIcon',
                iconColor: <?= json_encode((int)$p['places'] <= 2 ? '#e11d48' : '#2563eb') ?>
            }
        );
        myMap.geoObjects.add(pm<?= (int)$p['id'] ?>);

<?php endforeach; ?>
    });
}
</script>
</body>
</html>