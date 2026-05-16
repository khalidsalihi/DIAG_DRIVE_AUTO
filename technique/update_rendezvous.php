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
                header('Location: liste_rendezvous.php');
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
            header('Location: liste_rendezvous.php');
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
            header("Location: liste_rendezvous.php");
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
            
            header("Location: update_rendezvous.php?rdv_id=$rdv_id");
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
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Modifier Rendez-vous - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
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
                    <h1>Modifier Rendez-vous</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Rendez-vous</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Modifier</span>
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
                            <a href="liste_rendezvous.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Retour
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Enregistrer les modifications
                            </button>
                        </div>
                    </form>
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
</body>
</html>