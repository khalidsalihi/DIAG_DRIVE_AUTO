<?php

$conn=new mysqli('localhost','root','','diag_drive');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>