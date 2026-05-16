<?php
include('Config.php');
header('Content-Type: application/json');

// بدء الجلسة
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// التحقق من الصلاحيات
if (!isset($_SESSION['patron_data'])) {
    $response = [
        'success' => false,
        'type' => 'error',
        'title' => 'Non autorisé',
        'message' => 'Vous n\'avez pas la permission',
        'icon' => '✗'
    ];
    $_SESSION['notification'] = $response;
    echo json_encode($response);
    exit();
}

$response = ['success' => false];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // التحقق من الحقول
    if (empty($_POST['nome']) || empty($_POST['prenom']) || empty($_POST['email']) || empty($_POST['role'])) {
        $response = [
            'success' => false,
            'type' => 'error',
            'title' => 'Champs manquants',
            'message' => 'Tous les champs obligatoires doivent être remplis',
            'icon' => '✗'
        ];
        $_SESSION['notification'] = $response;
        echo json_encode($response);
        exit();
    }

    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $nome = $conn->real_escape_string($_POST['nome']);
    $prenom = $conn->real_escape_string($_POST['prenom']);
    $email = $conn->real_escape_string($_POST['email']);
    $role = $conn->real_escape_string($_POST['role']);
    $telephone = $conn->real_escape_string($_POST['telephone'] ?? '');

    try {
        if ($user_id > 0) {
            // تحديث مستخدم موجود
            $current_password = '';
            $select_query = $conn->prepare("SELECT Passwords FROM admin WHERE admin_id = ?");
            $select_query->bind_param("i", $user_id);
            $select_query->execute();
            $select_query->bind_result($current_password);
            $select_query->fetch();
            $select_query->close();

            // تحديث كلمة المرور إذا تم تغييرها
            if (!empty($_POST['password'])) {
                $password = $_POST['password'];
            } else {
                $password = $current_password;
            }

            $query = $conn->prepare("UPDATE admin SET Nome=?, Prenom=?, Email=?, role=?, Telephone=?, Passwords=? WHERE admin_id=?");
            $query->bind_param("ssssssi", $nome, $prenom, $email, $role, $telephone, $password, $user_id);
        } else {
            // مستخدم جديد
            if (empty($_POST['password'])) {
                $response = [
                    'success' => false,
                    'type' => 'error',
                    'title' => 'Mot de passe manquant',
                    'message' => 'Le mot de passe est obligatoire pour un nouvel utilisateur',
                    'icon' => '✗'
                ];
                $_SESSION['notification'] = $response;
                echo json_encode($response);
                exit();
            }

            $password = $_POST['password'];
            $query = $conn->prepare("INSERT INTO admin (Nome, Prenom, Email, role, Telephone, Passwords) VALUES (?, ?, ?, ?, ?, ?)");
            $query->bind_param("ssssss", $nome, $prenom, $email, $role, $telephone, $password);
        }

        if ($query->execute()) {
            $response = [
                'success' => true,
                'type' => 'success',
                'title' => 'Succès',
                'message' => 'Utilisateur enregistré avec succès',
                'icon' => '✓'
            ];
        } else {
            throw new Exception($conn->error);
        }

        $query->close();
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'Erreur lors de l\'enregistrement: ' . $e->getMessage(),
            'icon' => '✗'
        ];
    }
} else {
    $response = [
        'success' => false,
        'type' => 'error',
        'title' => 'Méthode invalide',
        'message' => 'Méthode non autorisée',
        'icon' => '✗'
    ];
}

$_SESSION['notification'] = $response;
echo json_encode($response);
$conn->close();
?>