<?php
include 'db.php';

$message = $_SESSION['flash'] ?? "";
$type = $_SESSION['flash_type'] ?? "error";
unset($_SESSION['flash'], $_SESSION['flash_type']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = mysqli_prepare($conn, "SELECT id, name, password FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);   // new session id after login
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        header("Location: dashboard.php");
        exit;
    } else {
        $message = "Wrong email or password.";
        $type = "error";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Login</title>
  <link rel="stylesheet" href="style.css">
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
</head>
<body>
  <div class="auth">
  <div class="auth-art">
    <a href="index.php" style="display:block; width:100%; text-align:center;"><img src="images/banner.svg" alt="PaisaMate banner"></a>
  </div>
  <div class="auth-side">
  <div class="form-box">
    <img src="images/logo.svg" alt="PaisaMate" style="display:block; margin:0 auto 10px; height:50px;">
    <h2>Login</h2>
    <?php if ($message != "") { ?>
  <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
<?php } ?>
    <form method="POST">
      <input type="email" name="email" placeholder="Email">
      <input type="password" name="password" placeholder="Password">
      <button class="btn" type="submit">Login</button>
    </form>
    <p><a href="forgot_password.php">Forgot password?</a></p>
    <p>New here? <a href="auth.php">Create account</a></p>
  </div>
  </div>
  </div>
</body>
</html>