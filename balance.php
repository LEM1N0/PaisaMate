<?php
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);

// ---- POST ACTIONS ----
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // ---- CLEAR ALL BALANCE ----
    if (isset($_POST['reset_balance'])) {
        $stmt = mysqli_prepare($conn, "DELETE FROM balances WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Balance cleared.";
        $_SESSION['flash_type'] = "success";
        header("Location: balance.php");
        exit;
    }

    // ---- DELETE ONE ENTRY ----
    if (isset($_POST['delete_entry'])) {
        $entry_id = (int)$_POST['entry_id'];
        $stmt = mysqli_prepare($conn, "DELETE FROM balances WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $entry_id, $user_id);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Entry removed.";
        $_SESSION['flash_type'] = "success";
        header("Location: balance.php");
        exit;
    }

    // ---- ADD BALANCE ----
    $amount = (float)$_POST['amount'];
    $date = $_POST['balance_date'];

    if ($amount <= 0 || !strtotime($date)) {
        $_SESSION['flash'] = "Enter a valid amount and date.";
        $_SESSION['flash_type'] = "error";
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO balances (user_id, amount, balance_date) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "ids", $user_id, $amount, $date);
        mysqli_stmt_execute($stmt);
        $_SESSION['flash'] = "Balance added!";
        $_SESSION['flash_type'] = "success";
    }
    header("Location: balance.php");
    exit;
}

// ---- TOTAL AND LIST ----
$stmt = mysqli_prepare($conn, "SELECT SUM(amount) AS total FROM balances WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$total_balance = (float)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'] ?? 0);

$stmt = mysqli_prepare($conn, "SELECT id, amount, balance_date FROM balances WHERE user_id = ? ORDER BY balance_date DESC, id DESC");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$entries = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Add Balance</title>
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
      <h2>Add Balance</h2>
      <p class="muted">Money you have available. Your dashboard subtracts your expenses from it.</p>
    </div>

    <div class="balance-grid">

      <div>
        <div class="panel form-box side-form">
          <h3>New balance entry</h3>
          <form method="POST">
            <input type="number" name="amount" placeholder="Amount" step="0.01" min="0.01" required>
            <?php date_input('balance_date', date('Y-m-d'), date('Y-m-d')); ?>
            <button class="btn" type="submit">Add Balance</button>
          </form>
          <button class="btn btn-gray" type="button" style="margin-top:10px;" onclick="document.getElementById('resetModal').style.display='flex'">Clear Balance</button>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <h3>Balance entries</h3>
          <b>Total: Rs. <?php echo number_format($total_balance, 2); ?></b>
        </div>
        <?php if (mysqli_num_rows($entries) > 0) { ?>
          <table>
            <tr><th>Date</th><th>Amount</th><th>Action</th></tr>
            <?php while ($e = mysqli_fetch_assoc($entries)) { ?>
              <tr>
                <td><?php echo fmt_date($e['balance_date']); ?></td>
                <td><b>Rs. <?php echo number_format($e['amount'], 2); ?></b></td>
                <td><a class="delete" href="#" onclick="askDeleteEntry(<?php echo $e['id']; ?>); return false;">Delete</a></td>
              </tr>
            <?php } ?>
          </table>
        <?php } else { ?>
          <p class="muted">No balance added yet. Add your first entry on the left.</p>
        <?php } ?>
      </div>

    </div>
  </div>

  <!-- Clear all confirmation box -->
  <div class="modal" id="resetModal">
    <div class="modal-box">
      <h3>Clear your balance?</h3>
      <p>All balance entries will be removed. Your expenses stay.</p>
      <form method="POST">
        <input type="hidden" name="reset_balance" value="1">
        <button class="btn" type="submit" style="background:#dc2626;">Yes, clear</button>
      </form>
      <button class="btn btn-gray" type="button" onclick="document.getElementById('resetModal').style.display='none'">Cancel</button>
    </div>
  </div>

  <!-- Delete one entry confirmation box -->
  <div class="modal" id="deleteEntryModal">
    <div class="modal-box">
      <h3>Remove this entry?</h3>
      <p>The amount will be taken out of your balance.</p>
      <form method="POST">
        <input type="hidden" name="delete_entry" value="1">
        <input type="hidden" name="entry_id" id="entry_id" value="">
        <button class="btn" type="submit" style="background:#dc2626;">Yes, remove</button>
      </form>
      <button class="btn btn-gray" type="button" onclick="document.getElementById('deleteEntryModal').style.display='none'">Cancel</button>
    </div>
  </div>

  <script>
  function askDeleteEntry(id) {
    document.getElementById('entry_id').value = id;
    document.getElementById('deleteEntryModal').style.display = 'flex';
  }
  </script>
</body>
</html>