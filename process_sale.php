<?php
include "config.php";

$id = $_POST['id'];
$qty = $_POST['qty'];

/* GET ITEM */
$item = $conn->query("SELECT * FROM inventory WHERE id=$id");
$row = $item->fetch_assoc();

$name = $row['material_name'];
$price = $row['price'];
$currentStock = $row['quantity'];

$total = $qty * $price;

/* CHECK STOCK */
if($qty > $currentStock){

    die("Not enough stock!");

}

/* INSERT SALE */
$conn->query("INSERT INTO sales
(material_name, quantity, price, total)

VALUES

('$name', '$qty', '$price', '$total')");

/* UPDATE INVENTORY */
$newStock = $currentStock - $qty;

$conn->query("UPDATE inventory
SET quantity='$newStock'
WHERE id=$id");

/* REDIRECT */
header("Location: sales.php");
?>