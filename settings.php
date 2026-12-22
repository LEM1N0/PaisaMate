<?php
include 'db.php';
include 'mail_config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);

// save a message, then reload the page
function go($text, $type = "error") {
    $_SESSION['flash'] = $text;
    $_SESSION['flash_type'] = $type;
    header("Location: settings.php");
    exit;
}

// same, but the message shows inside the Change Email box
function email_go($text, $type = "error") {
    $_SESSION['email_msg'] = $text;
    $_SESSION['email_msg_type'] = $type;
    header("Location: settings.php");
    exit;
}

// is this email used by any account?
function email_taken($conn, $email) {
    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    return mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
}

// ---- CHANGE EMAIL, step 1: check password, send code to the NEW email ----
if (isset($_POST['email_send'])) {
    $new = trim($_POST['new_email'] ?? '');
    $stmt = mysqli_prepare($conn, "SELECT email, password FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (strcasecmp(trim($_POST['old_email'] ?? ''), $row['email']) != 0) {
        email_go("Your old email is wrong.");
    }
    if (!password_verify($_POST['current_password'] ?? '', $row['password'])) {
        email_go("Your current password is wrong.");
    }
    if (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 100 || email_taken($conn, $new)) {
        email_go("Enter a valid email that is not already registered.");
    }
    $code = (string)random_int(100000, 999999);
    if (send_mail($new, 'PaisaMate email change code', "Your code is $code. It works for 10 minutes.") !== true) {
        email_go("Could not send the email. Check your internet and try again.");
    }
    $_SESSION['email_change'] = ['uid' => $user_id, 'email' => $new, 'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + 600, 'tries' => 0];
    email_go("Code sent to your new email.", "success");
}

// ---- CHANGE EMAIL, step 2: check the code ----
if (isset($_POST['email_check'])) {
    $c = $_SESSION['email_change'] ?? null;
    if (!$c || $c['uid'] != $user_id || $c['expires'] < time() || $c['tries'] >= 5) {
        unset($_SESSION['email_change']);
        email_go("Code expired. Please start again.");
    }
    if (!password_verify(trim($_POST['code'] ?? ''), $c['hash'])) {
        $_SESSION['email_change']['tries']++;
        email_go("Wrong code. Try again.");
    }
    unset($_SESSION['email_change']);
    if (email_taken($conn, $c['email'])) {
        email_go("That email is already registered.");
    }
    $stmt = mysqli_prepare($conn, "UPDATE users SET email = ?, otp_hash = NULL, otp_expires = NULL WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $c['email'], $user_id);
    mysqli_stmt_execute($stmt);
    go("Email changed. Use it next time you log in.", "success");
}

if (isset($_POST['email_cancel'])) {
    unset($_SESSION['email_change']);
    header("Location: settings.php");
    exit;
}

// ---- CHANGE PASSWORD ----
if (isset($_POST['change_password'])) {
    $new = $_POST['new_password'] ?? '';
    $stmt = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    $error = "";
    if (!password_verify($_POST['old_password'] ?? '', $row['password'])) {
        $error = "Your old password is wrong.";
    } elseif (strlen($new) < 6 || $new !== ($_POST['confirm_password'] ?? '')) {
        $error = "New passwords must match and be at least 6 characters.";
    }
    if ($error != "") {
        $_SESSION['pass_error'] = $error;   // shown inside the box
        header("Location: settings.php");
        exit;
    }

    $hash = password_hash($new, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare($conn, "UPDATE users SET password = ?, otp_hash = NULL, otp_expires = NULL WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $hash, $user_id);
    mysqli_stmt_execute($stmt);
    session_regenerate_id(true);
    go("Password changed.", "success");
}

// ---- DELETE ACCOUNT ----
if (isset($_POST['delete_account'])) {
    $stmt = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!password_verify($_POST['delete_password'] ?? '', $row['password'])) {
        go("Wrong password. Account not deleted.");
    }

    // delete everything together: all of it, or nothing
    mysqli_begin_transaction($conn);
    try {
        foreach (["DELETE FROM expenses WHERE user_id = ?",
                  "DELETE FROM budgets WHERE user_id = ?",
                  "DELETE FROM balances WHERE user_id = ?",
                  "DELETE FROM users WHERE id = ?"] as $sql) {
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "i", $user_id);
            if (!mysqli_stmt_execute($stmt)) { throw new Exception("Delete failed"); }
        }
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        go("Could not delete the account. Try again.");
    }

    // log out, then show a message on the login page
    session_unset();
    session_regenerate_id(true);
    $_SESSION['flash'] = "Your account was deleted.";
    $_SESSION['flash_type'] = "success";
    header("Location: login.php");
    exit;
}

// ---- CHANGE NAME ----
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_name'])) {
    $name = trim($_POST['name'] ?? '');
    if (strlen($name) < 2 || strlen($name) > 50) {
        $_SESSION['flash'] = "Name must be 2 to 50 characters.";
        $_SESSION['flash_type'] = "error";
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE users SET name = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $name, $user_id);
        mysqli_stmt_execute($stmt);
        $_SESSION['name'] = $name;   // sidebar and dashboard use this
        $_SESSION['flash'] = "Name changed.";
        $_SESSION['flash_type'] = "success";
    }
    header("Location: settings.php");
    exit;
}

