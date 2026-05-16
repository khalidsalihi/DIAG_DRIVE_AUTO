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

        if (isset($_GET['client_id'])) {
        $client_id = intval($_GET['client_id']);
        $query = $conn->prepare("SELECT voiture_id, CONCAT(Marque, ' ', Modele, ' || ', matricule) AS nom_complet FROM voiture WHERE client_id = ?");
        $query->bind_param("i", $client_id);
        $query->execute();
        $result = $query->get_result();

        $voitures = [];
        while ($row = $result->fetch_assoc()) {
            $voitures[] = $row;
        }

        echo json_encode($voitures);
    }
?>
