<?php
// Мэҥэ-PRO — единая платформа дополнительного образования Мегино-Кангаласского улуса

$db_file = __DIR__ . '/mege_pro.sqlite';
$init_db = !file_exists($db_file);

try {
    $pdo = new PDO("sqlite:$db_file");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Ошибка подключения к базе: " . $e->getMessage());
}

if ($init_db) {
    $pdo->exec("
        CREATE TABLE programs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT, direction TEXT, age_min INTEGER, age_max INTEGER,
            settlement TEXT, org TEXT, teacher TEXT, schedule TEXT,
            format TEXT, places INTEGER, description TEXT, lat REAL, lng REAL
        );
    ");
    
    // Демо-данные
    $demo = [
        ['«Робототехника для начинающих»','Технологии и робототехника',7,10,'Майя','ЦДОД','Егоров П.Н.','Вт, Чт 15:00','очно',12,'Основы LEGO-конструирования и логики',62.04,129.76],
        ['«Алгоритмика»','Программирование и ИИ',8,10,'Майя','ЦДОД','Иванова С.Р.','Пн, Ср 16:00','очно',10,'Первые алгоритмы без компьютера',62.04,129.76],
        ['«Scratch — первые игры»','Программирование и ИИ',8,12,'Покровка','ЦДТТ','Николаев А.В.','Ср, Пт 15:30','очно',8,'Создание игр и мультфильмов',62.10,129.90],
        ['«Python для школьников»','Программирование и ИИ',11,15,'Майя','УПЦ','Степанов Д.Е.','Вт, Чт 17:00','смешанно',15,'Основы Python и проекты',62.04,129.76],
        ['«3D-моделирование»','Технологии и робототехника',10,16,'Телиги','ЦДТТ','Гаврильева М.И.','Пн 16:00','очно',6,'Blender, 3D-печать',62.28,130.10],
        ['«Анимация»','Медиа и креативные индустрии',7,14,'Майя','ЦДОД','Петрова Л.К.','Сб 12:00','очно',9,'Покадровая и цифровая анимация',62.04,129.76],
        ['«Безопасность в сети»','Кибербезопасность и цифровая грамотность',10,16,'Борогонцы','ЦПМСС','Алексеева Н.Т.','Чт 16:00','дистанционно',20,'Правила, защита данных, мошенники',62.50,130.40],
        ['«Юный инженер»','Наука и инженерия',7,13,'Табага','ЦДОД','Дьяконов В.Г.','Пт 15:00','очно',10,'Простые механизмы, опыты',62.42,130.25],
        ['«Якутский язык и фольклор»','Культура, языки и искусство',5,18,'Майя','ЦДОД','Софронова Е.П.','Ср 17:00','очно',14,'Язык, тойук, осуохай',62.04,129.76],
        ['«Туризм и краеведение»','Спорт, здоровье и туризм',10,17,'Нерюктяй','ЦДТТ','Кузьмин О.С.','Сб 11:00','очно',12,'Походы, топография, история улуса',62.60,130.55],
        ['«Веб-разработка»','Программирование и ИИ',14,17,'Майя','УПЦ','Фёдоров И.А.','Вт, Чт 18:00','смешанно',10,'HTML, CSS, JS, свой сайт',62.04,129.76],
        ['«Профессиональные пробы: ИТ»','Профессиональные пробы',12,18,'Майя','УПЦ','Григорьев Т.М.','Пн 17:00','очно',8,'Знакомство с профессиями ИТ',62.04,129.76],
    ];
    
    $st = $pdo->prepare("INSERT INTO programs (title,direction,age_min,age_max,settlement,org,teacher,schedule,format,places,description,lat,lng) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($demo as $r) {
        $st->execute($r);
    }
}

// --- Обработка записи ---
$action = $_POST['action'] ?? '';
if ($action === 'enroll' && isset($_POST['program_id'], $_POST['user_id'])) {
    $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, program_id, created_at) VALUES (?,?,datetime('now'))");
    $stmt->execute([(int)$_POST['user_id'], (int)$_POST['program_id']]);
    
    $stmt2 = $pdo->prepare("UPDATE programs SET places = places - 1 WHERE id = ? AND places > 0");
    $stmt2->execute([(int)$_POST['program_id']]);
}

// --- Подбор по фильтрам ---
$filter_dir = $_GET['dir'] ?? '';
$filter_loc = $_GET['loc'] ?? '';
$filter_age = isset($_GET['age']) ? (int)$_GET['age'] : null;

$query = "SELECT * FROM programs WHERE places > 0";
$params = [];

