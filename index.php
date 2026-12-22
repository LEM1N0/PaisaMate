<?php include 'db.php'; ?>
<!DOCTYPE html>
<html>
<head>
  <title>PaisaMate - Expense Tracker</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="home.css">
</head>
<body>
  <div class="navbar">
    <a class="brand" href="index.php"><img src="images/favicon.svg" alt="" height="30"> PaisaMate</a>
    <div class="links">
      <?php if (isset($_SESSION['user_id'])) { ?>
        <a href="dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
      <?php } else { ?>
        <a href="login.php">Login</a>
        <a href="auth.php">Register</a>
      <?php } ?>
    </div>
  </div>

  <img class="banner" src="images/banner.svg" alt="PaisaMate banner">

  <div class="home">
    <h2>Why PaisaMate?</h2>
    <div class="three">
      <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg><h3>Track</h3><p>Record every expense with category, amount and date.</p></div>
      <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/></svg><h3>Budget</h3><p>Set monthly limits and get warnings before you overspend.</p></div>
      <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/></svg><h3>Save</h3><p>See where your money goes and improve month by month.</p></div>
    </div>

    <h2>How it works</h2>
    <div class="three">
      <div><span class="num">1</span><h3>Add balance</h3><p>Enter the money you have.</p></div>
      <div><span class="num">2</span><h3>Record expenses</h3><p>Add what you spend each day.</p></div>
      <div><span class="num">3</span><h3>Set budgets</h3><p>Give each category a monthly limit.</p></div>
    </div>

    <?php if (isset($_SESSION['user_id'])) { ?>
      <a class="btn cta" href="dashboard.php">Go to dashboard</a>
    <?php } else { ?>
      <a class="btn cta" href="auth.php">Create free account</a>
    <?php } ?>
  </div>

  <div class="footer">PaisaMate &copy; <?php echo date('Y'); ?></div>
</body>
</html>