<?php
// api.php — handles all AJAX requests

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';

// Send JSON header AFTER session is started
header('Content-Type: application/json');

$action = $_REQUEST['action'] ?? '';

// ── User actions ──────────────────────────────────────────────
if ($action === 'set_user') {
    $name = trim($_POST['name'] ?? '');
    if (!$name) { echo json_encode(['error' => 'Name is required']); exit; }

    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE LOWER(name) = LOWER(?)');
    $stmt->execute([$name]);
    $user = $stmt->fetch();

    if (!$user) {
        $stmt = $db->prepare('INSERT INTO users (name) VALUES (?) RETURNING *');
        $stmt->execute([$name]);
        $user = $stmt->fetch();
    }

    setCurrentUser($user['id'], $user['name']);
    echo json_encode(['success' => true, 'user' => $user]);
    exit;
}

if ($action === 'logout') {
    logout();
    echo json_encode(['success' => true]);
    exit;
}

// ── All actions below require a logged-in user ────────────────
$user = getCurrentUser();
if (!$user) { echo json_encode(['error' => 'Not logged in']); exit; }
$uid = $user['id'];
$db  = getDB();

// ── Categories ────────────────────────────────────────────────
if ($action === 'get_categories') {
    $rows = $db->query('SELECT * FROM categories ORDER BY name')->fetchAll();
    echo json_encode($rows);
    exit;
}

