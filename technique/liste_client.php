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

    // معالجة حذف العميل
    if (isset($_GET['delet'])) {
        $client_id = (int)$_GET['delet'];

        // بدء المعاملة
        mysqli_begin_transaction($conn);
        mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");

        try {
            // 1. التحقق من وجود العميل
            $check_client = mysqli_query($conn, "SELECT * FROM client WHERE client_id = $client_id");
            if (mysqli_num_rows($check_client) == 0) {
                throw new Exception("Client non trouvé.");
            }
            $client_data = mysqli_fetch_assoc($check_client);

            // 2. أرشفة العميل
            if (mysqli_query($conn, "SHOW TABLES LIKE 'client_archive'")->num_rows > 0) {
                mysqli_query($conn, "DELETE FROM client_archive WHERE client_id = $client_id");
                mysqli_query($conn, "INSERT INTO client_archive SELECT * FROM client WHERE client_id = $client_id");
            }

            // 3. جلب جميع سيارات العميل
            $vehicles = mysqli_query($conn, "SELECT voiture_id FROM voiture WHERE client_id = $client_id");
            while ($vehicle = mysqli_fetch_assoc($vehicles)) {
                $vehicle_id = $vehicle['voiture_id'];

                // أرشفة بيانات السيارة
                if (mysqli_query($conn, "SHOW TABLES LIKE 'voiture_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM voiture_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO voiture_archive SELECT * FROM voiture WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة بيانات السيارةالتي تم إصلاحها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'reparation_terminer_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM reparation_terminer_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO reparation_terminer_archive SELECT * FROM reparation WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة بيانات السيارةالتي تم إلغاء إصلاحها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'reparation_annule_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM reparation_annule_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO reparation_annule_archive SELECT * FROM reparation_annulee WHERE voiture_id = $vehicle_id");
                }

                // أرشفة الفواتير
                if (mysqli_query($conn, "SHOW TABLES LIKE 'facture_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM facture_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO facture_archive SELECT * FROM facture WHERE voiture_id = $vehicle_id");
                }

                // أرشفة الفواتير خصائصها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'facture_details_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM facture_details_archive WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                    mysqli_query($conn, "INSERT INTO facture_details_archive SELECT fd.* FROM facture_details fd JOIN facture f ON fd.facture_id = f.facture_id WHERE f.voiture_id = $vehicle_id");
                }

                // أرشفة الحجوزات
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_archive SELECT * FROM rendezvous WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة الحجوزات الملغية
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_annuler_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_annuler_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_annuler_archive SELECT * FROM annulation_rendezvous WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة الحجوزات و المؤكدة
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_confirmed_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_confirmed_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_confirmed_archive SELECT * FROM confirmed_rendezvous WHERE voiture_id = $vehicle_id");
                }

                // أرشفة المدفوعات
                if (mysqli_query($conn, "SHOW TABLES LIKE 'paiement_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM paiement_archive WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                    mysqli_query($conn, "INSERT INTO paiement_archive SELECT p.* FROM paiements p JOIN facture f ON p.facture_id = f.facture_id WHERE f.voiture_id = $vehicle_id");
                }

                // حذف البيانات المرتبطة بالسيارة
                mysqli_query($conn, "DELETE FROM notifications WHERE rdv_id IN (SELECT rdv_id FROM rendezvous WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM paiements WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM facture_details WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM facture WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM confirmed_rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM annulation_rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM reparation WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM reparation_annulee WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM voiture WHERE voiture_id = $vehicle_id");
            }

            // 4. حذف العميل
            mysqli_query($conn, "DELETE FROM client WHERE client_id = $client_id");

            // تأكيد المعاملة
            mysqli_commit($conn);
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Supprimé avec succès',
                'message' => 'Le client et toutes ses données ont été archivés et supprimés avec succès.',
                'icon' => '✓',
                'details' => [
                    'Client ID' => $client_id,
                    'Nom' => htmlspecialchars($client_data['Nome'] . ' ' . $client_data['Prenom']),
                    'Téléphone' => htmlspecialchars($client_data['Telephone']),
                    'Date' => date('d/m/Y H:i')
                ]
            ];

        } catch (Exception $e) {
            // التراجع عن المعاملة في حالة الخطأ
            mysqli_rollback($conn);
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");

            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de suppression',
                'message' => 'Échec de la suppression : ' . $e->getMessage(),
                'icon' => '✗'
            ];
        }

        header('Location: liste_client.php');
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
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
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
    /* Modal Styles */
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

    /* .error {
        text-align: center;
        padding: 20px;
        color: #e74c3c;
    } */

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
    /* Edit Modal Styles */
    .form-grid {
        display: grid;
        gap: 20px;
    }

    .form-section {
        background: white;
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-weight: 600;
        color: #2c3e50;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
        width: 100%;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 14px;
    }

    .form-group textarea {
        min-height: 80px;
        resize: vertical;
    }

    .btn-save {
        background-color: #2ecc71;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
    }

    .btn-cancel {
        background-color: #95a5a6;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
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
                    <h1>Liste des Clients</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Liste des Clients</span>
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

                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_client_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a href="generate_client_excel.php" style="text-decoration:none;" class="btn btn-gray" target="_blank">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </a>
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
                                <th>Email</th>
                                <th>Adresse</th>
                                <th>ICE</th>
                                <th>Date de création</th>
                                <th>Date de Mise à Jour</th>
                                <th>Véhicules</th>
                                <th>Factures</th>
                                <th>Total TTC</th>
                                <th>Payé</th>
                                <th>Reste</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php

                            // Initialisation de la requête de base
                            $base_query = "SELECT * FROM `client`";
                            
                            // Vérification si une recherche est effectuée
                            if(isset($_POST['serch']) && !empty($_POST['serch'])){
                                $s = mysqli_real_escape_string($conn, $_POST['serch']);
                                $base_query .= " WHERE Telephone LIKE '%$s%'";
                            }
                            
                            // Exécution de la requête
                            $select_clients = mysqli_query($conn, $base_query) or die('Erreur de requête: ' . mysqli_error($conn));
                            
                            if(mysqli_num_rows($select_clients) > 0){
                                while($fetch_client = mysqli_fetch_assoc($select_clients)){
                                    // Compter les véhicules pour chaque client
                                    $client_id = $fetch_client['client_id'];
                                    $count_vehicles = mysqli_query($conn, "SELECT COUNT(*) as total FROM `voiture` WHERE client_id = '$client_id'");
                                    $vehicles_count = mysqli_fetch_assoc($count_vehicles)['total'];
                                    
                                    // Calculer les factures et montants
                                    $invoices_query = mysqli_query($conn, "SELECT COUNT(*) as invoices_count, 
                                        SUM(total_ttc) as total_amount, 
                                        SUM(Paye) as amount_paid 
                                        FROM `facture` 
                                        WHERE client_id = '$client_id'");
                                    $invoices_data = mysqli_fetch_assoc($invoices_query);
                                    
                                    $invoices_count = $invoices_data['invoices_count'] ?? 0;
                                    $total_amount = $invoices_data['total_amount'] ?? 0;
                                    $amount_paid = $invoices_data['amount_paid'] ?? 0;
                                    $remaining = $total_amount - $amount_paid;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($fetch_client['Nome'] . ' ' . $fetch_client['Prenom']); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['Telephone']); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['addresse'] ?? 'N/A'); ?></td>
                                <?php if (!empty($fetch_client['ice'])): ?>
                                    <td><?php echo htmlspecialchars($fetch_client['ice']); ?></td>
                                <?php else: ?>
                                    <td>N/A</td>
                                <?php endif; ?>
                                <td><?php echo $fetch_client['created_at'] ?? 'N/A'; ?></td>
                                <td><?php echo $fetch_client['updated_at'] ?? 'N/A'; ?></td>
                                <td class="text-center"><?php echo $vehicles_count; ?></td>
                                <td class="text-center"><?php echo $invoices_count; ?></td>
                                <td class="text-right"><?php echo number_format($total_amount, 2); ?> DH</td>
                                <td style="color:green;" class="text-right"><?php echo number_format($amount_paid, 2); ?> DH</td>
                                <td style="color:red;" class="text-right <?php echo ($remaining > 0) ? 'text-danger' : ''; ?>">
                                    <?php echo number_format($remaining, 2); ?> DH
                                </td>
                                <td class="actions">
                                        <a href="details_client.php?view_details=<?php echo $fetch_client['client_id']; ?>" style="text-decoration:none;" class="btn-view" title="Voir détails">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <button class="btn-Edit" title="Modifier" onclick="openEditClient(<?php echo $fetch_client['client_id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-delete" title="Supprimer" onclick="showDeleteConfirmation(
                                            <?php echo $fetch_client['client_id']; ?>, 
                                            '<?php echo addslashes($fetch_client['Nome'].' '.$fetch_client['Prenom']); ?>'
                                        )">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                </td>
                            </tr> 
                            <!-- la parter de show modale delete confirmation  -->
                            <div id="deleteConfirmationModal" class="modal">
                                <div class="elegant-form-container">
                                    <h2 class="elegant-form-title">Confirmation de suppression</h2>
                                    
                                    <div class="confirmation-content">
                                        <div class="confirmation-icon">
                                            <i class="fas fa-exclamation-triangle" style="color:#e74c3c;font-size:48px;"></i>
                                        </div>
                                        <p id="confirmationMessage">Êtes-vous sûr de vouloir supprimer ce client ?</p>
                                        <p class="confirmation-warning">Cette action est irréversible.</p>
                                    </div>
                                    
                                    <div class="confirmation-actions">
                                        <button type="button" class="elegant-cancel-btn" id="cancelDelete">
                                            <span class="btn-text">Annuler</span>
                                            <span class="btn-icon">×</span>
                                        </button>
                                        <a href="#" id="confirmDeleteBtn" class="elegant-delete-btn">
                                            <span class="btn-text">Oui, supprimer</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php
                                } 
                            } else {
                                echo '<tr><td colspan="12" class="text-center">Aucun client trouvé</td></tr>';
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
                            <button class="btn-pagination"><i class="fas fa-chevron-right"></i></button>
                        </div>
                        <div class="table-info">
                            Affichage de 1 à 10 sur 25 entrées
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Modal Edit Client -->
    <div id="editClientModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Modifier Client</h2>
                <span class="close" onclick="closeEditModal()">&times;</span>
            </div>
            <form id="editClientForm" method="POST" action="update_client.php">
                <input type="hidden" id="editClientId" name="client_id">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-section">
                            <h3><i class="fas fa-user"></i> Informations Personnelles</h3>
                            
                            <div class="form-group">
                                <label for="editNom">Nom:</label>
                                <input type="text" id="editNom" name="nom" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editPrenom">Prénom:</label>
                                <input type="text" id="editPrenom" name="prenom" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editTelephone">Téléphone:</label>
                                <input type="tel" id="editTelephone" name="telephone" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editEmail">Email:</label>
                                <input type="email" id="editEmail" name="email">
                            </div>
                            
                            <div class="form-group">
                                <label for="editAdresse">Adresse:</label>
                                <input type="text" id="editAdresse" name="adresse" required>
                            </div>
                            <?php
                            // Vérifier si l'ICE est déjà défini pour le client
                            if (isset($fetch_client['ice'])) {
                                echo '<div class="form-group">
                                        <label for="editIce">ICE:</label>
                                        <input type="text" id="editIce" name="ice" value="' . htmlspecialchars($fetch_client['ice']) . '" required>
                                      </div>';
                            } else {
                                echo '<div class="form-group">
                                        <label for="editIce">ICE:</label>
                                        <input type="text" id="editIce" name="ice" required>
                                      </div>';
                            }
                            ?>

                            <div class="form-group">
                                <label for="editAdresse">Notes:</label>
                                <textarea id="editNote" name="note" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">
                        <i class="fas fa-times"></i> Annuler
                    </button>
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
    <!-- javaScript -->
    <script>
    // إخفاء الإشعار بعد 5 ثواني تلقائياً
         const notification = document.getElementById('notification');
         let timer;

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
    // Fonction pour afficher le modal avec l'ID client
    function showDeleteConfirmation(clientId, clientName) {
        // Mettre à jour le lien de suppression
        document.getElementById('confirmDeleteBtn').href = `liste_client.php?delet=${clientId}`;
        
        // Mettre à jour le message
        document.getElementById('confirmationMessage').innerText = 
            `Êtes-vous sûr de vouloir supprimer le client ${clientName} ?`;
        
        // Afficher le modal
        document.getElementById('deleteConfirmationModal').style.display = 'flex';
    }

    // Fonction pour cacher le modal
    function hideDeleteConfirmation() {
        document.getElementById('deleteConfirmationModal').style.display = 'none';
    }

    // Écouteurs d'événements au chargement de la page
    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('cancelDelete').addEventListener('click', hideDeleteConfirmation);
    });
    
    // Fonction pour ouvrir le modal de modification
    function openEditClient(clientId) {
        fetch(`get_client_details.php?client_id=${clientId}`)
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    alert(data.error);
                    return;
                }
                
                // Remplir le formulaire
                document.getElementById('editClientId').value = clientId;
                document.getElementById('editNom').value = data.client.Nome || '';
                document.getElementById('editPrenom').value = data.client.Prenom || '';
                document.getElementById('editTelephone').value = data.client.Telephone || '';
                document.getElementById('editEmail').value = data.client.email || '';
                document.getElementById('editNote').value = data.client.notes || '';
                document.getElementById('editAdresse').value = data.client.addresse || '';
                document.getElementById('editIce').value = data.client.ice || '';
                
                // Afficher le modal
                document.getElementById('editClientModal').style.display = 'block';
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Une erreur est survenue lors du chargement des données');
            });
    }

    // Fonction pour fermer le modal
    function closeEditModal() {
        document.getElementById('editClientModal').style.display = 'none';
    }

    // Gérer la soumission du formulaire
    document.getElementById('editClientForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        
        fetch('update_client.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Client mis à jour avec succès');
                closeEditModal();
                location.reload(); // Rafraîchir la page
            } else {
                alert(data.error || 'Erreur lors de la mise à jour');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Erreur lors de la mise à jour');
        });
    });
    </script>
    <script src="js/script.js"></script>
</body>
</html>  