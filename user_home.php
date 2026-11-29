<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/db.php';
require_role($conn, 2);
require_once __DIR__ . '/includes/orders.php';
$userID = $_SESSION['userID'];
header('Cache-Control: no-store');
if (isset($_POST['clear'])) { header('Location: user_home.php'); exit; }
$search = is_string($_POST['search'] ?? null) ? substr($_POST['search'],0,100) : '';
$category = $search === '' && is_string($_GET['category'] ?? null) ? substr($_GET['category'],0,100) : '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TalaTrade - Home Page</title>
  <link rel="stylesheet" href="css/style.css" />
  <link href="https://fonts.googleapis.com/css2?family=Karla:wght@400;500;700&display=swap" rel="stylesheet">
</head>
<body>
  <?php $current_page = basename($_SERVER['PHP_SELF']); ?>
<header>
  <div class="logo"><a href="user_home.php">★<strong> TalaTrade</strong></a></div>
  <nav class="nav-links">
    <a href="user_home.php" class="<?php echo ($current_page == 'user_home.php' || $current_page == 'user_product.php') ? 'active' : ''; ?>">Home</a>
    <a href="user_cart.php" class="<?php echo ($current_page == 'user_cart.php') ? 'active' : ''; ?>">Cart</a>
    <a href="user_account.php" class="<?php echo ($current_page == 'user_account.php') ? 'active' : ''; ?>">Account</a>
  </nav>
  <div class="actions">
    <a href="logout.php" class="btn">Log Out</a>
  </div>
</header>

  <section class="banner">
    <div class="banner-content">
      <h1>May's Sari-Sari Store</h1>
      <form method="POST" action="" class="search-bar">
        <input type="search" name="search" maxlength="100" value="<?= htmlspecialchars($search, ENT_QUOTES) ?>" placeholder="Search for products, brands, or categories..." />
        <button type="submit" name="submit" class="btn">SEARCH</button>
        <button type="submit" name="clear" class="btn btn-outline">CLEAR</button>
      </form>
    </div>
  </section>

  <div class="category-menu">
    <a href="user_home.php" class="<?php echo !isset($_GET['category']) ? 'active' : ''; ?>">All Products</a>
    <a href="user_home.php?category=Cooking" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Cooking') ? 'active' : ''; ?>">Cooking</a>
    <a href="user_home.php?category=Beverage" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Beverage') ? 'active' : ''; ?>">Beverage</a>
    <a href="user_home.php?category=Biscuits" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Biscuits') ? 'active' : ''; ?>">Biscuits</a>
    <a href="user_home.php?category=Canned Goods" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Canned Goods') ? 'active' : ''; ?>">Canned Goods</a>
    <a href="user_home.php?category=Instant Drinks" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Instant Drinks') ? 'active' : ''; ?>">Instant Drinks</a>
    <a href="user_home.php?category=Candy" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Candy') ? 'active' : ''; ?>">Candy</a>
    <a href="user_home.php?category=Rice" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Rice') ? 'active' : ''; ?>">Rice</a>
    <a href="user_home.php?category=Diapers" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Diapers') ? 'active' : ''; ?>">Diapers</a>
    <a href="user_home.php?category=Laundry" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Laundry') ? 'active' : ''; ?>">Laundry</a>
    <a href="user_home.php?category=Personal Hygiene" class="<?php echo (isset($_GET['category']) && $_GET['category'] == 'Personal Hygiene') ? 'active' : ''; ?>">Hygiene</a>
  </div>

  <main class="products-grid" id="api-catalog"
        data-form-token="<?= htmlspecialchars(form_token(), ENT_QUOTES) ?>"
        data-search="<?= htmlspecialchars($search, ENT_QUOTES) ?>"
        data-category="<?= htmlspecialchars($category, ENT_QUOTES) ?>">
    <p role="status" style="grid-column:1/-1;text-align:center;">Loading products…</p>
  </main>
  <noscript><p style="text-align:center;">Enable JavaScript to load the product catalog through the REST API.</p></noscript>
  <script src="js/api-client.js" defer></script>
  <script src="js/catalog.js" defer></script>

  <footer class="site-footer">
    <div>
      <h4>★ ABOUT US</h4>
      <p><strong>May's Sari-Sari Store</strong> is located in <strong>Poblacion, Liloan</strong>, open from <strong>7:30 AM to 8:30 PM</strong>. With TalaTrade, we're now accepting online orders!</p>
    </div>
    <div class="footer-right">
      <div><h4>★ EMAIL US</h4><p>emailaddress@gmail.com</p></div>
      <div><h4>★ CALL US</h4><p>123 456 7890</p></div>
      <div><h4>★ PRESENTED BY</h4><p>Arcelo, Calunsag, Dorego, & Jankovic</p></div>
    </div>
  </footer>
</body>
</html>