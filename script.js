const api  = url  => fetch('api.php' + url);
const post = data => fetch('api.php', { method: 'POST', body: new URLSearchParams(data) });

let currentMonth  = new Date().toISOString().slice(0, 7);
let categories    = [];
let incomeSources = [];
let currentTab    = 'expenses';

// ── Entry ──────────────────────────────────────────────────────
async function handleEntry() {
  const name = document.getElementById('entry-name').value.trim();
  if (!name) return toast('Please enter your name', 'error');

  try {
    const res  = await post({ action: 'set_user', name });
    const data = await res.json();
    if (data.error) return toast(data.error, 'error');

    document.getElementById('user-name-display').textContent = data.user.name;
    document.getElementById('entry-screen').style.display   = 'none';
    document.getElementById('app').style.display            = 'block';
    init();
  } catch (e) {
    toast('Connection error. Is the server running?', 'error');
    console.error(e);
  }
}

async function handleLogout() {
  await post({ action: 'logout' });
  location.reload();
}

document.getElementById('entry-name')?.addEventListener('keydown', e => {
  if (e.key === 'Enter') handleEntry();
});

// ── Init ───────────────────────────────────────────────────────
async function init() {
  await Promise.all([loadCategories(), loadIncomeSources()]);
  updateMonthTitle();
  await Promise.all([loadExpenses(), loadIncome()]);
  loadChart();
  loadIncomeChart();
}

async function loadCategories() {
  try {
    const res = await api('?action=get_categories');
    const data = await res.json();
    if (data.error) { console.error('Categories error:', data.error); return; }
    categories = data;
    const sel = document.getElementById('f-category');
    sel.innerHTML = categories.map(c =>
      `<option value="${c.id}">${c.name}</option>`
    ).join('');
  } catch (e) {
    console.error('loadCategories failed:', e);
  }
}

async function loadIncomeSources() {
  try {
    const res = await api('?action=get_income_sources');
    const data = await res.json();
    if (!Array.isArray(data)) return;
    incomeSources = data;
    const sel = document.getElementById('if-source');
    sel.innerHTML = incomeSources.map(s =>
      `<option value="${s}">${s}</option>`
    ).join('');
  } catch (e) {
    console.error('loadIncomeSources failed:', e);
  }
}

// ── Tab switching ──────────────────────────────────────────────
function switchTab(tab) {
  currentTab = tab;
  document.getElementById('tab-expenses').classList.toggle('active', tab === 'expenses');
  document.getElementById('tab-income').classList.toggle('active', tab === 'income');

  document.getElementById('panel-expenses').style.display  = tab === 'expenses' ? '' : 'none';
  document.getElementById('panel-income').style.display    = tab === 'income'   ? '' : 'none';
  document.getElementById('chart-expenses').style.display  = tab === 'expenses' ? '' : 'none';
  document.getElementById('chart-income').style.display    = tab === 'income'   ? '' : 'none';
  document.getElementById('summary-expenses').style.display = tab === 'expenses' ? '' : 'none';
  document.getElementById('summary-income').style.display  = tab === 'income'   ? '' : 'none';
}

// ── Month nav ──────────────────────────────────────────────────
function changeMonth(delta) {
  const d = new Date(currentMonth + '-01');
  d.setMonth(d.getMonth() + delta);
  currentMonth = d.toISOString().slice(0, 7);
  updateMonthTitle();
  loadExpenses();
  loadIncome();
}

function updateMonthTitle() {
  const d = new Date(currentMonth + '-01');
  document.getElementById('month-title').textContent =
    d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });
}

// ── Load expenses ──────────────────────────────────────────────
async function loadExpenses() {
  try {
    const res  = await api(`?action=get_expenses&month=${currentMonth}`);
    const data = await res.json();
    if (data.error) { toast(data.error, 'error'); return; }
    renderExpenses(data.expenses  ?? []);
    renderSummary(data.summary ?? []);
    updateStats(data.expenses ?? [], data.summary ?? []);
  } catch (e) {
    console.error('loadExpenses failed:', e);
  }
}

