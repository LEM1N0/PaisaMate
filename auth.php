<?php
include 'db.php';

$message = "";
$type = "error";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if ($name == "" || strlen($name) > 50) {
        $message = "Enter your name (up to 50 characters).";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $message = "Enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters.";
    } else {
        // check if the email already exists
        $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            $message = "This email is already registered.";
        } else {
            // save the new user with a hashed password
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sss", $name, $email, $hash);
            mysqli_stmt_execute($stmt);
            $message = "Account created successfully!";
            $type = "success";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Register</title>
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
    <h2>Create Account</h2>
    <?php if ($message != "") { ?>
  <div class="toast <?php echo $type; ?>"><?php echo $message; ?></div>
<?php } ?>
    <form method="POST">
      <input type="text" name="name" placeholder="Full name" maxlength="50" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
      <input type="email" name="email" placeholder="Email" maxlength="100" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
      <input type="password" name="password" placeholder="Password (6+ characters)" minlength="6" required>
      <button class="btn" type="submit">Register</button>
    </form>
    <p>Already have an account? <a href="login.php">Login</a></p>
  </div>
  </div>
  </div>
</body>
</html>