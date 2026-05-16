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
    ini_set('display_errors', 0);
    error_reporting(0);

    if (!isset($_REQUEST['vehicle_id'])) {
        echo json_encode(['success' => false, 'message' => 'ID véhicule manquant']);
        exit;
    }

    $vehicleId = (int)$_REQUEST['vehicle_id'];

    try {
        $query = "SELECT v.*, c.Nome, c.Prenom, c.addresse, c.notes, c.Telephone, c.email, c.created_at 
                FROM voiture v 
                JOIN client c ON v.client_id = c.client_id 
                WHERE v.voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $vehicleId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (mysqli_num_rows($result) == 0) {
            throw new Exception("Véhicule non trouvé");
        }

        $data = mysqli_fetch_assoc($result);

        $invoiceQuery = "SELECT * FROM facture WHERE voiture_id = ?";
        $invoiceStmt = mysqli_prepare($conn, $invoiceQuery);
        mysqli_stmt_bind_param($invoiceStmt, "i", $vehicleId);
        mysqli_stmt_execute($invoiceStmt);
        $invoiceResult = mysqli_stmt_get_result($invoiceStmt);

        $invoiceCount = 0;
        $totalTTC = 0;
        $amountPaid = 0;

        while ($invoice = mysqli_fetch_assoc($invoiceResult)) {
            $invoiceCount++;
            $totalTTC += (float)$invoice['total_ttc'];
            $amountPaid += (float)$invoice['Paye'];
        }

        $remaining = $totalTTC - $amountPaid;

        echo json_encode([
            'success' => true,
            'vehicle' => [
                'marque' => $data['marque'],
                'modele' => $data['modele'],
                'matricule' => $data['matricule'],
                'annee' => $data['annee'],
                'kilometrage' => $data['kilometrage'],
                'couleur' => $data['couleur'],
                'type_carburant' => $data['type_carburant']
            ],
            'client' => [
                'Nome' => $data['Nome'],
                'Prenom' => $data['Prenom'],
                'addresse' => $data['addresse'],
                'notes' => $data['notes'],
                'Telephone' => $data['Telephone'],
                'email' => $data['email'],
                'created_at' => date('d/m/Y H:i', strtotime($data['created_at']))
            ],
            'financial' => [
                'invoice_count' => $invoiceCount,
                'total_ttc' => number_format($totalTTC, 2),
                'amount_paid' => number_format($amountPaid, 2),
                'remaining' => number_format($remaining, 2)
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
?>