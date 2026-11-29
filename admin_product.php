<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/db.php';
require_role($conn, 1);
require_once __DIR__ . '/includes/orders.php';
function product_image(array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error']!==UPLOAD_ERR_OK || $file['size']>5*1024*1024 || !is_uploaded_file($file['tmp_name'])) throw new DomainException('Upload a valid image under 5 MB.');
    $type=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$type] ?? null;
    if (!$ext || !getimagesize($file['tmp_name'])) throw new DomainException('Only JPG, PNG and WebP images are accepted.');
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if (!move_uploaded_file($file['tmp_name'],__DIR__.'/products/'.$name)) throw new DomainException('Unable to save image.');
    return $name;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['save_new']) || isset($_POST['update']) || isset($_POST['delete']))) {
    require_form_token(); $newImage=null;
    try {
        $conn->begin_transaction();
        $id=isset($_POST['save_new']) ? null : positive_int($_POST['productID'] ?? null);
        if (isset($_POST['delete'])) {
            $stmt=$conn->prepare('DELETE FROM products WHERE productID=?'); $stmt->bind_param('i',$id); $stmt->execute();
        } else {
            $name=trim((string)($_POST['productname'] ?? '')); $category=trim((string)($_POST['category'] ?? ''));
            if (!$name || !$category || strlen($name)>100 || strlen($category)>100) throw new DomainException('Enter a product name and category (maximum 100 bytes).');
            $price=decimal_amount(money_cents((string)($_POST['price'] ?? '')));
            $stock=filter_var($_POST['stockquantity'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
            if ($stock===false) throw new DomainException('Stock must be a nonnegative integer.');
            if ($id!==null) {
                $stmt=$conn->prepare('SELECT stockquantity,img FROM products WHERE productID=? FOR UPDATE'); $stmt->bind_param('i',$id); $stmt->execute(); $old=$stmt->get_result()->fetch_assoc();
                if (!$old || (string)$old['stockquantity']!==(string)($_POST['original_stock'] ?? '')) throw new DomainException('Stock changed since you opened this page. Review the latest stock and retry.');
            }
            $newImage=product_image($_FILES['img_file'] ?? []);
            $image=$newImage ?? ($old['img'] ?? null);
            if (!$image) throw new DomainException('A product image is required.');
            if ($id===null) {
                $stmt=$conn->prepare('INSERT INTO products(productname,category,price,stockquantity,img) VALUES (?,?,?,?,?)'); $stmt->bind_param('sssis',$name,$category,$price,$stock,$image);
            } else {
                $stmt=$conn->prepare('UPDATE products SET productname=?,category=?,price=?,stockquantity=?,img=? WHERE productID=?'); $stmt->bind_param('sssisi',$name,$category,$price,$stock,$image,$id);
            }
            $stmt->execute();
        }
        $conn->commit(); flash_order('Product saved.');
    } catch (Throwable $e) { $conn->rollback(); if ($newImage) @unlink(__DIR__.'/products/'.$newImage); flash_order($e instanceof mysqli_sql_exception && $e->getCode()===1451 ? 'Products referenced by orders cannot be deleted. Set stock to zero instead.' : order_error($e)); }
    header('Location: admin_product.php'); exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TalaTrade - Manage Products</title>
  <link rel="stylesheet" href="css/style.css" />
  <link href="https://fonts.googleapis.com/css2?family=Karla:wght@400;500;700&display=swap" rel="stylesheet">
  <style>
    .admin-search { display: flex; gap: 10px; justify-content: center; margin: 30px 0 20px; flex-wrap: wrap; }
    .admin-search input { width: 380px; max-width: 100%; padding: 11px 20px; border-radius: 8px; border: 1px solid #e5e7eb; outline: none; }
    .admin-search input:focus { border-color: #8a0154; box-shadow: 0 0 0 3px rgba(138,1,84,0.12); }
    .admin-main { width: 95%; max-width: 1400px; margin: 0 auto 40px; }
    table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 16px rgba(16,24,40,0.08); }
    th, td { padding: 10px; font-size: 13px; text-align: center; vertical-align: middle; border-bottom: 1px solid #e5e7eb; }
    th { background: #f9fafb; color: #1f2933; font-weight: 700; font-size: 11px; text-transform: uppercase; }
    td input[type="text"], td input[type="number"] { width: 100%; padding: 8px; text-align: center; border: 1px solid #e5e7eb; border-radius: 6px; outline: none; }
    td input:focus { border-color: #8a0154; box-shadow: 0 0 0 2px rgba(138,1,84,0.12); }
    td img { width: 64px; height: 64px; object-fit: cover; border-radius: 8px; border: 1px solid #e5e7eb; margin-bottom: 5px; }
    td .btn { padding: 6px 12px; font-size: 11px; margin: 2px; }
    .btn-remove { background: #fff; color: #8a0154; border: 1px solid #e5e7eb; }
    .btn-remove:hover { background: #fdf2f8; border-color: #8a0154; color: #8a0154; }
  </style>
</head>
<body>
  <header>
    <div class="logo"><a href="admin_home.php">★<strong> TalaTrade</strong></a></div>
    <nav class="nav-links">
      <a href="admin_home.php">Home</a>
      <a href="admin_product.php" class="active">Products</a>
      <a href="admin_order.php">Orders</a>
      <a href="admin_discount.php">Discounts</a>
      <a href="admin_events.php">Transaction History</a>
    </nav>
    <div class="actions">
      <a href="logout.php" class="btn btn-outline">Log Out</a>
    </div>
  </header>

  <?php show_order_message(); ?>
  <main class="admin-main">
    <div style="margin-top: 30px;">
      <h2 style="font-size: 22px; color: #1f2933;">Product Information</h2>
    </div>

    <div class="admin-search">
      <form method="POST" action="" enctype="multipart/form-data" style="display:flex; gap:10px; flex-wrap:wrap; justify-content:center;">
        <input type="search" name="search" placeholder="Search Products" />
        <button type="submit" name="submit" class="btn">SEARCH</button>
        <button type="submit" name="clear" class="btn btn-outline">CLEAR</button>
        <button type="submit" name="add" class="btn">ADD PRODUCT</button>
      </form>
    </div>

    <div class="category-menu" style="border-radius: 10px; margin-bottom: 20px;">
      <a href="admin_product.php" class="<?php echo !isset($_GET['category']) ? 'active' : ''; ?>">All</a>
      <?php
        $categories = ['Cooking', 'Beverage', 'Biscuits', 'Canned Goods', 'Instant Drinks', 'Candy', 'Rice', 'Diapers', 'Laundry', 'Personal Hygiene'];
        $selectedCategory = isset($_GET['category']) ? $_GET['category'] : null;
        foreach ($categories as $cat) {
            echo "<a href='admin_product.php?category=" . urlencode($cat) . "' class='" . ($selectedCategory == $cat ? 'active' : '') . "'>" . ($cat == 'Personal Hygiene' ? 'Hygiene' : $cat) . "</a>";
        }
      ?>
    </div>

    <?php
      if (isset($_POST['clear'])) {
          header("Location: admin_product.php");
          exit();
      }

      if (isset($_POST['submit']) && !empty($_POST['search'])) {
          $search = "%" . $_POST['search'] . "%";
          $stmt = $conn->prepare("SELECT * FROM products WHERE productname LIKE ?");
          $stmt->bind_param("s", $search);
          $stmt->execute();
          $result = $stmt->get_result();
      } elseif (isset($_GET['category']) && !empty($_GET['category'])) {
          $selectedCategory = $_GET['category'];
          $stmt = $conn->prepare("SELECT * FROM products WHERE category = ?");
          $stmt->bind_param("s", $selectedCategory);
          $stmt->execute();
          $result = $stmt->get_result();
      } else {
          $result = $conn->query("SELECT * FROM products");
      }

      if ($result && ($result->num_rows > 0 || isset($_POST['add']))) {
          $addingNew = isset($_POST['add']);
          echo "<table>";
          echo "<thead><tr><th>Product ID</th><th>Product Name</th><th>Category</th><th>Price</th><th>Stock</th><th>Image</th><th>Options</th></tr></thead>";
          echo "<tbody>";
          
          if ($addingNew) {
              echo "<tr>";
              echo "<td>New<form id='product-new' method='POST' enctype='multipart/form-data'>" . order_token_field() . "</form></td>";
              echo "<td><input form='product-new' type='text' name='productname' placeholder='Name' required></td>";
              echo "<td><input form='product-new' type='text' name='category' placeholder='Category' required></td>";
              echo "<td><input form='product-new' type='number' step='0.01' name='price' placeholder='Price' required></td>";
              echo "<td><input form='product-new' type='number' name='stockquantity' placeholder='Qty' required></td>";
              echo "<td><input form='product-new' type='file' name='img_file' accept='image/*' required></td>";
              echo "<td><button form='product-new' type='submit' name='save_new' class='btn'>SAVE</button><button form='product-new' type='submit' class='btn btn-outline'>CANCEL</button></td>";
              echo "</tr>";
          }

          while ($row = mysqli_fetch_assoc($result)) {
              echo "<tr>";
              echo "<td><form id='product-{$row['productID']}' method='POST' enctype='multipart/form-data'>" . order_token_field() . "<input type='hidden' name='original_stock' value='{$row['stockquantity']}'><input type='hidden' name='productID' value='{$row['productID']}' /></form>{$row['productID']}</td>";
              echo "<td><input form='product-{$row['productID']}' type='text' name='productname' value='" . htmlspecialchars($row['productname']) . "' required></td>";
              echo "<td><input form='product-{$row['productID']}' type='text' name='category' value='" . htmlspecialchars($row['category']) . "' required></td>";
              echo "<td><input form='product-{$row['productID']}' type='number' step='0.01' name='price' value='{$row['price']}' required></td>";
              echo "<td><input form='product-{$row['productID']}' type='number' name='stockquantity' value='{$row['stockquantity']}' required></td>";
              echo "<td><img src='products/" . htmlspecialchars($row['img']) . "' /><input form='product-{$row['productID']}' type='file' name='img_file' accept='image/*'><input form='product-{$row['productID']}' type='hidden' name='existing_img' value='" . htmlspecialchars($row['img']) . "'></td>";
              echo "<td><button form='product-{$row['productID']}' type='submit' name='update' class='btn'>UPDATE</button><button form='product-{$row['productID']}' type='submit' name='delete' class='btn btn-remove' onclick=\"return confirm('Delete this product?');\">REMOVE</button></td>";
              echo "</tr>";
          }
          echo "</tbody></table>";
      } else {
          echo "<p style='text-align:center;'>No products found.</p>";
      }
    ?>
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