// ── Load income ────────────────────────────────────────────────
async function loadIncome() {
  try {
    const res  = await api(`?action=get_income&month=${currentMonth}`);
    const data = await res.json();
    if (data.error) { toast(data.error, 'error'); return; }
    renderIncome(data.income ?? []);
    renderIncomeSummary(data.summary ?? []);
    updateIncomeStats(data.income ?? []);
  } catch (e) {
    console.error('loadIncome failed:', e);
  }
}

// ── Render helpers ─────────────────────────────────────────────
function renderExpenses(list) {
  const el = document.getElementById('expense-list');
  if (!list.length) {
    el.innerHTML = `<div class="empty-state">
      <p>No expenses this month</p>
    </div>`;
    return;
  }
  el.innerHTML = list.map(e => `
    <div class="expense-item">
      <div class="expense-info">
        <div class="expense-desc">${escHtml(e.description)}</div>
        <div class="expense-meta">${e.category_name} · ${formatDate(e.expense_date)}</div>
      </div>
      <div class="expense-amount">${fmt(e.amount)}</div>
      <div class="expense-actions">
        <button class="btn-sm" onclick="editExpense(${e.id})">edit</button>
        <button class="btn-sm danger" onclick="deleteExpense(${e.id})">del</button>
      </div>
    </div>
  `).join('');
}

function renderIncome(list) {
  const el = document.getElementById('income-list');
  if (!list.length) {
    el.innerHTML = `<div class="empty-state">
      <p>No income recorded this month</p>
    </div>`;
    return;
  }
  el.innerHTML = list.map(i => `
    <div class="expense-item income-item">
      <div class="expense-info">
        <div class="expense-desc">${escHtml(i.description)}</div>
        <div class="expense-meta">${i.source} · ${formatDate(i.income_date)}</div>
      </div>
      <div class="expense-amount income-amount">${fmt(i.amount)}</div>
      <div class="expense-actions">
        <button class="btn-sm" onclick="editIncome(${i.id})">edit</button>
        <button class="btn-sm danger" onclick="deleteIncome(${i.id})">del</button>
      </div>
    </div>
  `).join('');
}

function renderSummary(summary) {
  const el = document.getElementById('category-summary');
  if (!summary.length) {
    el.innerHTML = `<p style="color:var(--muted);font-size:.85rem">No data yet</p>`;
    return;
  }
  const max = Math.max(...summary.map(s => parseFloat(s.total)));
  el.innerHTML = summary.map(s => `
    <div class="cat-row">
      <div class="cat-info">
        <div class="cat-name">${s.name}</div>
        <div class="cat-bar-wrap">
          <div class="cat-bar" style="width:${Math.round(parseFloat(s.total)/max*100)}%"></div>
        </div>
      </div>
      <span class="cat-amount">${fmt(s.total)}</span>
    </div>
  `).join('');
}

function renderIncomeSummary(summary) {
  const el = document.getElementById('income-summary');
  if (!summary.length) {
    el.innerHTML = `<p style="color:var(--muted);font-size:.85rem">No data yet</p>`;
    return;
  }
  const max = Math.max(...summary.map(s => parseFloat(s.total)));
  el.innerHTML = summary.map(s => `
    <div class="cat-row">
      <div class="cat-info">
        <div class="cat-name">${s.source}</div>
        <div class="cat-bar-wrap">
          <div class="cat-bar income-bar" style="width:${Math.round(parseFloat(s.total)/max*100)}%"></div>
        </div>
      </div>
      <span class="cat-amount">${fmt(s.total)}</span>
    </div>
  `).join('');
}

// ── Stats ──────────────────────────────────────────────────────
let totalExpenses = 0;
let totalIncome   = 0;

function updateStats(expenses, summary) {
  totalExpenses = expenses.reduce((a, e) => a + parseFloat(e.amount), 0);
  const [y, m] = currentMonth.split('-');
  const days   = new Date(parseInt(y), parseInt(m), 0).getDate();
  document.getElementById('stat-total').textContent = fmt(totalExpenses);
  document.getElementById('stat-count').textContent = expenses.length;
  document.getElementById('stat-avg').textContent   = fmt(days > 0 ? totalExpenses / days : 0);
  updateBalance();
}

