<?php
require_once __DIR__.'/events.php';
// Shared business rules. No session or HTTP dependencies in order operations.
function positive_int($value): int {
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if ($n === false) throw new DomainException('Enter a valid positive quantity or ID.');
    return $n;
}
function money_cents(string $value): int {
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value)) throw new DomainException('Invalid price or amount.');
    $parts = explode('.', $value);
    return (int)$parts[0]*100 + (int)str_pad($parts[1] ?? '', 2, '0');
}
function decimal_amount(int $cents): string { return sprintf('%d.%02d', intdiv($cents,100), $cents%100); }
function quote_cart(mysqli $db, array $cart, bool $lock=false): array {
    if (!$cart) throw new DomainException('Your cart is empty.');
    ksort($cart, SORT_NUMERIC);
    $lines=[]; $total=0;
    $stmt=$db->prepare('SELECT productname, price, stockquantity FROM products WHERE productID=?'.($lock?' FOR UPDATE':''));
    foreach ($cart as $id=>$qty) {
        $id=positive_int($id); $qty=positive_int($qty);
        $stmt->bind_param('i',$id); $stmt->execute(); $p=$stmt->get_result()->fetch_assoc();
        if (!$p || $p['stockquantity'] < $qty) throw new DomainException('A product has insufficient stock. Update your cart.');
        $unit=money_cents((string)$p['price']);
        if ($unit && $qty > intdiv(9999999999,$unit)) throw new DomainException('Order amount too large.');
        $subtotal=$unit*$qty; $total+=$subtotal;
        if ($total>9999999999) throw new DomainException('Order amount too large.');
        $lines[]=['id'=>$id,'qty'=>$qty,'subtotal'=>$subtotal];
    }
    return ['lines'=>$lines,'total'=>$total];
}
function place_order(mysqli $db, int $user, array $cart, string $method, string $coupon, int $expectedTotal): int {
    if (!in_array($method,['COD','QR'],true)) throw new DomainException('Choose a payment method.');
    $db->begin_transaction();
    try {
        $quote=quote_cart($db,$cart,true); $total=$quote['total']; $discount=null;
        if ($total!==$expectedTotal) throw new DomainException('Prices changed. Review the updated total and submit again.');
        if ($coupon!=='') {
            $discount=positive_int($coupon);
            if ($discount===1) throw new DomainException('Senior/PWD discounts require manual eligibility verification and are unavailable in this demo.');
            $s=$db->prepare('SELECT discountedamount FROM discounts WHERE discountID=? FOR UPDATE');
            $s->bind_param('i',$discount); $s->execute(); $d=$s->get_result()->fetch_assoc();
            if (!$d) throw new DomainException('Invalid discount code.');
            $rate=money_cents((string)$d['discountedamount']);
            if ($rate>100) throw new DomainException('Invalid discount rate.');
            $total-=intdiv($total*$rate+50,100);
        }
        $amount=decimal_amount($total);
        $s=$db->prepare("INSERT INTO orders (userID, orderdatetime,totalamount,status,paymentmethod,proofofpayment,discountID,inventory_committed) VALUES (?,NOW(),?,'Pending',?,0,?,1)");
        $s->bind_param('issi',$user,$amount,$method,$discount); $s->execute(); $order=(int)$db->insert_id;
        $ins=$db->prepare('INSERT INTO orderlines (orderID,productID,quantity,totalamount) VALUES (?,?,?,?)');
        $upd=$db->prepare('UPDATE products SET stockquantity=stockquantity-? WHERE productID=? AND stockquantity>=?');
        foreach ($quote['lines'] as $l) {
            $id=$l['id']; $qty=$l['qty']; $subtotal=decimal_amount($l['subtotal']);
            $upd->bind_param('iii',$qty,$id,$qty); $upd->execute();
            if ($upd->affected_rows!==1) throw new DomainException('Stock changed. Try again.');
            $ins->bind_param('iiis',$order,$id,$qty,$subtotal); $ins->execute();
        }
        stage_order_event($db,$order,'order.created',$user,'customer',null);
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
    // The background worker publishes committed outbox rows to RabbitMQ.
    return $order;
}
function change_order_status(mysqli $db,int $order,string $target,?int $owner,int $actorId): void {
    if (!in_array($target,['Completed','Cancelled'],true) || ($owner!==null && $target!=='Cancelled')) throw new DomainException('Invalid status transition.');
    $db->begin_transaction();
    try {
        $s=$db->prepare('SELECT userID,status,inventory_committed,paymentmethod FROM orders WHERE orderID=? FOR UPDATE');
        $s->bind_param('i',$order); $s->execute(); $row=$s->get_result()->fetch_assoc();
        if (!$row || ($owner!==null && (int)$row['userID']!==$owner)) throw new DomainException('Order not found.');
        if ($row['status']!=='Pending') throw new DomainException('Only pending orders may change status.');
        if ($target==='Cancelled') {
            if (!(int)$row['inventory_committed']) throw new DomainException('Legacy order: reconcile its stock manually before cancellation.');
            $s=$db->prepare('SELECT productID,quantity FROM orderlines WHERE orderID=? ORDER BY productID');
            $s->bind_param('i',$order); $s->execute(); $lines=$s->get_result();
            $u=$db->prepare('UPDATE products SET stockquantity=stockquantity+? WHERE productID=?');
            while ($l=$lines->fetch_assoc()) { $qty=positive_int($l['quantity']); $id=positive_int($l['productID']); $u->bind_param('ii',$qty,$id); $u->execute(); if ($u->affected_rows!==1) throw new DomainException('Cannot restore stock.'); }
        }
        $s=$db->prepare("UPDATE orders SET status=?,completeddatetime=IF(?='Completed',NOW(),NULL) WHERE orderID=?");
        $s->bind_param('ssi',$target,$target,$order); $s->execute();
        stage_order_event($db,$order,$target==='Completed'?'order.completed':'order.cancelled',$actorId,$owner===null?'admin':'customer','Pending');
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
    // No broker or MongoDB call is made by this web request.
}
function order_error(Throwable $e): string { if ($e instanceof DomainException) return $e->getMessage(); error_log('Order operation failed: '.$e->getMessage()); return 'Unable to complete the operation. Please try again.'; }
function flash_order(string $msg): void { $_SESSION['order_message']=$msg; }
function show_order_message(): void { if (isset($_SESSION['order_message'])) { echo '<p role="status" style="margin:12px;color:#8a0154">'.htmlspecialchars($_SESSION['order_message']).'</p>'; unset($_SESSION['order_message']); } }
function order_token_field(): string { return '<input type="hidden" name="form_token" value="'.htmlspecialchars(form_token()).'">'; }
