<?php
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// message saved before the redirect (shown only once)
$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);

$balance_ok = has_balance($conn, $user_id);

// ---- POST ACTIONS ----
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // ---- DELETE BUDGET ----
    if (isset($_POST['delete_budget'])) {
        $budget_id = (int)$_POST['budget_id'];
        $stmt = mysqli_prepare($conn, "DELETE FROM budgets WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $budget_id, $user_id);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Budget removed.";
        $_SESSION['flash_type'] = "success";
        header("Location: budget.php");
        exit;
    }

    // ---- SAVE BUDGET ----
    if (!$balance_ok) {
        $_SESSION['flash'] = "Add your balance first, then you can set budgets.";
        $_SESSION['flash_type'] = "error";
        header("Location: budget.php");
        exit;
    }
    $category = trim($_POST['category']);
    if ($category == 'Other') {
        $pick = trim($_POST['custom_pick'] ?? '');
        if ($pick != '' && $pick != '__new__') {
            $category = $pick;
        } else {
            $category = ucfirst(strtolower(trim($_POST['custom_category'] ?? '')));
        }
    }
    $limit = (float)$_POST['monthly_limit'];

    if ($category == '' || $category == 'Other' || strlen($category) > 50 || $limit <= 0) {
        $_SESSION['flash'] = "Choose a category and enter a limit above 0.";
        $_SESSION['flash_type'] = "error";
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO budgets (user_id, category, monthly_limit) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE monthly_limit = ?");
        mysqli_stmt_bind_param($stmt, "isdd", $user_id, $category, $limit, $limit);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Budget saved!";
        $_SESSION['flash_type'] = "success";
    }
    header("Location: budget.php");
    exit;
}

// ---- GET MY BUDGETS ----
$stmt = mysqli_prepare($conn, "SELECT id, category, monthly_limit FROM budgets WHERE user_id = ? ORDER BY category");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$budgets = mysqli_stmt_get_result($stmt);
$period = period_info(0);
$p_start = $period['start'];
$p_end = $period['end'];

// spent this month for one category (reused inside the loop)
$spent_stmt = mysqli_prepare($conn, "SELECT SUM(amount) AS spent FROM expenses WHERE user_id = ? AND category = ? AND expense_date BETWEEN ? AND ?");
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Budget</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <?php include 'header.php'; ?>

  <?php if ($message != "") { ?>
    <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
  <?php } ?>

  <?php if (!$balance_ok) { ?>
  <div class="form-box">
    <h2>Set Monthly Budget</h2>
    <p class="muted">You have no balance yet. Add your balance first, then you can set budgets.</p>
    <a class="btn" href="balance.php">Add Balance</a>
  </div>
  <?php } else { ?>
  <div class="form-box">
    <h2>Set Monthly Budget</h2>
    <form method="POST">

      <!-- main list: default names + Other -->
      <select name="category" id="category" onchange="toggleOther()" required>
        <option value="">Choose category</option>
        <?php foreach ($categories as $c) { ?>
          <option><?php echo htmlspecialchars($c); ?></option>
        <?php } ?>
        <option>Other</option>
      </select>

      <!-- opens when Other is chosen: the user's own categories -->
      <select name="custom_pick" id="custom_pick" onchange="togglePick()" style="display:none;">
        <option value="">Choose your category</option>
        <?php foreach ($custom_categories as $c) { ?>
          <option><?php echo htmlspecialchars($c); ?></option>
        <?php } ?>
        <option value="__new__">+ Add new category</option>
      </select>

      <!-- opens for a brand new category name -->
      <input type="text" name="custom_category" id="custom_category" placeholder="Type your new category" maxlength="50" style="display:none;">

      <input type="number" name="monthly_limit" placeholder="Monthly limit" step="0.01" min="0.01" required>
      <button class="btn" type="submit">Save Budget</button>
    </form>
  </div>
  <?php } ?>

  <div class="page">
    <h2>My Budgets (<?php echo $period['label']; ?>)</h2>
    <table>
      <tr><th>Category</th><th>Monthly Limit</th><th>Spent This Month</th><th>Left</th><th>Action</th></tr>
      <?php while ($b = mysqli_fetch_assoc($budgets)) {
          $cat = $b['category'];
          mysqli_stmt_bind_param($spent_stmt, "isss", $user_id, $cat, $p_start, $p_end);
          mysqli_stmt_execute($spent_stmt);
          $spent = mysqli_fetch_assoc(mysqli_stmt_get_result($spent_stmt))['spent'] ?? 0;
          $left = $b['monthly_limit'] - $spent;
      ?>
        <tr>
          <td><?php echo htmlspecialchars($cat); ?></td>
          <td>Rs. <?php echo number_format($b['monthly_limit'], 2); ?></td>
          <td>Rs. <?php echo number_format($spent, 2); ?></td>
          <td style="<?php echo $left < 0 ? 'color:#dc2626; font-weight:bold;' : ''; ?>">Rs. <?php echo number_format($left, 2); ?></td>
          <td><a class="delete" href="#" onclick="askDeleteBudget(<?php echo $b['id']; ?>); return false;">Delete</a></td>
        </tr>
      <?php } ?>
    </table>
  </div>

  <!-- Delete budget confirmation box -->
  <div class="modal" id="deleteBudgetModal">
    <div class="modal-box">
      <h3>Remove this budget?</h3>
      <p>The limit and its warnings will be removed. Your expenses stay.</p>
      <form method="POST">
        <input type="hidden" name="delete_budget" value="1">
        <input type="hidden" name="budget_id" id="budget_id" value="">
        <button class="btn" type="submit" style="background:#dc2626;">Yes, remove</button>
      </form>
      <button class="btn btn-gray" type="button" onclick="document.getElementById('deleteBudgetModal').style.display='none'">Cancel</button>
    </div>
  </div>

  <script>
  var hasCustom = <?php echo count($custom_categories) > 0 ? 'true' : 'false'; ?>;

  function toggleOther() {
    var sel = document.getElementById('category');
    var pick = document.getElementById('custom_pick');
    var box = document.getElementById('custom_category');

    if (sel.value == 'Other') {
      if (hasCustom) {
        pick.style.display = 'block';
        pick.required = true;
        pick.value = '';
        box.style.display = 'none';
        box.required = false;
        box.value = '';
      } else {
        pick.style.display = 'none';
        pick.required = false;
        box.style.display = 'block';
        box.required = true;
      }
    } else {
      pick.style.display = 'none';
      pick.required = false;
      pick.value = '';
      box.style.display = 'none';
      box.required = false;
      box.value = '';
    }
  }

  function togglePick() {
    var pick = document.getElementById('custom_pick');
    var box = document.getElementById('custom_category');
    if (pick.value == '__new__') {
      box.style.display = 'block';
      box.required = true;
    } else {
      box.style.display = 'none';
      box.required = false;
      box.value = '';
    }
  }

  function askDeleteBudget(id) {
    document.getElementById('budget_id').value = id;
    document.getElementById('deleteBudgetModal').style.display = 'flex';
  }
  </script>
</body>
</html>