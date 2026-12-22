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

// ---- DELETE EXPENSE ----
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = mysqli_prepare($conn, "DELETE FROM expenses WHERE id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, "ii", $id, $user_id);
    mysqli_stmt_execute($stmt);
    $_SESSION['flash'] = "Expense deleted.";
    $_SESSION['flash_type'] = "success";
    header("Location: expenses.php");
    exit;
}

$balance_ok = has_balance($conn, $user_id);

// ---- ADD EXPENSE ----
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$balance_ok) {
        $_SESSION['flash'] = "Add your balance first, then you can add expenses.";
        $_SESSION['flash_type'] = "error";
        header("Location: expenses.php");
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
    $amount = (float)$_POST['amount'];
    $date = $_POST['expense_date'];
    $note = trim($_POST['note'] ?? '');

    if ($category == '' || $category == 'Other' || strlen($category) > 50 || $amount <= 0 || !strtotime($date)) {
        $_SESSION['flash'] = "Choose a category, and enter an amount above 0 and a valid date.";
        $_SESSION['flash_type'] = "error";
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO expenses (user_id, category, amount, expense_date, note) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "isdss", $user_id, $category, $amount, $date, $note);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Expense added!";
        $_SESSION['flash_type'] = "success";
    }
    header("Location: expenses.php");
    exit;
}

// ---- FILTER ----
$f_category = $_GET['f_category'] ?? '';
$f_from = $_GET['f_from'] ?? '';
$f_to = $_GET['f_to'] ?? '';

$sql = "SELECT * FROM expenses WHERE user_id = ?";
$types = "i";
$params = [$user_id];
if ($f_category != '') { $sql .= " AND category = ?"; $types .= "s"; $params[] = $f_category; }
if ($f_from != '') { $sql .= " AND expense_date >= ?"; $types .= "s"; $params[] = $f_from; }
if ($f_to != '') { $sql .= " AND expense_date <= ?"; $types .= "s"; $params[] = $f_to; }
$sql .= " ORDER BY expense_date DESC, id DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$expenses = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Expenses</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <?php include 'header.php'; ?>

  <?php if ($message != "") { ?>
    <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
  <?php } ?>

  <div class="page">

    <?php if (!$balance_ok) { ?>
    <div class="form-box">
      <h2>Add Expense</h2>
      <p class="muted">You have no balance yet. Add your balance first, then you can add expenses.</p>
      <a class="btn" href="balance.php">Add Balance</a>
    </div>
    <?php } else { ?>
    <div class="form-box">
      <h2>Add Expense</h2>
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

        <input type="number" name="amount" placeholder="Amount" step="0.01" min="0.01" required>
        <?php date_input('expense_date', date('Y-m-d'), date('Y-m-d')); ?>
        <input type="text" name="note" placeholder="Note (optional)" maxlength="255">
        <button class="btn" type="submit">Add Expense</button>
      </form>
    </div>
    <?php } ?>

    <h2>My Expenses</h2>

    <form method="GET" class="filter">
      <select name="f_category">
        <option value="">All categories</option>
        <?php foreach ($all_categories as $c) { ?>
          <option <?php if ($f_category == $c) echo 'selected'; ?>><?php echo htmlspecialchars($c); ?></option>
        <?php } ?>
      </select>
      <?php date_input('f_from', $f_from, '', true); ?>
      <?php date_input('f_to', $f_to, '', true); ?>
      <button class="btn" type="submit">Filter</button>
      <a href="expenses.php">Reset</a>
    </form>

    <table>
      <tr><th>Date</th><th>Category</th><th>Amount</th><th>Note</th><th>Action</th></tr>
      <?php while ($e = mysqli_fetch_assoc($expenses)) { ?>
        <tr>
          <td><?php echo fmt_date($e['expense_date']); ?></td>
          <td><?php echo htmlspecialchars($e['category']); ?></td>
          <td>Rs. <?php echo number_format($e['amount'], 2); ?></td>
          <td><?php echo htmlspecialchars($e['note']); ?></td>
          <td>
            <a class="edit" href="edit_expense.php?id=<?php echo $e['id']; ?>">Edit</a>
            <a class="delete" href="#" onclick="askDelete(<?php echo $e['id']; ?>); return false;">Delete</a>
          </td>
        </tr>
      <?php } ?>
    </table>
  </div>

  <!-- Delete confirmation box -->
  <div class="modal" id="deleteModal">
    <div class="modal-box">
      <h3>Delete this expense?</h3>
      <p>This cannot be undone.</p>
      <a class="btn" id="confirmDelete" href="#">Yes, delete</a>
      <button class="btn btn-gray" type="button" onclick="closeModal()">Cancel</button>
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

  function askDelete(id) {
    document.getElementById('confirmDelete').href = 'expenses.php?delete=' + id;
    document.getElementById('deleteModal').style.display = 'flex';
  }
  function closeModal() {
    document.getElementById('deleteModal').style.display = 'none';
  }
  </script>
</body>
</html>