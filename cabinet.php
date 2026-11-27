<?php
session_start();

// МЭҤЭ-ТҮҺҮЛ — Отдельное окно личного кабинета ребёнка и родителя

$db_file = __DIR__ . '/mege_tusul_v2.sqlite';
if (!file_exists($db_file)) {
    die("База данных не найдена. Сначала откройте главную страницу index.php для инициализации.");
}

try {
    $pdo = new PDO("sqlite:$db_file");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Ошибка подключения к базе данных: " . htmlspecialchars($e->getMessage()));
}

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

$msg_success = null;
$msg_error = null;
$action = $_POST['action'] ?? '';

if ($action === 'login') {
    $loginInput = trim($_POST['login_contact'] ?? '');
    if ($loginInput === '') {
        $msg_error = "Введите E-mail, номер телефона или имя.";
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
            $msg_success = "Вы вошли в личный кабинет как «{$u['name']}».";
        } else {
            $msg_error = "Аккаунт не найден. Зарегистрируйтесь на главной странице или в форме ниже.";
        }
    }
}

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
        $msg_error = "Укажите E-mail или номер телефона.";
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg_error = "Введите корректный E-mail.";
    } elseif ($phone !== '' && !is_valid_phone($phone)) {
        $msg_error = "Введите корректный номер телефона.";
    } else {
        $dupStmt = $pdo->prepare("SELECT id FROM users WHERE (email != '' AND email = ?) OR (phone != '' AND phone = ?) OR name = ?");
        $dupStmt->execute([$email, $phone, $name]);
        if ($dupStmt->fetch()) {
            $msg_error = "Такой пользователь уже зарегистрирован. Используйте форму входа.";
        } else {
            $ins = $pdo->prepare("INSERT INTO users (name, email, phone, role, child_age) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$name, $email, $phone, $role, $childAge]);
            $newId = (int)$pdo->lastInsertId();
            $_SESSION['user_id'] = $newId;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_role'] = $role;
            $msg_success = "Аккаунт «{$name}» создан!";
        }
    }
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

if ($action === 'save_interests' && $user_id) {
    $selected_dirs = $_POST['interests'] ?? [];
    $child_age = max(5, min(18, (int)($_POST['child_age'] ?? 10)));
    $rawEmail = trim($_POST['email'] ?? '');
    $rawPhone = trim($_POST['phone'] ?? '');
    $email = $rawEmail !== '' ? normalize_email($rawEmail) : '';
    $phone = $rawPhone !== '' ? normalize_phone($rawPhone) : '';

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg_error = "Некорректный формат E-mail.";
    } elseif ($phone !== '' && !is_valid_phone($phone)) {
        $msg_error = "Некорректный формат номера телефона.";
    } else {
        $interests_str = implode(', ', array_map('trim', $selected_dirs));
        $pdo->prepare("UPDATE users SET interests = ?, child_age = ?, email = ?, phone = ? WHERE id = ?")
            ->execute([$interests_str, $child_age, $email, $phone, $user_id]);
        $stUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stUser->execute([$user_id]);
        $current_user = $stUser->fetch();
        $msg_success = "Профиль, контакты и интересы сохранены.";
    }
}