function updateIncomeStats(income) {
  totalIncome = income.reduce((a, i) => a + parseFloat(i.amount), 0);
  document.getElementById('stat-income').textContent = fmt(totalIncome);
  updateBalance();
}

function updateBalance() {
  const balance = totalIncome - totalExpenses;
  const el      = document.getElementById('stat-balance');
  const card    = document.getElementById('stat-balance-card');
  el.textContent = fmt(balance);
  card.classList.remove('balance-positive', 'balance-negative');
  card.classList.add(balance >= 0 ? 'balance-positive' : 'balance-negative');
}

// ── Year charts ────────────────────────────────────────────────
async function loadChart() {
  try {
    const year = currentMonth.slice(0, 4);
    const res  = await api(`?action=get_monthly_chart&year=${year}`);
    const data = await res.json();
    if (!Array.isArray(data)) return;
    renderBarChart('mini-chart', data, false);
  } catch (e) {
    console.error('loadChart failed:', e);
  }
}

async function loadIncomeChart() {
  try {
    const year = currentMonth.slice(0, 4);
    const res  = await api(`?action=get_income_monthly_chart&year=${year}`);
    const data = await res.json();
    if (!Array.isArray(data)) return;
    renderBarChart('mini-chart-income', data, true);
  } catch (e) {
    console.error('loadIncomeChart failed:', e);
  }
}

function renderBarChart(elId, data, isIncome) {
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  const map = {};
  data.forEach(d => map[d.month_label] = parseFloat(d.total));
  const max    = Math.max(...Object.values(map), 1);
  const curMon = new Date(currentMonth + '-01').toLocaleString('en', { month: 'short' });

  document.getElementById(elId).innerHTML = months.map(m => {
    const val    = map[m] || 0;
    const h      = Math.round(val / max * 72);
    const active = m === curMon ? 'active' : '';
    const cls    = isIncome ? `bar-fill income-bar-fill ${active}` : `bar-fill ${active}`;
    return `<div class="bar-col">
      <div class="${cls}" style="height:${h}px" title="${m}: ${fmt(val)}"></div>
      <div class="bar-label">${m.slice(0,1)}</div>
    </div>`;
  }).join('');
}

// ── Expense Modal ──────────────────────────────────────────────
function openModal(expense = null) {
  document.getElementById('modal-title').textContent = expense ? 'Edit Expense' : 'Add Expense';
  document.getElementById('expense-id').value        = expense?.id ?? '';
  document.getElementById('f-desc').value            = expense?.description ?? '';
  document.getElementById('f-amount').value          = expense?.amount ?? '';
  document.getElementById('f-date').value            = expense?.expense_date?.slice(0,10) ?? todayStr();
  document.getElementById('f-category').value        = expense?.category_id ?? (categories[0]?.id ?? '');
  document.getElementById('modal').classList.add('open');
  setTimeout(() => document.getElementById('f-desc').focus(), 50);
}

function closeModal() {
  document.getElementById('modal').classList.remove('open');
}

document.getElementById('modal').addEventListener('click', e => {
  if (e.target === document.getElementById('modal')) closeModal();
});

async function saveExpense() {
  const id   = document.getElementById('expense-id').value;
  const desc = document.getElementById('f-desc').value.trim();
  const amt  = document.getElementById('f-amount').value;
  const date = document.getElementById('f-date').value;
  const cat  = document.getElementById('f-category').value;

  if (!desc || !amt || !date || !cat) return toast('Please fill all fields', 'error');
  if (parseFloat(amt) <= 0) return toast('Amount must be greater than 0', 'error');

  const action = id ? 'update_expense' : 'add_expense';
  const body   = { action, description: desc, amount: amt, expense_date: date, category_id: cat };
  if (id) body.id = id;

  try {
    const res  = await post(body);
    const data = await res.json();
    if (data.error) return toast(data.error, 'error');
    toast(id ? 'Expense updated!' : 'Expense added!', 'success');
    closeModal();
    loadExpenses();
    loadChart();
  } catch (e) {
    toast('Failed to save. Try again.', 'error');
    console.error(e);
  }
}

