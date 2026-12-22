<?php
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$id = (int)($_GET['id'] ?? 0);

$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);

// ---- SAVE CHANGES ----
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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
    $note = trim($_POST['note'] ?? '');

    if ($category == '' || $category == 'Other' || strlen($category) > 50 || $amount <= 0) {
        $_SESSION['flash'] = "Choose a category and enter an amount above 0.";
        $_SESSION['flash_type'] = "error";
        header("Location: edit_expense.php?id=$id");
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE expenses SET category = ?, amount = ?, note = ? WHERE id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, "sdsii", $category, $amount, $note, $id, $user_id);
    mysqli_stmt_execute($stmt);
    $_SESSION['flash'] = "Expense updated.";
    $_SESSION['flash_type'] = "success";
    header("Location: expenses.php");
    exit;
}

// ---- GET THE EXPENSE TO EDIT ----
$stmt = mysqli_prepare($conn, "SELECT * FROM expenses WHERE id = ? AND user_id = ?");
mysqli_stmt_bind_param($stmt, "ii", $id, $user_id);
mysqli_stmt_execute($stmt);
$e = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$e) {
    header("Location: expenses.php");
    exit;
}
// is the saved category one of the user's own?
$is_custom = !in_array($e['category'], $categories);
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Edit Expense</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <?php include 'header.php'; ?>

  <?php if ($message != "") { ?>
    <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
  <?php } ?>

  <div class="page">
    <div class="form-box">
      <h2>Edit Expense</h2>
      <form method="POST">
        <!-- main list: default names + Other -->
        <select name="category" id="category" onchange="toggleOther()" required>
          <?php foreach ($categories as $c) { ?>
            <option <?php if ($e['category'] == $c) echo 'selected'; ?>><?php echo htmlspecialchars($c); ?></option>
          <?php } ?>
          <option <?php if ($is_custom) echo 'selected'; ?>>Other</option>
        </select>

        <!-- the user's own categories -->
        <select name="custom_pick" id="custom_pick" onchange="togglePick()" <?php echo $is_custom ? 'required' : 'style="display:none;"'; ?>>
          <option value="">Choose your category</option>
          <?php foreach ($custom_categories as $c) { ?>
            <option <?php if ($e['category'] == $c) echo 'selected'; ?>><?php echo htmlspecialchars($c); ?></option>
          <?php } ?>
          <option value="__new__">+ Add new category</option>
        </select>

        <input type="text" name="custom_category" id="custom_category" placeholder="Type your new category" maxlength="50" style="display:none;">

        <input type="number" name="amount" step="0.01" min="0.01" value="<?php echo $e['amount']; ?>" required>
        <p style="color:#6b7280; margin-bottom:14px;">Date: <?php echo fmt_date($e['expense_date']); ?> (cannot be changed)</p>
        <input type="text" name="note" placeholder="Note (optional)" maxlength="255" value="<?php echo htmlspecialchars($e['note']); ?>">
        <button class="btn" type="submit">Save Changes</button>
      </form>
      <p><a href="expenses.php">Cancel</a></p>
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
  </script>
</body>
</html>