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
            header('Location: Gestion_client_patron.php');
            exit();
        }
    } else {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'ID client manquant',
            'icon' => '✗'
        ];
        header('Location: Gestion_client_patron.php');
        exit();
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
    <meta name="theme-color" content="hsla(251, 25.60%, 16.90%, 0.20)">
    <title>Détails Client - Atelier Automobile</title>
    <link rel="stylesheet" href="css/style_dashbord_patron.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <style>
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
            background:rgba(231, 13, 31, 1);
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
            border: 3px solid rgb(219, 91, 52);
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
                    <h1 class="text-xl font-bold text-gray-800">Tableau de Bord</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Gestion client</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Details de client</span>
                    </div>
                </div>
                
                <!-- Right Side -->
                <div class="flex items-center space-x-4">
                    <!-- Notifications -->
                    <div class="relative">
                        <div class="notifications dropdown relative">
                            <i class="fas fa-bell text-gray-600 hover:text-red-600 text-xl cursor-pointer transition-colors duration-200"></i>
                            
                            <!-- عدد الإشعارات -->
                            <?php if ($recent_count > 0): ?>
                                <span class="notification-count absolute -top-2 -right-2 bg-red-600 text-white text-xs font-bold rounded-full h-5 w-5 flex items-center justify-center animate-pulse">
                                    <?= $recent_count ?>
                                </span>
                            <?php endif; ?>
                            
                            <!-- القائمة المنسدلة -->
                            <div class="dropdown-content absolute right-0 mt-2 w-72 bg-white rounded-md shadow-lg overflow-hidden z-50 border border-gray-200 transform origin-top-right scale-0 opacity-0 transition-all duration-200 ease-out">
                                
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
            <main class="flex-1 overflow-y-auto p-6">
                <div class="details-container">
                    <div class="details-header">
                        <h2><i class="fas fa-user"></i> Client </h2>
                        <a href="Dashbord_patron.php" class="back-btn">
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
                                    <span class="detail-label"><i class="fas fa-map-marker-alt"></i>ICE: <span class="detail-value" style="margin-left:20px;"> <?= $client['ice'] ?: 'Non spécifié' ?></span></span>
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
                                                <a href="Gestion_voiture_details.php?voiture_id=<?= $vehicle['voiture_id'] ?>" class="action-btn view-btn" title="Voir détails">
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
                                                <a href="view_facture_patron.php?print=<?= $facture['facture_id'] ?>" class="action-btn view-btn" title="Voir détails">
                                                    <i class="fas fa-eye"></i> 
                                                </a>
                                                <a href="print_facture_patron.php?print=<?= $facture['facture_id'] ?>" class="action-btn print-btn" title="Imprimer" target="_blank">
                                                    <i class="fas fa-print"></i> 
                                                </a>
                                                <a href="paiement_patron.php?payer=<?= $facture['facture_id'] ?>" class="action-btn pay-btn" title="Payer la facture">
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
            </main>
        </div>
    </div>

    <script>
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
    </script>
    <script src="js/dashbord.js"></script>
    <script src="js/noti.js"></script>
</body>
</html>