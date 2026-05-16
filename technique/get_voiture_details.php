<?php
    include('Config.php');

    // بدء الجلسة بشكل آمن
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // التحقق من جلسة المدير بشكل آمن
    if (!isset($_SESSION['admin_data'])) {
        header('Location: login.php');
        exit();
    }

    // معالجة طلب تسجيل الخروج
    if (isset($_GET['logout'])) {
        // تنظيف الجلسة بشكل كامل
        $_SESSION = array();
        
        // إذا كنت تريد حذف كوكي الجلسة
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        header('Location: login.php');
        exit();
    }

    // الحصول على بيانات المدير من الجلسة
    $admin_data = $_SESSION['admin_data'];
    $admin_id = $admin_data['admin_id'];

    header('Content-Type: application/json');

    // التحقق من وجود vehicle_id سواء في POST أو GET
    if (!isset($_REQUEST['vehicle_id']) || !is_numeric($_REQUEST['vehicle_id'])) {
        echo json_encode(['success' => false, 'message' => 'ID véhicule manquant ou invalide']);
        exit();
    }

    $voiture_id = (int)$_REQUEST['vehicle_id'];

    // استخدام Prepared Statements للحماية من SQL Injection
    $query = "SELECT * FROM voiture WHERE voiture_id = ?";
    $stmt = $conn->prepare($query);

    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la préparation de la requête.']);
        exit();
    }

    $stmt->bind_param("i", $voiture_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result === false) {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'exécution de la requête.']);
        exit();
    }

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Véhicule non trouvé']);
        $stmt->close();
        $conn->close();
        exit();
    }

    $voiture = $result->fetch_assoc();

    echo json_encode([
        'success' => true,
        'voiture' => [
            'voiture_id'      => (int)$voiture['voiture_id'],
            'marque'          => $voiture['marque'],
            'modele'          => $voiture['modele'],
            'matricule'       => $voiture['matricule'],
            'annee'           => $voiture['annee'],
            'couleur'         => $voiture['couleur'],
            'type_carburant'  => $voiture['type_carburant'],
            'kilometrage'     => $voiture['kilometrage']
        ]
    ]);

    $stmt->close();
    $conn->close();
?>