// ---- SAVE CALENDAR CHOICE ----
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $cal = $_POST['calendar'] ?? 'en';
    if (!in_array($cal, ['en', 'np'])) { $cal = 'en'; }

    try {
        $stmt = mysqli_prepare($conn, "UPDATE users SET calendar = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $cal, $user_id);
        mysqli_stmt_execute($stmt);
        $_SESSION['calendar'] = $cal;
        $_SESSION['flash'] = $cal == 'np' ? "Nepali calendar selected." : "English calendar selected.";
        $_SESSION['flash_type'] = "success";
    } catch (Throwable $e) {
        $_SESSION['flash'] = "Could not save. Add the calendar column in phpMyAdmin first.";
        $_SESSION['flash_type'] = "error";
    }
    header("Location: settings.php");
    exit;
}

$current_cal = $_SESSION['calendar'] ?? 'en';
$email_msg = $_SESSION['email_msg'] ?? "";
$email_msg_type = $_SESSION['email_msg_type'] ?? "error";
unset($_SESSION['email_msg'], $_SESSION['email_msg_type']);
$pass_error = $_SESSION['pass_error'] ?? "";
unset($_SESSION['pass_error']);
$pending = $_SESSION['email_change'] ?? null;
if ($pending && $pending['uid'] != $user_id) { $pending = null; }

