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

    // جلب بيانات المسؤول من قاعدة البيانات
    $admin = null;
    $select_admin = $conn->prepare("SELECT * FROM `admin` WHERE admin_id = ?");
    if ($select_admin) {
        $select_admin->bind_param("i", $admin_id);
        $select_admin->execute();
        $result = $select_admin->get_result();
        
        if ($result->num_rows > 0) {
            $admin = $result->fetch_assoc();
        }
        $select_admin->close();
    }

    // جلب بيانات الشعار
    $logo_data = null;
    $stmt = $conn->prepare("SELECT logo_data FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $logo_data = $result->fetch_assoc();
        }
        $stmt->close();
    }

    // افتراض أن $admin_id معرف مسبقًا، من الجلسة أو سياق آخر
    $admin_id = $_SESSION['patron_data']['admin_id'] ?? null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nome      = htmlspecialchars($_POST['nome'] ?? '');
        $prenom    = htmlspecialchars($_POST['prenom'] ?? '');
        $email     = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
        $telephone = htmlspecialchars($_POST['telephone'] ?? '');

        // التحقق من حقول الصورة
        $imageData = null;
        $imageName = null;
        if (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file($_FILES['photo']['tmp_name'])) {
            $imageData = file_get_contents($_FILES['photo']['tmp_name']);
            $imageName = $_FILES['photo']['name'];
        }

        // التحقق من صحة البيانات
        if (empty($nome) || empty($prenom) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['notification'] = [
                'type'    => 'error',
                'title'   => 'Erreur',
                'message' => 'Veuillez remplir tous les champs correctement',
                'icon'    => '❌'
            ];
        } else {
            // بناء الاستعلام حسب وجود الصورة
            if ($imageData !== null) {
                $sql = "UPDATE admin SET Nome = ?, Prenom = ?, Email = ?, Telephone = ?, image_data = ?, image_name = ? WHERE admin_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssssssi", $nome, $prenom, $email, $telephone, $imageData, $imageName, $admin_id);
            } else {
                $sql = "UPDATE admin SET Nome = ?, Prenom = ?, Email = ?, Telephone = ? WHERE admin_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssssi", $nome, $prenom, $email, $telephone, $admin_id);
            }

            if (!$stmt) {
                // خطأ في التحضير
                $_SESSION['notification'] = [
                    'type'    => 'error',
                    'title'   => 'Erreur',
                    'message' => 'Erreur de préparation de requête: ' . $conn->error,
                    'icon'    => '❌'
                ];
            } elseif ($stmt->execute()) {
                $_SESSION['notification'] = [
                    'type'    => 'success',
                    'title'   => 'Succès',
                    'message' => 'Profil mis à jour avec succès',
                    'icon'    => '✓'
                ];
                // تحديث بيانات الجلسة
                $_SESSION['patron_data']['Nome']   = $nome;
                $_SESSION['patron_data']['Prenom'] = $prenom;
            } elseif ($conn->errno === 1062) {
                $_SESSION['notification'] = [
                    'type'    => 'error',
                    'title'   => 'Erreur',
                    'message' => "L'email ou le téléphone existe déjà.",
                    'icon'    => '❌'
                ];
            } else {
                $_SESSION['notification'] = [
                    'type'    => 'error',
                    'title'   => 'Erreur',
                    'message' => 'Erreur lors de la mise à jour: ' . $conn->error,
                    'icon'    => '❌'
                ];
            }
            $stmt->close();
            header('Location: profile_patron.php');
            exit();
        }
    }
    // التحقق من وجود بيانات المسؤول    
    $year = date('Y');

    // استعلامات الإصلاحات
    $repairs_stats = [
        'completed' => 0,
        'in_progress' => 0,
        'cancelled' => 0,
    ];

    // الإصلاحات المكتملة للسنة
    $sql_completed = "SELECT COUNT(*) as count FROM reparation WHERE situation = 'réparation_terminée' AND YEAR(created_at) = $year";
    $result_completed = $conn->query($sql_completed);
    $repairs_stats['completed'] = (int)($result_completed->fetch_assoc()['count'] ?? 0);

    // الإصلاحات قيد التنفيذ للسنة
    $sql_progress = "SELECT COUNT(*) as count FROM voiture WHERE difo = 'difo' AND YEAR(created_at) = $year";
    $result_progress = $conn->query($sql_progress);
    $repairs_stats['in_progress'] = (int)($result_progress->fetch_assoc()['count'] ?? 0);

    // الإصلاحات الملغاة للسنة
    $sql_cancelled = "SELECT COUNT(*) as count FROM reparation_annulee WHERE situation = 'annulée' AND YEAR(date_annulation) = $year";
    $result_cancelled = $conn->query($sql_cancelled);
    $repairs_stats['cancelled'] = (int)($result_cancelled->fetch_assoc()['count'] ?? 0);

    // حساب المجموع الكلي
    $total_reparations = $repairs_stats['completed'] + $repairs_stats['in_progress'] + $repairs_stats['cancelled'];

    // حساب النسب المئوية - النسخة المصححة
    $pourcentage_completed = $total_reparations > 0 ? round(($repairs_stats['completed'] / $total_reparations * 100), 1) : 0;
    $pourcentage_in_progress = $total_reparations > 0 ? round(($repairs_stats['in_progress'] / $total_reparations * 100), 1) : 0;
    $pourcentage_cancelled = $total_reparations > 0 ? round(($repairs_stats['cancelled'] / $total_reparations * 100), 1) : 0;

    // العملاء
    $sql_new_clients = "SELECT COUNT(*) as total_new FROM client WHERE YEAR(created_at) = $year";
    $total_new = $conn->query($sql_new_clients)->fetch_assoc()['total_new'] ?? 0;

    $sql_returning_clients = "SELECT COUNT(DISTINCT client_id) as total_returning FROM reparation WHERE client_id IN (
        SELECT client_id FROM reparation GROUP BY client_id HAVING COUNT(*) > 1
    ) AND YEAR(created_at) = $year";
    $total_returning = $conn->query($sql_returning_clients)->fetch_assoc()['total_returning'] ?? 0;

    $total_clients = $total_new + $total_returning;
    $pourcentage_new = $total_clients > 0 ? round(($total_new / $total_clients) * 100, 1) : 0;
    $pourcentage_returning = $total_clients > 0 ? round(($total_returning / $total_clients) * 100, 1) : 0;

    // قطع الغيار
    $sql_pieces = "SELECT 
        SUM(quantite_stock) as total_pieces,
        SUM(CASE WHEN quantite_stock <= 0 THEN 1 ELSE 0 END) as count_epuisees,
        SUM(prix_vente * quantite_stock) as valeur_total
        FROM piece";
    $pieces_stats = $conn->query($sql_pieces)->fetch_assoc();

    $total_pieces = $pieces_stats['total_pieces'] ?? 0;
    $count_epuisees = $pieces_stats['count_epuisees'] ?? 0;
    $valeur_total = $pieces_stats['valeur_total'] ?? 0;
    $pourcentage_epuisees = $total_pieces > 0 ? round(($count_epuisees / $total_pieces) * 100, 1) : 0;

    // المواعيد
    $sql_rdv = "SELECT 
        (SELECT COUNT(*) FROM rendezvous WHERE YEAR(created_at) = $year) as total,
        (SELECT COUNT(*) FROM confirmed_rendezvous WHERE YEAR(created_at) = $year) as confirmed,
        (SELECT COUNT(*) FROM annulation_rendezvous WHERE YEAR(created_at) = $year) as cancelled";
    $rendezvous_stats = $conn->query($sql_rdv)->fetch_assoc();

    $total_rendezvous = $rendezvous_stats['total'] ?? 0;
    $confirmed = $rendezvous_stats['confirmed'] ?? 0;
    $cancelled = $rendezvous_stats['cancelled'] ?? 0;

    $taux_confirmation = $total_rendezvous > 0 ? round(($confirmed / $total_rendezvous) * 100, 1) : 0;
    $taux_annulation = $total_rendezvous > 0 ? round(($cancelled / $total_rendezvous) * 100, 1) : 0;

    // الأرباح
    $sql_profit = "SELECT 
        SUM(CASE WHEN f.statut_paiement = 'payé' THEN (fd.prix_unitaire - p.prix_achat) * fd.quantite ELSE 0 END) as total_profit,
        SUM(CASE WHEN f.statut_paiement != 'payé' THEN (fd.prix_unitaire - p.prix_achat) * fd.quantite ELSE 0 END) as pending_profit,
        SUM(fd.quantite) as pieces_sold
        FROM facture_details fd
        JOIN piece p ON fd.item_id = p.piece_id
        JOIN facture f ON fd.facture_id = f.facture_id
        WHERE fd.item_type = 'piece' AND YEAR(f.date_creation) = $year";
    $profit_stats = $conn->query($sql_profit)->fetch_assoc();

    $total_profit = (float)($profit_stats['total_profit'] ?? 0);
    $pending_profit = (float)($profit_stats['pending_profit'] ?? 0);
    $total_pieces_sold = (int)($profit_stats['pieces_sold'] ?? 0);

    function formatMontant($montant) {
        if ($montant === null) return '0,00 DH';
        return number_format($montant, 2, ',', ' ') . ' DH';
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
    <link rel="stylesheet" href="css/bootstrap.css">
    <link rel="stylesheet" href="css/style_dashbord_patron.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        .profile {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .profile-header {
            background: linear-gradient(135deg, #e11d48 0%, #991b1b 100%);
        }
        .prose ul {
            margin-top: 0.5rem;
            margin-bottom: 0.5rem;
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
                    <?php if(!empty($admin['image_data'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php else: ?>
                        <img decoding="async" src="images/admin.jpg"  alt="images admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php endif; ?>
                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 rounded-full border-2 border-gray-800"></span>
                </div>
                <div class="ml-4">
                    <p class="font-medium"><?php echo isset($admin['Prenom']) ? $admin['Prenom'] : 'Guest'; ?> <?php echo isset($admin['Nome']) ? $admin['Nome'] : 'Guest'; ?></p>
                    <p class="text-xs text-gray-400"><?php echo isset($admin['role']) ? $admin['role'] : 'Guest'; ?></p>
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
                    <h1 class="text-xl font-bold text-gray-800">Profile patron</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Profile patron</span>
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
                                <span style="font-weight: 700;" class="hidden md:inline-block mr-2 font-medium"><?php echo isset($admin['Prenom']) ? $admin['Prenom'] : 'Guest'; ?> <?php echo isset($admin['Nome']) ? $admin['Nome'] : 'Guest'; ?></span>
                                <span style="color:rgba(109, 109, 109, 0.99);font-weight: 500;" class="profile-role"><?php echo isset($admin['role']) ? $admin['role'] : 'Guest'; ?></span>
                            </div>
                                <?php if(!empty($admin['image_data'])): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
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
            <!-- parter de profile -->
            <main class="flex-1 overflow-y-auto p-6">
                <form method="post" enctype="multipart/form-data" style="height:240px;display:flex;flex-direction:column;justify-content:space-between;">
                    <div class="container">
                        <div class="main-body">
                            <div class="row gutters-sm">
                                <div class="col-md-4 mb-3">
                                    <div class="card">
                                        <div class="card-body">
                                        <div class="d-flex flex-column align-items-center text-center">
                                            <?php if (!empty($admin['image_data'])): ?>
                                                <img style="border:3px solid red;border-radius:50%;width:150px;height:150px;" src="data:image/jpeg;base64,<?= base64_encode($admin['image_data']) ?>" alt="Admin">
                                            <?php else: ?>
                                                <div style="border:3px solid red;border-radius:50%;width:150px;height:150px;background-color:red;color:white;display:flex;align-items:center;justify-content:center;font-size:48px;">
                                                <?= mb_substr(htmlspecialchars($admin['Prenom'] ?? ''), 0, 1, 'UTF-8') . mb_substr(htmlspecialchars($admin['Nome'] ?? ''), 0, 1, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                            <div class="mt-3">
                                                <h4><?= htmlspecialchars($admin['Nome'] ?? '') ?> <?= htmlspecialchars($admin['Prenom'] ?? '') ?></h4>
                                                <p class="text-secondary mb-1">Patron de l'entreprise</p>
                                                <input type="file" name="photo" class="btn btn-outline-danger btn-sm" accept="image/*">
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-8">
                                    <div class="card mb-3" style="height:270px;">
                                        <div class="card-body" style="height:270px;display:flex;flex-direction:column;justify-content:space-between;">
                                                <div class="row">
                                                    <div class="col-sm-3">
                                                        <h6 class="mb-0">Nom</h6>
                                                    </div>
                                                    <div class="col-sm-9 text-secondary">
                                                        <input type="text" name="nome" class="form-control" value="<?= htmlspecialchars($admin['Nome'] ?? '') ?>">
                                                    </div>
                                                </div>
                                                <hr>
                                                <div class="row">
                                                    <div class="col-sm-3">
                                                        <h6 class="mb-0">Prénom</h6>
                                                    </div>
                                                    <div class="col-sm-9 text-secondary">
                                                        <input type="text" name="prenom" class="form-control" value="<?= htmlspecialchars($admin['Prenom'] ?? '') ?>">
                                                    </div>
                                                </div>
                                                <hr>
                                                <div class="row">
                                                    <div class="col-sm-3">
                                                        <h6 class="mb-0">Email</h6>
                                                    </div>
                                                    <div class="col-sm-9 text-secondary">
                                                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($admin['Email'] ?? '') ?>">
                                                    </div>
                                                </div>
                                                <hr>
                                                <div class="row">
                                                    <div class="col-sm-3">
                                                        <h6 class="mb-0">Téléphone</h6>
                                                    </div>
                                                    <div class="col-sm-9 text-secondary">
                                                        <input type="text" name="telephone" class="form-control" value="<?= htmlspecialchars($admin['Telephone'] ?? '') ?>">
                                                    </div>
                                                </div>
                                                <hr>
                                                <div class="row">
                                                    <div class="col-sm-12">
                                                        <button type="submit" class="btn btn-danger">Enregistrer les modifications</button>
                                                    </div>
                                                </div>
                                        </div>
                                    </div>
                            </div>
                        </div>
                        <div class="row gutters-sm">
                            <div class="card shadow rounded-4 mb-4">
                                <div class="card-body">
                                    <h4 class="mb-4 text-danger"><i class="fas fa-chart-bar me-2"></i>Statistiques de l'année <?= htmlspecialchars($year) ?></h4>

                                    <!-- Réparations -->
                                    <h6>Réparations</h6>
                                    <p>Total: <strong><?= $total_reparations ?></strong></p>

                                    <div>Terminées (<?= $repairs_stats['completed'] ?> - <?= $pourcentage_completed ?>%)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-success" role="progressbar" 
                                            style="width: <?= $pourcentage_completed ?>%; min-width: 30px;" 
                                            aria-valuenow="<?= $pourcentage_completed ?>" 
                                            aria-valuemin="0" 
                                            aria-valuemax="100">
                                            <?= $pourcentage_completed ?>%
                                        </div>
                                    </div>

                                    <div>En cours (<?= $repairs_stats['in_progress'] ?> - <?= $pourcentage_in_progress ?>%)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-warning" role="progressbar" 
                                            style="width: <?= $pourcentage_in_progress ?>%; min-width: 30px;" 
                                            aria-valuenow="<?= $pourcentage_in_progress ?>" 
                                            aria-valuemin="0" 
                                            aria-valuemax="100">
                                            <?= $pourcentage_in_progress ?>%
                                        </div>
                                    </div>

                                    <div>Annulées (<?= $repairs_stats['cancelled'] ?> - <?= $pourcentage_cancelled ?>%)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-danger" role="progressbar" 
                                            style="width: <?= $pourcentage_cancelled ?>%; min-width: 30px;" 
                                            aria-valuenow="<?= $pourcentage_cancelled ?>" 
                                            aria-valuemin="0" 
                                            aria-valuemax="100">
                                            <?= $pourcentage_cancelled ?>%
                                        </div>
                                    </div>

                                    <!-- Clients -->
                                    <h6 class="text-muted">Clients</h6>
                                    <p>Total: <strong><?= $total_clients ?></strong></p>
                                    <div class="mb-2">Nouveaux (<?= $total_new ?>)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-primary" role="progressbar"
                                            style="width: <?= $pourcentage_new ?>%" aria-valuenow="<?= $pourcentage_new ?>" aria-valuemin="0"
                                            aria-valuemax="100"><?= $pourcentage_new ?>%</div>
                                    </div>
                                    <div class="mb-2">Fidèles (<?= $total_returning ?>)</div>
                                    <div class="progress mb-4">
                                        <div class="progress-bar bg-info" role="progressbar"
                                            style="width: <?= $pourcentage_returning ?>%" aria-valuenow="<?= $pourcentage_returning ?>" aria-valuemin="0"
                                            aria-valuemax="100"><?= $pourcentage_returning ?>%</div>
                                    </div>

                                    <!-- Pièces -->
                                    <h6 class="text-muted">Pièces</h6>
                                    <p>Total stock: <strong><?= $total_pieces ?></strong></p>
                                    <div class="mb-2">Épuisées (<?= $count_epuisees ?>)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-warning" role="progressbar"
                                            style="width: <?= $pourcentage_epuisees ?>%" aria-valuenow="<?= $pourcentage_epuisees ?>" aria-valuemin="0"
                                            aria-valuemax="100"><?= $pourcentage_epuisees ?>%</div>
                                    </div>
                                    <p>Valeur totale: <strong><?= formatMontant($valeur_total) ?></strong></p>

                                    <!-- Rendez-vous -->
                                    <hr>
                                    <h6 class="text-muted">Rendez-vous</h6>
                                    <p>Total: <strong><?= $total_rendezvous ?></strong></p>
                                    <div class="mb-2">Confirmés (<?= $confirmed ?>)</div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar bg-success" role="progressbar"
                                            style="width: <?= $taux_confirmation ?>%" aria-valuenow="<?= $taux_confirmation ?>"
                                            aria-valuemin="0" aria-valuemax="100"><?= $taux_confirmation ?>%</div>
                                    </div>
                                    <div class="mb-2">Annulés (<?= $cancelled ?>)</div>
                                    <div class="progress mb-4">
                                        <div class="progress-bar bg-danger" role="progressbar"
                                            style="width: <?= $taux_annulation ?>%" aria-valuenow="<?= $taux_annulation ?>"
                                            aria-valuemin="0" aria-valuemax="100"><?= $taux_annulation ?>%</div>
                                    </div>

                                    <!-- Bénéfices -->
                                    <h6 class="text-muted">Bénéfices</h6>
                                    <p>Payés: <strong><?= formatMontant($total_profit) ?></strong></p>
                                    <p>En attente: <strong><?= formatMontant($pending_profit) ?></strong></p>
                                    <p>Pièces vendues: <strong><?= $total_pieces_sold ?></strong></p>
                                </div>
                            </div>
                    </div>
                </form>
            </main>
            <!-- نهاية profile patron -->
            
        </div>
    </div>

    <!-- javaScript -->
    <script src="js/dashbord.js"></script>
    <script src="js/bootstrap.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
      
</script>
    <script src="js/noti.js"></script>
</body>
</html>