if (!empty($filter_dir)) {
    $query .= " AND direction LIKE ?";
    $params[] = "%{$filter_dir}%";
}
if (!empty($filter_loc)) {
    $query .= " AND settlement = ?";
    $params[] = $filter_loc;
}
if ($filter_age !== null) {
    $query .= " AND age_min <= ? AND age_max >= ?";
    $params[] = $filter_age;
    $params[] = $filter_age;
}

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$programs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Список уникальных направлений и поселений для фильтров
$stmt_dirs = $pdo->query("SELECT DISTINCT direction FROM programs ORDER BY direction");
$directions = $stmt_dirs->fetchAll(PDO::FETCH_COLUMN);

$stmt_locs = $pdo->query("SELECT DISTINCT settlement FROM programs ORDER BY settlement");
$settlements = $stmt_locs->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мэҥэ-PRO</title>
    <!-- Иконки -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f7fa; color: #333; }
        h1 { text-align: center; color: #2c3e50; margin-bottom: 30px; }
        .filters { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-bottom: 30px; }
        .filters select, .filters input { padding: 10px; border-radius: 8px; border: 1px solid #ddd; font-size: 16px; }
        .btn { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; padding: 12px 25px; cursor: pointer; border-radius: 8px; font-weight: bold; transition: transform 0.2s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4); }
        .card-container { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
        .card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.08); transition: transform 0.2s; }
        .card:hover { transform: translateY(-5px); }
        .card-body { padding: 20px; }
        .card h3 { margin: 0 0 10px 0; color: #2c3e50; }
        .meta { display: flex; gap: 15px; font-size: 0.9em; color: #7f8c8d; margin-bottom: 10px; }
        .meta span { display: flex; align-items: center; gap: 5px; }
        .desc { font-size: 0.95em; line-height: 1.5; margin-bottom: 15px; color: #555; }
        .footer-card { display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; border-top: 1px solid #eee; background: #fafafa; }
        .places { font-weight: bold; color: #27ae60; }
        form.enroll { display: inline; }
    </style>
</head>
<body>
    <h1><i class="fas fa-school"></i> Мэҥэ-PRO — Кружки Мегино-Кангаласского улуса</h1>

    <!-- Улучшенные фильтры с иконками -->
    <form method="get" class="filters">
        <select name="dir" title="Направление">
            <option value="">🧭 Направление</option>
            <?php foreach ($directions as $d): ?>
                <option value="<?= htmlspecialchars($d) ?>" <?= ($filter_dir == $d) ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
            <?php endforeach; ?>
        </select>
        
        <select name="loc" title="Населённый пункт">
            <option value="">🏠 Населённый пункт</option>
            <?php foreach ($settlements as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>" <?= ($filter_loc == $s) ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
            <?php endforeach; ?>
        </select>
        
        <input type="number" name="age" placeholder="👶 Возраст" min="5" max="18" value="<?= $filter_age ?>">
        <button type="submit" class="btn">🔍 Найти</button>
    </form>

    <?php if (count($programs) > 0): ?>
        <div class="card-container">
            <?php foreach ($programs as $p): ?>
                <div class="card">
                    <div class="card-body">
                        <h3><?= htmlspecialchars($p['title']) ?></h3>
                        <div class="meta">
                            <span><i class="fas fa-tag"></i> <?= htmlspecialchars($p['direction']) ?></span>
                            <span><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($p['settlement']) ?></span>
                            <span><i class="fas fa-user-tie"></i> <?= htmlspecialchars($p['teacher']) ?></span>
                        </div>
                        <p class="desc"><?= htmlspecialchars($p['description']) ?></p>
                    </div>
                    <div class="footer-card">
                        <div>
                            <span><i class="fas fa-clock"></i> <?= htmlspecialchars($p['schedule']) ?></span> | 
                            <span><i class="fas fa-laptop-code"></i> <?= htmlspecialchars($p['format']) ?></span>
                        </div>
                        <div class="places"><i class="fas fa-chair"></i> Мест: <?= $p['places'] ?></div>
                        <form method="post" class="enroll">
                            <input type="hidden" name="action" value="enroll">
                            <input type="hidden" name="program_id" value="<?= $p['id'] ?>">
                            <input type="hidden" name="user_id" value="1">
                            <button type="submit" class="btn" style="padding: 6px 12px; font-size: 14px;">✅ Записаться</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="text-align: center; font-size: 1.2em; color: #e74c3c;">❌ Программы не найдены. Попробуйте изменить фильтры.</p>
    <?php endif; ?>
</body>
</html>