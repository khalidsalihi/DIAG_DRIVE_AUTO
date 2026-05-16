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

    // جلب بيانات الشعار باستخدام Prepared Statements
    $logo_data = null;
    $stmt = $conn->prepare("SELECT logo_data FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $logo_data = $result->fetch_assoc();
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare logo query: " . $conn->error);
    }

        // Vérifier que l'ID de la facture est présent
    if(!isset($_GET['payer']) || !is_numeric($_GET['payer'])){
        header('location:Dashbord_patron.php');
        exit();
    }

    $payer_id = intval($_GET['payer']);

    // Récupérer la facture et vérifier qu'elle existe
    $select_facture = mysqli_query($conn, "SELECT * FROM `facture` WHERE facture_id = '$payer_id' LIMIT 1");
    if(mysqli_num_rows($select_facture) == 0){
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'La facture est introuvable',
            'icon' => '✗'
        ];
        header('location:Dashbord_patron.php');
        exit();
    }

    $row = mysqli_fetch_assoc($select_facture);

    // Récupérer le dernier paiement (s'il existe)
    $select_last_paiement = mysqli_query($conn, 
        "SELECT * FROM `paiements` 
        WHERE facture_id = '".$row['facture_id']."' 
        ORDER BY paiement_id DESC LIMIT 1"
    );

    $row_pai = null;
    if(mysqli_num_rows($select_last_paiement) > 0){
        $row_pai = mysqli_fetch_assoc($select_last_paiement);
    }

    // Traitement du paiement
    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_paiement'])){
        $facture_id = intval($_POST['facture_id']);
        $montant_paye = floatval($_POST['montant_a_payer']);
        $mode_paiement = mysqli_real_escape_string($conn, $_POST['mode_paiement']);
        $details = isset($_POST['details']) ? mysqli_real_escape_string($conn, $_POST['details']) : '';
        
        // Vérification du montant
        if($montant_paye <= 0){
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de paiement',
                'message' => 'Le montant doit être supérieur à zéro',
                'icon' => '✗'
            ];
            header('location: paiement_patron.php?payer='.$facture_id);
            exit();
        }

        // Démarrer la transaction
        mysqli_begin_transaction($conn);

        try {
            // Vérifier que le montant ne dépasse pas le restant
            $select_restant = mysqli_query($conn, 
                "SELECT montant_restant FROM `facture` 
                WHERE facture_id = $facture_id FOR UPDATE"
            );
            
            $restant = mysqli_fetch_assoc($select_restant)['montant_restant'];
            
            if($montant_paye > $restant){
                throw new Exception("Le montant saisi dépasse le montant restant à payer");
            }

            // Mettre à jour la facture
            $update_facture = mysqli_query($conn, 
                "UPDATE `facture` 
                SET Paye = Paye + $montant_paye, 
                    montant_restant = montant_restant - $montant_paye 
                WHERE facture_id = $facture_id"
            );
            
            if(!$update_facture){
                throw new Exception("Erreur lors de la mise à jour de la facture: ".mysqli_error($conn));
            }

            // Enregistrer le paiement
            $insert_paiement = mysqli_query($conn, 
                "INSERT INTO `paiements` 
                (facture_id, montant, mode_paiement, details, admin_id) 
                VALUES ($facture_id, $montant_paye, '$mode_paiement', '$details', '$admin_id')"
            );
            
            if(!$insert_paiement){
                throw new Exception("Erreur lors de l'enregistrement du paiement: ".mysqli_error($conn));
            }

            // Commit de la transaction
            mysqli_commit($conn);

            // Récupérer le paiement nouvellement enregistré
            $select_paiement = mysqli_query($conn, 
                "SELECT * FROM `paiements` 
                WHERE facture_id = '$facture_id' 
                ORDER BY paiement_id DESC LIMIT 1"
            );
            
            if(mysqli_num_rows($select_paiement) > 0){
                $row_pai = mysqli_fetch_assoc($select_paiement);
            }

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Paiement réussi',
                'message' => 'Le paiement a été enregistré avec succès',
                'icon' => '✓',
                'details' => [
                    'Numéro de facture' => $facture_id,
                    'Montant' => number_format($montant_paye, 2).' MAD'
                ]
            ];
            
            header('location: paiement_patron.php?payer='.$facture_id);
            exit();
            
        } catch(Exception $e) {
            mysqli_rollback($conn);
            
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de paiement',
                'message' => $e->getMessage(),
                'icon' => '✗',
                'details' => [
                    'Numéro de facture' => $facture_id,
                    'Code d\'erreur' => mysqli_errno($conn)
                ]
            ];
            
            header('location: paiement_patron.php?payer='.$facture_id);
            exit();
        }
    }
    // ========== 1. Requêtes ==========
    $query_last_vehicle     = "SELECT * FROM voiture ORDER BY created_at DESC LIMIT 1";
    $query_last_client      = "SELECT * FROM client ORDER BY created_at DESC LIMIT 1";
    $query_last_facture     = "SELECT * FROM facture ORDER BY date_creation DESC LIMIT 1";
    $query_last_bon         = "SELECT * FROM paiements ORDER BY created_at DESC LIMIT 1";
    $query_last_repair      = "SELECT * FROM reparation WHERE situation = 'réparation_terminée' ORDER BY created_at DESC LIMIT 1";
    $query_last_reservation = "SELECT * FROM confirmed_rendezvous ORDER BY created_at DESC LIMIT 1";
    $query_last_piece       = "SELECT * FROM piece ORDER BY created_at DESC LIMIT 1";

    // ========== 2. Fonction de récupération ==========
    function getLastRow($conn, $query) {
        $result = $conn->query($query);
        return $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    }

    // ========== 3. Récupération ==========
    $last_vehicle     = getLastRow($conn, $query_last_vehicle);
    $last_client      = getLastRow($conn, $query_last_client);
    $last_facture     = getLastRow($conn, $query_last_facture);
    $last_bon         = getLastRow($conn, $query_last_bon);
    $last_repair      = getLastRow($conn, $query_last_repair);
    $last_reservation = getLastRow($conn, $query_last_reservation);
    $last_piece       = getLastRow($conn, $query_last_piece);

    // ========== 4. Construction des notifications ==========
    $recent_activities = [];

    if ($last_vehicle) {
        $recent_activities[] = [
            'title' => 'Nouveau véhicule ajouté',
            'details' => $last_vehicle['marque'].' '.$last_vehicle['modele'].' - '.$last_vehicle['matricule'],
            'time' => $last_vehicle['created_at'],
            'icon' => 'car',
            'color' => 'red'
        ];
    }

    if ($last_client) {
        $recent_activities[] = [
            'title' => 'Nouveau client enregistré',
            'details' => $last_client['Prenom'].' '.$last_client['Nome'],
            'time' => $last_client['created_at'],
            'icon' => 'user',
            'color' => 'blue'
        ];
    }

    if ($last_facture) {
        $recent_activities[] = [
            'title' => 'Nouvelle facture créée',
            'details' => 'Facture #'.$last_facture['numero_facture'].' - '.$last_facture['total_ttc'].' DH',
            'time' => $last_facture['date_creation'],
            'icon' => 'file-invoice',
            'color' => 'green'
        ];
    }

    if ($last_bon) {
        $recent_activities[] = [
            'title' => 'Nouveau bon de paiement',
            'details' => 'Paiement de '.$last_bon['montant'].' DH',
            'time' => $last_bon['created_at'],
            'icon' => 'money-check-alt',
            'color' => 'purple'
        ];
    }

    if ($last_repair) {
        $recent_activities[] = [
            'title' => 'Réparation terminée',
            'details' => 'Réparation #'.$last_repair['reparation_id'].' - '.$last_repair['difo'],
            'time' => $last_repair['created_at'],
            'icon' => 'wrench',
            'color' => 'green'
        ];
    }

    if ($last_reservation) {
        $recent_activities[] = [
            'title' => 'Rendez-vous confirmé',
            'details' => 'Pour le '.date('d/m H:i', strtotime($last_reservation['date_rdv'])),
            'time' => $last_reservation['created_at'],
            'icon' => 'calendar-check',
            'color' => 'blue'
        ];
    }

    if ($last_piece) {
        $quantite = $last_piece['quantite'] ?? null;
        $nom_piece = $last_piece['nom_piece'] ?? 'Pièce inconnue';

        if (!is_null($quantite) && $quantite <= 3) {
            $recent_activities[] = [
                'title' => 'Stock critique: '.$nom_piece,
                'details' => 'Quantité: '.$quantite,
                'time' => $last_piece['created_at'] ?? '',
                'icon' => 'exclamation-triangle',
                'color' => 'yellow'
            ];
        }
    }

    // ========== 5. Fonction temps écoulé ==========
    function time_ago($datetime) {
        if (empty($datetime)) return "Date inconnue";
        try {
            $now = new DateTime();
            $ago = new DateTime($datetime);
            $diff = $now->diff($ago);

            if ($diff->d > 0) return "Il y a ".$diff->d." jour".($diff->d > 1 ? "s" : "");
            if ($diff->h > 0) return "Il y a ".$diff->h." heure".($diff->h > 1 ? "s" : "");
            return "Il y a ".$diff->i." minute".($diff->i > 1 ? "s" : "");
        } catch (Exception $e) {
            return "Date invalide";
        }
    }

    function is_recent($datetime, $hours = 24) {
        if (empty($datetime)) return false;
        try {
            $now = new DateTime();
            $time = new DateTime($datetime);
            $diff = $now->getTimestamp() - $time->getTimestamp();
            return $diff <= ($hours * 3600); // 24 ساعة
        } catch (Exception $e) {
            return false;
        }
    }

    $recent_count = 0;
    foreach ($recent_activities as $activity) {
        if (is_recent($activity['time'])) {
            $recent_count++;
        }
    }     
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord - Garage Expert</title>
    <meta name="theme-color" content="hsla(251, 25.60%, 16.90%, 0.20)">
    <link rel="stylesheet" href="css/style_dashbord_patron.css">
    <script src="js/dashbord.js"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- style css -->
        <style>
            /* Styles spécifiques à la page de paiement */
            .paiement-container {
                background: white;
                border-radius: 8px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                padding: 25px;
                margin-top: 20px;
            }
            
            .paiement-header {
                border-bottom: 1px solid #eee;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }
            
            .paiement-header h2 {
                color: #2c3e50;
                margin: 0;
                font-size: 1.5em;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            
            .info-facture-section {
                background: #f8f9fa;
                border-radius: 8px;
                padding: 15px;
                margin-bottom: 20px;
                border: 1px solid #e9ecef;
            }
            
            .info-facture-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            
            .info-item {
                display: flex;
                justify-content: space-between;
                padding: 8px 12px;
                border-radius: 4px;
                background: white;
            }
            
            .info-label {
                font-weight: 600;
                color: #495057;
            }
            
            .info-value {
                font-weight: 500;
            }
            
            .highlight {
                background: #e6f7ff;
                border-left: 3px solid #1890ff;
            }
            
            .paid {
                background: #e6ffed;
                border-left: 3px solid #52c41a;
            }
            
            .remaining {
                background: #fff1f0;
                border-left: 3px solid #ff4d4f;
            }
            
            .form-section {
                margin-bottom: 20px;
            }
            
            label {
                display: block;
                margin-bottom: 8px;
                color: #34495e;
                font-weight: 600;
            }
            
            .montant-input {
                display: flex;
                align-items: center;
            }
            
            .input-paiement {
                width: 100%;
                padding: 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 16px;
                margin-right: 10px;
            }
            
            .select-paiement {
                width: 100%;
                padding: 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 16px;
                background-color: white;
            }
            
            .textarea-paiement {
                width: 100%;
                padding: 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 16px;
                min-height: 80px;
                resize: vertical;
            }
            
            .paiement-footer {
                display: flex;
                justify-content: flex-end;
                gap: 10px;
                margin-top: 30px;
            }
            
            .btn-confirmer-paiement, .btn-annuler-paiement {
                padding: 10px 20px;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-size: 14px;
                display: flex;
                align-items: center;
                gap: 8px;
                transition: all 0.3s;
            }
            
            .btn-confirmer-paiement {
                background-color: #2ecc71;
                color: white;
            }
            
            .btn-confirmer-paiement:hover {
                background-color: #27ae60;
            }
            
            .btn-annuler-paiement {
                background-color: #e74c3c;
                color: white;
            }
            
            .btn-annuler-paiement:hover {
                background-color: #c0392b;
            }
            
            .hint {
                display: block;
                margin-top: 5px;
                color: #6c757d;
                font-size: 0.85em;
            }
            
            @media (max-width: 767px) {
                .info-facture-grid {
                    grid-template-columns: 1fr;
                }
                
                .paiement-footer {
                    flex-direction: column;
                }
                
                .btn-confirmer-paiement, 
                .btn-annuler-paiement {
                    width: 100%;
                    margin-bottom: 10px;
                }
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
        .btn-create {
            background-color:rgb(231, 185, 60); /* Rouge */
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration:none;
        }
        .btn-create:hover{
            background-color:rgb(194, 155, 47); /* Rouge */
            transition: 0.3s;
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <!-- Mobile Overlay -->
        <div class="overlay" id="overlay"></div>
        
        <!-- Sidebar -->
        <div class="sidebar w-72 text-white flex flex-col fixed h-full z-50" id="sidebar">
            <!-- Logo Section -->
            <div class="p-6 flex items-center justify-between bg-black">
                <div class="flex items-center">
                    <i class="fas fa-car-mechanic text-3xl text-red-500 mr-3"></i>
                    <span class="text-2xl font-bold">DIAG DRIVE<span class="text-red-500"> AUTO</span></span>
                </div>
                <button class="lg:hidden text-gray-300" id="closeSidebar">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <!-- User Profile -->
            <div class="px-6 py-4 flex items-center border-b border-gray-700">
                <div class="relative">
                    <?php if(!empty($fetch_admin['image_data'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php else: ?>
                        <img decoding="async" src="images/admin.jpg"  alt="images admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php endif; ?>
                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 rounded-full border-2 border-gray-800"></span>
                </div>
                <div class="ml-4">
                    <p class="font-medium"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></p>
                    <p class="text-xs text-gray-400"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></p>
                </div>
            </div>
            
            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto py-4 px-2">
                <ul class="space-y-1">
                    <!-- Dashboard -->
                    <li>
                        <a href="Dashbord_patron.php" class="sidebar-item active flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-tachometer-alt w-6 text-red-400"></i>
                            <span class="ml-3">Tableau de Bord</span>
                        </a>
                    </li>
                    
                    <!-- Clients -->
                    <li>
                        <a href="Gestion_client.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-users w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion Clients</span>
                            <!-- <span class="ml-auto bg-gray-700 text-white text-xs px-2 py-1 rounded-full">24</span> -->
                        </a>
                    </li>

                    <li>
                        <a href="Client_fideliet.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-gift"></i>
                            <span class="ml-3">Clients fideliet</span>
                            <!-- <span class="ml-auto bg-gray-700 text-white text-xs px-2 py-1 rounded-full">24</span> -->
                        </a>
                    </li>
                    
                    <!-- Vehicles -->
                    <li>
                        <a href="Gestion_vehicule.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-car-alt w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion véhicule</span>
                        </a>
                    </li>
                    
                    <!-- Repairs -->
                    <li>
                        <a href="Ajout_services_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-plus-circle w-6 text-gray-400"></i>
                            <span class="ml-3">Ajouter les services</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">8</span> -->
                        </a>
                    </li>

                    <li>
                        <a href="Gestion_reparation.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-tools w-6 text-gray-400"></i>
                            <span class="ml-3">Liste des service</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">8</span> -->
                        </a>
                    </li>
                    
                    <!-- Inventory -->
                     <li>
                        <a href="Ajout_pieces_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-plus-circle w-6 text-gray-400"></i>
                            <span class="ml-3">Ajouter une pièce</span>
                        </a>
                    </li>

                    <li>
                        <a href="Gestion_pieces.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-boxes w-6 text-gray-400"></i>
                            <span class="ml-3">Stock Pièces</span>
                        </a>
                    </li>
                    
                    <!-- Appointments -->
                    <li>
                        <a href="Gestion_rendezvous_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-calendar-day w-6 text-gray-400"></i>
                            <span class="ml-3">Planning RDV</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">5</span> -->
                        </a>
                    </li>
                    
                    <!-- Invoices -->
                    <li>
                        <a href="Gestion_facture_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-file-invoice w-6 text-gray-400"></i>
                            <span class="ml-3">Facturation</span>
                        </a>
                    </li>

                     <li>
                        <a href="Gestion_bon_reparation_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-receipt w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion Bon de reparation</span>
                        </a>
                    </li>
                    
                    <!-- Statistics -->
                    <li>
                        <a href="analiyse_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-chart-pie w-6 text-gray-400"></i>
                            <span class="ml-3">Analytiques</span>
                        </a>
                    </li>
                    
                    <!-- Settings -->
                    <li>
                        <a href="parameter_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-cogs w-6 text-gray-400"></i>
                            <span class="ml-3">Configuration</span>
                        </a>
                    </li>
                    <li>
                        <a href="Dashbord.php?logout" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-sign-out-alt w-6 text-gray-400"></i>
                            <span class="ml-3">Log Out</span>
                        </a>
                    </li>
                </ul>
            </nav>
            
            <!-- Company Announcement Section -->
            <!-- <div class="p-4 m-4 bg-gray-800 rounded-lg border-l-4 border-red-500">
                <h4 class="font-medium text-sm mb-2">Annonce de l'entreprise</h4>
                <p class="text-xs text-gray-300">Espace réservé pour les annonces importantes de votre garage.</p>
            </div> -->
            
            <!-- Footer -->
            <div class="p-4 border-t border-gray-700 text-center text-xs text-gray-400">
                <p>© 2023 AutoExpert</p>
                <p class="mt-1">v3.2.0</p>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden lg:ml-72">
            <!-- Top Bar -->
            <header class="header py-4 px-6 flex items-center justify-between sticky top-0 z-30">
                <!-- Mobile Menu Button -->
                <button class="lg:hidden text-gray-600 focus:outline-none" id="toggleSidebar">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                
                <!-- Page Title -->
                <div class="hidden md:block">
                    <h1 class="text-xl font-bold text-gray-800">Paiement de la facture</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Paiement de la facture</span>
                    </div>
                </div>
                
                <!-- Right Side -->
                <div class="flex items-center space-x-4">
                    <!-- Notifications -->
                    <div class="relative">
                        <div class="notificationss dropdown relative">
                            <i class="fas fa-bell text-gray-600 hover:text-red-600 text-xl cursor-pointer transition-colors duration-200"></i>
                            
                            <!-- عدد الإشعارات -->
                            <?php if ($recent_count > 0): ?>
                                <span class="notification-count absolute -top-2 -right-2 bg-red-600 text-white text-xs font-bold rounded-full h-5 w-5 flex items-center justify-center animate-pulse">
                                    <?= $recent_count ?>
                                </span>
                            <?php endif; ?>
                            
                            <!-- القائمة المنسدلة -->
                            <div class="dropdown-contentt absolute right-0 mt-2 w-72 bg-white rounded-md shadow-lg overflow-hidden z-50 border border-gray-200 transform origin-top-right scale-0 opacity-0 transition-all duration-200 ease-out">
                                
                                <?php if (!empty($recent_activities)): ?>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <div class="notification-item flex items-start p-3 hover:bg-gray-50 border-b border-gray-100 last:border-b-0 transition-colors duration-150">
                                            <i class="fas fa-<?= htmlspecialchars($activity['icon']) ?> text-<?= htmlspecialchars($activity['color']) ?>-500 mt-1 mr-3 text-lg"></i>
                                            <div class="notification-text">
                                                <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($activity['title']) ?></p>
                                                <p class="text-xs text-gray-600"><?= htmlspecialchars($activity['details']) ?></p>
                                                <span class="notification-time text-xs text-gray-500"><?= time_ago($activity['time']) ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="p-3 text-center text-sm text-gray-500">Aucune notification récente</div>
                                <?php endif; ?>

                                <a href="#" class="view-all-notifications block text-center py-2 text-sm font-medium text-red-600 hover:bg-red-50 transition-colors duration-150">
                                    Voir toutes les notifications
                                </a>
                            </div>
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
                    <!-- User Profile Dropdown -->
                    <div class="relative">
                        <button class="flex items-center focus:outline-none" id="userMenuButton">
                            <div class="profile">
                                <span style="font-weight: 700;" class="hidden md:inline-block mr-2 font-medium"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></span>
                                <span style="color:rgba(109, 109, 109, 0.99);font-weight: 500;" class="profile-role"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></span>
                            </div>
                                <?php if(!empty($fetch_admin['image_data'])): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
                                <?php else: ?>
                                    <img decoding="async" src="images/admin.jpg"  alt="images admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                                <?php endif; ?>
                            <i class="fas fa-chevron-down ml-1 text-gray-500 text-xs"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div class="hidden absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg z-10 border border-gray-100" id="userMenu">
                            <a href="profile_patron.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-2"></i> Mon profil
                            </a>
                            <a href="parameter_patron.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-cog mr-2"></i> Paramètres
                            </a>
                            <div class="border-t border-gray-100"></div>
                            <a href="Dashbord.php?logout" class="block px-4 py-2 text-sm text-red-500 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-2"></i> Déconnexion
                            </a>
                        </div>
                    </div>
                </div>
            </header>
            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto p-6 bg-gray-50">
                    <!-- Section de paiement intégrée -->
                    <div class="paiement-container">
                        <div class="paiement-header">
                            <h2><i class="fas fa-credit-card"></i> Paiement de la facture</h2>
                            <p>Facture N°: <strong><?php echo htmlspecialchars($row['numero_facture']); ?></strong> | Date: <?php echo date('d/m/Y', strtotime($row['date_creation'])); ?></p>
                        </div>
                        
                        <div class="paiement-body">
                            <!-- Informations sur la facture -->
                            <div class="info-facture-section">
                                <div class="info-facture-grid">
                                    <div class="info-item">
                                        <span class="info-label">Total HT:</span>
                                        <span class="info-value"><?php echo number_format($row['total_ht'], 2); ?> DH</span>
                                    </div>
                                    <div class="info-item">
                                        <span class="info-label">TVA:</span>
                                        <span class="info-value"><?php echo number_format($row['total_tva'], 2); ?> DH</span>
                                    </div>
                                    <div class="info-item">
                                        <span class="info-label">Remise:</span>
                                        <span class="info-value"><?php echo number_format($row['remise_globale'], 2); ?> DH</span>
                                    </div>
                                    <div class="info-item highlight">
                                        <span class="info-label">Total TTC:</span>
                                        <span class="info-value"><?php echo number_format($row['total_ttc'], 2); ?> DH</span>
                                    </div>
                                    <div class="info-item paid">
                                        <span class="info-label">Déjà payé:</span>
                                        <span class="info-value">
                                            <?php echo number_format($row['Paye'], 2); ?> DH
                                        </span>
                                    </div>
                                    <div class="info-item remaining">
                                        <span class="info-label">Reste à payer:</span>
                                        <span class="info-value">
                                            <?php echo number_format($row['montant_restant'], 2); ?> DH
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Formulaire de paiement -->
                            <form id="formPaiement" method="post" action="">
                                <input type="hidden" name="facture_id" value="<?php echo $row['facture_id']; ?>">
                                
                                <!-- Montant à payer -->
                                <div class="form-section">
                                    <label for="montant">Montant à payer:</label>
                                    <div class="montant-input">
                                        <?php if ($row['montant_restant'] <= 0): ?>
                                            <span class="info-value" style="color: red; font-weight: bold;">Aucun montant restant à payer</span>
                                        <?php else: ?>
                                        <input type="number" step="0.01" id="montant" name="montant_a_payer" 
                                            placeholder="Entrez le montant à payer" 
                                            value="<?php echo ($row['montant_restant'] > 0) ? $row['montant_restant'] : 0; ?>" 
                                             min="0" max="<?php echo $row['montant_restant']; ?>" 
                                             class="input-paiement" required>
                                        <span>DH</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="hint">Maximum: <?php echo number_format($row['montant_restant'], 2); ?> DH</small>
                                </div>
                                
                                <!-- Mode de paiement -->
                                <div class="form-section">
                                    <label for="mode_paiement">Mode de paiement:</label>
                                    <select id="mode_paiement" name="mode_paiement" class="select-paiement" required>
                                        <option value="espèces">Espèces</option>
                                        <option value="carte">Carte Bancaire</option>
                                        <option value="virement">Virement Bancaire</option>
                                        <option value="chèque">Chèque</option>
                                        <option value="autre">Autre moyen</option>
                                    </select>
                                </div>
                                
                                <!-- Détails supplémentaires -->
                                <div class="form-section">
                                    <label for="details">Informations supplémentaires:</label>
                                    <textarea id="details" name="details" class="textarea-paiement" 
                                        placeholder="Référence de paiement, numéro de chèque..."></textarea>
                                </div>
                                
                                <!-- Boutons d'action -->
                                <div class="paiement-footer">
                                    <a style="text-decoration: none;" href="Gestion_facture_patron.php" class="btn-annuler-paiement">
                                        <i class="fas fa-times-circle"></i> Retour à la gestion des factures
                                    </a>
                                    <button type="submit" name="submit_paiement" class="btn-confirmer-paiement">
                                        <i class="fas fa-check-circle"></i> Enregistrer le paiement
                                    </button>
                                    <?php if($row_pai): ?>
                                        <a href="create_bon_patron.php?bon_repara=<?php echo $row_pai['paiement_id']; ?>" class="btn-create" title="Créer un bon">
                                            <i class="fas fa-file-invoice"></i> Nouveau Bon
                                        </a>
                                        <?php else: ?>
                                        <span class="btn-create" style="opacity:0.5; cursor:not-allowed;" title="Aucun paiement enregistré">
                                            <i class="fas fa-file-invoice"></i> Nouveau Bon
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            </main>
            
        </div>
    </div>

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
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle sidebar on mobile
            const toggleSidebar = document.getElementById('toggleSidebar');
            const closeSidebar = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            
            toggleSidebar.addEventListener('click', function() {
                sidebar.classList.add('sidebar-open');
                overlay.classList.add('overlay-active');
            });
            
            closeSidebar.addEventListener('click', function() {
                sidebar.classList.remove('sidebar-open');
                overlay.classList.remove('overlay-active');
            });
            
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('sidebar-open');
                overlay.classList.remove('overlay-active');
            });
            
            // Toggle user dropdown
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            
            userMenuButton.addEventListener('click', function() {
                userMenu.classList.toggle('hidden');
            });
            
            // Close dropdown when clicking outside
            document.addEventListener('click', function(e) {
                if (!userMenuButton.contains(e.target)) {
                    userMenu.classList.add('hidden');
                }
            });
            
            // Add hover effects to stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.boxShadow = '0 15px 30px rgba(0, 0, 0, 0.12)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.boxShadow = '0 4px 6px rgba(0, 0, 0, 0.05)';
                });
            });
        });
         // ========================
        // JavaScript pour gérer l'affichage du dropdown
        document.querySelector('.notificationss').addEventListener('click', function(e) {
            e.stopPropagation();
            const dropdown = this.querySelector('.dropdown-contentt');
            dropdown.classList.toggle('scale-0');
            dropdown.classList.toggle('opacity-0');
            dropdown.classList.toggle('scale-100');
            dropdown.classList.toggle('opacity-100');
        });

        // Fermer le dropdown quand on clique ailleurs
        document.addEventListener('click', function() {
            const dropdown = document.querySelector('.dropdown-contentt');
            dropdown.classList.add('scale-0', 'opacity-0');
            dropdown.classList.remove('scale-100', 'opacity-100');
        });
    </script>
    <script src="js/dashbord.js"></script>
</body>
</html>