// ── Expenses: list ────────────────────────────────────────────
if ($action === 'get_expenses') {
    // Support both GET and POST for month param
    $month = $_REQUEST['month'] ?? date('Y-m');
    // Validate format
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    [$y, $m] = explode('-', $month);

    $stmt = $db->prepare("
        SELECT e.*, c.name AS category_name
        FROM expenses e
        JOIN categories c ON c.id = e.category_id
        WHERE e.user_id = ?
          AND EXTRACT(YEAR  FROM e.expense_date) = ?
          AND EXTRACT(MONTH FROM e.expense_date) = ?
        ORDER BY e.expense_date DESC, e.id DESC
    ");
    $stmt->execute([$uid, (int)$y, (int)$m]);
    $expenses = $stmt->fetchAll();

    $stmt2 = $db->prepare("
        SELECT c.name, SUM(e.amount) AS total
        FROM expenses e
        JOIN categories c ON c.id = e.category_id
        WHERE e.user_id = ?
          AND EXTRACT(YEAR  FROM e.expense_date) = ?
          AND EXTRACT(MONTH FROM e.expense_date) = ?
        GROUP BY c.id, c.name
        ORDER BY total DESC
    ");
    $stmt2->execute([$uid, (int)$y, (int)$m]);
    $summary = $stmt2->fetchAll();

    echo json_encode(['expenses' => $expenses, 'summary' => $summary]);
    exit;
}

// ── Expenses: add ─────────────────────────────────────────────
if ($action === 'add_expense') {
    $desc   = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $cat    = (int)($_POST['category_id'] ?? 0);
    $date   = $_POST['expense_date'] ?? date('Y-m-d');

    if (!$desc || $amount <= 0 || !$cat) {
        echo json_encode(['error' => 'Invalid data']); exit;
    }

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    $stmt = $db->prepare("
        INSERT INTO expenses (user_id, category_id, description, amount, expense_date)
        VALUES (?, ?, ?, ?, ?)
        RETURNING *
    ");
    $stmt->execute([$uid, $cat, $desc, $amount, $date]);
    $row = $stmt->fetch();
    echo json_encode(['success' => true, 'expense' => $row]);
    exit;
}

// ── Expenses: update ──────────────────────────────────────────
if ($action === 'update_expense') {
    $id     = (int)($_POST['id'] ?? 0);
    $desc   = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $cat    = (int)($_POST['category_id'] ?? 0);
    $date   = $_POST['expense_date'] ?? date('Y-m-d');

    if (!$id || !$desc || $amount <= 0 || !$cat) {
        echo json_encode(['error' => 'Invalid data']); exit;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    $stmt = $db->prepare("
        UPDATE expenses
        SET description = ?, amount = ?, category_id = ?, expense_date = ?, updated_at = NOW()
        WHERE id = ? AND user_id = ?
        RETURNING *
    ");
    $stmt->execute([$desc, $amount, $cat, $date, $id, $uid]);
    $row = $stmt->fetch();

    if (!$row) {
        echo json_encode(['error' => 'Expense not found or not yours']); exit;
    }

    echo json_encode(['success' => true, 'expense' => $row]);
    exit;
}

// ── Expenses: delete ──────────────────────────────────────────
if ($action === 'delete_expense') {
    $id = (int)($_POST['id'] ?? 0);
    if (!$id) { echo json_encode(['error' => 'Invalid id']); exit; }

    $stmt = $db->prepare('DELETE FROM expenses WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);

    if ($stmt->rowCount() === 0) {
        echo json_encode(['error' => 'Expense not found or not yours']); exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

// ── Monthly stats for chart ───────────────────────────────────
if ($action === 'get_monthly_chart') {
    $year = (int)($_GET['year'] ?? date('Y'));
    $stmt = $db->prepare("
        SELECT TO_CHAR(expense_date, 'Mon') AS month_label,
               EXTRACT(MONTH FROM expense_date) AS month_num,
               SUM(amount) AS total
        FROM expenses
        WHERE user_id = ? AND EXTRACT(YEAR FROM expense_date) = ?
        GROUP BY month_label, month_num
        ORDER BY month_num
    ");
    $stmt->execute([$uid, $year]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── Income sources list ───────────────────────────────────────
if ($action === 'get_income_sources') {
    $sources = ['Salary','Freelance','Business','Investment','Gift','Bonus','Other'];
    echo json_encode($sources);
    exit;
}

// ── Income: list ──────────────────────────────────────────────
if ($action === 'get_income') {
    $month = $_REQUEST['month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
    [$y, $m] = explode('-', $month);

    $stmt = $db->prepare("
        SELECT *
        FROM income
        WHERE user_id = ?
          AND EXTRACT(YEAR  FROM income_date) = ?
          AND EXTRACT(MONTH FROM income_date) = ?
        ORDER BY income_date DESC, id DESC
    ");
    $stmt->execute([$uid, (int)$y, (int)$m]);
    $incomes = $stmt->fetchAll();

    $stmt2 = $db->prepare("
        SELECT source, SUM(amount) AS total
        FROM income
        WHERE user_id = ?
          AND EXTRACT(YEAR  FROM income_date) = ?
          AND EXTRACT(MONTH FROM income_date) = ?
        GROUP BY source
        ORDER BY total DESC
    ");
    $stmt2->execute([$uid, (int)$y, (int)$m]);
    $summary = $stmt2->fetchAll();

    echo json_encode(['income' => $incomes, 'summary' => $summary]);
    exit;
}

// ── Income: add ───────────────────────────────────────────────
if ($action === 'add_income') {
    $desc   = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $source = trim($_POST['source'] ?? 'Other');
    $date   = $_POST['income_date'] ?? date('Y-m-d');

    if (!$desc || $amount <= 0) { echo json_encode(['error' => 'Invalid data']); exit; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

    $stmt = $db->prepare("
        INSERT INTO income (user_id, description, amount, source, income_date)
        VALUES (?, ?, ?, ?, ?)
        RETURNING *
    ");
    $stmt->execute([$uid, $desc, $amount, $source, $date]);
    echo json_encode(['success' => true, 'income' => $stmt->fetch()]);
    exit;
}

// ── Income: update ────────────────────────────────────────────
if ($action === 'update_income') {
    $id     = (int)($_POST['id'] ?? 0);
    $desc   = trim($_POST['description'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $source = trim($_POST['source'] ?? 'Other');
    $date   = $_POST['income_date'] ?? date('Y-m-d');

    if (!$id || !$desc || $amount <= 0) { echo json_encode(['error' => 'Invalid data']); exit; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

    $stmt = $db->prepare("
        UPDATE income
        SET description = ?, amount = ?, source = ?, income_date = ?, updated_at = NOW()
        WHERE id = ? AND user_id = ?
        RETURNING *
    ");
    $stmt->execute([$desc, $amount, $source, $date, $id, $uid]);
    $row = $stmt->fetch();
    if (!$row) { echo json_encode(['error' => 'Income not found or not yours']); exit; }
    echo json_encode(['success' => true, 'income' => $row]);
    exit;
}

// ── Income: delete ────────────────────────────────────────────
if ($action === 'delete_income') {
    $id = (int)($_POST['id'] ?? 0);
    if (!$id) { echo json_encode(['error' => 'Invalid id']); exit; }

    $stmt = $db->prepare('DELETE FROM income WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    if ($stmt->rowCount() === 0) { echo json_encode(['error' => 'Income not found or not yours']); exit; }
    echo json_encode(['success' => true]);
    exit;
}

// ── Monthly income chart ──────────────────────────────────────
if ($action === 'get_income_monthly_chart') {
    $year = (int)($_GET['year'] ?? date('Y'));
    $stmt = $db->prepare("
        SELECT TO_CHAR(income_date, 'Mon') AS month_label,
               EXTRACT(MONTH FROM income_date) AS month_num,
               SUM(amount) AS total
        FROM income
        WHERE user_id = ? AND EXTRACT(YEAR FROM income_date) = ?
        GROUP BY month_label, month_num
        ORDER BY month_num
    ");
    $stmt->execute([$uid, $year]);
    echo json_encode($stmt->fetchAll());
    exit;
}

echo json_encode(['error' => 'Unknown action']);