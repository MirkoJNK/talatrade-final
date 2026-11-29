<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/db.php';
require_role($conn, 2);
require_once __DIR__ . '/includes/orders.php';
$userID=(int)$_SESSION['userID'];
try { $quote=quote_cart($conn,$_SESSION['cart'] ?? []); }
catch (Throwable $e) { flash_order(order_error($e)); header('Location: user_cart.php'); exit; }
$total=$quote['total']/100;
$selectedPaymentMethod=$_SESSION['selected_payment_method'] ?? '';
$couponCode='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_form_token();
    try {
        $selectedPaymentMethod=(string)($_POST['payment_method'] ?? '');
        if (!in_array($selectedPaymentMethod,['COD','QR'],true)) throw new DomainException('Choose a payment method.');
        $_SESSION['selected_payment_method']=$selectedPaymentMethod;
        $couponCode=trim((string)($_POST['coupon_code'] ?? ''));
        if (isset($_POST['submit_order'])) {
            if (!isset($_SESSION['checkout_total'])) throw new DomainException('Return to cart and start checkout again.');
            $id=place_order($conn,$userID,$_SESSION['cart'] ?? [],$selectedPaymentMethod,$couponCode,(int)$_SESSION['checkout_total']);
            $_SESSION['last_order_id']=$id;
            unset($_SESSION['cart'],$_SESSION['checkout_total'],$_SESSION['selected_payment_method']);
            header('Location: delivery.php'); exit;
        }
    } catch (Throwable $e) { $error=order_error($e); }
}
$_SESSION['checkout_total']=$quote['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TalaTrade - Payment Details</title>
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

  <div class="steps">
    <span>1. Shopping Cart</span>
    <span class="active">2. Payment Details</span>
  </div>

  <main class="cart-container" style="align-items: flex-start;">
    <form method="POST" style="display: flex; gap: 30px; width: 100%;">
      <?= order_token_field() ?>
      <section class="cart-section" style="background: #fff; padding: 24px; border-radius: 10px; border: 1px solid #e5e7eb;">
        <div class="section-title-row">
          <h2>Payment Method</h2>
        </div>

        <?php if(isset($error)) echo "<p style='color:#dc2626;'>" . htmlspecialchars($error) . "</p>"; ?>

        <label class="payment-option <?php if ($selectedPaymentMethod === 'COD') echo 'active'; ?>">
          <input type="radio" name="payment_method" value="COD" <?php if ($selectedPaymentMethod === 'COD') echo 'checked'; ?> />
          <div class="payment-info">
            <strong>Cash on Delivery (COD)</strong>
            <small>Pay in cash when your order arrives at your doorstep</small>
          </div>
        </label>

        <label class="payment-option <?php if ($selectedPaymentMethod === 'QR') echo 'active'; ?>">
          <input type="radio" name="payment_method" value="QR" <?php if ($selectedPaymentMethod === 'QR') echo 'checked'; ?> />
          <div class="payment-info">
            <strong>QR payment (demo only)</strong>
            <small>No real payment is processed. External payment integration is planned.</small>
          </div>
        </label>

        <button type="submit" name="update_payment_method" class="btn" style="width: 100%; margin-top: 20px;">Update Payment Method</button>
      </section>

      <aside class="summary-section">
        <h3>ORDER SUMMARY</h3>
        <hr class="summary-divider">

        <input type="text" name="coupon_code" class="coupon-input" placeholder="Enter Discount Code Here" value="<?= htmlspecialchars($couponCode) ?>" />
        
        <p style="font-size:12px;color:#6b7280;">Senior/PWD eligibility and proof uploads are not supported in this demo.</p>
        <hr class="summary-divider">

        <div class="summary-item">
          <span>USER ID:</span>
          <span><strong><?php echo $userID; ?></strong></span>
        </div>
        <div class="summary-item">
          <span>PAYMENT METHOD:</span>
          <span><strong><?php echo htmlspecialchars($selectedPaymentMethod ?: 'Not Selected'); ?></strong></span>
        </div>
        <hr class="summary-divider">
        <div class="summary-total">
          <span>SUBTOTAL (before discount):</span>
          <span>₱<?php echo number_format($total, 2); ?></span>
        </div>
        <hr class="summary-divider">

        <button type="submit" name="submit_order" class="btn" style="width: 100%; margin-bottom: 10px;">Submit Order</button>
        <a href="user_cart.php"><button type="button" class="btn btn-outline" style="width: 100%;">Back to Cart</button></a>
      </aside>
    </form>
  </main>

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