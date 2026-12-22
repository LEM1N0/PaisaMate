<?php
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// total spent between two dates
function total_between($conn, $user_id, $start, $end) {
    $stmt = mysqli_prepare($conn, "SELECT SUM(amount) AS total FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?");
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start, $end);
    mysqli_stmt_execute($stmt);
    return (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'] ?? 0);
}

// first and last day of one month, in the chosen calendar (English or Nepali)
function month_range($y, $m) {
    if (is_np()) {
        return [bs_to_ad($y, $m, 1), bs_to_ad($y, $m, BS_DATA[$y][$m - 1])];
    }
    $first = sprintf('%04d-%02d-01', $y, $m);
    return [$first, date('Y-m-t', strtotime($first))];
}

// which year does a date belong to?
function year_of($date) {
    if (is_np()) {
        $b = ad_to_bs($date);
        if ($b) { return $b[0]; }
    }
    return (int)substr($date, 0, 4);
}

// ---- THIS MONTH VS LAST MONTH ----
$cur = period_info(0);
$prev = period_info(-1);
$this_name = $cur['label'];
$last_name = $prev['label'];
$this_total = total_between($conn, $user_id, $cur['start'], $cur['end']);
$last_total = total_between($conn, $user_id, $prev['start'], $prev['end']);

$diff = $this_total - $last_total;
if ($last_total > 0) {
    $percent = round(abs($diff) / $last_total * 100);
    if ($diff > 0) {
        $summary = "You spent $percent% more than last month.";
    } elseif ($diff < 0) {
        $summary = "You spent $percent% less than last month. Great job!";
    } else {
        $summary = "Your spending is the same as last month.";
    }
} else {
    $summary = "No spending was recorded last month, so there is nothing to compare yet.";
}

