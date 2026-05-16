<?php
include('Config.php');
session_start();

if (!isset($_SESSION['patron_data'])) {
    echo json_encode(['error' => 'Non autorisé']);
    exit();
}

$response = ['success' => false];

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    parse_str(file_get_contents("php://input"), $delete_vars);
    $user_id = isset($delete_vars['id']) ? (int)$delete_vars['id'] : 0;
    
    if ($user_id > 0) {
        $query = $conn->prepare("DELETE FROM admin WHERE admin_id = ?");
        $query->bind_param("i", $user_id);
        
        if ($query->execute()) {
            $response['success'] = true;
            $response['message'] = 'Utilisateur supprimé avec succès';
        } else {
            $response['error'] = 'Erreur lors de la suppression';
        }
        
        $query->close();
    } else {
        $response['error'] = 'ID utilisateur invalide';
    }
}

echo json_encode($response);
$conn->close();
?>