if ($action === 'cancel_enroll' && isset($_POST['enrollment_id']) && $user_id) {
    $enr_id = (int)$_POST['enrollment_id'];
    $pdo->beginTransaction();
    try {
        $stEnr = $pdo->prepare("SELECT program_id FROM enrollments WHERE id = ? AND user_id = ?");
        $stEnr->execute([$enr_id, $user_id]);
        $row = $stEnr->fetch();
        if ($row) {
            $pdo->prepare("DELETE FROM enrollments WHERE id = ? AND user_id = ?")->execute([$enr_id, $user_id]);
            $pdo->prepare("UPDATE programs SET places = MIN(total_places, places + 1) WHERE id = ?")->execute([$row['program_id']]);
            $pdo->commit();
            $msg_success = "Запись отменена, свободное место возвращено в каталог.";
        } else {
            $pdo->rollBack();
            $msg_error = "Запись не найдена.";
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg_error = "Ошибка при отмене записи: " . $e->getMessage();
    }
}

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

$logo_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 104" width="44" height="36" role="img" aria-label="Логотип МЭҤЭ-ТҮҺҮЛ">'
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
    <title>Личный кабинет — МЭҤЭ-ТҮҺҮЛ</title>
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
            background: var(--brand-grad);
            color: #ffffff;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #ffffff;
        }
        .brand-logo {
            height: 42px;
            width: auto;
            background: rgba(255, 255, 255, 0.16);
            border-radius: 10px;
            padding: 4px 6px;
        }
        .container { max-width: 1160px; margin: 24px auto; padding: 0 20px; }
        .section {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 20px;
        }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap: 18px; }
        .box { background: #f8fafc; border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
        input, select {
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
            color: var(--ink);
        }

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
        header .btn { background: #ffffff; color: var(--primary-dark); }
        .btn-danger { background: #dc2626; color: #fff; }
        .alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 500; }
        .alert-ok { background: var(--ok-bg); color: var(--ok); }
        .alert-err { background: var(--err-bg); color: var(--err); }
        .checkbox-group { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 14px; }
        .checkbox-group label { font-size: 13px; background: #fff; padding: 6px 10px; border-radius: 8px; border: 1px solid var(--border); cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid var(--border); padding: 9px 12px; text-align: left; font-size: 14px; }
        th { background: #f8fafc; }
    </style>
</head>
<body>
<header>
    <a href="index.php" class="brand">
        <img src="<?= htmlspecialchars($logo_data_uri) ?>" alt="Логотип МЭҤЭ-ТҮҺҮЛ" class="brand-logo">
        <div>
            <div style="font-weight:700; font-size:18px;">МЭҤЭ-ТҮҺҮЛ • Личный кабинет</div>
            <div style="font-size:12px; opacity:0.9;">Профиль ребёнка и родителя, траектория и записи</div>
        </div>
    </a>
    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <a href="index.php" class="btn"><i class="fas fa-arrow-left"></i> На главную</a>
        <button type="button" onclick="window.close()" class="btn"><i class="fas fa-times"></i> Закрыть окно</button>
    </div>
</header>

<div class="container">
    <?php if ($msg_success): ?>
        <div class="alert alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg_success) ?></div>
    <?php endif; ?>
    <?php if ($msg_error): ?>
        <div class="alert alert-err"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($msg_error) ?></div>
    <?php endif; ?>

    <?php if (!$current_user): ?>
        <section class="section">
            <h2>Вход или регистрация в личном кабинете</h2>
            <div class="grid-2">
                <div class="box">
                    <h3>Войти по E-mail, телефону или имени</h3>
                    <form method="post" style="display:flex; gap:8px; flex-wrap:wrap;">
                        <input type="hidden" name="action" value="login">
                        <input type="text" name="login_contact" placeholder="E-mail, телефон или имя" required style="flex:1; min-width:200px;">
                        <button type="submit" class="btn">Войти</button>
                    </form>
                </div>
                <div class="box">
                    <h3>Быстрая регистрация</h3>
                    <form method="post" style="display:flex; gap:8px; flex-wrap:wrap;">
                        <input type="hidden" name="action" value="register">
                        <input type="text" name="name" placeholder="Имя / семья" required style="flex:1; min-width:140px;">
                        <input type="email" name="email" placeholder="E-mail" style="flex:1; min-width:150px;">
                        <input type="tel" name="phone" placeholder="Телефон" style="flex:1; min-width:140px;">
                        <input type="number" name="child_age" min="5" max="18" value="10" style="width:72px;">
                        <button type="submit" class="btn">Создать</button>
                    </form>
                </div>
            </div>
        </section>
    <?php else: ?>
        <section class="section">

<h2><i class="fas fa-user-check"></i> Профиль: <?= htmlspecialchars($current_user['name']) ?></h2>
            <div class="grid-2">
                <div class="box">
                    <h3>Контакты, возраст и интересы</h3>
                    <form method="post">
                        <input type="hidden" name="action" value="save_interests">
                        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                            <input type="email" name="email" placeholder="E-mail" value="<?= htmlspecialchars($current_user['email']) ?>" style="flex:1; min-width:170px;">
                            <input type="tel" name="phone" placeholder="Телефон" value="<?= htmlspecialchars($current_user['phone']) ?>" style="flex:1; min-width:150px;">
                            <label style="font-size:13px;">Возраст:
                                <input type="number" name="child_age" min="5" max="18" value="<?= (int)$current_user['child_age'] ?>" style="width:72px;">
                            </label>
                        </div>
                        <div class="checkbox-group">
                            <?php
                            $savedList = array_map('trim', explode(',', (string)$current_user['interests']));
                            foreach ($all_directions as $d):
                                $checked = in_array($d, $savedList, true);
                            ?>
                                <label>
                                    <input type="checkbox" name="interests[]" value="<?= htmlspecialchars($d) ?>" <?= $checked ? 'checked' : '' ?>>
                                    <?= htmlspecialchars($d) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn">Сохранить изменения</button>
                    </form>
                </div>

                <div class="box">
                    <h3>Достижения и рекомендуемая траектория</h3>
                    <p><strong>E-mail:</strong> <?= htmlspecialchars($current_user['email'] ?: 'Не указан') ?></p>
                    <p><strong>Телефон:</strong> <?= htmlspecialchars($current_user['phone'] ?: 'Не указан') ?></p>
                    <p><strong>Интересы:</strong> <?= htmlspecialchars($current_user['interests'] ?: 'Не выбраны') ?></p>
                    <p><strong>Достижения:</strong> <?= htmlspecialchars($current_user['achievements']) ?></p>
                    <?php
                    $ageVal = (int)$current_user['child_age'];
                    $matchedTraj = null;
                    foreach ($trajectories_meta as $label => $tr) {
                        if ($ageVal >= $tr['range'][0] && $ageVal <= $tr['range'][1]) {
                            $matchedTraj = ['label' => $label, 'steps' => $tr['steps']];
                            break;
                        }
                    }
                    if ($matchedTraj):
                    ?>
                        <p><strong>Следующие шаги (<?= htmlspecialchars($matchedTraj['label']) ?>):</strong><br>
                        <?= htmlspecialchars(implode(' → ', $matchedTraj['steps'])) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="section">
            <h2><i class="fas fa-calendar-check"></i> Мои записи, посещаемость и прогресс</h2>
            <?php if (count($my_enrollments) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Программа</th>
                            <th>Направление</th>
                            <th>Нас. пункт и расписание</th>
                            <th>Посещаемость</th>
                            <th>Прогресс</th>
                            <th>Следующий шаг</th>
                            <th>Действие</th>
                        </tr>

</thead>
                    <tbody>
                        <?php foreach ($my_enrollments as $enr): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($enr['title']) ?></strong></td>
                                <td><?= htmlspecialchars($enr['direction']) ?></td>
                                <td><?= htmlspecialchars($enr['settlement']) ?> • <?= htmlspecialchars($enr['schedule']) ?></td>
                                <td><?= (int)$enr['attendance_pct'] ?>%</td>
                                <td><?= htmlspecialchars($enr['progress_note']) ?></td>
                                <td><?= htmlspecialchars($enr['next_step']) ?></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="cancel_enroll">
                                        <input type="hidden" name="enrollment_id" value="<?= (int)$enr['enroll_id'] ?>">
                                        <button type="submit" class="btn btn-danger">Отменить</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Вы пока ни на одну программу не записаны. Перейдите в <a href="index.php#catalog">каталог программ</a> и выберите кружок.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
</body>
</html>

