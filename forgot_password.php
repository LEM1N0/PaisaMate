<?php
include 'db.php';
include 'mail_config.php';

// save a message, then reload the page
function go($text, $type = "error", $page = "forgot_password.php") {
    $_SESSION['flash'] = $text;
    $_SESSION['flash_type'] = $type;
    header("Location: $page");
    exit;
}

// logged in? then only the account's own email can be used
$my_email = "";
if (isset($_SESSION['user_id'])) {
    $stmt = mysqli_prepare($conn, "SELECT email FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $my_email = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['email'] ?? "";
}

if (isset($_GET['restart'])) {
    unset($_SESSION['reset_email'], $_SESSION['reset_uid']);
    header("Location: forgot_password.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // ---- STEP 1: send the code ----
    if (isset($_POST['send_code'])) {
        $email = $my_email != "" ? $my_email : trim($_POST['email'] ?? '');
        $stmt = mysqli_prepare($conn, "SELECT id, otp_expires FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        // a code lasts 10 minutes; do not send a new one within 1 minute
        if ($user && strtotime($user['otp_expires'] ?? '2000-01-01') < time() + 540) {
            $code = (string)random_int(100000, 999999);
            $hash = password_hash($code, PASSWORD_DEFAULT);
            $expires = date('Y-m-d H:i:s', time() + 600);
            $stmt = mysqli_prepare($conn, "UPDATE users SET otp_hash = ?, otp_expires = ?, otp_attempts = 0 WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "ssi", $hash, $expires, $user['id']);
            mysqli_stmt_execute($stmt);

            if (send_mail($email, 'PaisaMate password code', "Your code is $code. It works for 10 minutes.") !== true) {
                go("Could not send the email. Check your internet and try again.");
            }
        }
        $_SESSION['reset_email'] = $email;
        go("If that email is registered, a code has been sent.", "success");
    }

    // ---- STEP 2: check the code ----
    if (isset($_POST['check_code'])) {
        $email = $_SESSION['reset_email'] ?? '';
        $stmt = mysqli_prepare($conn, "SELECT id, otp_hash, otp_expires, otp_attempts FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$user || !$user['otp_hash'] || strtotime($user['otp_expires']) < time() || $user['otp_attempts'] >= 5) {
            go("Wrong or expired code. Click Start again.");
        }
        if (!password_verify(trim($_POST['code']), $user['otp_hash'])) {
            $stmt = mysqli_prepare($conn, "UPDATE users SET otp_attempts = otp_attempts + 1 WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $user['id']);
            mysqli_stmt_execute($stmt);
            go("Wrong or expired code. Try again.");
        }
        $_SESSION['reset_uid'] = $user['id'];
        go("Code correct. Choose a new password.", "success");
    }

    // ---- STEP 3: save the new password ----
    if (isset($_POST['save_password']) && isset($_SESSION['reset_uid'])) {
        $password = $_POST['password'];
        if (strlen($password) < 6 || $password !== $_POST['confirm']) {
            go("Passwords must match and be at least 6 characters.");
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $uid = $_SESSION['reset_uid'];
        $stmt = mysqli_prepare($conn, "UPDATE users SET password = ?, otp_hash = NULL, otp_expires = NULL, otp_attempts = 0 WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $hash, $uid);
        mysqli_stmt_execute($stmt);
        unset($_SESSION['reset_email'], $_SESSION['reset_uid']);
        if ($my_email != "") {
            go("Password changed.", "success", "settings.php");
        }
        go("Password changed. Please log in.", "success", "login.php");
    }
}

$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "success";
unset($_SESSION['flash'], $_SESSION['flash_type']);
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Forgot Password</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="form-box">
    <img src="images/logo.svg" alt="PaisaMate" style="display:block; margin:0 auto 10px; height:50px;">
    <h2>Forgot Password</h2>
    <?php if ($message != "") { ?>
      <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
    <?php } ?>

    <form method="POST">
      <?php if (isset($_SESSION['reset_uid'])) { ?>
        <input type="password" name="password" placeholder="New password" minlength="6" required>
        <input type="password" name="confirm" placeholder="Type it again" minlength="6" required>
        <button class="btn" type="submit" name="save_password">Save Password</button>
      <?php } elseif (isset($_SESSION['reset_email'])) { ?>
        <input type="text" name="code" placeholder="6-digit code" maxlength="6" inputmode="numeric" required>
        <button class="btn" type="submit" name="check_code">Check Code</button>
      <?php } elseif ($my_email != "") { ?>
        <p>We will send a code to <b><?php echo htmlspecialchars($my_email); ?></b></p>
        <button class="btn" type="submit" name="send_code">Send Code</button>
      <?php } else { ?>
        <input type="email" name="email" placeholder="Your registered email" required>
        <button class="btn" type="submit" name="send_code">Send Code</button>
      <?php } ?>
    </form>
    <p><a href="forgot_password.php?restart=1">Start again</a> | <?php if ($my_email != "") { ?>
      <a href="settings.php">Back to settings</a>
    <?php } else { ?>
      <a href="login.php">Back to login</a>
    <?php } ?></p>
  </div>
</body>
</html>