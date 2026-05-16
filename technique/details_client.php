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

    // جلب بيانات العميل إذا كان هناك معرف عميل في الرابط
    if(isset($_GET['view_details']) && is_numeric($_GET['view_details'])){
        $client_id = intval($_GET['view_details']);
        
        // جلب بيانات العميل
        $client_query = "SELECT * FROM client WHERE client_id = $client_id";
        $client_result = mysqli_query($conn, $client_query);
        
        if(mysqli_num_rows($client_result) > 0){
            $client = mysqli_fetch_assoc($client_result);
            
            // جلب سيارات العميل
            $vehicles_query = "SELECT * FROM voiture WHERE client_id = $client_id ORDER BY voiture_id DESC";
            $vehicles_result = mysqli_query($conn, $vehicles_query);
            $vehicles = [];
            
            if($vehicles_result && mysqli_num_rows($vehicles_result) > 0){
                while($vehicle = mysqli_fetch_assoc($vehicles_result)){
                    $vehicles[] = $vehicle;
                }
            }
            
            // جلب فواتير العميل (من خلال سياراته)
            $factures = [];
            if(!empty($vehicles)){
                foreach($vehicles as $vehicle){
                    $factures_query = "SELECT * FROM facture WHERE voiture_id = {$vehicle['voiture_id']} ORDER BY date_creation DESC";
                    $factures_result = mysqli_query($conn, $factures_query);
                    
                    if($factures_result && mysqli_num_rows($factures_result) > 0){
                        while($facture = mysqli_fetch_assoc($factures_result)){
                            $factures[] = $facture;
                        }
                    }
                }
            }
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Client non trouvé',
                'icon' => '✗'
            ];
            header('Location: liste_clients.php');
            exit();
        }
    } else {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'ID client manquant',
            'icon' => '✗'
        ];
        header('Location: liste_clients.php');
        exit();
    }
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Détails Client - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <!-- <script src="js/dashbord.js"></script> -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <style>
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

        /* أنماط عرض التفاصيل */
        .details-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 30px;
            margin-top: 20px;
        }

        .details-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        .details-header h2 {
            margin: 0;
            font-size: 24px;
            color: #2c3e50;
            display: flex;
            align-items: center;
        }

        .details-header h2 i {
            margin-right: 15px;
            color:#fc6251;
        }

        .back-btn {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            font-weight: 500;
            transition: all 0.3s;
            text-decoration: none;
        }

        .back-btn:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 76, 60, 0.3);
        }

        .back-btn i {
            margin-right: 8px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
        }

        .details-card {
            background: #f9f9f9;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            transition: all 0.3s;
            border-left: 4px solid #fc6251;
        }

        .details-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }

        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .card-header h3 {
            margin: 0;
            font-size: 18px;
            color: #2c3e50;
            display: flex;
            align-items: center;
        }

        .card-header h3 i {
            margin-right: 10px;
            color:#fc6251;
        }

        .detail-item {
            margin-bottom: 15px;
            display: flex;
        }

        .detail-label {
            font-weight: 600;
            min-width: 120px;
            color: #7f8c8d;
            display: flex;
            align-items: center;
        }

        .detail-label i {
            margin-right: 8px;
            color: #95a5a6;
            font-size: 14px;
        }

        .detail-value {
            color: #2c3e50;
            flex: 1;
        }

        /* جدول السيارات */
        .vehicles-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }

        .vehicles-table th {
            background: #2c3e50;
            color: white;
            padding: 12px 15px;
            text-align: left;
        }

        .vehicles-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }

        .vehicles-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }

        .vehicles-table tr:hover {
            background-color: #f1f8ff;
        }

        /* جدول الفواتير */
        .factures-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }

        .factures-table th {
            background:#1e1f22;
            color: white;
            padding: 12px 15px;
            text-align: left;
        }

        .factures-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }

        .factures-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }

        .factures-table tr:hover {
            background-color: #e8f5e9;
        }

        .action-btn {
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            margin-right: 5px;
            text-decoration: none;
            transition: all 0.3s;
        }

        .action-btn i {
            margin-right: 5px;
        }

        .view-btn {
            background: #3498db;
            color: white;
        }

        .view-btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(52, 152, 219, 0.3);
        }

        .print-btn {
            background: #6c757d;
            color: white;
        }

        .print-btn:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(108, 117, 125, 0.3);
        }

        .pay-btn {
            background: #f39c12;
            color: white;
        }

        .pay-btn:hover {
            background: #e67e22;
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(243, 156, 18, 0.3);
        }

        .paid-badge {
            background: #28a745;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 500;
        }

        .unpaid-badge {
            background: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 500;
        }

        .no-data {
            text-align: center;
            padding: 30px;
            color: #6c757d;
            font-style: italic;
        }

        .client-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #3498db;
            margin: 0 auto 20px;
            display: block;
        }

        @media (max-width: 768px) {
            .details-grid {
                grid-template-columns: 1fr;
            }
            
            .detail-item {
                flex-direction: column;
            }
            
            .detail-label {
                margin-bottom: 5px;
                min-width: auto;
            }
        }
        /* ====== */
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
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php include('sidebar.php'); ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
            <?php include('top_bar.php'); ?>

            <!-- Dashboard Content -->
            <div class="content">
                <div class="page-header">
                    <h1>Détails du Client</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Clients</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Détails</span>
                    </div>
                </div>
                
                <?php if(isset($_SESSION['notification'])): ?>
                    <div id="notification" class="notification <?= $_SESSION['notification']['type'] ?>">
                        <div class="notification-icon"><?= $_SESSION['notification']['icon'] ?></div>
                        <div class="notification-content">
                            <div class="notification-title">
                                <?= $_SESSION['notification']['title'] ?>
                                <span class="notification-close" onclick="document.getElementById('notification').remove()">×</span>
                            </div>
                            <div class="notification-message"><?= $_SESSION['notification']['message'] ?></div>
                            <div class="notification-timer">
                                <div class="notification-progress"></div>
                            </div>
                        </div>
                    </div>
                    <?php unset($_SESSION['notification']); ?>
                <?php endif; ?>

                <div class="details-container">
                    <div class="details-header">
                        <h2><i class="fas fa-user"></i> Client </h2>
                        <a href="Dashbord.php" class="back-btn">
                            <i class="fas fa-arrow-left"></i> Retour à dashbord
                        </a>
                    </div>

                    <!-- معلومات العميل -->
                    <div style="text-align: center; margin-bottom: 30px;">
                        <img src="images/client.png" alt="Photo client" class="client-photo">
                        <h2 style="margin-bottom: 5px;"><?= $client['Nome'] ?> <?= $client['Prenom'] ?></h2>
                        <p style="color: #7f8c8d; margin-bottom: 20px;">Client depuis <?= date('d/m/Y', strtotime($client['created_at'])) ?></p>
                    </div>

                    <div class="details-grid">
                        <!-- المعلومات الشخصية -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-id-card"></i> Informations Personnelles</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-signature"></i> Nom:</span>
                                <span class="detail-value"><?= $client['Nome'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-signature"></i> Prénom:</span>
                                <span class="detail-value"><?= $client['Prenom'] ?></span>
                            </div>

                            <?php if (!empty($client['ice'])): ?>
                                <div class="detail-row">
                                    <span class="detail-label"><i class="fas fa-map-marker-alt"></i>ICE: <span class="detail-value"> <?= $client['ice'] ?: 'Non spécifié' ?></span></span>
                                </div>
                            <?php endif; ?>
                            
                        </div>

                        <!-- معلومات الاتصال -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-address-book"></i> Contact</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-map-marker-alt"></i> Adresse:</span>
                                <span class="detail-value"><?= $client['addresse'] ?: 'Non spécifiée' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-phone"></i> Téléphone:</span>
                                <span class="detail-value"><?= $client['Telephone'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-envelope"></i> Email:</span>
                                <span class="detail-value"><?= $client['email'] ?: 'Non spécifié' ?></span>
                            </div>
                        </div>

                        <!-- معلومات إضافية -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-info-circle"></i> Informations Supplémentaires</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-calendar-alt"></i> Date création:</span>
                                <span class="detail-value"><?= date('d/m/Y H:i', strtotime($client['created_at'])) ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-history"></i> Dernière mise à jour:</span>
                                <span class="detail-value"><?= $client['updated_at'] ? date('d/m/Y H:i', strtotime($client['updated_at'])) : 'Jamais' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-sticky-note"></i> Notes:</span>
                                <span class="detail-value"><?= $client['notes'] ?: 'Aucune note' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-car"></i> Nombre de véhicules:</span>
                                <span class="detail-value"><?= count($vehicles) ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-file-invoice"></i> Nombre de factures:</span>
                                <span class="detail-value"><?= count($factures) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- السيارات -->
                    <div style="margin-top: 40px;">
                        <div class="card-header">
                            <h3><i class="fas fa-car"></i> Véhicules du Client</h3>
                        </div>
                        
                        <?php if(!empty($vehicles)): ?>
                            <table class="vehicles-table">
                                <thead>
                                    <tr>
                                        <th>Marque</th>
                                        <th>Modèle</th>
                                        <th>Matricule</th>
                                        <th>Année</th>
                                        <th>Kilométrage</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($vehicles as $vehicle): ?>
                                        <tr>
                                            <td><?= $vehicle['marque'] ?></td>
                                            <td><?= $vehicle['modele'] ?></td>
                                            <td><?= $vehicle['matricule'] ?></td>
                                            <td><?= $vehicle['annee'] ?: '-' ?></td>
                                            <td><?= $vehicle['kilometrage'] ? number_format($vehicle['kilometrage'], 0, ',', ' ') . ' km' : '-' ?></td>
                                            <td>
                                                <a href="details_vehicle.php?voiture_id=<?= $vehicle['voiture_id'] ?>" class="action-btn view-btn" title="Voir détails">
                                                    <i class="fas fa-eye"></i> Détails
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="no-data">
                                <i class="fas fa-car" style="font-size: 24px; margin-bottom: 10px;"></i>
                                <p>Aucun véhicule trouvé pour ce client</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- الفواتير -->
                    <div style="margin-top: 40px;">
                        <div class="card-header">
                            <h3><i class="fas fa-file-invoice-dollar"></i> Factures du Client</h3>
                        </div>
                        
                        <?php if(!empty($factures)): ?>
                            <table class="factures-table">
                                <thead>
                                    <tr>
                                        <th>Numéro</th>
                                        <th>Date</th>
                                        <th>Véhicule</th>
                                        <th>Total TTC</th>
                                        <th>Payé</th>
                                        <th>Reste</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($factures as $facture): 
                                        // جلب بيانات المركبة لهذه الفاتورة
                                        $vehicle_info = '';
                                        foreach($vehicles as $v) {
                                            if($v['voiture_id'] == $facture['voiture_id']) {
                                                $vehicle_info = $v['marque'] . ' ' . $v['modele'] . ' (' . $v['matricule'] . ')';
                                                break;
                                            }
                                        }
                                    ?>
                                        <tr>
                                            <td><?= $facture['numero_facture'] ?></td>
                                            <td><?= date('d/m/Y', strtotime($facture['date_creation'])) ?></td>
                                            <td><?= $vehicle_info ?: 'Véhicule inconnu' ?></td>
                                            <td><?= number_format($facture['total_ttc'], 2, ',', ' ') ?> DH</td>
                                            <td><?= number_format($facture['Paye'], 2, ',', ' ') ?> DH</td>
                                            <td><?= number_format($facture['montant_restant'], 2, ',', ' ') ?> DH</td>
                                            <td>
                                                <?php if($facture['montant_restant'] <= 0): ?>
                                                    <span class="paid-badge">Payée</span>
                                                <?php else: ?>
                                                    <span class="unpaid-badge">Impayée</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="view_facture.php?print=<?= $facture['facture_id'] ?>" class="action-btn view-btn" title="Voir détails">
                                                    <i class="fas fa-eye"></i> 
                                                </a>
                                                <a href="print_facture.php?print=<?= $facture['facture_id'] ?>" class="action-btn print-btn" title="Imprimer" target="_blank">
                                                    <i class="fas fa-print"></i> 
                                                </a>
                                                <a href="view_paiement.php?payer=<?= $facture['facture_id'] ?>" class="action-btn pay-btn" title="Payer la facture">
                                                    <i class="fas fa-credit-card"></i> 
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="no-data">
                                <i class="fas fa-file-invoice" style="font-size: 24px; margin-bottom: 10px;"></i>
                                <p>Aucune facture trouvée pour ce client</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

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

            document.addEventListener('click', (e) => {
                if (!notification.contains(e.target)) {
                    hideNotification();
                }
            });
        }

        // تحسين تجربة المستخدم
        document.addEventListener('DOMContentLoaded', function() {
            // إضافة تأثيرات للبطاقات
            const cards = document.querySelectorAll('.details-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = '';
                });
            });
            
            // التأكد من أن الروابط تفتح في نافذة جديدة إذا كانت للطباعة
            const printLinks = document.querySelectorAll('.print-btn');
            printLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    if(!this.getAttribute('target')){
                        e.preventDefault();
                        window.open(this.href, '_blank');
                    }
                });
            });
        });
    </script>
    <script src="js/script.js"></script>
</body>
</html>