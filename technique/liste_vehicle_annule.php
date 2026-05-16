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

    // جلب بيانات المسؤول من قاعدة البيانات باستخدام Prepared Statements
    $fetch_admin = null;
    $select_admin = $conn->prepare("SELECT * FROM `admin` WHERE admin_id = ?");
    if ($select_admin) {
        $select_admin->bind_param("i", $admin_id);
        $select_admin->execute();
        $result = $select_admin->get_result();
        
        if ($result->num_rows > 0) {
            $fetch_admin = $result->fetch_assoc();
        }
        $select_admin->close();
    } else {
        // يمكنك تسجيل الخطأ بدلاً من عرضه للمستخدم
        error_log("Failed to prepare admin query: " . $conn->error);
    }

    // Suppression de véhicule
    if(isset($_GET['delet'])){
        $delet_id = (int)$_GET['delet'];
        
        mysqli_begin_transaction($conn);
        
       try {
            // 1. Vérifier l'existence du véhicule
            $check = mysqli_prepare($conn, "SELECT voiture_id FROM voiture WHERE voiture_id = ?");
            mysqli_stmt_bind_param($check, "i", $delet_id);
            mysqli_stmt_execute($check);
            mysqli_stmt_store_result($check);
            
            if(mysqli_stmt_num_rows($check) == 0){
                throw new Exception("Le véhicule spécifié n'existe pas");
            }

            // 2. Supprimer les factures associées
            $stmt1 = mysqli_prepare($conn, "DELETE FROM facture WHERE voiture_id = ?");
            if(!$stmt1) throw new Exception("Échec de préparation de la suppression des factures");
            mysqli_stmt_bind_param($stmt1, "i", $delet_id);
            if(!mysqli_stmt_execute($stmt1)) throw new Exception("Échec d'exécution de la suppression des factures");

            // Supprimer les notifications liées au rendezvous
            $stmt_notifications = mysqli_prepare($conn, "DELETE FROM notifications WHERE rdv_id IN (SELECT rdv_id FROM rendezvous WHERE voiture_id = ?)");
            if(!$stmt_notifications) throw new Exception("Erreur préparation suppression notifications: " . mysqli_error($conn));
            mysqli_stmt_bind_param($stmt_notifications, "i", $delet_id);
            if(!mysqli_stmt_execute($stmt_notifications)) throw new Exception("Erreur exécution suppression notifications: " . mysqli_stmt_error($stmt_notifications));


            // 2. Supprimer les rendezvous associés
            $stmt0 = mysqli_prepare($conn, "DELETE FROM rendezvous WHERE voiture_id = ?");
            if(!$stmt0) throw new Exception("Échec de préparation de la suppression des rendezvous");
            mysqli_stmt_bind_param($stmt0, "i", $delet_id);
            if(!mysqli_stmt_execute($stmt0)) throw new Exception("Échec d'exécution de la suppression des rendezvous");

            // 3. Supprimer le véhicule
            $stmt2 = mysqli_prepare($conn, "DELETE FROM voiture WHERE voiture_id = ?");
            if(!$stmt2) throw new Exception("Échec de préparation de la suppression du véhicule");
            mysqli_stmt_bind_param($stmt2, "i", $delet_id);
            if(!mysqli_stmt_execute($stmt2)) throw new Exception("Échec d'exécution de la suppression du véhicule");

            mysqli_commit($conn);

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Suppression réussie',
                'message' => 'Le véhicule et toutes ses factures associées ont été supprimés avec succès',
                'icon' => '✓',
                'details' => [
                    'Référence véhicule' => $delet_id,
                    'Date' => date('d/m/Y H:i')
                ]
            ];

        } catch (Exception $e) {
            mysqli_rollback($conn);
            
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de suppression',
                'message' => 'La suppression a échoué : ' . $e->getMessage(),
                'icon' => '✗',
                'details' => [
                    'Cause possible' => 'Vérifiez les dépendances',
                    'Référence' => $delet_id,
                    'Code erreur' => mysqli_errno($conn)
                ]
            ];

        }
        
        header('Location: liste_vehicule.php');
        exit();
    }

    // إرسال بيانات السيارة للإصلاح
    if (isset($_GET['difo'])) {
        $difo_id = (int)$_GET['difo'];
        $difo = 'difo';

        // بدء الجلسة إذا لم تكن بدأت
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // استعلام محمي ضد حقن SQL
        $query = "UPDATE `voiture` SET date_entre_lise_dattente = NOW(), difo = ? WHERE voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "si", $difo, $difo_id);
            $result = mysqli_stmt_execute($stmt);

            if ($result) {
                // رسالة النجاح
                $_SESSION['success_msg'] = "
                    <div class='alert alert-success alert-dismissible fade show' role='alert'>
                        <div class='d-flex align-items-center'>
                            <i class='fas fa-check-circle me-2'></i>
                            <strong>Opération réussie</strong>
                        </div>
                        <hr>
                        <p class='mb-0'>
                            <i class='fas fa-car me-2'></i> La voiture a été envoyée en la liste d'annulation avec succès.
                        </p>
        
                    </div>";
            } else {
                // فشل التنفيذ
                $_SESSION['error_msg'] = "
                    <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                        <div class='d-flex align-items-center'>
                            <i class='fas fa-exclamation-triangle me-2'></i>
                            <strong>Erreur technique</strong>
                        </div>
                        <hr>
                        <p class='mb-1'>
                            <i class='fas fa-info-circle me-2'></i> Échec de l'envoi en a liste d'annulation.
                        </p>
                        <ul class='mb-1 ps-3'>
                            <li>Vérifiez la connexion à la base de données</li>
                            <li>Contactez le support technique</li>
                            <li>Code d'erreur: " . mysqli_errno($conn) . "</li>
                        </ul>
                        
                    </div>";
            }

            mysqli_stmt_close($stmt);
        } else {
            // فشل التحضير
            $_SESSION['error_msg'] = "
                <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                    <div class='d-flex align-items-center'>
                        <i class='fas fa-database me-2'></i>
                        <strong>Erreur de préparation</strong>
                    </div>
                    <hr>
                    <p class='mb-0'>
                        <i class='fas fa-bug me-2'></i> Erreur dans la requête SQL: " . htmlspecialchars(mysqli_error($conn)) . "
                    </p>
                    
                </div>";
        }

        // إعادة التوجيه
        header('Location: liste_vehicule.php');
        exit();
    }

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 59.40%, 57.50%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/table.css">
    <link rel="stylesheet" href="css/paramter.css">
    <link rel="stylesheet" href="css/list_client.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- styles css -->
    <style>
    .user-profile {
        position: relative;
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        padding: 8px 15px;
        border-radius: 30px;
        transition: all 0.3s ease;
        /* background-color: #f8f9fa; */
    }
    
    .user-profile:hover {
        background-color: #e9ecef;
        color: #000;
    }
    
    .user-name {
        font-weight: 600;
        color: #2c3e50;
    }
    
    .user-fullname {
        font-weight: 400;
        color: #7f8c8d;
        font-size: 0.9em;
    }
    
    .profile-img {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e74c3c;
    }
    
    .dropdown-content {
        display: none;
        position: absolute;
        top: 100%;
        right: 0;
        background-color: white;
        min-width: 220px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        border-radius: 8px;
        z-index: 1000;
        overflow: hidden;
        margin-top: 10px;
        animation: fadeIn 0.25s ease-out;
    }
    
    .dropdown-content a {
        color: #34495e;
        padding: 12px 20px;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 12px;
        transition: all 0.2s;
        font-size: 0.95em;
    }
    
    .dropdown-content a:hover {
        background-color: #f8f9fa;
        color: #e74c3c;
    }
    
    .dropdown-content a i {
        width: 20px;
        text-align: center;
        color: #95a5a6;
    }
    
    .dropdown-content a:hover i {
        color: #e74c3c;
    }
    
    .dropdown-divider {
        height: 1px;
        background-color: #ecf0f1;
        margin: 5px 0;
    }
    
    .logout {
        color: #e74c3c !important;
        font-weight: 500;
    }
    
    .dropdown.active .dropdown-content {
        display: block;
    }
    
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-8px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
    
    .elegant-form-container {
        background: white;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        width: 400px;
        max-width: 90%;
    }
    
    .elegant-form-title {
        text-align: center;
        color: #e74c3c;
        margin-bottom: 20px;
        font-size: 1.5em;
    }
    
    .confirmation-content {
        text-align: center;
        margin-bottom: 25px;
    }
    
    .confirmation-icon {
        margin-bottom: 15px;
    }
    
    .confirmation-message {
        font-size: 1.1em;
        margin-bottom: 10px;
        color: #333;
    }
    
    .confirmation-warning {
        font-size: 0.9em;
        color: #e74c3c;
        font-weight: bold;
    }
    
    .confirmation-actions {
        display: flex;
        justify-content: space-between;
        gap: 15px;
    }
    
    .elegant-cancel-btn, .elegant-delete-btn {
        flex: 1;
        padding: 12px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
    }
    
    .elegant-cancel-btn {
        background-color: #ecf0f1;
        color: #7f8c8d;
    }
    
    .elegant-cancel-btn:hover {
        background-color: #bdc3c7;
    }
    
    .elegant-delete-btn {
        background-color: #e74c3c;
        color: white;
        text-decoration:none;
    }
    
    .elegant-delete-btn:hover {
        background-color: #c0392b;
        text-decoration:none;
    }
    
    .btn-text {
        margin-right: 8px;
    }
    
    .btn-icon {
        font-size: 1.1em;
    }
    /* أنماط الإشعارات */
    .notification {
        position: fixed;
        top: 25px;
        right: 25px;
        width: 380px;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        z-index: 10000;
        display: flex;
        align-items: flex-start;
        animation: slideIn 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55);
        font-family: 'Roboto', sans-serif;
        color: white;
        backdrop-filter: blur(5px);
        border: 1px solid rgba(255,255,255,0.2);
    }

    .notification.success {
        background: rgba(76, 175, 80, 0.9);
        border-left: 4px solid #2E7D32;
    }

    .notification.error {
        background: rgba(244, 67, 54, 0.9);
        border-left: 4px solid #C62828;
    }

    .notification-icon {
        font-size: 28px;
        margin-right: 18px;
        flex-shrink: 0;
    }

    .notification-content {
        flex: 1;
    }

    .notification-title {
        font-weight: 600;
        margin-bottom: 8px;
        font-size: 18px;
        display: flex;
        align-items: center;
    }

    .notification-message {
        font-size: 15px;
        line-height: 1.5;
        opacity: 0.9;
    }

    .notification-close {
        cursor: pointer;
        margin-left: 15px;
        font-size: 20px;
        opacity: 0.8;
        transition: all 0.3s;
        padding: 5px;
    }

    .notification-close:hover {
        opacity: 1;
        transform: rotate(90deg);
    }

    .notification-timer {
        height: 3px;
        background: rgba(255,255,255,0.3);
        margin-top: 15px;
        border-radius: 3px;
        overflow: hidden;
    }

    .notification-progress {
        height: 100%;
        background: white;
        animation: progress 5s linear forwards;
    }

    @keyframes slideIn {
        from { transform: translateX(100%); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }

    @keyframes fadeOut {
        from { opacity: 1; transform: translateX(0); }
        to { opacity: 0; transform: translateX(100%); }
    }

    @keyframes progress {
        from { width: 100%; }
        to { width: 0%; }
    }
      /* أنماط النافذة المنبثقة */
             /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
     .modal-content {
        background-color: #f8f9fa;
        margin: 1% auto;
        padding: 0;
        width: 80%;
        max-width: 900px;
        border-radius: 8px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        overflow: hidden;
    } 

    .modal-header {
        padding: 15px 20px;
        background: linear-gradient(135deg,rgb(219, 52, 52),rgb(185, 106, 41));
        color: white;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h2 {
        margin: 0;
        font-size: 1.5em;
    }

    .close {
        font-size: 28px;
        font-weight: bold;
        cursor: pointer;
    }

    .close:hover {
        color: #ecf0f1;
    }

    .modal-body {
        padding: 20px;
        max-height: 70vh;
        overflow-y: auto;
    }

    /* Client Info Grid */
    .client-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .info-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .financial-section {
        background: #f1f8e9;
    }

    .info-section h3 {
        margin-top: 0;
        color: #2c3e50;
        font-size: 1.2em;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }

    .info-row {
        display: flex;
        margin: 10px 0;
    }

    .info-label {
        font-weight: 600;
        min-width: 150px;
        color: #7f8c8d;
    }

    .info-value {
        color: #2c3e50;
    }

    .highlight .info-value {
        font-weight: bold;
        color: #e74c3c;
    }
     /* Vehicles Section */
    .vehicles-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .vehicles-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        gap: 15px;
        margin-top: 15px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 12px;
        border-radius: 5px;
        border-left: 4px solid #3498db;
    }

    .vehicle-card h4 {
        margin: 0 0 8px 0;
        color: #2c3e50;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
        font-size: 0.9em;
    }

    .vehicle-detail-label {
        font-weight: 600;
        min-width: 80px;
        color: #7f8c8d;
    }

    /* Modal Footer */
    .modal-footer {
        padding: 15px 20px;
        background: #ecf0f1;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .btn-print, .btn-close {
        padding: 8px 15px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        font-weight: 500;
    }

    .btn-print {
        background-color: #3498db;
        color: white;
    }

    .btn-close {
        background-color: #95a5a6;
        color: white;
    }

    /* Animations */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    .loading {
    text-align: center;
    padding: 20px;
    color: #666;
    }

    .error {
        text-align: center;
        padding: 20px;
        color: #e74c3c;
    }

    .error i {
        font-size: 24px;
        margin-bottom: 10px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 10px;
        border-left: 4px solid #3498db;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
    }

    .vehicle-detail-label {
        font-weight: bold;
        min-width: 120px;
        color: #7f8c8d;
    }
    .modal-content h2 {
        color: #f7eded;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }
    /* Edit Modal Specific Styles */
    .modal-header {
        padding: 15px 20px;
        background: linear-gradient(135deg,rgb(219, 52, 52),rgb(185, 106, 41));
        color: white;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .close {
        font-size: 28px;
        cursor: pointer;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 20px;
        padding: 20px;
    }

    .form-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

   .form-footer {
        padding: 15px;
        background: #f1f1f1;
        text-align: right;
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: end;
        gap: 30px;
    }

    .btn {
        padding: 8px 15px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
    }

    .btn-save {
        background-color: #2ecc71;
        color: white;
    }

    .btn-cancel {
        background-color: #95a5a6;
        color: white;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }   
        .btn-add {
        background: linear-gradient(135deg,rgb(88, 244, 31),rgb(55, 123, 37));
        color: white;
        border: none;
        padding: 8px 8px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
        border-radius:50px;
    }
    
    .btn-add:hover {
        background-color: #45a049;
    }  
    /* أنماط النافذة المنبثقة */
    .car-modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    animation: carFadeIn 0.3s;
    }

    .car-modal-content {
    background-color: #f8f9fa;
    margin: 10% auto;
    padding: 20px;
    border-radius: 8px;
    width: 400px;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
    border-top: 4px solid #3498db;
    animation: carSlideDown 0.3s;
    }

    .car-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
    }

    .car-modal-header h3 {
    margin: 0;
    color: #2c3e50;
    font-size: 1.3rem;
    }

    .car-close-modal {
    color: #aaa;
    font-size: 24px;
    font-weight: bold;
    cursor: pointer;
    transition: color 0.2s;
    }

    .car-close-modal:hover {
    color: #e74c3c;
    }

    .car-modal-body {
    text-align: center;
    padding: 20px 0;
    }

    .car-modal-icon {
    font-size: 48px;
    color: #3498db;
    margin-bottom: 15px;
    }

    .car-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 20px;
    border-top: 1px solid #eee;
    }

    .car-btn {
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s;
    }

    .car-btn-cancel {
    background-color: #f1f1f1;
    color: #333;
    border: 1px solid #ddd;
    }

    .car-btn-cancel:hover {
    background-color: #e0e0e0;
    }

    .car-btn-confirm {
    background-color: #3498db;
    color: white;
    border: 1px solid #2980b9;
    }

    .car-btn-confirm:hover {
    background-color: #2980b9;
    }

    /* Animations */
    @keyframes carFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
    }

    @keyframes carSlideDown {
    from { transform: translateY(-50px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
    }    
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php
            include('sidebar.php');
        ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
        <?php
            include('top_bar.php');
        ?>

            <!-- Dashboard Content -->
            <!-- في قسم content داخل الصفحة -->
            <div class="content">
                <div class="page-header">
                    <h1>Liste des Véhicule annulé</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Liste des Véhicule annulé</span>
                    </div>
                </div>
                 <?php if(isset($_SESSION['notification'])): ?>
                    <div class="notification <?= $_SESSION['notification']['type'] ?>" id="notification">
                        <span class="notification-icon"><?= $_SESSION['notification']['icon'] ?></span>
                        <div class="notification-content">
                            <div class="notification-title">
                                <?= $_SESSION['notification']['title'] ?>
                                <span class="notification-close" onclick="hideNotification()">×</span>
                            </div>
                            <div class="notification-message"><?= $_SESSION['notification']['message'] ?></div>
                            <div class="notification-timer">
                                <div class="notification-progress"></div>
                            </div>
                        </div>
                    </div>
                <?php unset($_SESSION['notification']); endif; ?>
                 <?php
                // بدء الجلسة
                if(session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                // عرض رسائل النجاح
                if(isset($_SESSION['success_msg'])) {
                    echo $_SESSION['success_msg'];
                    unset($_SESSION['success_msg']);
                }

                // عرض رسائل الخطأ
                if(isset($_SESSION['error_msg'])) {
                    echo $_SESSION['error_msg'];
                    unset($_SESSION['error_msg']);
                }
                ?>
                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_voiture_annule_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a href="generate_repare_annule_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="serch" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="client-table">
                    <thead>
                        <tr>
                            <th>Nom Complet</th>
                            <th>Téléphone</th>
                            <th>Marque</th>
                            <th>Matricule</th>
                            <th>Modèle</th>
                            <th>Année</th>
                            <th>Couleur</th>
                            <th>Type Carburant</th>
                            <th>Kilométrage</th>
                            <th>Situation</th>
                            <th>Factures</th>
                            <th>Total TTC</th>
                            <th>Payé</th>
                            <th>Reste</th>
                            <th>Date annulée</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    // تحقق من اتصال قاعدة البيانات أولاً
                    if (!$conn) {
                        echo '<tr><td colspan="17" class="text-center text-danger py-3">Erreur de connexion à la base de données</td></tr>';
                    } else {
                        // الاستعلام الأساسي المعدل
                        $base_query = "
                            SELECT
                                r.reparation_id,
                                r.voiture_id,
                                r.raison_annulation,
                                r.date_annulation,
                                v.date_entree_repare,
                                v.marque,
                                v.matricule,
                                v.modele,
                                v.annee,
                                v.couleur,
                                v.type_carburant,
                                v.kilometrage,
                                v.situation,
                                c.client_id,
                                c.Nome,
                                c.Prenom,
                                c.Telephone
                            FROM reparation_annulee r
                            INNER JOIN client c ON r.client_id = c.client_id
                            INNER JOIN voiture v ON r.voiture_id = v.voiture_id
                            WHERE 1=1
                        ";

                        // شرط البحث
                        if (!empty($_POST['serch'] ?? '')) {
                            $s = mysqli_real_escape_string($conn, trim($_POST['serch']));
                            $base_query .= " AND (
                                v.matricule LIKE '%$s%' OR
                                c.Nome LIKE '%$s%' OR
                                c.Prenom LIKE '%$s%' OR
                                c.Telephone LIKE '%$s%' OR
                                v.marque LIKE '%$s%' OR
                                v.modele LIKE '%$s%'
                            )";
                        }

                        $base_query .= " ORDER BY r.date_annulation DESC";

                        $select_vehicles = mysqli_query($conn, $base_query);

                        if (!$select_vehicles) {
                            // عرض خطأ SQL إذا فشل الاستعلام
                            echo '<tr><td colspan="17" class="text-center text-danger py-3">Erreur de requête: '.mysqli_error($conn).'</td></tr>';
                        } elseif (mysqli_num_rows($select_vehicles) > 0) {
                            while ($veh = mysqli_fetch_assoc($select_vehicles)) {
                                $voiture_id = (int)$veh['voiture_id'];

                                // جلب بيانات الفواتير
                                $invoice_query = "
                                    SELECT
                                        COUNT(*) AS invoices_count,
                                        SUM(total_ttc) AS total_amount,
                                        SUM(Paye) AS amount_paid
                                    FROM facture
                                    WHERE voiture_id = $voiture_id
                                ";
                                $invoice_result = mysqli_query($conn, $invoice_query);
                                
                                if ($invoice_result && mysqli_num_rows($invoice_result) > 0) {
                                    $inv = mysqli_fetch_assoc($invoice_result);
                                    $count_inv = $inv['invoices_count'] ?? 0;
                                    $sum_ttc = $inv['total_amount'] ?? 0;
                                    $sum_paid = $inv['amount_paid'] ?? 0;
                                    $remaining = $sum_ttc - $sum_paid;
                                } else {
                                    $count_inv = 0;
                                    $sum_ttc = 0;
                                    $sum_paid = 0;
                                    $remaining = 0;
                                }
                                
                                $situation = "Réparation annulée";
                    ?>
                    <tr>
                        <td><?= htmlspecialchars(($veh['Nome'] ?? '') . ' ' . ($veh['Prenom'] ?? '')) ?></td>
                        <td><?= htmlspecialchars($veh['Telephone'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['marque'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['matricule'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['modele'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['annee'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['couleur'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['type_carburant'] ?? '') ?></td>
                        <td><?= htmlspecialchars($veh['kilometrage'] ?? '') ?></td>
                        <td><?= htmlspecialchars($situation) ?></td>
                        <td class="text-center"><?= $count_inv ?></td>
                        <td class="text-right"><?= number_format($sum_ttc, 2) ?> DH</td>
                        <td style="color:green;" class="text-right"><?= number_format($sum_paid, 2) ?> DH</td>
                        <td style="color:red;" class="text-right <?= $remaining > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                            <?= number_format($remaining, 2) ?> DH
                        </td>
                        <td><?= !empty($veh['date_annulation']) ? date('d/m/Y H:i', strtotime($veh['date_annulation'])) : '' ?></td>
                        <td class="actions">
                            <a href="details_vehicle.php?voiture_id=<?= $veh['voiture_id'] ?>" class="btn-view" title="Voir détails" style="text-decoration:none;">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="update_vehicle.php?update=<?php echo $veh['voiture_id']; ?>" class="btn-Edit" title="Voir détails" style="text-decoration:none;">
                                <i class="fas fa-edit"></i>
                            </a> 
                        </td>
                    </tr>
                    <?php
                            }
                        } else {
                            echo '<tr><td colspan="17" class="text-center text-danger py-3">Aucun véhicule annulé trouvé</td></tr>';
                        }
                    }
                    ?>
                    </tbody>
                        </table>
                    </div>
                    <!-- Pagination -->
                    <div class="table-footer">
                        <div class="pagination">
                            <button class="btn-pagination"><i class="fas fa-chevron-left"></i></button>
                            <span class="page-number">1</span>
                            <button class="btn-pagination">
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                        <div class="table-info">
                            Affichage de 1 à 10 sur 25 entrées
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Modal d'édition -->
<div id="editVehicleModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-car"></i> Modifier Véhicule</h2>
            <span class="close" onclick="closseModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form id="editVehicleForm" class="form-vehicle" >
                <input type="hidden" id="editVoitureId" name="voiture_id">
                
                <div class="form-grid">
                    <!-- Section 1 -->
                    <div class="form-section">
                        <h3><i class="fas fa-car-alt"></i> Informations Véhicule</h3>
                        <div class="form-group">
                            <label for="editMarque">Marque*</label>
                            <input type="text" id="editMarque" name="marque" required>
                        </div>
                        <div class="form-group">
                            <label for="editModele">Modèle*</label>
                            <input type="text" id="editModele" name="modele" required>
                        </div>
                        <div class="form-group">
                            <label for="editMatricule">Immatriculation*</label>
                            <input type="text" id="editMatricule" name="matricule" required>
                        </div>
                    </div>
                    
                    <!-- Section 2 -->
                    <div class="form-section">
                        <h3><i class="fas fa-cogs"></i> Détails Techniques</h3>
                        <div class="form-group">
                            <label for="editAnnee">Année</label>
                            <input type="number" id="editAnnee" name="annee" min="1900">
                        </div>
                        <div class="form-group">
                            <label for="editCouleur">Couleur</label>
                            <input type="text" id="editCouleur" name="couleur">
                        </div>
                        <div class="form-group">
                            <label for="editCarburant">Carburant</label>
                            <select id="editCarburant" name="type_carburant">
                                <option value="Essence">Essence</option>
                                <option value="Diesel">Diesel</option>
                                <option value="Hybride">Hybride</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="editKilometrage">Kilométrage</label>
                            <input type="number" id="editKilometrage" name="kilometrage" min="0">
                        </div>
                    </div>
                </div>
                
                <div class="form-footer">
                    <button type="button" class="btn btn-cancel" onclick="closseModal()">
                        <i class="fas fa-times"></i> Annuler
                    </button>
                    <button type="submit" class="btn btn-save">
                        <i class="fas fa-save"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

    <!-- javaScript -->
   <script>
    // إخفاء الإشعار بعد 5 ثواني تلقائياً
    const notification = document.getElementById('notification');
    let timer;

    if (notification) {
        function hideNotification() {
            notification.style.animation = 'fadeOut 0.5s forwards';
            setTimeout(() => notification.remove(), 500);
            clearTimeout(timer);
        }

        timer = setTimeout(hideNotification, 5000);

        // إغلاق عند النقر خارج الإشعار
        document.addEventListener('click', (e) => {
            if (!notification.contains(e.target)) {
                hideNotification();
            }
        });
    }

    // Fonction pour afficher le modal
    function showDeleteConfirmation() {
        document.getElementById('deleteConfirmationModal').style.display = 'flex';
    }
    
    // Fonction pour cacher le modal
    function hideDeleteConfirmation() {
        document.getElementById('deleteConfirmationModal').style.display = 'none';
    }
    
    // Écouteurs d'événements
    window.onload = function () {
        const cancelDeleteBtn = document.getElementById('cancelDelete');
        const confirmDeleteBtn = document.getElementById('confirmDelete');

        if (cancelDeleteBtn) {
            cancelDeleteBtn.addEventListener('click', hideDeleteConfirmation);
        }

        if (confirmDeleteBtn) {
            confirmDeleteBtn.addEventListener('click', function () {
                alert('Suppression effectuée avec succès');
                hideDeleteConfirmation();
            });
        }
    };

        
        // Écouteurs d'événements
        document.getElementById('cancelDelete').addEventListener('click', hideDeleteConfirmation);
        document.getElementById('cancelDeletet').addEventListener('click', hideDeleteConfirmation);
                
    // ========================
    // Fonctions pour gérer le modal
    function showModal() {
        $('#editVehicleModal').fadeIn();
        $('body').css('overflow', 'hidden');
    }

   function closseModal() {
        $('#editVehicleModal').fadeOut();
        $('body').css('overflow', 'auto');
    }
    

    // Gestion du clic sur le bouton Modifier
    function ModifierVehicle(voitureId) {
        showModal();

        // Afficher le chargement
    $('#editVehicleForm').html($('#editVehicleFormTemplate').html());

        // Récupérer les données
        $.ajax({
            url: 'get_voiture_details.php',
            type: 'GET',
            data: { vehicle_id: voitureId }, // ✅ correct way to send query param
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    // Recharger le contenu du formulaire depuis un template HTML caché
                    $('#editVehicleForm').html($('#editVehicleFormTemplate').html());

                    // Remplir le formulaire
                    $('#editVoitureId').val(data.voiture.voiture_id);
                    $('#editMarque').val(data.voiture.marque);
                    $('#editModele').val(data.voiture.modele);
                    $('#editMatricule').val(data.voiture.matricule);
                    $('#editAnnee').val(data.voiture.annee);
                    $('#editCouleur').val(data.voiture.couleur);
                    $('#editCarburant').val(data.voiture.type_carburant);
                    $('#editKilometrage').val(data.voiture.kilometrage);

                } else {
                    alert('Erreur: ' + data.message);
                }
            },
            error: function(xhr, status, error) {
                console.error("Erreur Ajax:", error);
                alert('Erreur de connexion');
            }
        });
    }

   $(document).on('submit', '#editVehicleForm', function(e) {
    e.preventDefault();

    var formData = $(this).serialize();

    $.ajax({
        url: 'update_voiture.php',
        type: 'POST',
        data: formData,
        dataType: 'json',
        success: function(data) {
            if (data.success) {
                alert('Véhicule mis à jour avec succès');
                closseModal(); // تأكد أن هذه الدالة موجودة أو أزلها مؤقتًا
                location.reload();
            } else {
                alert('Erreur: ' + data.message);
            }
        },
        error: function(xhr, status, error) {
            console.error("Erreur Ajax lors de la mise à jour:", error);
            alert('Erreur lors de la mise à jour');
        }
    });
});

    // Fermer le modal en cliquant à l'extérieur
    $(document).click(function(e) {
        if ($(e.target).hasClass('modal')) {
            closseModal();
        }
    });
    // دالة لعرض النافذة المنبثقة
    function listdattente(voitureId) {
    const modal = document.getElementById('confirmAddCarModal');
    modal.style.display = 'block';
    const confirmBtn = document.getElementById('confirmadd');
    console.log(voitureId);
    confirmBtn.href = 'liste_vehicule.php?difo=' + voitureId;
    
    // إغلاق النافذة عند النقر على ×
    document.querySelector('.car-close-modal').onclick = function() {
        modal.style.display = 'none';
    }
    
    // إغلاق النافذة عند النقر على Annuler
    document.querySelector('.car-btn-cancel').onclick = function() {
        modal.style.display = 'none';
    }
    
    // تنفيذ الإجراء عند النقر على Confirmer
    document.querySelector('.car-btn-confirm').onclick = function() {
        // هنا ضع الكود الذي ينفذ إضافة السيارة
        alert('Véhicule ajouté à la liste d\'attente avec succès!');
        modal.style.display = 'none';
    }
    
    // إغلاق النافذة عند النقر خارجها
    window.onclick = function(event) {
        if (event.target == modal) {
        modal.style.display = 'none';
        }
    }
    }
 
    class FlashMessage {
        constructor() {
            this.init();
        }
                        
        init() {
            this.setupAutoDismiss();
            this.setupCloseButtons();
        }
                        
        setupAutoDismiss() {
        document.querySelectorAll('.alert-dismissible').forEach(alert => {
            const isError = alert.classList.contains('alert-danger');
            this.dismissAfter(alert, isError ? 8000 : 5000);
        });
        }
                        
        setupCloseButtons() {
            document.addEventListener('click', (e) => {
                if (e.target.closest('.btn-close')) {
                    this.hideAlert(e.target.closest('.alert'));
                }
            });
        }
                        
        dismissAfter(alert, delay) {
            setTimeout(() => this.hideAlert(alert), delay);
        }
                        
        hideAlert(alert) {
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 300);
        }
    }

    // تشغيل عند تحميل الصفحة
    document.addEventListener('DOMContentLoaded', () => new FlashMessage());

    </script>
    
    <script src="js/script.js"></script>
</body>
</html>
