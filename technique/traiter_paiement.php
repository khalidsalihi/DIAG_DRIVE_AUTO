<?php
    include('Config.php');

    // بدء الجلسة إذا لم تكن قد بدأت
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // التحقق من جلسة المدير
    if (!isset($_SESSION['admin_data'])) {
        header('location:login.php');
        exit();
    }

    // معالجة طلب تسجيل الخروج
    if(isset($_GET['logout'])){
        unset($_SESSION['admin_data']);
        session_destroy();
        header('location:login.php');
        exit();
    }

    $admin_id = $_SESSION['admin_data'];

    header('Content-Type: application/json');

    try {
        // التحقق من الصلاحيات
        if (!isset($_SESSION['admin_id'])) {
            throw new Exception("Accès non autorisé", 403);
        }

        // التحقق من طريقة الطلب
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            throw new Exception("Méthode non autorisée", 405);
        }

        // الحصول على البيانات
        $json = file_get_contents('php://input');
        if (empty($json)) {
            throw new Exception("Aucune donnée reçue", 400);
        }

        $data = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Données JSON invalides", 400);
        }

        // التحقق من البيانات الأساسية
        if (empty($data['facture_id']) || !is_numeric($data['facture_id'])) {
            throw new Exception("ID de facture invalide", 400);
        }

        if (empty($data['montant']) || !is_numeric($data['montant']) || $data['montant'] <= 0) {
            throw new Exception("Montant invalide", 400);
        }

        $facture_id = (int)$data['facture_id'];
        $montant = (float)$data['montant'];
        $mode_paiement = isset($data['mode_paiement']) ? htmlspecialchars($data['mode_paiement']) : 'espèces';
        $details = isset($data['details']) ? htmlspecialchars($data['details']) : '';

        // بدء المعاملة
        mysqli_begin_transaction($conn);

        // 1. التحقق من وجود الفاتورة
        $query = "SELECT facture_id, Paye, total_ttc FROM facture WHERE facture_id = ? FOR UPDATE";
        $stmt = mysqli_prepare($conn, $query);
        if (!$stmt) {
            throw new Exception("Erreur de préparation de la requête: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "i", $facture_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) === 0) {
            throw new Exception("Facture introuvable", 404);
        }

        $facture = mysqli_fetch_assoc($result);
        $nouveau_paye = $facture['Paye'] + $montant;
        $nouveau_reste = $facture['total_ttc'] - $nouveau_paye;

        if ($nouveau_reste < 0) {
            throw new Exception("Le montant dépasse le total de la facture", 400);
        }

        // 2. تحديث الفاتورة
        $update = "UPDATE facture SET 
                Paye = ?,
                Reste = ?,
                updated_at = NOW()
                WHERE facture_id = ?";
        $stmt = mysqli_prepare($conn, $update);
        mysqli_stmt_bind_param($stmt, "ddi", $nouveau_paye, $nouveau_reste, $facture_id);
        mysqli_stmt_execute($stmt);

        // 3. تسجيل الدفع
        $insert = "INSERT INTO paiements 
                (facture_id, montant, mode_paiement, details, admin_id, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = mysqli_prepare($conn, $insert);
        mysqli_stmt_bind_param($stmt, "idssi", 
            $facture_id, 
            $montant, 
            $mode_paiement, 
            $details, 
            $_SESSION['admin_id']
        );
        mysqli_stmt_execute($stmt);

        mysqli_commit($conn);

        echo json_encode([
            'success' => true,
            'message' => "Paiement enregistré avec succès",
            'nouveau_paye' => $nouveau_paye,
            'nouveau_reste' => $nouveau_reste
        ]);

    } catch (Exception $e) {
        if (isset($conn)) {
            mysqli_rollback($conn);
        }
        
        http_response_code($e->getCode() ?: 500);
        
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'code' => $e->getCode()
        ]);
        
        error_log("Erreur paiement: " . $e->getMessage());
    }
?>