async function editExpense(id) {
  try {
    const res  = await api(`?action=get_expenses&month=${currentMonth}`);
    const data = await res.json();
    const exp  = (data.expenses ?? []).find(e => e.id == id);
    if (exp) openModal(exp);
  } catch (e) {
    console.error('editExpense failed:', e);
  }
}

async function deleteExpense(id) {
  if (!confirm('Delete this expense?')) return;
  try {
    const res  = await post({ action: 'delete_expense', id });
    const data = await res.json();
    if (data.error) return toast(data.error, 'error');
    toast('Deleted', 'success');
    loadExpenses();
    loadChart();
  } catch (e) {
    toast('Failed to delete. Try again.', 'error');
    console.error(e);
  }
}

// ── Income Modal ───────────────────────────────────────────────
function openIncomeModal(income = null) {
  document.getElementById('income-modal-title').textContent = income ? 'Edit Income' : 'Add Income';
  document.getElementById('income-id').value   = income?.id ?? '';
  document.getElementById('if-desc').value     = income?.description ?? '';
  document.getElementById('if-amount').value   = income?.amount ?? '';
  document.getElementById('if-date').value     = income?.income_date?.slice(0,10) ?? todayStr();
  document.getElementById('if-source').value   = income?.source ?? (incomeSources[0] ?? '');
  document.getElementById('income-modal').classList.add('open');
  setTimeout(() => document.getElementById('if-desc').focus(), 50);
}

function closeIncomeModal() {
  document.getElementById('income-modal').classList.remove('open');
}

document.getElementById('income-modal').addEventListener('click', e => {
  if (e.target === document.getElementById('income-modal')) closeIncomeModal();
});

async function saveIncome() {
  const id   = document.getElementById('income-id').value;
  const desc = document.getElementById('if-desc').value.trim();
  const amt  = document.getElementById('if-amount').value;
  const date = document.getElementById('if-date').value;
  const src  = document.getElementById('if-source').value;

  if (!desc || !amt || !date || !src) return toast('Please fill all fields', 'error');
  if (parseFloat(amt) <= 0) return toast('Amount must be greater than 0', 'error');

  const action = id ? 'update_income' : 'add_income';
  const body   = { action, description: desc, amount: amt, income_date: date, source: src };
  if (id) body.id = id;

  try {
    const res  = await post(body);
    const data = await res.json();
    if (data.error) return toast(data.error, 'error');
    toast(id ? 'Income updated!' : 'Income added!', 'success');
    closeIncomeModal();
    loadIncome();
    loadIncomeChart();
  } catch (e) {
    toast('Failed to save. Try again.', 'error');
    console.error(e);
  }
}

async function editIncome(id) {
  try {
    const res  = await api(`?action=get_income&month=${currentMonth}`);
    const data = await res.json();
    const inc  = (data.income ?? []).find(i => i.id == id);
    if (inc) openIncomeModal(inc);
  } catch (e) {
    console.error('editIncome failed:', e);
  }
}

async function deleteIncome(id) {
  if (!confirm('Delete this income entry?')) return;
  try {
    const res  = await post({ action: 'delete_income', id });
    const data = await res.json();
    if (data.error) return toast(data.error, 'error');
    toast('Deleted', 'success');
    loadIncome();
    loadIncomeChart();
  } catch (e) {
    toast('Failed to delete. Try again.', 'error');
    console.error(e);
  }
}

// ── Helpers ────────────────────────────────────────────────────
function fmt(n) {
  return '₱' + parseFloat(n).toLocaleString('en-PH', {
    minimumFractionDigits: 2, maximumFractionDigits: 2
  });
}
function todayStr()    { return new Date().toISOString().slice(0, 10); }
function formatDate(d) { return new Date(d + 'T00:00:00').toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }); }
function escHtml(s)    { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

function toast(msg, type = '') {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.className   = `toast ${type} show`;
  setTimeout(() => el.classList.remove('show'), 3000);
}