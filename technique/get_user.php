<?php
include('Config.php');
header('Content-Type: application/json');

if (!isset($_GET['id'])) {
    echo json_encode(['error' => 'ID manquant']);
    exit();
}

$user_id = (int)$_GET['id'];
$query = $conn->prepare("SELECT admin_id, Nome, Prenom, role, Email, Telephone FROM admin WHERE admin_id = ?");
$query->bind_param("i", $user_id);
$query->execute();
$result = $query->get_result();

if ($result->num_rows > 0) {
    echo json_encode($result->fetch_assoc());
} else {
    echo json_encode(['error' => 'Utilisateur non trouvé']);
}

$query->close();
$conn->close();
?>