// ---- BY CATEGORY ----
$stmt = mysqli_prepare($conn, "SELECT category,
    SUM(CASE WHEN expense_date BETWEEN ? AND ? THEN amount ELSE 0 END) AS this_month,
    SUM(CASE WHEN expense_date BETWEEN ? AND ? THEN amount ELSE 0 END) AS last_month
    FROM expenses WHERE user_id = ?
    GROUP BY category
    HAVING this_month > 0 OR last_month > 0
    ORDER BY this_month DESC");
mysqli_stmt_bind_param($stmt, "ssssi", $cur['start'], $cur['end'], $prev['start'], $prev['end'], $user_id);
mysqli_stmt_execute($stmt);
$cats = mysqli_stmt_get_result($stmt);

$labels = [];
$this_values = [];
$last_values = [];
$rows = [];
while ($c = mysqli_fetch_assoc($cats)) {
    $rows[] = $c;
    $labels[] = $c['category'];
    $this_values[] = (float)$c['this_month'];
    $last_values[] = (float)$c['last_month'];
}

// ---- YEARLY OVERVIEW ----
$current_year = year_of(date('Y-m-d'));

// years that have expenses, plus the current year
$year_list = [$current_year];
$stmt = mysqli_prepare($conn, "SELECT DISTINCT expense_date FROM expenses WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$dates = mysqli_stmt_get_result($stmt);
while ($d = mysqli_fetch_assoc($dates)) {
    $year_list[] = year_of($d['expense_date']);
}
// Nepali mode: keep only years that are in the BS table (avoids errors for very old dates)
if (is_np()) {
    $year_list = array_filter($year_list, function ($y) { return array_key_exists($y, BS_DATA); });
    if (!in_array($current_year, $year_list)) { $year_list[] = $current_year; }
}
$year_list = array_unique($year_list);
rsort($year_list);

$year = (int)($_GET['year'] ?? $current_year);
if (!in_array($year, $year_list)) { $year = $current_year; }

$year_labels = [];
$year_values = [];
$year_total = 0;
$prev_year_total = 0;
for ($m = 1; $m <= 12; $m++) {
    list($start, $end) = month_range($year, $m);
    $total = total_between($conn, $user_id, $start, $end);
    if ($total > 0) {
        $name = is_np() ? np_month_name($m) : date('M', mktime(0, 0, 0, $m, 1));
        $year_labels[] = $name . ' - Rs. ' . number_format($total);
        $year_values[] = $total;
        $year_total += $total;
    }
    // same month one year before (the Nepali table starts at 2070)
    if (!is_np() || array_key_exists($year - 1, BS_DATA)) {
        list($start, $end) = month_range($year - 1, $m);
        $prev_year_total += total_between($conn, $user_id, $start, $end);
    }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Reports</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <?php include 'header.php'; ?>

  <div class="page">

    <!-- ===== THIS MONTH VS LAST MONTH ===== -->
    <h2>This Month vs Last Month</h2>

    <div class="cards">
      <div class="card"><p><?php echo $this_name; ?></p><h3>Rs. <?php echo number_format($this_total, 2); ?></h3></div>
      <div class="card"><p><?php echo $last_name; ?></p><h3>Rs. <?php echo number_format($last_total, 2); ?></h3></div>
      <div class="card">
        <p>Difference</p>
        <h3 style="color:<?php echo $diff > 0 ? '#dc2626' : '#16a34a'; ?>">
          <?php echo ($diff > 0 ? '+' : '') . number_format($diff, 2); ?>
        </h3>
      </div>
    </div>

    <div class="warning"><?php echo $summary; ?></div>

    <?php if (count($rows) > 0) { ?>
      <div class="chart-box" style="max-width:700px;">
        <div style="position:relative; height:300px;"><canvas id="compareChart"></canvas></div>
      </div>

      <table>
        <tr>
          <th>Category</th>
          <th><?php echo $this_name; ?></th>
          <th><?php echo $last_name; ?></th>
          <th>Change</th>
        </tr>
        <?php foreach ($rows as $c) {
            $change = $c['this_month'] - $c['last_month']; ?>
          <tr>
            <td><?php echo htmlspecialchars($c['category']); ?></td>
            <td>Rs. <?php echo number_format($c['this_month'], 2); ?></td>
            <td>Rs. <?php echo number_format($c['last_month'], 2); ?></td>
            <td><?php echo ($change > 0 ? '+' : '') . number_format($change, 2); ?></td>
          </tr>
        <?php } ?>
      </table>
    <?php } else { ?>
      <p class="muted">No expenses in these two months yet.</p>
    <?php } ?>

    <!-- ===== YEARLY OVERVIEW ===== -->
    <h2 style="margin-top:40px;">Yearly Overview</h2>

    <form method="GET" class="filter">
      <select name="year" onchange="this.form.submit()">
        <?php foreach ($year_list as $yy) { ?>
          <option <?php if ($yy == $year) echo 'selected'; ?>><?php echo $yy; ?></option>
        <?php } ?>
      </select>
    </form>

    <div class="cards">
      <div class="card"><p><?php echo $year; ?> total</p><h3>Rs. <?php echo number_format($year_total, 2); ?></h3></div>
      <div class="card"><p><?php echo $year - 1; ?> total</p><h3>Rs. <?php echo number_format($prev_year_total, 2); ?></h3></div>
    </div>

    <?php if (count($year_values) > 0) { ?>
      <div class="chart-box" style="max-width:460px;">
        <div style="position:relative; height:360px;"><canvas id="yearChart"></canvas></div>
      </div>
    <?php } else { ?>
      <p class="muted">No expenses recorded in <?php echo $year; ?>.</p>
    <?php } ?>

  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>

  <?php if (count($rows) > 0) { ?>
  <script>
  new Chart(document.getElementById('compareChart'), {
    type: 'bar',
    data: {
      labels: <?php echo json_encode($labels); ?>,
      datasets: [
        { label: <?php echo json_encode($this_name); ?>, data: <?php echo json_encode($this_values); ?>, backgroundColor: '#16a34a' },
        { label: <?php echo json_encode($last_name); ?>, data: <?php echo json_encode($last_values); ?>, backgroundColor: '#9ca3af' }
      ]
    },
    options: { maintainAspectRatio: false }
  });
  </script>
  <?php } ?>

  <?php if (count($year_values) > 0) { ?>
  <script>
  new Chart(document.getElementById('yearChart'), {
    type: 'pie',
    data: {
      labels: <?php echo json_encode($year_labels); ?>,
      datasets: [{
        data: <?php echo json_encode($year_values); ?>,
        backgroundColor: ['#16a34a', '#fbbf24', '#3b82f6', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#ec4899', '#6b7280', '#84cc16', '#0ea5e9', '#a855f7']
      }]
    },
    options: { maintainAspectRatio: false }
  });
  </script>
  <?php } ?>
</body>
</html>