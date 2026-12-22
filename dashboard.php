<?php
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// message saved before a redirect (shown only once)
$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);

// ---- HELPERS ----
// run a "SELECT SUM(...) AS total" query and return the number
function fetch_total($conn, $sql, $types, $params) {
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return (float)($row['total'] ?? 0);
}
// the same category name always gets the same colour (0 to 5)
function cat_idx($c) {
    return abs(crc32(strtolower($c))) % 6;
}

// ---- THIS MONTH AND LAST MONTH (English or Nepali, from Settings) ----
$cur = period_info(0);
$prev = period_info(-1);
$p_start = $cur['start'];
$p_end = $cur['end'];
$month_name = $cur['label'];

// ---- TOP CARDS ----
$total_balance = fetch_total($conn, "SELECT SUM(amount) AS total FROM balances WHERE user_id = ?", "i", [$user_id]);
$total_expenses = fetch_total($conn, "SELECT SUM(amount) AS total FROM expenses WHERE user_id = ?", "i", [$user_id]);
$remaining = $total_balance - $total_expenses;

$this_month = fetch_total($conn, "SELECT SUM(amount) AS total FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?", "iss", [$user_id, $cur['start'], $cur['end']]);
$last_month = fetch_total($conn, "SELECT SUM(amount) AS total FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?", "iss", [$user_id, $prev['start'], $prev['end']]);
$change = $last_month > 0 ? round(($this_month - $last_month) / $last_month * 100) : null;

// ---- BUDGET ALERTS AND BUDGET RING ----
$alerts = [];
$total_limit = 0;
$total_budget_spent = 0;

$stmt = mysqli_prepare($conn, "SELECT category, monthly_limit FROM budgets WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$budgets = mysqli_stmt_get_result($stmt);
$budget_count = mysqli_num_rows($budgets);

$spent_stmt = mysqli_prepare($conn, "SELECT SUM(amount) AS spent FROM expenses WHERE user_id = ? AND category = ? AND expense_date BETWEEN ? AND ?");

while ($b = mysqli_fetch_assoc($budgets)) {
    $cat = $b['category'];
    $limit = (float)$b['monthly_limit'];

    mysqli_stmt_bind_param($spent_stmt, "isss", $user_id, $cat, $p_start, $p_end);
    mysqli_stmt_execute($spent_stmt);
    $spent = (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($spent_stmt))['spent'] ?? 0);

    if ($limit <= 0) { continue; }

    $total_limit += $limit;
    $total_budget_spent += $spent;

    if ($spent > $limit || $spent >= $limit * 0.8) {
        $alerts[] = [
            'level' => $spent > $limit ? 'over' : 'near',
            'category' => $cat,
            'spent' => $spent,
            'limit' => $limit,
            'percent' => min(100, round($spent / $limit * 100)),
            'raw_percent' => round($spent / $limit * 100)
        ];
    }
}
usort($alerts, function ($a, $b) {
    if ($a['level'] != $b['level']) { return $a['level'] == 'over' ? -1 : 1; }
    return $b['raw_percent'] - $a['raw_percent'];
});

$ring_percent = $total_limit > 0 ? round($total_budget_spent / $total_limit * 100) : 0;
$ring_color = $ring_percent > 100 ? '#dc2626' : ($ring_percent >= 80 ? '#f59e0b' : '#16a34a');
$ring_spent = min($total_budget_spent, $total_limit);
$ring_left = max($total_limit - $total_budget_spent, 0);

// ---- SPENDING BY CATEGORY (this month) ----
$cat_rows = [];
$stmt = mysqli_prepare($conn, "SELECT category, SUM(amount) AS total FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC LIMIT 6");
mysqli_stmt_bind_param($stmt, "iss", $user_id, $p_start, $p_end);
mysqli_stmt_execute($stmt);
$cr = mysqli_stmt_get_result($stmt);
while ($c = mysqli_fetch_assoc($cr)) {
    $cat_rows[] = $c;
}
$cat_max = count($cat_rows) > 0 ? (float)$cat_rows[0]['total'] : 0;

