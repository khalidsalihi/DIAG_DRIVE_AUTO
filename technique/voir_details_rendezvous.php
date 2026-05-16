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

    // جلب بيانات الموعد إذا كان هناك معرف موعد في الرابط
    if(isset($_GET['rdv_id_annule']) && is_numeric($_GET['rdv_id_annule'])){
        $rdv_id_annule = intval($_GET['rdv_id_annule']);

        // جلب بيانات الموعد الملغى والعميل والمركبة
        $query = "SELECT 
                    a.*, 
                    c.*, 
                    v.*, 
                    s.nom_service,
                    CONCAT(c.Nome, ' ', c.Prenom) AS client_name
                FROM annulation_rendezvous a
                INNER JOIN client c ON a.client_id = c.client_id
                INNER JOIN voiture v ON a.voiture_id = v.voiture_id
                LEFT JOIN service s ON a.type_reparation = s.service_id
                WHERE a.rdv_annule_id = $rdv_id_annule";

        $result = mysqli_query($conn, $query);

        if(mysqli_num_rows($result) > 0){
            $rendezvous_annule = mysqli_fetch_assoc($result);

            // جلب الفواتير المرتبطة بهذه المركبة
            $factures_query = "SELECT * FROM facture WHERE voiture_id = {$rendezvous_annule['voiture_id']} ORDER BY date_creation DESC";
            $factures_result = mysqli_query($conn, $factures_query);
            $factures = [];

            if($factures_result && mysqli_num_rows($factures_result) > 0){
                while($facture = mysqli_fetch_assoc($factures_result)){
                    $factures[] = $facture;
                }
            }
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Rendez-vous annulé non trouvé',
                'icon' => '✗'
            ];
            header('Location: liste_rendezvous_annule.php');
            exit();
        }
    } else {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'ID de rendez-vous annulé manquant',
            'icon' => '✗'
        ];
        header('Location: liste_rendezvous_annule.php');
        exit();
    }

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Détails Rendez-vous - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <script src="js/dashbord.js"></script>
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
            color: #e74c3c;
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
            text-decoration:none;
        }

        .back-btn:hover {
            background:rgb(184, 45, 30);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(219, 52, 52, 0.3);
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
            border-left: 4px solid #e74c3c;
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
            color:rgb(243, 108, 96);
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

        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
        }

        .status-confirmed {
            background-color: #d4edda;
            color: #155724;
        }

        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }

        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
        }

        /* جدول الفواتير */
        .factures-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }

        .factures-table th {
            background:rgb(27, 34, 39);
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
            background-color: #f1f8ff;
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
    </style>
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
                    <h1>Détails du Rendez-vous</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Rendez-vous</span>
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
                        <h2> <i class="fas fa-calendar-times"></i> Rendez-vous #<?= $rendezvous_annule['rdv_annule_id'] ?></h2>
                        <a href="liste_rendezvous_annule.php" class="back-btn">
                            <i class="fas fa-arrow-left"></i> Retour
                        </a>
                    </div>

                    <div class="details-grid">
                        <!-- معلومات الموعد -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-calendar-alt"></i> Détails du Rendez-vous</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-hashtag"></i> ID:</span>
                                <span class="detail-value"><?= $rendezvous_annule['rdv_annule_id'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-calendar-day"></i> Date:</span>
                                <span class="detail-value"><?= date('d/m/Y', strtotime($rendezvous_annule['date_rdv'])) ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-clock"></i> Heure:</span>
                                <span class="detail-value"><?= $rendezvous_annule['heure_rdv'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-tools"></i> Service:</span>
                                <span class="detail-value"><?= $rendezvous_annule['nom_service'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-info-circle"></i> Statut:</span>
                                <span class="detail-value">
                                    <?php 
                                    $status_class = '';
                                    switch($rendezvous_annule['status']){
                                        case 'confirmé': $status_class = 'status-confirmed'; break;
                                        case 'en attente': $status_class = 'status-pending'; break;
                                        case 'annulé': $status_class = 'status-cancelled'; break;
                                    }
                                    ?>
                                    <span class="status-badge <?= $status_class ?>"><?= $rendezvous_annule['status'] ?></span>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-clipboard-list"></i> Notes:</span>
                                <span class="detail-value"><?= $rendezvous_annule['notes_rdv'] ?: 'Aucune note' ?></span>
                            </div>
                        </div>

                        <!-- معلومات العميل -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-user"></i> Informations du Client</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-id-card"></i> Nom:</span>
                                <span class="detail-value"><?= $rendezvous_annule['Nome'] ?> <?= $rendezvous_annule['Prenom'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-phone"></i> Téléphone:</span>
                                <span class="detail-value"><?= $rendezvous_annule['Telephone'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-envelope"></i> Email:</span>
                                <span class="detail-value"><?= $rendezvous_annule['email'] ?: 'Non spécifié' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-map-marker-alt"></i> Adresse:</span>
                                <span class="detail-value"><?= $rendezvous_annule['addresse'] ?: 'Non spécifiée' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-sticky-note"></i> Notes:</span>
                                <span class="detail-value"><?= $rendezvous_annule['notes'] ?: 'Aucune note' ?></span>
                            </div>
                        </div>

                        <!-- معلومات المركبة -->
                        <div class="details-card">
                            <div class="card-header">
                                <h3><i class="fas fa-car"></i> Informations du Véhicule</h3>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-car-side"></i> Marque:</span>
                                <span class="detail-value"><?= $rendezvous_annule['marque'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-car-alt"></i> Modèle:</span>
                                <span class="detail-value"><?= $rendezvous_annule['modele'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-barcode"></i> Matricule:</span>
                                <span class="detail-value"><?= $rendezvous_annule['matricule'] ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-calendar-alt"></i> Année:</span>
                                <span class="detail-value"><?= $rendezvous_annule['annee'] ?: 'Non spécifiée' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-tachometer-alt"></i> Kilométrage:</span>
                                <span class="detail-value"><?= $rendezvous_annule['kilometrage'] ? number_format($rendezvous_annule['kilometrage'], 0, ',', ' ') . ' km' : 'Non spécifié' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-palette"></i> Couleur:</span>
                                <span class="detail-value"><?= $rendezvous_annule['couleur'] ?: 'Non spécifiée' ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label"><i class="fas fa-gas-pump"></i> Carburant:</span>
                                <span class="detail-value"><?= $rendezvous_annule['type_carburant'] ?: 'Non spécifié' ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- الفواتير -->
                    <div style="margin-top: 40px;">
                        <div class="card-header">
                            <h3><i class="fas fa-file-invoice-dollar"></i> Factures Associées</h3>
                        </div>
                        
                        <?php if(!empty($factures)): ?>
                            <table class="factures-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Numéro</th>
                                        <th>Date</th>
                                        <th>Total TTC</th>
                                        <th>Payé</th>
                                        <th>Reste</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($factures as $facture): ?>
                                        <tr>
                                            <td><?= $facture['facture_id'] ?></td>
                                            <td><?= $facture['numero_facture'] ?></td>
                                            <td><?= date('d/m/Y', strtotime($facture['date_creation'])) ?></td>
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
                                                 <a href="view_facture.php?print=<?php echo $facture['facture_id']; ?>" class="action-btn view-btn" title="Voir détails">
                                                    <i class="fas fa-eye"></i> 
                                                </a>
                                                <a href="print_facture.php?print=<?php echo $facture['facture_id']; ?>" class="action-btn print-btn" title="Imprimer" target="_blank">
                                                    <i class="fas fa-print"></i> 
                                                </a>
                                                <a href="view_paiement.php?payer=<?php echo $facture['facture_id']; ?>" class="action-btn view-btn" title="Payer la facture" style="background-color:#f39c12;">
                                                    <i class="fas fa-credit-card"></i> 
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="no-data">
                                <i class="fas fa-info-circle" style="font-size: 24px; margin-bottom: 10px;"></i>
                                <p>Aucune facture trouvée pour ce véhicule</p>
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
    <script src="js/dashbord.js"></script>

</body>
</html>