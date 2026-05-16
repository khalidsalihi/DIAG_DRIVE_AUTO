<?php
    include('Config.php');

    // بدء الجلسة بشكل آمن
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // التحقق من جلسة Patron
    if (!isset($_SESSION['patron_data'])) {
        header('Location: login.php');
        exit();
    }

    // معالجة طلب تسجيل الخروج
    if (isset($_GET['logout'])) {
        // تنظيف الجلسة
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

    // الحصول على بيانات المدير من الجلسة
    $patron_data = $_SESSION['patron_data'];
    $admin_id = $patron_data['admin_id'];

    // جلب بيانات المسؤول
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
    }

    // جلب بيانات الشعار
    $logo_data = null;
    $stmt = $conn->prepare("SELECT logo_data, logo_name, Nom_brand, taux_tva FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $settings = $result->fetch_assoc();
            $logo_data = $settings['logo_data'];
            $company_name = $settings['Nom_brand'];
            $tva_rate = $settings['taux_tva'];
        }
        $stmt->close();
    }

    // معالجة تحديث المعلومات الشخصية
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
        $nome = $conn->real_escape_string($_POST['nome']);
        $prenom = $conn->real_escape_string($_POST['prenom']);
        $email = $conn->real_escape_string($_POST['email']);
        $telephone = $conn->real_escape_string($_POST['telephone']);
        
        if (!empty($_POST['password'])) {
            $password = $conn->real_escape_string($_POST['password']); // حفظ كلمة المرور كنص عادي
            $query = $conn->prepare("UPDATE admin SET Nome=?, Prenom=?, Email=?, Passwords=?, Telephone=? WHERE admin_id=?");
            if ($query) {
                $query->bind_param("sssssi", $nome, $prenom, $email, $password, $telephone, $admin_id);
                $query->execute();
            }
        } else {
            $query = $conn->prepare("UPDATE admin SET Nome=?, Prenom=?, Email=?, Telephone=? WHERE admin_id=?");
            if ($query) {
                $query->bind_param("ssssi", $nome, $prenom, $email, $telephone, $admin_id);
                $query->execute();
            }
        }
        
        if ($query && $query->affected_rows > 0) {
            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Succès',
                'message' => 'Informations personnelles mises à jour avec succès',
                'icon' => '✓'
            ];
            // تحديث بيانات الجلسة
            $patron_data['Nome'] = $nome;
            $patron_data['Prenom'] = $prenom;
            $patron_data['Email'] = $email;
            $patron_data['Telephone'] = $telephone;
            $_SESSION['patron_data'] = $patron_data;
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Échec de la mise à jour des informations',
                'icon' => '✗'
            ];
        }
        header('Location: parameter_patron.php');
        exit();
    }

    // معالجة تحديث إعدادات TVA
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_tva'])) {
        $new_tva = (float)$_POST['tva_rate'];
        $query = $conn->prepare("UPDATE test SET taux_tva=?, date_modification=NOW() WHERE id=1");
        if ($query) {
            $query->bind_param("d", $new_tva);
            if ($query->execute()) {
                $_SESSION['notification'] = [
                    'type' => 'success',
                    'title' => 'Succès',
                    'message' => 'Taux de TVA mis à jour avec succès',
                    'icon' => '✓'
                ];
                $tva_rate = $new_tva;
            } else {
                $_SESSION['notification'] = [
                    'type' => 'error',
                    'title' => 'Erreur',
                    'message' => 'Échec de la mise à jour du taux de TVA',
                    'icon' => '✗'
                ];
            }
        }
        header('Location: parameter_patron.php');
        exit();
    }

    // معالجة تحديث إعدادات الشركة
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_company'])) {
        $company_name = $conn->real_escape_string($_POST['company_name']);
        
        // معالجة تحميل الصورة
        $logo_data = null;
        $logo_name = null;
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
            $logo_name = $conn->real_escape_string($_FILES['company_logo']['name']);
            $logo_data = file_get_contents($_FILES['company_logo']['tmp_name']);
        }
        
        if ($logo_data) {
            $query = $conn->prepare("UPDATE test SET Nom_brand=?, logo_name=?, logo_data=? WHERE id=1");
            if ($query) {
                $query->bind_param("sss", $company_name, $logo_name, $logo_data);
            }
        } else {
            $query = $conn->prepare("UPDATE test SET Nom_brand=? WHERE id=1");
            if ($query) {
                $query->bind_param("s", $company_name);
            }
        }
        
        if ($query && $query->execute()) {
            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Succès',
                'message' => 'Paramètres de l\'entreprise mis à jour avec succès',
                'icon' => '✓'
            ];
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Échec de la mise à jour des paramètres',
                'icon' => '✗'
            ];
        }
        header('Location: parameter_patron.php');
        exit();
    }
    // Traitement de la suppression d'un utilisateur
       if (isset($_GET['delete'])) {
            $delete_id = (int)$_GET['delete'];
            $delete_query = $conn->prepare("DELETE FROM admin WHERE admin_id = ?");
            if ($delete_query) {
                $delete_query->bind_param("i", $delete_id);
                $delete_query->execute();
                $delete_query->close();
            
            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Succès',
                'message' => 'Utilisateur supprimé avec succès',
                'icon' => '✓'
            ];
            header('Location: parameter_patron.php');
            exit();
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Échec de la suppression de l\'utilisateur',
                'icon' => '✗'
            ];
            header('Location: parameter_patron.php');
            exit();
        }
    }
    // جلب قائمة المستخدمين
    $users = [];
    $query = $conn->query("SELECT admin_id, Nome, Prenom, role, Email, Telephone FROM admin");
    if ($query) {
        $users = $query->fetch_all(MYSQLI_ASSOC);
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
    <title>Paramètres - Garage Expert</title>
    <meta name="theme-color" content="hsla(251, 25.60%, 16.90%, 0.20)">
    <link rel="stylesheet" href="css/style_dashbord_patron.css">
    <script src="js/dashbord.js"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="js/dashbord.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar-item {
            transition: all 0.3s ease;
        }
        .sidebar-item:hover {
            background-color: rgba(231, 76, 60, 0.1);
            color: #e74c3c;
        }
        .sidebar-item:hover i {
            color: #e74c3c;
        }
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            width: 350px;
            z-index: 1000;
            animation: fadeIn 0.5s;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateX(100px); }
            to { opacity: 1; transform: translateX(0); }
        }
        /* .notification.success {
            background-color: #f0fff4;
            border-left: 4px solid #48bb78;
        }
        .notification.error {
            background-color: #fff5f5;
            border-left: 4px solid #f56565;
        } */
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <!-- Mobile Overlay -->
        <div class="overlay hidden fixed inset-0 bg-black bg-opacity-50 z-40" id="overlay"></div>
        
        <!-- Sidebar -->
        <aside class="sidebar w-72 text-white flex flex-col fixed h-full z-50 bg-gray-800" id="sidebar">
            <!-- Logo Section -->
            <div class="p-6 flex items-center justify-between bg-gray-900">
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
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" 
                             class="w-12 h-12 rounded-full border-2 border-red-500 object-cover">
                    <?php else: ?>
                        <img src="images/admin.jpg" alt="Admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php endif; ?>
                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 rounded-full border-2 border-gray-800"></span>
                </div>
                <div class="ml-4">
                    <p class="font-medium"><?= htmlspecialchars($fetch_admin['Prenom'] ?? '') ?> <?= htmlspecialchars($fetch_admin['Nome'] ?? '') ?></p>
                    <p class="text-xs text-gray-400"><?= htmlspecialchars($fetch_admin['role'] ?? '') ?></p>
                </div>
            </div>
            
            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto py-4 px-2">
                <ul class="space-y-1">
                    <!-- Dashboard -->
                    <li>
                        <a href="Dashbord_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
                        <a href="parameter_patron.php" class="sidebar-item active flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
            
            <div class="p-4 border-t border-gray-700 text-center text-xs text-gray-400">
                <p>© <?= date('Y') ?> AutoExpert</p>
                <p class="mt-1">v1.0.0</p>
            </div>
        </aside>
        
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
                    <h1 class="text-xl font-bold text-gray-800">Configuration</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Configuration</span>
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
            <main class="flex-1 overflow-y-auto p-6 bg-gray-50">
                <?php if(isset($_SESSION['notification'])): ?>
                <div class="notification <?= $_SESSION['notification']['type'] ?> mb-6 p-4 rounded-lg shadow-md">
                    <div class="flex items-start">
                        <div class="flex-shrink-0">
                            <span class="text-lg"><?= $_SESSION['notification']['icon'] ?></span>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium"><?= $_SESSION['notification']['title'] ?></h3>
                            <div class="mt-1 text-sm"><?= $_SESSION['notification']['message'] ?></div>
                        </div>
                        <button onclick="this.parentElement.parentElement.remove()" class="ml-auto text-gray-500 hover:text-gray-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <?php unset($_SESSION['notification']); endif; ?>
                <div class="mb-8">
                    <h1 class="text-3xl font-bold text-gray-800 border-b-2 border-red-600 pb-2">
                        <i class="fas fa-cog text-red-600 mr-2"></i>
                        Paramètres Avancés
                    </h1>
                    <p class="text-gray-600 mt-2">Gestion complète de votre entreprise</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Informations Personnelles -->
                    <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-red-600">
                        <h2 class="text-xl font-semibold text-gray-800 mb-4">
                            <i class="fas fa-user-cog text-red-600 mr-2"></i>
                            Informations Personnelles
                        </h2>
                        <form method="POST" action="" class="space-y-4">
                            <input type="hidden" name="update_profile" value="1">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-gray-700 mb-1">Nom</label>
                                    <input type="text" name="nome" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                        value="<?= htmlspecialchars($fetch_admin['Nome'] ?? '') ?>" required>
                                </div>
                                <div>
                                    <label class="block text-gray-700 mb-1">Prénom</label>
                                    <input type="text" name="prenom" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                        value="<?= htmlspecialchars($fetch_admin['Prenom'] ?? '') ?>" required>
                                </div>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-1">Email</label>
                                <input type="email" name="email" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                    value="<?= htmlspecialchars($fetch_admin['Email'] ?? '') ?>" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-1">Téléphone</label>
                                <input type="text" name="telephone" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                    value="<?= htmlspecialchars($fetch_admin['Telephone'] ?? '') ?>">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-1">Mot de passe (laisser vide pour ne pas changer)</label>
                                <div class="relative">
                                    <input type="password" name="password" id="passwordField" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" placeholder="••••••••">
                                    <button type="button" class="absolute right-3 top-2 text-gray-500 hover:text-red-600" onclick="togglePassword('passwordField')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg transition duration-200">
                                <i class="fas fa-save mr-2"></i> Enregistrer
                            </button>
                        </form>
                    </div>

                    <!-- Paramètres TVA -->
                    <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-red-600">
                        <h2 class="text-xl font-semibold text-gray-800 mb-4">
                            <i class="fas fa-percent text-red-600 mr-2"></i>
                            Paramètres TVA
                        </h2>
                        <form method="POST" action="" class="space-y-4">
                            <input type="hidden" name="update_tva" value="1">
                            <div>
                                <label class="block text-gray-700 mb-1">Taux de TVA actuel</label>
                                <div class="flex items-center">
                                    <input type="number" name="tva_rate" step="0.01" class="w-24 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                        value="<?= htmlspecialchars($tva_rate) ?>" required>
                                    <span class="ml-2 text-gray-700">%</span>
                                </div>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-1">Historique des modifications</label>
                                <div class="bg-gray-100 p-3 rounded-lg max-h-32 overflow-y-auto">
                                    <?php
                                    $history_query = $conn->query("SELECT taux_tva, date_modification FROM test WHERE id=1");
                                    if ($history_query && $history_query->num_rows > 0) {
                                        $history = $history_query->fetch_assoc();
                                        echo '<div class="text-sm text-gray-600 py-1">';
                                        echo '<span class="font-medium">'.date('d/m/Y H:i', strtotime($history['date_modification'])).':</span> ';
                                        echo 'TVA actuelle: '.$history['taux_tva'].'%';
                                        echo '</div>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg transition duration-200">
                                <i class="fas fa-sync-alt mr-2"></i> Mettre à jour
                            </button>
                        </form>
                    </div>

                    <!-- Gestion des Utilisateurs -->
                    <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-red-600">
                        <h2 class="text-xl font-semibold text-gray-800 mb-4">
                            <i class="fas fa-users-cog text-red-600 mr-2"></i>
                            Gestion des Utilisateurs
                        </h2>
                        <div class="space-y-4">
                            <button onclick="openUserModal()" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg transition duration-200">
                                <i class="fas fa-user-plus mr-2"></i> Ajouter un utilisateur
                            </button>
                            <div class="overflow-x-auto">
                                <table class="min-w-full bg-white">
                                    <thead class="bg-gray-100">
                                        <tr>
                                            <th class="py-2 px-4 border-b border-gray-200 text-left text-gray-700">Nom</th>
                                            <th class="py-2 px-4 border-b border-gray-200 text-left text-gray-700">Rôle</th>
                                            <th class="py-2 px-4 border-b border-gray-200 text-left text-gray-700">Email</th>
                                            <th class="py-2 px-4 border-b border-gray-200 text-left text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td class="py-2 px-4 border-b border-gray-200"><?= htmlspecialchars($user['Nome'].' '.$user['Prenom']) ?></td>
                                            <td class="py-2 px-4 border-b border-gray-200"><?= htmlspecialchars($user['role']) ?></td>
                                            <td class="py-2 px-4 border-b border-gray-200"><?= htmlspecialchars($user['Email']) ?></td>
                                            <td class="py-2 px-4 border-b border-gray-200">
                                                <button onclick="editUser(<?= $user['admin_id'] ?>)" class="text-gray-500 hover:text-red-600 mr-2">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($user['admin_id'] != $admin_id): ?>
                                                <a href="parameter_patron.php?delete=<?= $user['admin_id'] ?>" class="text-gray-500 hover:text-red-600">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Paramètres de l'Entreprise -->
                    <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-red-600">
                        <h2 class="text-xl font-semibold text-gray-800 mb-4">
                            <i class="fas fa-building text-red-600 mr-2"></i>
                            Paramètres de l'Entreprise
                        </h2>
                        <form method="POST" action="" enctype="multipart/form-data" class="space-y-4">
                            <input type="hidden" name="update_company" value="1">
                            <div>
                                <label class="block text-gray-700 mb-1">Nom de l'entreprise</label>
                                <input type="text" name="company_name" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent" 
                                    value="<?= htmlspecialchars($company_name) ?>" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-1">Logo</label>
                                <div class="flex items-center space-x-4">
                                    <div class="w-16 h-16 bg-gray-200 rounded-lg flex items-center justify-center overflow-hidden">
                                        <?php if (!empty($settings['logo_data'])): ?>
                                            <img src="data:image/*;base64,<?= base64_encode($settings['logo_data']) ?>" alt="Logo" class="w-full h-full object-contain">
                                        <?php else: ?>
                                            <i class="fas fa-camera text-gray-400 text-xl"></i>
                                        <?php endif; ?>
                                    </div>
                                    <input type="file" name="company_logo" accept="image/*" class="hidden" id="logoUpload">
                                    <button type="button" onclick="document.getElementById('logoUpload').click()" class="bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-2 rounded-lg transition duration-200">
                                        <i class="fas fa-upload mr-2"></i> Changer
                                    </button>
                                </div>
                            </div>
                            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg transition duration-200">
                                <i class="fas fa-save mr-2"></i> Enregistrer
                            </button>
                        </form>
                    </div>
                </div>

               <!-- Actions Critiques -->
                <div class="mt-8 bg-white rounded-lg shadow-md p-6 border-l-4 border-red-600">
                    <h2 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-exclamation-triangle text-red-600 mr-2"></i>
                        Actions Critiques
                    </h2>
                    <div class="space-y-3">
                        <form action="actions.php" method="post">
                            <input type="hidden" name="action" value="backup">
                            <button type="submit" class="flex items-center text-red-600 hover:text-red-800 w-full text-left">
                                <i class="fas fa-database mr-2"></i> Sauvegarder la base de données
                            </button>
                        </form>
                        
                        <form action="actions.php" method="post">
                            <input type="hidden" name="action" value="export">
                            <button type="submit" class="flex items-center text-red-600 hover:text-red-800 w-full text-left">
                                <i class="fas fa-file-export mr-2"></i> Exporter toutes les données
                            </button>
                        </form>
                        
                        <form action="actions.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir restaurer les paramètres par défaut? Cette action est irréversible.');">
                            <input type="hidden" name="action" value="restore">
                            <button type="submit" class="flex items-center text-red-600 hover:text-red-800 w-full text-left">
                                <i class="fas fa-trash-restore mr-2"></i> Restaurer les paramètres par défaut
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Zone d'affichage des résultats -->
                <div id="result" class="mt-4 p-4 bg-white rounded-lg shadow-md">
                    <?php if(isset($_GET['message'])): ?>
                        <div class="p-3 mb-4 rounded <?= strpos($_GET['message'], 'échec') !== false ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                            <?= htmlspecialchars($_GET['message']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            </main>
        </div>
    </div>

    <!-- User Modal -->
    <div id="userModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 w-full max-w-md">
            <h3 class="text-xl font-semibold text-gray-800 mb-4" id="modalTitle">Ajouter un utilisateur</h3>
            <form id="userForm" method="POST" action="save_user.php">
                <input type="hidden" id="userId" name="user_id" value="">
                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 mb-1">Nom</label>
                        <input type="text" name="nome" id="userNome" class="w-full px-4 py-2 border border-gray-300 rounded-lg" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-1">Prénom</label>
                        <input type="text" name="prenom" id="userPrenom" class="w-full px-4 py-2 border border-gray-300 rounded-lg" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-1">Email</label>
                        <input type="email" name="email" id="userEmail" class="w-full px-4 py-2 border border-gray-300 rounded-lg" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-1">Rôle</label>
                        <select name="role" id="userRole" class="w-full px-4 py-2 border border-gray-300 rounded-lg" required>
                            <option value="Admin">Admin</option>
                            <option value="Patron">Patron</option>
                            <option value="Gestionnaire">Gestionnaire</option>
                            <option value="Technicien">Technicien</option>
                            <option value="Receptionniste">Réceptionniste</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-1">Téléphone</label>
                        <input type="text" name="telephone" id="userTelephone" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-1">Mot de passe</label>
                        <div class="relative">
                            <input type="password" name="password" id="userPassword" class="w-full px-4 py-2 border border-gray-300 rounded-lg" required>
                            <button type="button" class="absolute right-3 top-2 text-gray-500 hover:text-red-600" onclick="togglePassword('userPassword')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="flex justify-end space-x-3 pt-2">
                        <button type="button" onclick="closeUserModal()" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-100">
                            Annuler
                        </button>
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg">
                            Enregistrer
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 w-full max-w-md">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">Confirmer la suppression</h3>
            <p class="text-gray-600 mb-6">Êtes-vous sûr de vouloir supprimer cet utilisateur ? Cette action est irréversible.</p>
            <div class="flex justify-end space-x-3">
                <button onclick="closeDeleteModal()" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-100">
                    Annuler
                </button>
                <button onclick="deleteUser()" class="bg-red-600 hover:bg-red-700 text-white px-6 py-2 rounded-lg">
                    Supprimer
                </button>
            </div>
        </div>
    </div>
    <!-- وعاء الإشعار مثل الذي يستخدمه PHP -->
    <div id="notification" class="notification hidden">
        <span class="notification-icon" id="notif-icon"></span>
        <div class="notification-content">
            <div class="notification-title" id="notif-title">
                <span class="notification-close" onclick="hideNotification()">×</span>
            </div>
            <div class="notification-message" id="notif-message"></div>
            <div class="notification-timer">
                <div class="notification-progress"></div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // عرض الإشعار
        function showNotificationJS(type, title, message, icon) {
            const notif = document.createElement('div');
            notif.className = `notification ${type} mb-6 p-4 rounded-lg shadow-md fixed top-4 right-4 z-50 bg-white border`;
            notif.innerHTML = `
                <div class="flex items-start">
                    <div class="flex-shrink-0 mr-3 text-xl">${icon || ''}</div>
                    <div>
                        <h3 class="text-sm font-bold">${title}</h3>
                        <div class="mt-1 text-sm">${message}</div>
                    </div>
                    <button onclick="this.parentElement.parentElement.remove()" class="ml-auto text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            document.body.appendChild(notif);
            setTimeout(() => notif.remove(), 5000);
        }
        // إخفاء الإشعار بعد 5 ثواني تلقائياً
        const notification = document.querySelector('.notification');
        if (notification) {
            let timer = setTimeout(() => {
                notification.style.animation = 'fadeOut 0.5s forwards';
                setTimeout(() => notification.remove(), 500);
            }, 5000);

            // إغلاق عند النقر خارج الإشعار
            document.addEventListener('click', (e) => {
                if (notification && !notification.contains(e.target)) {
                    notification.style.animation = 'fadeOut 0.5s forwards';
                    setTimeout(() => notification.remove(), 500);
                    clearTimeout(timer);
                }
            });
        }

        // Toggle password visibility
        function togglePassword(fieldId) {
            const passwordField = document.getElementById(fieldId);
            const icon = passwordField.nextElementSibling.querySelector('i');
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                passwordField.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        // User Modal Functions
        let currentUserId = null;

        function openUserModal(userId = null) {
            const modal = document.getElementById('userModal');
            const title = document.getElementById('modalTitle');
            const form = document.getElementById('userForm');
            
            if (userId) {
                // Edit mode - جلب بيانات المستخدم عبر AJAX
                fetch(`get_user.php?id=${userId}`)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        return response.json();
                    })
                    .then(user => {
                        if (user.error) {
                            throw new Error(user.error);
                        }
                        title.textContent = 'Modifier l\'utilisateur';
                        currentUserId = userId;
                        document.getElementById('userId').value = userId;
                        document.getElementById('userNome').value = user.Nome;
                        document.getElementById('userPrenom').value = user.Prenom;
                        document.getElementById('userEmail').value = user.Email;
                        document.getElementById('userRole').value = user.role;
                        document.getElementById('userTelephone').value = user.Telephone;
                        document.getElementById('userPassword').required = false;
                        document.getElementById('userPassword').placeholder = "Laisser vide pour ne pas changer";
                        
                        modal.classList.remove('hidden');
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Erreur lors du chargement des données utilisateur: ' + error.message);
                    });
            } else {
                // Add mode
                title.textContent = 'Ajouter un utilisateur';
                currentUserId = null;
                form.reset();
                document.getElementById('userId').value = '';
                document.getElementById('userPassword').required = true;
                document.getElementById('userPassword').placeholder = "";
                
                modal.classList.remove('hidden');
            }
        }

        function closeUserModal() {
            document.getElementById('userModal').classList.add('hidden');
        }

        // Edit user function
        function editUser(userId) {
            openUserModal(userId);
        }

        // Handle form submission for user form
        document.getElementById('userForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            const action = this.getAttribute('action');

            fetch(action, {
                method: 'POST',
                body: formData
            })
            .then(async response => {
                const text = await response.text();
                try {
                    const data = JSON.parse(text);
                    showNotificationJS(data.type, data.title, data.message, data.icon);

                    if (data.success) {
                        setTimeout(() => location.reload(), 1500);
                    }
                } catch (err) {
                    console.error('Erreur de parsing JSON:', err);
                    console.error('Réponse brute:', text);
                    showNotificationJS('error', 'Erreur inconnue', 'Une erreur inattendue s\'est produite', '✗');
                }
            })
            .catch(error => {
                console.error('Erreur dans le fetch:', error);
                showNotificationJS('error', 'Erreur réseau', 'Impossible de communiquer avec le serveur', '✗');
            });
        });
        
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle sidebar on mobile
            const toggleSidebar = document.getElementById('toggleSidebar');
            const closeSidebar = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            
            if (toggleSidebar && closeSidebar && sidebar && overlay) {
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
            }
            
            // Toggle user dropdown
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            
            if (userMenuButton && userMenu) {
                userMenuButton.addEventListener('click', function() {
                    userMenu.classList.toggle('hidden');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!userMenuButton.contains(e.target)) {
                        userMenu.classList.add('hidden');
                    }
                });
            }
            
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