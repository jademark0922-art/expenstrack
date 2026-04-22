<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';

$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Expense Tracker</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<!-- ════════ ENTRY SCREEN ════════ -->
<div id="entry-screen" <?= $user ? 'style="display:none"' : '' ?>>
  <div class="entry-card">
    <div class="entry-logo">M</div>
    <h1>Expense Tracker</h1>
    <p>Enter your name to track your personal expenses &amp; income</p>
    <input type="text" id="entry-name" placeholder="Your name…" autocomplete="off" />
    <button class="btn-primary" onclick="handleEntry()">Continue →</button>
  </div>
</div>

<!-- ════════ APP ════════ -->
<div id="app" <?= $user ? 'style="display:block"' : 'style="display:none"' ?>>

  <nav class="topbar">
    <div class="topbar-brand">
      <span>Expense Tracker</span>
    </div>
    <div class="topbar-right">
      <div class="user-chip">
        <span>O</span>
        <span id="user-name-display"><?= htmlspecialchars($user['name'] ?? '') ?></span>
      </div>
      <button class="btn-logout" onclick="handleLogout()">Sign out</button>
    </div>
  </nav>

  <div class="main-content">

    <!-- Month navigation -->
    <div class="month-nav">
      <h2 id="month-title">Loading…</h2>
      <div class="nav-arrows">
        <button class="btn-icon" onclick="changeMonth(-1)">‹</button>
        <button class="btn-icon" onclick="changeMonth(1)">›</button>
      </div>
    </div>

    <!-- Stat cards -->
    <div class="stats-row">
      <div class="stat-card accent">
        <div class="stat-label">Total Spent</div>
        <div class="stat-value" id="stat-total">₱0.00</div>
      </div>
      <div class="stat-card income-card">
        <div class="stat-label">Total Income</div>
        <div class="stat-value" id="stat-income">₱0.00</div>
      </div>
      <div class="stat-card" id="stat-balance-card">
        <div class="stat-label">Net Balance</div>
        <div class="stat-value" id="stat-balance">₱0.00</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Transactions</div>
        <div class="stat-value" id="stat-count">0</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Daily Average</div>
        <div class="stat-value" id="stat-avg">₱0.00</div>
      </div>
    </div>

    <!-- Tabs -->
    <div class="tab-bar">
      <button class="tab-btn active" id="tab-expenses" onclick="switchTab('expenses')"> Expenses</button>
      <button class="tab-btn" id="tab-income" onclick="switchTab('income')"> Income</button>
    </div>

    <!-- Main grid -->
    <div class="grid-2">

      <!-- Left: Expense list -->
      <div class="card" id="panel-expenses">
        <div class="card-header">
          <h3>Expenses</h3>
          <button class="btn-add" onclick="openModal()">＋ Add Expense</button>
        </div>
        <div class="expense-list" id="expense-list">
          <div class="empty-state">
            <div class="empty-icon">emp</div>
            <p>Loading expenses…</p>
          </div>
        </div>
      </div>

      <!-- Left: Income list (hidden by default) -->
      <div class="card" id="panel-income" style="display:none">
        <div class="card-header">
          <h3>Income</h3>
          <button class="btn-add income-add" onclick="openIncomeModal()">＋ Add Income</button>
        </div>
        <div class="expense-list" id="income-list">
          <div class="empty-state">
            <div class="empty-icon">emp</div>
            <p>Loading income…</p>
          </div>
        </div>
      </div>

      <!-- Right: Summary + Chart -->
      <div style="display:flex;flex-direction:column;gap:1.2rem;">

        <div class="card" id="chart-expenses">
          <div class="card-header"><h3>Expenses This Year</h3></div>
          <div class="chart-wrap">
            <div class="mini-chart" id="mini-chart"></div>
          </div>
        </div>

        <div class="card" id="chart-income" style="display:none">
          <div class="card-header"><h3>Income This Year</h3></div>
          <div class="chart-wrap">
            <div class="mini-chart" id="mini-chart-income"></div>
          </div>
        </div>

        <div class="card" id="summary-expenses">
          <div class="card-header"><h3>By Category</h3></div>
          <div class="category-list" id="category-summary">
            <p style="color:var(--muted);font-size:.85rem">No data yet</p>
          </div>
        </div>

        <div class="card" id="summary-income" style="display:none">
          <div class="card-header"><h3>By Source</h3></div>
          <div class="category-list" id="income-summary">
            <p style="color:var(--muted);font-size:.85rem">No data yet</p>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<!-- ════════ ADD/EDIT EXPENSE MODAL ════════ -->
<div class="modal-backdrop" id="modal">
  <div class="modal">
    <h3 id="modal-title">Add Expense</h3>
    <input type="hidden" id="expense-id">
    <div class="form-group">
      <label>Description</label>
      <input type="text" id="f-desc" placeholder="e.g. Lunch at carinderia" autocomplete="off">
    </div>
    <div class="form-row">
      <div class="form-group">
        <label>Amount (₱)</label>
        <input type="number" id="f-amount" step="0.01" min="0.01" placeholder="0.00">
      </div>
      <div class="form-group">
        <label>Date</label>
        <input type="date" id="f-date">
      </div>
    </div>
    <div class="form-group">
      <label>Category</label>
      <select id="f-category"></select>
    </div>
    <div class="modal-actions">
      <button class="btn-secondary" onclick="closeModal()">Cancel</button>
      <button class="btn-submit" onclick="saveExpense()">Save Expense</button>
    </div>
  </div>
</div>

<!-- ════════ ADD/EDIT INCOME MODAL ════════ -->
<div class="modal-backdrop" id="income-modal">
  <div class="modal">
    <h3 id="income-modal-title">Add Income</h3>
    <input type="hidden" id="income-id">
    <div class="form-group">
      <label>Description</label>
      <input type="text" id="if-desc" placeholder="e.g. Monthly salary" autocomplete="off">
    </div>
    <div class="form-row">
      <div class="form-group">
        <label>Amount (₱)</label>
        <input type="number" id="if-amount" step="0.01" min="0.01" placeholder="0.00">
      </div>
      <div class="form-group">
        <label>Date</label>
        <input type="date" id="if-date">
      </div>
    </div>
    <div class="form-group">
      <label>Source</label>
      <select id="if-source"></select>
    </div>
    <div class="modal-actions">
      <button class="btn-secondary" onclick="closeIncomeModal()">Cancel</button>
      <button class="btn-submit income-submit" onclick="saveIncome()">Save Income</button>
    </div>
  </div>
</div>

<!-- Toast -->
<div class="toast" id="toast"></div>

<script src="script.js"></script>
<script>
<?php if ($user): ?>
  init();
<?php endif; ?>
</script>
</body>
</html>