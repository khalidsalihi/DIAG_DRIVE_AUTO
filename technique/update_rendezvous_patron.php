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


    // التعرف إذا كان الطلب AJAX
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

    // جلب بيانات الموعد إذا كان هناك معرف موعد في الرابط
    $rendezvous = null;
    if(isset($_GET['rdv_id']) && is_numeric($_GET['rdv_id'])){
        $rdv_id = intval($_GET['rdv_id']);
        
        $query = "SELECT 
                    r.*, 
                    c.*, 
                    v.*, 
                    s.nom_service,
                    CONCAT(c.Nome, ' ', c.Prenom) AS client_name
                FROM rendezvous r
                JOIN client c ON r.client_id = c.client_id
                JOIN voiture v ON r.voiture_id = v.voiture_id
                JOIN service s ON s.service_id = r.type_reparation
                WHERE r.rdv_id = $rdv_id";
        
        $result = mysqli_query($conn, $query);
        
        if(mysqli_num_rows($result) > 0){
            $rendezvous = mysqli_fetch_assoc($result);
        } else {
            if($isAjax){
                echo json_encode([
                    'error' => true,
                    'message' => 'Rendez-vous non trouvé'
                ]);
                exit();
            } else {
                $_SESSION['notification'] = [
                    'type' => 'error',
                    'title' => 'Erreur',
                    'message' => 'Rendez-vous non trouvé',
                    'icon' => '✗'
                ];
                header('Location: Gestion_rendezvous_patron.php');
                exit();
            }
        }
    } else {
        if($isAjax){
            echo json_encode([
                'error' => true,
                'message' => 'ID de rendez-vous manquant'
            ]);
            exit();
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'ID de rendez-vous manquant',
                'icon' => '✗'
            ];
                header('Location: Gestion_rendezvous_patron.php');
            exit();
        }
    }

    // معالجة تحديث البيانات
    if($_SERVER['REQUEST_METHOD'] == 'POST'){

        if(!isset($rendezvous)){
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => 'Impossible de mettre à jour : rendez-vous non trouvé.',
                'icon' => '✗'
            ];
                header('Location: Gestion_rendezvous_patron.php');
            exit();
        }

        // جمع البيانات من النموذج
        $client_data = [
            'Nome' => mysqli_real_escape_string($conn, $_POST['nome']),
            'Prenom' => mysqli_real_escape_string($conn, $_POST['prenom']),
            'Telephone' => mysqli_real_escape_string($conn, $_POST['telephone']),
            'email' => mysqli_real_escape_string($conn, $_POST['email']),
            'addresse' => mysqli_real_escape_string($conn, $_POST['addresse']),
            'notes' => mysqli_real_escape_string($conn, $_POST['client_notes'])
        ];
        
        $vehicle_data = [
            'marque' => mysqli_real_escape_string($conn, $_POST['marque']),
            'modele' => mysqli_real_escape_string($conn, $_POST['modele']),
            'matricule' => mysqli_real_escape_string($conn, $_POST['matricule']),
            'annee' => mysqli_real_escape_string($conn, $_POST['annee']),
            'kilometrage' => mysqli_real_escape_string($conn, $_POST['kilometrage']),
            'couleur' => mysqli_real_escape_string($conn, $_POST['couleur']),
            'type_carburant' => mysqli_real_escape_string($conn, $_POST['type_carburant'])
        ];
        
        $rdv_data = [
            'date_rdv' => mysqli_real_escape_string($conn, $_POST['date_rdv']),
            'heure_rdv' => mysqli_real_escape_string($conn, $_POST['heure_rdv']),
            'type_reparation' => intval($_POST['type_reparation']),
            'notes_rdv' => mysqli_real_escape_string($conn, $_POST['notes_rdv']),
        ];
        
        // بدء المعاملة
        mysqli_autocommit($conn, FALSE);
        mysqli_begin_transaction($conn);
        
        try {
            // تحديث بيانات العميل
            $update_client = "UPDATE client SET 
                            Nome = '{$client_data['Nome']}',
                            Prenom = '{$client_data['Prenom']}',
                            Telephone = '{$client_data['Telephone']}',
                            email = '{$client_data['email']}',
                            addresse = '{$client_data['addresse']}',
                            notes = '{$client_data['notes']}'
                            WHERE client_id = {$rendezvous['client_id']}";
            
            if(!mysqli_query($conn, $update_client)){
                throw new Exception("Erreur lors de la mise à jour du client: " . mysqli_error($conn));
            }
            
            // تحديث بيانات المركبة
            $update_vehicle = "UPDATE voiture SET 
                            marque = '{$vehicle_data['marque']}',
                            modele = '{$vehicle_data['modele']}',
                            matricule = '{$vehicle_data['matricule']}',
                            annee = '{$vehicle_data['annee']}',
                            kilometrage = '{$vehicle_data['kilometrage']}',
                            couleur = '{$vehicle_data['couleur']}',
                            type_carburant = '{$vehicle_data['type_carburant']}'
                            WHERE voiture_id = {$rendezvous['voiture_id']}";
            
            if(!mysqli_query($conn, $update_vehicle)){
                throw new Exception("Erreur lors de la mise à jour du véhicule: " . mysqli_error($conn));
            }
            
            // تحديث بيانات الموعد
            $update_rdv = "UPDATE rendezvous SET 
                        date_rdv = '{$rdv_data['date_rdv']}',
                        heure_rdv = '{$rdv_data['heure_rdv']}',
                        type_reparation = {$rdv_data['type_reparation']},
                        notes_rdv = '{$rdv_data['notes_rdv']}',
                        updated_at = NOW()
                        WHERE rdv_id = $rdv_id";
            
            if(!mysqli_query($conn, $update_rdv)){
                throw new Exception("Erreur lors de la mise à jour du rendez-vous: " . mysqli_error($conn));
            }
            
            // إذا نجحت جميع الاستعلامات
            mysqli_commit($conn);
            
            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Succès',
                'message' => 'Les modifications ont été enregistrées avec succès',
                'icon' => '✓'
            ];
            
            header("Location: update_rendezvous_patron.php?rdv_id=$rdv_id");
            exit();
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur',
                'message' => $e->getMessage(),
                'icon' => '✗'
            ];
        }
    }

    // جلب قائمة الخدمات
    $services = [];
    $service_query = "SELECT * FROM service ORDER BY nom_service";
    $service_result = mysqli_query($conn, $service_query);
    if($service_result && mysqli_num_rows($service_result) > 0){
        while($service = mysqli_fetch_assoc($service_result)){
            $services[] = $service;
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

        /* أنماط النموذج */
        .update_rendezvous {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 30px;
            margin-top: 20px;
        }

        .form-header {
            display: flex;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .form-header h2 {
            margin: 0;
            font-size: 24px;
            color: #2c3e50;
            display: flex;
            align-items: center;
        }

        .form-header h2 i {
            margin-right: 10px;
            color: #e74c3c;
        }

        .form-section {
            margin-bottom: 30px;
        }

        .section-title {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            color: #2c3e50;
            font-size: 18px;
            font-weight: 600;
        }

        .section-title i {
            margin-right: 10px;
            color: #3498db;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #34495e;
            display: flex;
            align-items: center;
        }

        .form-group label i {
            margin-right: 8px;
            color: #7f8c8d;
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 15px;
            transition: all 0.3s;
            background-color: #f9f9f9;
        }

        .form-control:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
            outline: none;
            background-color: white;
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 15px;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .form-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .btn {
            padding: 12px 25px;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            font-size: 15px;
        }

        .btn i {
            margin-right: 8px;
        }

        .btn-primary {
            background-color: #3498db;
            color: white;
        }

        .btn-primary:hover {
            background-color: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(52, 152, 219, 0.3);
        }

        .btn-secondary {
            background-color: #95a5a6;
            color: white;
            margin-right: 15px;
        }

        .btn-secondary:hover {
            background-color: #7f8c8d;
            transform: translateY(-2px);
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 13px;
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

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-footer {
                flex-direction: column;
            }
            
            .btn-secondary {
                margin-right: 0;
                margin-bottom: 15px;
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
                        <a href="Dashbord_patron.php" class="sidebar-item  flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
                        <a href="Gestion_rendezvous_patron.php" class="sidebar-item active flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
                    <h1 class="text-xl font-bold text-gray-800">Modifier Rendez-vous</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Gestion des Rendez-vous</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Modifier Rendez-vous</span>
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
               <div class="update_rendezvous">
                    <form method="POST" action="">
                        <div class="form-header">
                            <h2><i class="fas fa-calendar-edit"></i> Modifier Rendez-vous</h2>
                        </div>

                        <!-- معلومات العميل -->
                        <div class="form-section">
                            <div class="section-title">
                                <i class="fas fa-user"></i> Informations du Client
                            </div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="nome"><i class="fas fa-signature"></i> Nom</label>
                                    <input type="text" id="nome" name="nome" class="form-control" value="<?= htmlspecialchars($rendezvous['Nome']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="prenom"><i class="fas fa-signature"></i> Prénom</label>
                                    <input type="text" id="prenom" name="prenom" class="form-control" value="<?= htmlspecialchars($rendezvous['Prenom']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="telephone"><i class="fas fa-phone"></i> Téléphone</label>
                                    <input type="tel" id="telephone" name="telephone" class="form-control" value="<?= htmlspecialchars($rendezvous['Telephone']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="email"><i class="fas fa-envelope"></i> Email</label>
                                    <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($rendezvous['email']) ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="addresse"><i class="fas fa-map-marker-alt"></i> Adresse</label>
                                    <input type="text" id="addresse" name="addresse" class="form-control" value="<?= htmlspecialchars($rendezvous['addresse']) ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="client_notes"><i class="fas fa-sticky-note"></i> Notes Client</label>
                                    <textarea id="client_notes" name="client_notes" class="form-control"><?= htmlspecialchars($rendezvous['notes']) ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- معلومات المركبة -->
                        <div class="form-section">
                            <div class="section-title">
                                <i class="fas fa-car"></i> Informations du Véhicule
                            </div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="marque"><i class="fas fa-car-side"></i> Marque</label>
                                    <input type="text" id="marque" name="marque" class="form-control" value="<?= htmlspecialchars($rendezvous['marque']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="modele"><i class="fas fa-car-alt"></i> Modèle</label>
                                    <input type="text" id="modele" name="modele" class="form-control" value="<?= htmlspecialchars($rendezvous['modele']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="matricule"><i class="fas fa-barcode"></i> Matricule</label>
                                    <input type="text" id="matricule" name="matricule" class="form-control" value="<?= htmlspecialchars($rendezvous['matricule']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="annee"><i class="fas fa-calendar-alt"></i> Année</label>
                                    <input type="number" id="annee" name="annee" class="form-control" value="<?= htmlspecialchars($rendezvous['annee']) ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="kilometrage"><i class="fas fa-tachometer-alt"></i> Kilométrage</label>
                                    <input type="number" id="kilometrage" name="kilometrage" class="form-control" value="<?= htmlspecialchars($rendezvous['kilometrage']) ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="couleur"><i class="fas fa-palette"></i> Couleur</label>
                                    <input type="text" id="couleur" name="couleur" class="form-control" value="<?= htmlspecialchars($rendezvous['couleur']) ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="type_carburant"><i class="fas fa-gas-pump"></i> Type Carburant</label>
                                    <select id="type_carburant" name="type_carburant" class="form-control">
                                        <option value="Essence" <?= $rendezvous['type_carburant'] == 'Essence' ? 'selected' : '' ?>>Essence</option>
                                        <option value="Diesel" <?= $rendezvous['type_carburant'] == 'Diesel' ? 'selected' : '' ?>>Diesel</option>
                                        <option value="Hybride" <?= $rendezvous['type_carburant'] == 'Hybride' ? 'selected' : '' ?>>Hybride</option>
                                        <option value="Electrique" <?= $rendezvous['type_carburant'] == 'Electrique' ? 'selected' : '' ?>>Electrique</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- معلومات الموعد -->
                        <div class="form-section">
                            <div class="section-title">
                                <i class="fas fa-calendar-check"></i> Détails du Rendez-vous
                            </div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="date_rdv"><i class="fas fa-calendar-day"></i> Date</label>
                                    <input type="date" id="date_rdv" name="date_rdv" class="form-control" value="<?= htmlspecialchars($rendezvous['date_rdv']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="heure_rdv"><i class="fas fa-clock"></i> Heure</label>
                                    <input type="time" id="heure_rdv" name="heure_rdv" class="form-control" value="<?= htmlspecialchars($rendezvous['heure_rdv']) ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="type_reparation"><i class="fas fa-tools"></i> Type Réparation</label>
                                    <select id="type_reparation" name="type_reparation" class="form-control" required>
                                        <?php foreach($services as $service): ?>
                                            <option value="<?= $service['service_id'] ?>" <?= $service['service_id'] == $rendezvous['type_reparation'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($service['nom_service']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>                                
                                <div class="form-group" style="grid-column: span 2">
                                    <label for="notes_rdv"><i class="fas fa-clipboard-list"></i> Notes Rendez-vous</label>
                                    <textarea id="notes_rdv" name="notes_rdv" class="form-control"><?= htmlspecialchars($rendezvous['notes_rdv']) ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="form-footer">
                            <a href="Gestion_rendezvous_patron.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Retour
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Enregistrer les modifications
                            </button>
                        </div>
                    </form>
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
          // تحسين تجربة المستخدم
        document.addEventListener('DOMContentLoaded', function() {
            // إضافة تأثيرات للعناصر
            const inputs = document.querySelectorAll('.form-control');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.querySelector('label').style.color = '#3498db';
                    this.parentElement.querySelector('label i').style.color = '#3498db';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.querySelector('label').style.color = '#34495e';
                    this.parentElement.querySelector('label i').style.color = '#7f8c8d';
                });
            });
            
            // التأكد من صحة البيانات قبل الإرسال
            const form = document.querySelector('form');
            if(form) {
                form.addEventListener('submit', function(e) {
                    const requiredFields = this.querySelectorAll('[required]');
                    let isValid = true;
                    
                    requiredFields.forEach(field => {
                        if(!field.value.trim()) {
                            field.style.borderColor = '#e74c3c';
                            isValid = false;
                        }
                    });
                    
                    if(!isValid) {
                        e.preventDefault();
                        alert('Veuillez remplir tous les champs obligatoires');
                    }
                });
            }
        });
    </script>
    <script src="js/dashbord.js"></script>
    <script src="js/noti.js"></script>
</body>
</html>