<?php
include('Config.php');

// بدء الجلسة بشكل آمن
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// التحقق من جلسة Patron
if (!isset($_SESSION['patron_data'])) {
    header('location:login.php');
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
$patron_data = $_SESSION['patron_data'];
$admin_id = $patron_data['admin_id'];

// تحقق من الطلب POST والمعرفات
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['facture_id'], $_POST['paiement_id'])) {
    header('Location: error.php?error=invalid_request');
    exit();
}

// تنظيف المدخلات
$facture_id = intval($_POST['facture_id']);
$paiement_id = intval($_POST['paiement_id']);
$client_nom = mysqli_real_escape_string($conn, $_POST['client_nom']);
$client_prenom = mysqli_real_escape_string($conn, $_POST['client_prenom']);
$Telephone = mysqli_real_escape_string($conn, $_POST['Telephone']);
$montant = floatval($_POST['montant']);
$resete = floatval($_POST['resete']);
$mode_paiement = mysqli_real_escape_string($conn, $_POST['mode_paiement']);
$details = mysqli_real_escape_string($conn, $_POST['details'] ?? '');
$created_at = !empty($_POST['created_at']) ? date('Y-m-d H:i:s', strtotime($_POST['created_at'])) : date('Y-m-d H:i:s');

// التحقق من القيم المالية
if ($montant < 0 || $resete < 0) {
    $_SESSION['notification'] = [
        'type' => 'error',
        'title' => 'Erreur de validation',
        'message' => 'Les montants ne peuvent pas être négatifs',
        'icon' => '✗'
    ];
    header('Location: update_paiement.php?update_pai=' . $paiement_id);
    exit();
}

mysqli_begin_transaction($conn);

try {
    // 1. الحصول على client_id و total_ttc من الفاتورة
    $stmt = $conn->prepare("SELECT client_id, total_ttc FROM facture WHERE facture_id = ?");
    $stmt->bind_param("i", $facture_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $facture = $result->fetch_assoc();
    $client_id = $facture['client_id'];
    $total_ttc = $facture['total_ttc'];
    $stmt->close();

    // 2. تحديث بيانات العميل
    $stmt = $conn->prepare("UPDATE client SET Nome = ?, Prenom = ?, Telephone = ? WHERE client_id = ?");
    $stmt->bind_param("sssi", $client_nom, $client_prenom, $Telephone, $client_id);
    if (!$stmt->execute()) {
        throw new Exception("Erreur lors de la mise à jour du client: " . $stmt->error);
    }
    $stmt->close();

    // 3. تحديث بيانات الدفع
    $stmt = $conn->prepare("UPDATE paiements SET 
                          montant = ?, 
                          resete = ?,
                          mode_paiement = ?, 
                          details = ?, 
                          created_at = ? 
                          WHERE paiement_id = ?");
    $stmt->bind_param("ddsssi", $montant, $resete, $mode_paiement, $details, $created_at, $paiement_id);
    if (!$stmt->execute()) {
        throw new Exception("Erreur lors de la mise à jour du paiement: " . $stmt->error);
    }
    $stmt->close();

    // 4. تحديث الفاتورة (bon reparation) - فقط montant_restant
    $stmt = $conn->prepare("UPDATE facture SET 
                          montant_restant = ?
                          WHERE facture_id = ?");
    $stmt->bind_param("di", $resete, $facture_id);
    if (!$stmt->execute()) {
        throw new Exception("Erreur lors de la mise à jour de la facture: " . $stmt->error);
    }
    $stmt->close();

    // تأكيد المعاملة
    mysqli_commit($conn);
    
    $_SESSION['notification'] = [
        'type' => 'success',
        'title' => 'Mise à jour réussie',
        'message' => 'Le paiement a été mis à jour avec succès.',
        'icon' => '✓',
        'details' => [
            'Référence Paiement' => $paiement_id,
            'Date' => date('d/m/Y H:i')
        ]
    ];
    
    // العودة إلى صفحة التعديل
        header('Location: Gestion_bon_reparation_patron.php');
    exit();

} catch (Exception $e) {
    mysqli_rollback($conn);
    $_SESSION['notification'] = [
        'type' => 'error',
        'title' => 'Erreur de mise à jour',
        'message' => $e->getMessage(),
        'icon' => '✗'
    ];
        header('Location: Gestion_bon_reparation_patron.php');
    exit();
}
?>