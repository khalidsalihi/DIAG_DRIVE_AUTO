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

    // التحقق مما إذا كانت رسالة الترحيب قد عرضت من قبل
    if (!isset($_SESSION['welcome_shown'])) {
        $_SESSION['welcome_shown'] = true;
        $show_welcome = true;
    } else {
        $show_welcome = false;
    }

    // معالجة طلب تسجيل الخروج
    if (isset($_GET['logout'])) {
        $_SESSION = array();
        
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

    // الحصول على بيانات المدير
    $patron_data = $_SESSION['patron_data'];
    $admin_id = $patron_data['admin_id'];

    // جلب بيانات المسؤول
    $fetch_admin = null;
    $select_admin = $conn->prepare("SELECT * FROM `admin` WHERE admin_id = ?");
    if ($select_admin) {
        $select_admin->bind_param("i", $admin_id);
        $select_admin->execute();
        $result = $select_admin->get_result();
        $fetch_admin = $result->fetch_assoc();
        $select_admin->close();
    } else {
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
    
    // استعلامات SQL لجلب البيانات
    $query_vehicles_registered = "SELECT COUNT(*) AS count FROM voiture WHERE created_at IS NOT NULL";
    $query_vehicles_waiting = "SELECT COUNT(*) AS count FROM voiture WHERE  difo= 'difo'";
    $query_vehicles_repaired = "SELECT COUNT(*) AS count FROM reparation WHERE situation = 'réparation_terminée'";
    $query_vehicles_canceled = "SELECT COUNT(*) AS count FROM reparation_annulee WHERE date_annulation IS NOT NULL";

    // جلب البيانات
    $registered = $conn->query($query_vehicles_registered)->fetch_assoc()['count'];
    $waiting = $conn->query($query_vehicles_waiting)->fetch_assoc()['count'];
    $repaired = $conn->query($query_vehicles_repaired)->fetch_assoc()['count'];
    $canceled = $conn->query($query_vehicles_canceled)->fetch_assoc()['count'];

    // حساب الإحصائيات الأسبوعية (مثال)
    $weekly_registered = $conn->query("SELECT COUNT(*) AS count FROM voiture WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['count'];
    $weekly_repaired = $conn->query("SELECT COUNT(*) AS count FROM reparation WHERE situation = 'réparation_terminée' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['count'];

    // 1. عدد الحجوزات الموجودة
    $query_reservations = "SELECT COUNT(*) AS count FROM rendezvous ";
    // 2. عدد قطع الغيار في المخزون (أقل من 6 قطع)
    $query_pieces_low_stock = "SELECT COUNT(*) AS count FROM piece WHERE quantite_stock < 6";
    // 3. عدد الفواتير التي تم إنشاؤها
    $query_factures = "SELECT COUNT(*) AS count FROM facture";
    // 4. عدد قسائم الفاتورة التي تم إنشاؤها
    $query_bons = "SELECT COUNT(*) AS count FROM paiements";
    // استعلام لعدد جميع قطع الغيار في المخزون
    $query_total_pieces = "SELECT SUM(quantite_stock) AS total FROM piece";
    $total_pieces = $conn->query($query_total_pieces)->fetch_assoc()['total'];


    // جلب البيانات
    $reservations = $conn->query($query_reservations)->fetch_assoc()['count'];
    $pieces_low_stock = $conn->query($query_pieces_low_stock)->fetch_assoc()['count'];
    $factures = $conn->query($query_factures)->fetch_assoc()['count'];
    $bons = $conn->query($query_bons)->fetch_assoc()['count'];

    // حساب الإحصائيات الأسبوعية
    $weekly_reservations = $conn->query("SELECT COUNT(*) AS count FROM rendezvous WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['count'];
    $weekly_factures = $conn->query("SELECT COUNT(*) AS count FROM facture WHERE date_creation >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['count'];
    $weekly_bons = $conn->query("SELECT COUNT(*) AS count FROM paiements WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch_assoc()['count'];

    // Requête SQL pour obtenir les statistiques hebdomadaires de réparation
    $query = "SELECT 
                YEARWEEK(date_entree_repare, 1) AS semaine,
                COUNT(reparation_id) AS vehicules_repares
            FROM reparation
            WHERE situation = 'réparation_terminée'
            GROUP BY semaine
            ORDER BY semaine DESC
            LIMIT 8";

    $result = $conn->query($query);
    $semaines = [];
    $donnees = [];

    while($row = $result->fetch_assoc()) {
        $semaines[] = 'S' . substr($row['semaine'], 4); // Exemple : S25
        $donnees[] = $row['vehicules_repares'];
    }

    $semaines = array_reverse($semaines);
    $donnees = array_reverse($donnees);

    // Initialisation des compteurs à 0
    $annulees = $confirmees = $en_attente = $total = 0;

    $annulees = $confirmees = $en_attente = $total = 0;

    // Requête 1 : annulées
    $query_annulees = "SELECT COUNT(*) AS count FROM annulation_rendezvous";
    if ($result = $conn->query($query_annulees)) {
        $annulees = $result->fetch_assoc()['count'];
    }

    // Requête 2 : confirmées
    $query_confirmees = "SELECT COUNT(*) AS count FROM confirmed_rendezvous";
    if ($result = $conn->query($query_confirmees)) {
        $confirmees = $result->fetch_assoc()['count'];
    }

    // Requête 3 : en attente
    $query_en_attente = "SELECT COUNT(*) AS count FROM rendezvous";
    if ($result = $conn->query($query_en_attente)) {
        $en_attente = $result->fetch_assoc()['count'];
    }

    // Calcul du total après avoir obtenu les trois résultats
    $total = $annulees + $confirmees + $en_attente;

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

  // Requête pour récupérer les rendez-vous à venir (dans les 48h)
    $query = "SELECT 
            r.rdv_id,
            r.date_rdv,
            r.heure_rdv,
            s.nom_service AS type_reparation,
            r.status,
            c.Nome, 
            c.Prenom,
            c.telephone,
            v.marque,
            v.modele,
            v.matricule,
            TIMESTAMPDIFF(HOUR, NOW(), CONCAT(r.date_rdv, ' ', r.heure_rdv)) AS heures_restantes
        FROM rendezvous r
        JOIN client c ON r.client_id = c.client_id 
        JOIN voiture v ON r.voiture_id = v.voiture_id 
        LEFT JOIN service s ON r.type_reparation = s.service_id
        WHERE CONCAT(r.date_rdv, ' ', r.heure_rdv) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 48 HOUR)
        AND r.status = 'pending'
        ORDER BY r.date_rdv ASC, r.heure_rdv ASC
        LIMIT 10";


    $result = $conn->query($query);
    $appointments = [];

    while($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }

    function get_time_badge($heures) {
        $heures = (int) $heures;
        if ($heures <= 1) return ['bg-red-500', 'text-red-500', 'Dans 1 heure'];
        if ($heures <= 5) return ['bg-orange-500', 'text-orange-500', 'Dans 5 heures'];
        if ($heures <= 10) return ['bg-yellow-500', 'text-yellow-500', 'Dans 10 heures'];
        if ($heures <= 15) return ['bg-blue-500', 'text-blue-500', 'Dans 15 heures'];
        if ($heures <= 24) return ['bg-indigo-500', 'text-indigo-500', 'Dans 24 heures'];
        return ['bg-green-500', 'text-green-500', 'Dans 48 heures'];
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
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="js/dashbord.js"></script>
    <script src="js/dashbord.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- style css -->
     <style>
        .activity-item {
            position: relative;
            padding-left: 28px;
            margin-bottom: 8px;
        }

        .activity-dot {
            position: absolute;
            left: 0;
            top: 0;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .badge {
            display: inline-flex;
            align-items: center;
        }
        .appointment-card {
            transition: all 0.3s ease;
        }
        .appointment-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        .time-badge {
            min-width: 70px;
        }
        .welcome-popup {
            backdrop-filter: blur(5px);
        }
        #popupContent {
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        @keyframes slideIn {
            from { transform: translateY(100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .fade-out {
            animation: fadeOut 0.5s ease-out forwards;
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; display: none; }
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
            
            <!-- Footer -->
            <div class="p-4 border-t border-gray-700 text-center text-xs text-gray-400">
                <p>© 2025 AutoExpert</p>
                <p class="mt-1">v0.1.0</p>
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
                        <span class="text-red-500 font-medium">Vue d'ensemble</span>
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
            <!-- parter de anlyes -->
                         <main class="flex-1 overflow-y-auto p-6">
                <!-- Welcome Banner -->
                <!-- <div class="bg-gradient-to-r from-red-500 to-red-600 rounded-xl p-6 text-white mb-6 shadow-lg">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                        <div>
                            <h2 class="text-2xl font-bold mb-2">Bonjour, Pierre Lefèvre</h2>
                            <p class="opacity-90">Voici un résumé de l'activité de votre garage aujourd'hui</p>
                        </div>
                        <button class="mt-4 md:mt-0 px-4 py-2 bg-white text-red-600 rounded-lg font-medium hover:bg-gray-100 transition">
                            <i class="fas fa-plus mr-2"></i> Nouvelle intervention
                        </button>
                    </div>
                </div> -->
                
                <!-- Cartes de Statistiques -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <!-- Véhicules Enregistrés -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-blue-100 text-blue-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-car-alt text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de véhicules enregistrés</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $registered; ?></p>
                                    <div class="flex items-center text-xs mt-1 <?php echo ($weekly_registered > 0) ? 'text-green-500' : 'text-red-500'; ?>">
                                        <i class="fas <?php echo ($weekly_registered > 0) ? 'fa-arrow-up' : 'fa-arrow-down'; ?> mr-1"></i>
                                        <span><?php echo $weekly_registered; ?> véhicules cette semaine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Véhicules en Attente -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-yellow-100 text-yellow-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-clock text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de véhicules en attente</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $waiting; ?></p>
                                    <div class="flex items-center text-xs mt-1 text-gray-500">
                                        <i class="fas fa-exchange-alt mr-1"></i>
                                        <span>En attente de réparation</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Véhicules Réparés -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-green-100 text-green-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-check-circle text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de véhicules réparés</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $repaired; ?></p>
                                    <div class="flex items-center text-xs mt-1 <?php echo ($weekly_repaired > 0) ? 'text-green-500' : 'text-red-500'; ?>">
                                        <i class="fas <?php echo ($weekly_repaired > 0) ? 'fa-arrow-up' : 'fa-arrow-down'; ?> mr-1"></i>
                                        <span><?php echo $weekly_repaired; ?> véhicules cette semaine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Véhicules Annulés -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-red-100 text-red-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-times-circle text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de véhicules annulés</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $canceled; ?></p>
                                    <div class="flex items-center text-xs mt-1 text-gray-500">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        <span>Réparations annulées</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ======== Cartes de Statistiques ========== -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <!-- Réservations -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-blue-100 text-blue-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-calendar-check text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre total de réservations</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $reservations; ?></p>
                                    <div class="flex items-center text-xs mt-1 <?php echo ($weekly_reservations > 0) ? 'text-green-500' : 'text-red-500'; ?>">
                                        <i class="fas <?php echo ($weekly_reservations > 0) ? 'fa-arrow-up' : 'fa-arrow-down'; ?> mr-1"></i>
                                        <span><?php echo $weekly_reservations; ?> cette semaine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pièces de rechange -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200 relative">
                        <?php if($pieces_low_stock > 0): ?>
                            <span class="absolute -top-2 -right-2 bg-red-500 text-white text-xs font-bold px-2 py-1 rounded-full animate-pulse">
                                <?php echo $pieces_low_stock; ?> Alerte
                            </span>
                        <?php endif; ?>
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon <?php echo ($pieces_low_stock > 0) ? 'bg-red-100 text-red-600' : 'bg-yellow-100 text-yellow-600'; ?> p-3 rounded-full mr-4">
                                    <i class="fas fa-boxes text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Total des pièces en stock</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $total_pieces; ?></p>
                                    <div class="flex items-center text-xs mt-1 text-gray-500">
                                        <i class="fas <?php echo ($pieces_low_stock > 0) ? 'fa-exclamation-triangle text-red-500' : 'fa-check-circle text-green-500'; ?> mr-1"></i>
                                        <span>
                                            <?php if($pieces_low_stock > 0): ?>
                                                <?php echo $pieces_low_stock; ?> pièce(s) à réapprovisionner
                                            <?php else: ?>
                                                Stock suffisant
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Factures -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-green-100 text-green-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-file-invoice-dollar text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de factures émises</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $factures; ?></p>
                                    <div class="flex items-center text-xs mt-1 <?php echo ($weekly_factures > 0) ? 'text-green-500' : 'text-red-500'; ?>">
                                        <i class="fas <?php echo ($weekly_factures > 0) ? 'fa-arrow-up' : 'fa-arrow-down'; ?> mr-1"></i>
                                        <span><?php echo $weekly_factures; ?> cette semaine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Bons de factures -->
                    <div class="stat-card bg-white rounded-lg shadow-sm border border-gray-200">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="stat-icon bg-purple-100 text-purple-600 p-3 rounded-full mr-4">
                                    <i class="fas fa-receipt text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm text-gray-500 font-medium">Nombre de bons de facture</h3>
                                    <p class="text-2xl font-bold mt-1"><?php echo $bons; ?></p>
                                    <div class="flex items-center text-xs mt-1 <?php echo ($weekly_bons > 0) ? 'text-green-500' : 'text-red-500'; ?>">
                                        <i class="fas <?php echo ($weekly_bons > 0) ? 'fa-arrow-up' : 'fa-arrow-down'; ?> mr-1"></i>
                                        <span><?php echo $weekly_bons; ?> cette semaine</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts & Key Metrics -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Conteneur du graphique -->
                    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5">
                        <div class="flex justify-between items-center mb-5">
                            <h3 class="font-medium text-lg text-gray-800">
                                Véhicules réparés par semaine
                            </h3>
                            <div class="flex space-x-2">
                                <button class="px-3 py-1 text-xs bg-red-500 text-white rounded-md">Hebdomadaire</button>
                            </div>
                        </div>

                        <!-- Canvas pour Chart.js -->
                        <div class="rounded-lg h-64 relative">
                            <canvas id="repairsChart" class="absolute inset-0 w-full h-full"></canvas>
                        </div>
                                                
                    </div>
                    
                    <!-- Statistiques des Réservations -->
                    <div class="bg-white rounded-xl shadow-sm p-5">
                        <h3 class="font-medium text-lg text-gray-800 mb-5">Statistiques des Réservations</h3>
                        
                        <!-- Réservations Annulées -->
                        <div class="mb-6">
                            <div class="flex justify-between text-sm mb-1">
                                <span class="flex items-center">
                                    <span class="w-3 h-3 bg-red-500 rounded-full mr-2"></span>
                                    Réservations annulées
                                </span>
                                <span class="font-medium">
                                    <?php 
                                        $percent = ($total > 0) ? round(($annulees / $total) * 100) : 0;
                                        echo $annulees . " (" . $percent . "%)";
                                    ?>
                                </span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2.5">
                                <div class="bg-red-500 h-2.5 rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>

                        <!-- Réservations Confirmées -->
                        <div class="mb-6">
                            <div class="flex justify-between text-sm mb-1">
                                <span class="flex items-center">
                                    <span class="w-3 h-3 bg-green-500 rounded-full mr-2"></span>
                                    Réservations confirmées
                                </span>
                                <span class="font-medium">
                                    <?php 
                                        $percent = ($total > 0) ? round(($confirmees / $total) * 100) : 0;
                                        echo $confirmees . " (" . $percent . "%)";
                                    ?>
                                </span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2.5">
                                <div class="bg-green-500 h-2.5 rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>

                        <!-- Réservations en Attente -->
                        <div class="mb-6">
                            <div class="flex justify-between text-sm mb-1">
                                <span class="flex items-center">
                                    <span class="w-3 h-3 bg-yellow-500 rounded-full mr-2"></span>
                                    Réservations en attente
                                </span>
                                <span class="font-medium">
                                    <?php 
                                        $percent = ($total > 0) ? round(($en_attente / $total) * 100) : 0;
                                        echo $en_attente . " (" . $percent . "%)";
                                    ?>
                                </span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2.5">
                                <div class="bg-yellow-500 h-2.5 rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>

                    </div>
                </div>
                <!-- ===================== -->
               <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Bénéfices hebdomadaires -->
                <div class="bg-white rounded-xl shadow-sm p-5">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">
                        <i class="fas fa-chart-line text-red-500 mr-2"></i>
                        Bénéfices Hebdomadaires
                    </h3>
                    <div class="chart-container" style="position: relative; height: 300px;">
                        <canvas id="weeklyProfitChart"></canvas>
                    </div>
                    <div class="mt-4 text-sm text-gray-600">
                        <i class="fas fa-info-circle text-blue-500 mr-1"></i>
                        Chiffre d'affaires des 7 derniers jours
                    </div>
                </div>

                <!-- Factures impayées -->
                <div class="bg-white rounded-xl shadow-sm p-5">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">
                        <i class="fas fa-money-bill-wave text-red-500 mr-2"></i>
                        Factures Impayées
                    </h3>
                    <div class="chart-container" style="position: relative; height: 300px;">
                        <canvas id="unpaidInvoicesChart"></canvas>
                    </div>
                    <div class="mt-4 text-sm text-gray-600">
                        <i class="fas fa-exclamation-triangle text-yellow-500 mr-1"></i>
                        Montant total des factures non payées cette semaine
                    </div>
                </div>
            </div>
                <!-- ===================== -->
                
                <!-- Recent Activities & Appointments -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Activité récente -->
                    <div class="bg-white rounded-xl shadow-sm p-5">
                        <div class="flex justify-between items-center mb-5">
                            <h3 class="font-medium text-lg text-gray-800">Activité récente</h3>
                            <!-- <a href="#" class="text-sm text-red-500 font-medium flex items-center">
                                Voir journal complet <i class="fas fa-arrow-right ml-1 text-xs"></i>
                            </a> -->
                        </div>
                        
                        <div class="activity-timeline">
                            <!-- Dernier véhicule enregistré -->
                            <?php if($last_vehicle): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-red-500">
                                    <i class="fas fa-car text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernier véhicule enregistré - <?= $last_vehicle['marque'] ?> <?= $last_vehicle['modele'] ?> (<?= $last_vehicle['matricule'] ?>)</p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= date('d/m/Y H:i', strtotime($last_vehicle['created_at'])) ?></span>
                                        <span class="badge bg-red-100 text-red-500 text-xs px-2 py-1 rounded-full ml-3">Véhicule</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernier client enregistré -->
                            <?php if($last_client): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-blue-500">
                                    <i class="fas fa-user text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernier client enregistré - <?= $last_client['Nome'] ?> <?= $last_client['Prenom'] ?></p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= time_ago($last_client['created_at']) ?></span>
                                        <span class="badge bg-blue-100 text-blue-500 text-xs px-2 py-1 rounded-full ml-3">Client</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernière facture créée -->
                            <?php if($last_facture): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-green-500">
                                    <i class="fas fa-file-invoice text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernière facture créée - #<?= $last_facture['numero_facture'] ?> (<?= $last_facture['total_ttc'] ?> DH)</p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= date('d/m/Y', strtotime($last_facture['date_creation'])) ?></span>
                                        <span class="badge bg-green-100 text-green-500 text-xs px-2 py-1 rounded-full ml-3">Facture</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernier bon payé -->
                            <?php if($last_bon): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-purple-500">
                                    <i class="fas fa-receipt text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernier bon de facture payé - #<?= $last_bon['paiement_id'] ?></p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= time_ago($last_bon['created_at']) ?></span>
                                        <span class="badge bg-purple-100 text-purple-500 text-xs px-2 py-1 rounded-full ml-3">Paiement</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernière réparation terminée -->
                            <?php if($last_repair): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-yellow-500">
                                    <i class="fas fa-wrench text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernier véhicule réparé - <?= $last_repair['marque'] ?> <?= $last_repair['modele'] ?></p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= date('d/m/Y', strtotime($last_repair['date_entree_repare'])) ?></span>
                                        <span class="badge bg-yellow-100 text-yellow-500 text-xs px-2 py-1 rounded-full ml-3">Réparation</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernière réservation confirmée -->
                            <?php if($last_reservation): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-indigo-500">
                                    <i class="fas fa-calendar-check text-xs"></i>
                                </div>
                                <div class="pl-6 pb-6">
                                    <p class="text-sm font-medium">Dernière réservation confirmée - #<?= $last_reservation['confirmed_id'] ?></p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= time_ago($last_reservation['created_at']) ?></span>
                                        <span class="badge bg-indigo-100 text-indigo-500 text-xs px-2 py-1 rounded-full ml-3">Réservation</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Dernière pièce ajoutée -->
                            <?php if($last_piece): ?>
                            <div class="activity-item">
                                <div class="activity-dot bg-pink-500">
                                    <i class="fas fa-cog text-xs"></i>
                                </div>
                                <div class="pl-6">
                                    <p class="text-sm font-medium">Dernière pièce ajoutée - <?= $last_piece['designation'] ?> (<?= $last_piece['reference'] ?>)</p>
                                    <div class="flex items-center mt-2">
                                        <span class="text-xs text-gray-500"><?= time_ago($last_piece['created_at']) ?></span>
                                        <span class="badge bg-pink-100 text-pink-500 text-xs px-2 py-1 rounded-full ml-3">Pièce</span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    
                    <!-- Prochains rendez-vous -->
                    <div class="bg-white rounded-xl shadow-sm p-5">
                        <div class="flex justify-between items-center mb-5">
                            <h3 class="font-medium text-lg text-gray-800">Prochains rendez-vous (48h)</h3>
                            <a href="Gestion_rendezvous_patron.php" class="text-sm text-red-500 font-medium flex items-center">
                                Voir planning complet <i class="fas fa-arrow-right ml-1 text-xs"></i>
                            </a>
                        </div>
                        
                        <div class="space-y-4">
                            <?php if(count($appointments) > 0): ?>
                                <?php foreach($appointments as $rdv): 
                                    $time_badge = get_time_badge($rdv['heures_restantes']);
                                ?>
                                    <div class="appointment-card bg-gray-50 rounded-lg p-4 border-l-4 <?= $time_badge[0] ?>">
                                        <div class="flex items-start">
                                            <div class="time-badge <?= $time_badge[0] ?> text-white text-center py-1 px-3 rounded-lg mr-4 min-w-[70px]">
                                                <p class="font-bold"><?= date('H:i', strtotime($rdv['heure_rdv'])) ?></p>
                                                <p class="text-xs"><?= date('d/m', strtotime($rdv['date_rdv'])) ?></p>
                                            </div>
                                            <div class="flex-1">
                                                <h4 class="font-medium text-gray-800"><?= htmlspecialchars($rdv['Prenom']) ?> <?= htmlspecialchars($rdv['Nome']) ?></h4>
                                                <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($rdv['marque']) ?> <?= htmlspecialchars($rdv['modele']) ?></p>
                                                <div class="flex flex-wrap gap-2 mt-2">
                                                    <span class="badge bg-green-100 text-green-500 text-xs px-2 py-1 rounded-full">
                                                        <i class="fas fa-clock mr-1"></i> <?= $rdv['heure_rdv'] ?>
                                                    </span>
                                                    <span class="badge <?= $time_badge[1] ?>-100 <?= $time_badge[1] ?> text-xs px-2 py-1 rounded-full">
                                                        <i class="fas fa-clock mr-1"></i> <?= $time_badge[2] ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4 text-gray-500">
                                    <i class="fas fa-calendar-times text-2xl mb-2"></i>
                                    <p>Aucun rendez-vous dans les 48 prochaines heures</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
            
        </div>
    </div>

    <!-- نافذة الترحيب المنبثقة الاحترافية -->
    <?php if ($show_welcome && isset($_SESSION['patron_data'])): ?>
    <div id="welcomePopup" class="fixed inset-0 flex items-center justify-center z-50 bg-black bg-opacity-50 transition-opacity duration-300">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-md transform transition-all duration-300 scale-95 opacity-0" id="popupContent">
            <!-- رأس النافذة -->
            <div class="bg-gradient-to-r from-red-600 to-red-500 p-4 rounded-t-xl flex justify-between items-center">
                <div class="flex items-center">
                    <i class="fas fa-user-shield text-white text-xl mr-3"></i>
                    <h3 class="text-white font-semibold text-lg">Connexion réussie</h3>
                </div>
                <button id="closeWelcome" class="text-white hover:text-gray-200 transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- محتوى النافذة -->
            <div class="p-6">
                <div class="flex items-start mb-4">
                    <div class="bg-red-100 p-3 rounded-full mr-4">
                        <i class="fas fa-user-circle text-red-600 text-3xl"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Bienvenue <?= htmlspecialchars($fetch_admin['Nome'] ?? 'Administrateur') ?> <?= htmlspecialchars($fetch_admin['Prenom']) ?>!</h2>
                        <p class="text-gray-500 mt-1"><?= date('d/m/Y \à H:i') ?></p>
                    </div>
                </div>
                
                <div class="space-y-3">
                    <div class="flex items-center">
                        <i class="fas fa-briefcase text-red-500 mr-3 w-5 text-center"></i>
                        <span class="text-gray-700">Rôle: <span class="font-medium"><?= htmlspecialchars($fetch_admin['role'] ?? 'Administrateur') ?></span></span>
                    </div>
                    <div class="flex items-center">
                        <i class="fas fa-shield-alt text-red-500 mr-3 w-5 text-center"></i>
                        <span class="text-gray-700">Accès: <span class="font-medium text-green-600">Complet</span></span>
                    </div>
                    <div class="flex items-center">
                        <i class="fas fa-clock text-red-500 mr-3 w-5 text-center"></i>
                        <span class="text-gray-700">Session valide jusqu'à <span class="font-medium"><?= date('H:i', strtotime('+1 hour')) ?></span></span>
                    </div>
                </div>
                
                <div class="mt-6 pt-4 border-t border-gray-100">
                    <p class="text-sm text-gray-600 flex items-center">
                        <i class="fas fa-lightbulb text-yellow-500 mr-2"></i>
                        Astuce: Utilisez le menu de gauche pour naviguer rapidement.
                    </p>
                </div>
            </div>
            
            <!-- قسم التذييل -->
            <div class="bg-gray-50 px-4 py-3 rounded-b-xl flex justify-between items-center">
                <span class="text-xs text-gray-500">
                    <i class="fas fa-lock mr-1"></i> Connexion sécurisée
                </span>
                <button class="text-sm bg-red-600 hover:bg-red-700 text-white px-4 py-1 rounded transition-colors">
                    <i class="fas fa-thumbs-up mr-1"></i> Compris
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>


    <!-- javaScript -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
        const popup = document.getElementById('welcomePopup');
        const popupContent = document.getElementById('popupContent');
        
        // عرض النافذة بتأثير
        setTimeout(() => {
            popupContent.classList.remove('scale-95', 'opacity-0');
            popupContent.classList.add('scale-100', 'opacity-100');
        }, 100);
        
        // إغلاق النافذة
        document.getElementById('closeWelcome').addEventListener('click', closePopup);
        
        // زر "Compris"
        const understandBtn = popupContent.querySelector('button');
        if(understandBtn) {
            understandBtn.addEventListener('click', closePopup);
        }
        
        // إغلاق تلقائي بعد 10 ثوان
        setTimeout(closePopup, 10000);
        
        function closePopup() {
            popupContent.classList.remove('scale-100', 'opacity-100');
            popupContent.classList.add('scale-95', 'opacity-0');
            
            setTimeout(() => {
                popup.classList.add('opacity-0');
                setTimeout(() => popup.remove(), 300);
            }, 200);
        }
    });
        function closePopup() {
        popupContent.classList.remove('scale-100', 'opacity-100');
        popupContent.classList.add('scale-95', 'opacity-0');
        
        setTimeout(() => {
            popup.classList.add('opacity-0');
            setTimeout(() => popup.remove(), 300);
        }, 200);
    }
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
        // ==========
       document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('repairsChart').getContext('2d');

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($semaines) ?>,
                datasets: [{
                    label: 'Véhicules réparés',
                    data: <?= json_encode($donnees) ?>,
                    backgroundColor: 'rgba(246, 59, 59, 0.7)',
                    borderColor: 'rgb(246, 59, 59)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nombre de véhicules'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Semaines'
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y + ' véhicules réparés';
                            }
                        }
                    },
                    legend: {
                        display: true,
                        position: 'top',
                        labels: {
                            boxWidth: 12
                        }
                    }
                }
            }
        });
    });
    document.addEventListener('DOMContentLoaded', function () {
        const chartConfig = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return context.dataset.label + ': ' + context.raw.toLocaleString('fr-FR') + ' DH';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function (value) {
                            return value.toLocaleString('fr-FR') + ' DH';
                        }
                    }
                }
            }
        };

        fetch('get_chart_data.php')
            .then(response => response.json())
            .then(data => {
                // 📈 Bénéfices Hebdomadaires
                const profitCtx = document.getElementById('weeklyProfitChart').getContext('2d');
                new Chart(profitCtx, {
                    type: 'line',
                    data: {
                        labels: data.profit.labels,
                        datasets: [{
                            label: 'Bénéfices (DH)',
                            data: data.profit.data,
                            backgroundColor: 'rgba(231, 76, 60, 0.2)',
                            borderColor: 'rgba(231, 76, 60, 1)',
                            borderWidth: 2,
                            tension: 0.3,
                            fill: true
                        }]
                    },
                    options: chartConfig
                });

                // 📊 Factures Impayées
                const unpaidCtx = document.getElementById('unpaidInvoicesChart').getContext('2d');
                new Chart(unpaidCtx, {
                    type: 'bar',
                    data: {
                        labels: data.unpaid.labels,
                        datasets: [{
                            label: 'Montant impayé (DH)',
                            data: data.unpaid.data,
                            backgroundColor: 'rgba(255, 159, 64, 0.2)',
                            borderColor: 'rgba(255, 159, 64, 1)',
                            borderWidth: 2,
                            tension: 0.3,
                            fill: true
                        }]
                    },
                    options: chartConfig
                });
            })
            .catch(error => {
                console.error('Erreur de chargement des données:', error);
            });
    });

</script>
    <script src="js/dashbord.js"></script>
    <script src="js/noti.js"></script>

</body>
</html> 