// ---- LAST 7 DAYS ----
$from7 = date('Y-m-d', strtotime('-6 day'));
$day_totals = [];
$stmt = mysqli_prepare($conn, "SELECT expense_date AS d, SUM(amount) AS total FROM expenses WHERE user_id = ? AND expense_date >= ? GROUP BY expense_date");
mysqli_stmt_bind_param($stmt, "is", $user_id, $from7);
mysqli_stmt_execute($stmt);
$dr = mysqli_stmt_get_result($stmt);
while ($d = mysqli_fetch_assoc($dr)) {
    $day_totals[$d['d']] = (float)$d['total'];
}
$trend_labels = [];
$trend_values = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-$i day"));
    $trend_labels[] = fmt_short($day);
    $trend_values[] = $day_totals[$day] ?? 0;
}

// ---- RECENT EXPENSES ----
$stmt = mysqli_prepare($conn, "SELECT category, amount, expense_date, note FROM expenses WHERE user_id = ? ORDER BY expense_date DESC, id DESC LIMIT 5");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$recent = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Dashboard</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <?php include 'header.php'; ?>

  <div class="page">

    <?php if ($message != "") { ?>
      <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
    <?php } ?>

    <div class="dash-head">
      <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['name']); ?>!</h2>
      <p class="muted"><?php echo fmt_today(); ?></p>
    </div>

    <!-- ===== STAT CARDS ===== -->
    <div class="stats">
      <div class="stat">
        <div class="stat-icon i-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h13v4"/><path d="M3 7v11a2 2 0 0 0 2 2h14a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H5a2 2 0 0 1-2-2z"/><circle cx="16.5" cy="14.5" r="1"/></svg></div>
        <div><p>My Balance</p><h3>Rs. <?php echo number_format($total_balance, 2); ?></h3></div>
      </div>
      <div class="stat">
        <div class="stat-icon i-red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></div>
        <div><p>Total Expenses</p><h3>Rs. <?php echo number_format($total_expenses, 2); ?></h3></div>
      </div>
      <div class="stat">
        <div class="stat-icon i-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/></svg></div>
        <div><p>Remaining</p><h3 style="<?php echo $remaining < 0 ? 'color:#dc2626;' : ''; ?>">Rs. <?php echo number_format($remaining, 2); ?></h3></div>
      </div>
      <div class="stat">
        <div class="stat-icon i-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg></div>
        <div>
          <p><?php echo $month_name; ?></p>
          <h3>Rs. <?php echo number_format($this_month, 2); ?></h3>
          <?php if ($change === null) { ?>
            <small class="trend trend-none">No data last month</small>
          <?php } elseif ($change > 0) { ?>
            <small class="trend trend-bad">&#8593; <?php echo $change; ?>% vs last month</small>
          <?php } elseif ($change < 0) { ?>
            <small class="trend trend-good">&#8595; <?php echo abs($change); ?>% vs last month</small>
          <?php } else { ?>
            <small class="trend trend-none">Same as last month</small>
          <?php } ?>
        </div>
      </div>
    </div>

    <!-- ===== ROW 1: budget ring + category bars ===== -->
    <div class="grid-2">

      <div class="panel">
        <h3>Budget Used</h3>
        <p class="sub"><?php echo $month_name; ?></p>
        <?php if ($total_limit > 0) { ?>
          <div class="ring-box">
            <div class="ring-wrap">
              <canvas id="ringChart"></canvas>
              <div class="ring-center"><b><?php echo $ring_percent; ?>%</b><span>used</span></div>
            </div>
            <div class="ring-legend">
              <div><span class="dot" style="background:<?php echo $ring_color; ?>"></span> Spent <b>Rs. <?php echo number_format($total_budget_spent, 2); ?></b></div>
              <div><span class="dot" style="background:#e5e7eb"></span> Left <b>Rs. <?php echo number_format($ring_left, 2); ?></b></div>
              <div class="legend-total">Total budget <b>Rs. <?php echo number_format($total_limit, 2); ?></b></div>
            </div>
          </div>
        <?php } else { ?>
          <p class="muted">No budgets set yet. <a href="budget.php">Set one on the Budget page</a>.</p>
        <?php } ?>
      </div>

      <div class="panel">
        <h3>Spending by Category</h3>
        <p class="sub"><?php echo $month_name; ?></p>
        <?php if (count($cat_rows) > 0) { ?>
          <?php foreach ($cat_rows as $c) {
              $w = $cat_max > 0 ? round($c['total'] / $cat_max * 100) : 0; ?>
            <div class="cat-row c<?php echo cat_idx($c['category']); ?>">
              <div class="cat-top">
                <span><?php echo htmlspecialchars($c['category']); ?></span>
                <b>Rs. <?php echo number_format($c['total'], 2); ?></b>
              </div>
              <div class="cat-track"><div class="cat-fill" style="width: <?php echo $w; ?>%;"></div></div>
            </div>
          <?php } ?>
        <?php } else { ?>
          <p class="muted">No expenses this month yet.</p>
        <?php } ?>
      </div>

    </div>

    <!-- ===== ROW 2: trend + alerts ===== -->
    <div class="grid-2">

      <div class="panel">
        <h3>Spending Trend <span class="sub-inline">(Last 7 Days)</span></h3>
        <div style="position:relative; height:260px; margin-top:12px;">
          <canvas id="trendChart"></canvas>
        </div>
      </div>

      <div class="panel">
        <h3>Budget Alerts</h3>
        <p class="sub"><?php echo $month_name; ?></p>
        <?php if (count($alerts) > 0) { ?>
          <?php foreach ($alerts as $a) { ?>
            <div class="alert-item <?php echo $a['level'] == 'over' ? 'over' : ''; ?>">
              <div class="alert-top">
                <b><?php echo htmlspecialchars($a['category']); ?></b>
                <span>Rs. <?php echo number_format($a['spent'], 2); ?> / Rs. <?php echo number_format($a['limit'], 2); ?></span>
              </div>
              <div class="bar"><div class="bar-fill" style="width: <?php echo $a['percent']; ?>%;"></div></div>
              <small>
                <?php if ($a['level'] == 'over') { ?>
                  Exceeded by Rs. <?php echo number_format($a['spent'] - $a['limit'], 2); ?>
                <?php } else { ?>
                  <?php echo $a['raw_percent']; ?>% used, Rs. <?php echo number_format($a['limit'] - $a['spent'], 2); ?> left
                <?php } ?>
              </small>
            </div>
          <?php } ?>
        <?php } elseif ($budget_count > 0) { ?>
          <div class="alerts-ok">All budgets are within their limits.</div>
        <?php } else { ?>
          <p class="muted">No budgets set yet. <a href="budget.php">Set one on the Budget page</a>.</p>
        <?php } ?>
      </div>

    </div>

    <!-- ===== RECENT EXPENSES ===== -->
    <div class="panel">
      <div class="panel-head">
        <h3>Recent Expenses</h3>
        <a class="view-all" href="expenses.php">View all &rarr;</a>
      </div>
      <?php if (mysqli_num_rows($recent) > 0) { ?>
        <table>
          <tr><th>Date</th><th>Category</th><th>Note</th><th>Amount</th></tr>
          <?php while ($r = mysqli_fetch_assoc($recent)) { ?>
            <tr>
              <td><?php echo fmt_date($r['expense_date']); ?></td>
              <td><span class="tag c<?php echo cat_idx($r['category']); ?>"><?php echo htmlspecialchars($r['category']); ?></span></td>
              <td><?php echo htmlspecialchars($r['note']); ?></td>
              <td><b>Rs. <?php echo number_format($r['amount'], 2); ?></b></td>
            </tr>
          <?php } ?>
        </table>
      <?php } else { ?>
        <p class="muted">No expenses yet. <a href="expenses.php">Add your first one</a>.</p>
      <?php } ?>
    </div>

  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
  <script>
  <?php if ($total_limit > 0) { ?>
  new Chart(document.getElementById('ringChart'), {
    type: 'doughnut',
    data: {
      labels: ['Spent', 'Left'],
      datasets: [{
        data: [<?php echo $ring_spent; ?>, <?php echo $ring_left; ?>],
        backgroundColor: ['<?php echo $ring_color; ?>', '#e5e7eb'],
        borderWidth: 0
      }]
    },
    options: {
      cutout: '74%',
      maintainAspectRatio: false,
      plugins: { legend: { display: false } }
    }
  });
  <?php } ?>

  new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
      labels: <?php echo json_encode($trend_labels); ?>,
      datasets: [{
        label: 'Spent (Rs.)',
        data: <?php echo json_encode($trend_values); ?>,
        borderColor: '#16a34a',
        backgroundColor: 'rgba(22, 163, 74, 0.12)',
        fill: true,
        tension: 0.35,
        pointRadius: 4,
        pointBackgroundColor: '#16a34a'
      }]
    },
    options: {
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true } }
    }
  });
  </script>
</body>
</html>