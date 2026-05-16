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

    // التحقق من وجود معرّف السيارة
    if(!isset($_GET['update'])){
        header('location:dashboard.php');
        exit();
    }

    $vehicle_id = $_GET['update'];

    // جلب بيانات السيارة
    $select_vehicle = mysqli_query($conn, "SELECT * FROM `voiture` WHERE voiture_id = '$vehicle_id'") or die('query failed');
    
    if(mysqli_num_rows($select_vehicle) == 0){
        header('location:dashboard.php');
        exit();
    }

    $vehicle = mysqli_fetch_assoc($select_vehicle);

    // معالجة تحديث البيانات
    if($_SERVER['REQUEST_METHOD'] == 'POST'){
        $matricule = mysqli_real_escape_string($conn, $_POST['matricule']);
        $marque = mysqli_real_escape_string($conn, $_POST['marque']);
        $modele = mysqli_real_escape_string($conn, $_POST['modele']);
        $annee = mysqli_real_escape_string($conn, $_POST['annee']);
        $couleur = mysqli_real_escape_string($conn, $_POST['couleur']);
        $type_carburant = mysqli_real_escape_string($conn, $_POST['type_carburant']);
        $kilometrage = mysqli_real_escape_string($conn, $_POST['kilometrage']);
        // $situation = mysqli_real_escape_string($conn, $_POST['situation']);
        // $difo = mysqli_real_escape_string($conn, $_POST['difo']);
        $date_entree_repare = mysqli_real_escape_string($conn, $_POST['date_entree_repare']);

        $update_query = mysqli_query($conn, "UPDATE `voiture` SET 
            matricule = '$matricule',
            marque = '$marque',
            modele = '$modele',
            annee = '$annee',
            couleur = '$couleur',
            type_carburant = '$type_carburant',
            kilometrage = '$kilometrage',
            date_entree_repare = '$date_entree_repare'
            WHERE voiture_id = '$vehicle_id'") or die('query failed');

        if($update_query){
                $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Mes à jour réussie',
                'message' => 'Mes à jour de la véhicule avec succès',
                'icon' => '✓',
                'details' => [
                    'Référence véhicule' => $vehicle_id,
                    'Date' => date('d/m/Y H:i')
                ]
            ];

    // Post / Redirect / Get
    header('Location: update_vehicle.php?update=' . $vehicle_id);
    exit();
            // تحديث بيانات السيارة بعد التعديل
            $select_vehicle = mysqli_query($conn, "SELECT * FROM `voiture` WHERE voiture_id = '$vehicle_id'") or die('query failed');
            $vehicle = mysqli_fetch_assoc($select_vehicle);
        } else {
            $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'Erreue de mes à jour',
            'icon' => '✗'
        ];
        header('Location: update_vehicle.php');
        exit();
        }
    }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Update details vehicle- Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <style>
        :root {
            --primary-color: #e74c3c;
            --secondary-color: #2c3e50;
            --light-gray: #f5f5f5;
            --medium-gray: #e0e0e0;
            --dark-gray: #333333;
            --white: #ffffff;
            --black: #000000;
        }

        .update-container {
            max-width: 900px;
            margin: 30px auto;
            padding: 25px;
            background-color: var(--white);
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .update-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--medium-gray);
        }

        .update-header h2 {
            color: var(--secondary-color);
            font-size: 24px;
            margin: 0;
        }

        .back-btn {
            background-color: var(--medium-gray);
            color: var(--secondary-color);
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .back-btn:hover {
            background-color: var(--primary-color);
            color: var(--white);
        }

        .update-form {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--secondary-color);
            font-weight: 500;
        }

        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid var(--medium-gray);
            border-radius: 5px;
            font-size: 14px;
            transition: all 0.3s;
            background-color: var(--light-gray);
        }

        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.2);
        }

        .select-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid var(--medium-gray);
            border-radius: 5px;
            font-size: 14px;
            background-color: var(--light-gray);
            cursor: pointer;
        }

        .submit-btn {
            grid-column: 1 / -1;
            background-color: var(--primary-color);
            color: var(--white);
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            background-color: #c0392b;
        }

        .alert {
            grid-column: 1 / -1;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert i {
            font-size: 20px;
        }

        @media (max-width: 768px) {
            .update-form {
                grid-template-columns: 1fr;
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

            <!-- Update Content -->
            <div class="content">
                <div class="update-container">
                    <div class="update-header">
                        <h2><i class="fas fa-car"></i> Modifier les informations du véhicule</h2>
                        <a href="liste_vehicule.php" class="back-btn">
                            <i class="fas fa-arrow-left"></i> Retour
                        </a>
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

                    <form action="" method="POST" class="update-form">
                        <!-- Colonne 1 -->
                        <div class="form-group">
                            <label for="matricule"><i class="fas fa-id-card"></i> Numéro d'immatriculation</label>
                            <input type="text" id="matricule" name="matricule" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['matricule']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="marque"><i class="fas fa-car-side"></i> Marque</label>
                            <input type="text" id="marque" name="marque" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['marque']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="modele"><i class="fas fa-car-alt"></i> Modèle</label>
                            <input type="text" id="modele" name="modele" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['modele']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="annee"><i class="fas fa-calendar-alt"></i> Année</label>
                            <input type="number" id="annee" name="annee" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['annee']); ?>">
                        </div>

                        <div class="form-group">
                            <label for="couleur"><i class="fas fa-palette"></i> Couleur</label>
                            <input type="text" id="couleur" name="couleur" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['couleur']); ?>">
                        </div>

                        <!-- Colonne 2 -->
                        <div class="form-group">
                            <label for="type_carburant"><i class="fas fa-gas-pump"></i> Type de carburant</label>
                            <select id="type_carburant" name="type_carburant" class="select-control">
                                <option value="Essence" <?php echo ($vehicle['type_carburant'] == 'Essence') ? 'selected' : ''; ?>>Essence</option>
                                <option value="Diesel" <?php echo ($vehicle['type_carburant'] == 'Diesel') ? 'selected' : ''; ?>>Diesel</option>
                                <option value="Hybride" <?php echo ($vehicle['type_carburant'] == 'Hybride') ? 'selected' : ''; ?>>Hybride</option>
                                <option value="Electrique" <?php echo ($vehicle['type_carburant'] == 'Electrique') ? 'selected' : ''; ?>>Électrique</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="kilometrage"><i class="fas fa-tachometer-alt"></i> Kilométrage</label>
                            <input type="number" id="kilometrage" name="kilometrage" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['kilometrage']); ?>">
                        </div>

                        <div class="form-group">
                            <label for="date_entree_repare"><i class="fas fa-calendar-day"></i> Date d'entrée en réparation</label>
                            <input type="date" id="date_entree_repare" name="date_entree_repare" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['date_entree_repare']); ?>">
                        </div>

                        <button type="submit" class="submit-btn">
                            <i class="fas fa-save"></i> Enregistrer les modifications
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <!-- JavaScript -->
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
     </script>

    <script src="js/script.js"></script>
</body>
</html>
