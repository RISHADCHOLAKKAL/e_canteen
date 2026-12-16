<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['student_staff', 'guest', 'admin', 'kitchen'], true);

$action = $_GET['action'] ?? 'list';
$userId = current_user_id();
$isStudentStaff = is_student_or_staff();

if ($action === 'list') {
    $q = trim($_GET['q'] ?? '');
    $cat = trim($_GET['category'] ?? 'all');
    $veg = trim($_GET['veg'] ?? 'all');
    $avail = trim($_GET['avail'] ?? 'all');
    $maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
    $sort = $_GET['sort'] ?? 'popular';

    $where = ['1=1'];
    $params = [];

    if ($q !== '') {
        $where[] = "(f.name LIKE ? OR f.description LIKE ? OR c.name LIKE ?)";
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if ($cat !== '' && $cat !== 'all') {
        $where[] = "c.slug = ?";
        $params[] = $cat;
    }
    if ($veg === 'veg') {
        $where[] = "f.is_veg = 1";
    } elseif ($veg === 'non_veg') {
        $where[] = "f.is_veg = 0";
    }
    if ($avail === 'in_stock') {
        $where[] = "f.is_available = 1 AND f.stock_qty > 0";
    }
    if ($maxPrice !== null) {
        $priceCol = $isStudentStaff ? 'f.student_price' : 'f.normal_price';
        $where[] = "$priceCol <= ?";
        $params[] = $maxPrice;
    }

    $orderSql = match ($sort) {
        'rating'     => 'f.avg_rating DESC, f.rating_count DESC',
        'price_low'  => ($isStudentStaff ? 'f.student_price' : 'f.normal_price') . ' ASC',
        'price_high' => ($isStudentStaff ? 'f.student_price' : 'f.normal_price') . ' DESC',
        default      => 'f.is_bestseller DESC, f.popularity_score DESC',
    };

    $favIds = [];
    if ($isStudentStaff && $userId) {
        $favRows = db_fetch_all("SELECT food_item_id FROM favorites WHERE user_id = ?", [$userId]);
        $favIds = array_map(fn($r) => (int)$r['food_item_id'], $favRows);
    }

    $sql = "SELECT f.*, c.name AS category_name, c.slug AS category_slug
            FROM food_items f
            JOIN categories c ON c.id = f.category_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY $orderSql";
    $items = db_fetch_all($sql, $params);
    foreach ($items as &$it) {
        $it['id'] = (int)$it['id'];
        $it['stock_qty'] = (int)$it['stock_qty'];
        $it['is_available'] = (int)$it['is_available'];
        $it['normal_price'] = (float)$it['normal_price'];
        $it['student_price'] = (float)$it['student_price'];
        $it['effective_price'] = $isStudentStaff ? (float)$it['student_price'] : (float)$it['normal_price'];
        $it['is_favorite'] = in_array((int)$it['id'], $favIds, true);
        $it['sold_out'] = ($it['is_available'] !== 1 || $it['stock_qty'] <= 0);
    }
    json_response(['ok' => true, 'items' => $items, 'is_student_staff' => $isStudentStaff, 'is_guest' => is_guest()]);
}

if ($action === 'toggle_favorite' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_api_csrf();
    if (!$isStudentStaff || !$userId) {
        json_response(['ok' => false, 'error' => 'Only Students & Staff can save favorites.'], 403);
    }
    $data = read_json_input();
    $foodId = (int)($data['food_item_id'] ?? 0);
    if ($foodId <= 0) {
        json_response(['ok' => false, 'error' => 'Invalid food item.'], 400);
    }
    $exists = db_fetch_one("SELECT id FROM favorites WHERE user_id = ? AND food_item_id = ?", [$userId, $foodId]);
    if ($exists) {
        db_execute("DELETE FROM favorites WHERE id = ?", [$exists['id']]);
        json_response(['ok' => true, 'favorited' => false]);
    } else {
        db_execute("INSERT INTO favorites (user_id, food_item_id) VALUES (?, ?)", [$userId, $foodId]);
        json_response(['ok' => true, 'favorited' => true]);
    }
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);