$stmt = mysqli_prepare($conn, "SELECT name, email FROM users WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$me = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Settings</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
  <style>
    .modal-box input { display:block; width:100%; margin-top:10px; padding:11px 14px; border:1px solid var(--border); border-radius:10px; font-size:15px; }
    .modal-box .btn { width:100%; }
    .toast { z-index:3000; }
    .settings-grid { align-items:start; }
  </style>
</head>
<body>
  <?php include 'header.php'; ?>

  <div class="page">

    <?php if ($message != "") { ?>
      <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
    <?php } ?>

    <div class="dash-head">
      <h2>Settings</h2>
      <p class="muted">Manage your account, theme and calendar.</p>
    </div>

    <div class="settings-grid">

      <div class="side-col">
      <div class="panel form-box side-form">
        <h3>Change Name</h3>
        <form method="POST">
          <input type="text" name="name" value="<?php echo htmlspecialchars($me['name']); ?>" minlength="2" maxlength="50" required>
          <button class="btn" type="submit" name="change_name">Save Name</button>
        </form>
      </div>

      <div class="panel">
        <h3>Calendar</h3>
        <p class="sub">Your month names, budget months and dates follow this choice.</p>
        <form method="POST">
          <label class="choice">
            <input type="radio" name="calendar" value="en" <?php echo $current_cal == 'en' ? 'checked' : ''; ?>>
            <div>
              <b>English</b>
              <span>Months like December 2026</span>
              <em><?php echo fmt_today('en'); ?></em>
            </div>
          </label>
          <label class="choice">
            <input type="radio" name="calendar" value="np" <?php echo $current_cal == 'np' ? 'checked' : ''; ?>>
            <div>
              <b>Nepali (Bikram Sambat)</b>
              <span>Months like Poush 2083</span>
              <em><?php echo fmt_today('np'); ?></em>
            </div>
          </label>
          <button class="btn" type="submit">Save Settings</button>
        </form>
      </div>

      <div class="panel">
        <h3>Change Password</h3>
        <p class="sub">You need your old password.</p>
        <button class="btn" type="button" style="width:100%;" onclick="document.getElementById('passwordModal').style.display='flex'">Change Password</button>
      </div>
      </div>

      <div class="side-col">
      <div class="panel">
        <h3>Theme</h3>
        <p class="sub">Saved on this browser.</p>
        <?php $dark = ($_COOKIE['theme'] ?? '') == 'dark'; ?>
        <div style="display:flex; gap:12px;">
          <button class="btn <?php echo $dark ? 'btn-gray' : ''; ?>" id="btnLight" type="button" style="flex:1;" onclick="setTheme('light')">Light</button>
          <button class="btn <?php echo $dark ? '' : 'btn-gray'; ?>" id="btnDark" type="button" style="flex:1;" onclick="setTheme('dark')">Dark</button>
        </div>
      </div>

      <div class="panel">
        <h3>Change Email</h3>
        <p class="sub">We send a code to your new email.</p>
        <button class="btn" type="button" style="width:100%;" onclick="document.getElementById('emailModal').style.display='flex'">Change Email</button>
      </div>

      <div class="panel">
        <h3>Account</h3>
        <p class="sub">Your details</p>
        <div class="info-row"><span>Name</span><b><?php echo htmlspecialchars($me['name']); ?></b></div>
        <div class="info-row"><span>Email</span><b><?php echo htmlspecialchars($me['email']); ?></b></div>
        <div class="info-row"><span>Calendar</span><b><?php echo $current_cal == 'np' ? 'Nepali' : 'English'; ?></b></div>
      </div>

      <div class="panel">
        <h3>Delete Account</h3>
        <p class="sub">This cannot be undone.</p>
        <button class="btn" type="button" style="background:#dc2626;" onclick="document.getElementById('deleteAccountModal').style.display='flex'">Delete Account</button>
      </div>
      </div>


    </div>
  </div>
  <!-- Change email box (stays open while waiting for the code) -->
  <div class="modal" id="emailModal" <?php if ($pending || $email_msg != "") echo 'style="display:flex;"'; ?>>
    <div class="modal-box">
      <h3>Change Email</h3>
      <?php if ($email_msg != "") { ?>
        <p style="color:<?php echo $email_msg_type == 'success' ? '#16a34a' : '#dc2626'; ?>;"><?php echo $email_msg; ?></p>
      <?php } ?>
      <form method="POST">
        <?php if ($pending) { ?>
          <p>Code sent to <?php echo htmlspecialchars($pending['email']); ?></p>
          <input type="text" name="code" placeholder="6-digit code" maxlength="6" inputmode="numeric" required>
          <button class="btn" type="submit" name="email_check">Confirm Email</button>
          <button class="btn btn-gray" type="submit" name="email_cancel" formnovalidate>Cancel</button>
        <?php } else { ?>
          <input type="email" name="old_email" placeholder="Old email" required>
          <input type="password" name="current_password" placeholder="Password" required>
          <input type="email" name="new_email" placeholder="New email" maxlength="100" required>
          <button class="btn" type="submit" name="email_send">Confirm</button>
          <button class="btn btn-gray" type="button" onclick="document.getElementById('emailModal').style.display='none'">Cancel</button>
        <?php } ?>
      </form>
    </div>
  </div>

  <!-- Change password box -->
  <div class="modal" id="passwordModal" <?php if ($pass_error != "") echo 'style="display:flex;"'; ?>>
    <div class="modal-box">
      <h3>Change Password</h3>
      <?php if ($pass_error != "") { ?>
        <p style="color:#dc2626;"><?php echo $pass_error; ?></p>
      <?php } ?>
      <form method="POST">
        <input type="password" name="old_password" placeholder="Old password" required>
        <input type="password" name="new_password" placeholder="New password" minlength="6" required>
        <input type="password" name="confirm_password" placeholder="Type new password again" minlength="6" required>
        <button class="btn" type="submit" name="change_password">Confirm</button>
        <p><a href="forgot_password.php?restart=1">Forgot old password?</a></p>
        <button class="btn btn-gray" type="button" onclick="document.getElementById('passwordModal').style.display='none'">Cancel</button>
      </form>
    </div>
  </div>

  <!-- Delete account confirmation box -->
  <div class="modal" id="deleteAccountModal">
    <div class="modal-box">
      <h3>Are you sure?</h3>
      <p>Your account, expenses, budgets and balance will be deleted forever.</p>
      <form method="POST">
        <input type="password" name="delete_password" placeholder="Your password" required>
        <button class="btn" type="submit" name="delete_account" style="background:#dc2626;">Yes, delete my account</button>
      </form>
      <button class="btn btn-gray" type="button" onclick="document.getElementById('deleteAccountModal').style.display='none'">Cancel</button>
    </div>
  </div>

  <script>
  function setTheme(theme) {
    document.cookie = 'theme=' + theme + '; max-age=31536000; path=/';
    document.body.classList.toggle('dark', theme == 'dark');
    document.getElementById('btnLight').classList.toggle('btn-gray', theme == 'dark');
    document.getElementById('btnDark').classList.toggle('btn-gray', theme != 'dark');
  }
  </script>
</body>
</html>