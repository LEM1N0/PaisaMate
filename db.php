<?php // php connects to paisamate database

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "paisamate";

$conn = mysqli_connect($host, $user, $pass, $dbname);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

session_start();

$categories = ['Food', 'Travel', 'Shopping', 'Bills', 'Rent', 'Health', 'Education', 'Entertainment'];

// ---- CATEGORY LISTS ----
// custom categories = names this user created with "Other" (in budgets or expenses)
function get_custom_categories($conn, $defaults) {
    $custom = [];
    if (isset($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
        $res = mysqli_query($conn, "SELECT category FROM budgets WHERE user_id = $uid UNION SELECT category FROM expenses WHERE user_id = $uid");
        $default_lower = array_map('strtolower', $defaults);
        while ($r = mysqli_fetch_assoc($res)) {
            if (!in_array(strtolower($r['category']), $default_lower)) {
                $custom[] = $r['category'];
            }
        }
        sort($custom);
    }
    return $custom;
}
$custom_categories = get_custom_categories($conn, $categories);
$all_categories = array_merge($categories, $custom_categories);

// true if the user has added some balance (needed before budgets and expenses)
function has_balance($conn, $user_id) {
    $stmt = mysqli_prepare($conn, "SELECT SUM(amount) AS total FROM balances WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return (float)($row['total'] ?? 0) > 0;
}

require_once __DIR__ . '/lang.php';