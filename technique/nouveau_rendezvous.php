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
        
 
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Vérification des données
    $required_fields = ['client_id', 'voiture_id', 'date_rdv', 'heure_rdv', 'type_reparation'];
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $_SESSION['booking_error'] = "Tous les champs obligatoires doivent être remplis";
            header('Location: nouveau_rendezvous.php');
            exit();
        }
    }
        // Extraction des données
        $client_id = mysqli_real_escape_string($conn, $_POST['client_id']);
        $voiture_id = mysqli_real_escape_string($conn, $_POST['voiture_id']);
        $date_rdv = mysqli_real_escape_string($conn, $_POST['date_rdv']);
        $heure_rdv = mysqli_real_escape_string($conn, $_POST['heure_rdv']);
        $type_reparation = mysqli_real_escape_string($conn, $_POST['type_reparation']);
        $notes_rdv = isset($_POST['notes_rdv']) ? mysqli_real_escape_string($conn, $_POST['notes_rdv']) : '';

    // Vérification des conflits de rendez-vous
    $check_availability = mysqli_query($conn, 
        "SELECT rdv_id FROM rendezvous 
         WHERE date_rdv = '$date_rdv' 
         AND heure_rdv = '$heure_rdv'
         AND status IN ('pending', 'confirmed')");
    
    if (mysqli_num_rows($check_availability) > 0) {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur de réservation',
            'message' => 'Ce créneau est déjà réservé, veuillez choisir un autre horaire: ' . mysqli_error($conn),
            'icon' => '✗'
        ];
        header('Location: nouveau_rendezvous.php');
        exit();
    }

    // Insertion du rendez-vous en base de données
    $insert_rdv = mysqli_query($conn, 
        "INSERT INTO rendezvous (client_id, voiture_id, date_rdv, heure_rdv, type_reparation, notes_rdv)
         VALUES ('$client_id', '$voiture_id', '$date_rdv', '$heure_rdv', '$type_reparation', '$notes_rdv')");
    
    if ($insert_rdv) {
        $rdv_id = mysqli_insert_id($conn);
        

        
        $_SESSION['notification'] = [
                    'type' => 'success',
                    'title' => 'Réservation réussie',
                    'message' => 'Le rendez-vous a été réservé avec succès ! Un email de confirmation sera envoyé',
                    'icon' => '✓'
                ];
        header('Location:calendar.php');
        exit();
    } else {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur de réservation',
            'message' => 'Échec de la réservation: ' . mysqli_error($conn),
            'icon' => '✗'
        ];
        header('Location:nouveau_rendezvous.php');
        exit();
    }
}
   
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 59.40%, 57.50%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <!-- styles.css -->
    <style>
    :root {
        --primary-red: #e74c3c;
        --dark-red: #c0392b;
        --light-gray: #f5f5f5;
        --medium-gray: #e0e0e0;
        --dark-gray: #333333;
        --white: #ffffff;
        --shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        --transition: all 0.3s ease;
    }
    
    .elegant-form-container {
        background-color: var(--white);
        padding: 2.5rem;
        border-radius: 12px;
        box-shadow: var(--shadow);
        max-width: 900px;
        margin: 0 auto;
        border: 1px solid var(--medium-gray);
    }
    
    .elegant-form-title {
        color: var(--primary-red);
        text-align: center;
        margin-bottom: 2rem;
        font-size: 1.8rem;
        font-weight: 600;
        position: relative;
        padding-bottom: 1rem;
    }
    
    .elegant-form-title:after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        width: 80px;
        height: 3px;
        background: var(--primary-red);
    }
    
    .elegant-client-form {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }
    
    .form-row {
        display: flex;
        gap: 1.5rem;
    }
    
    .form-group {
        flex: 1;
        position: relative;
    }
    
    .form-group.full-width {
        flex: 100%;
    }
    
    label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: var(--dark-gray);
        font-size: 0.9rem;
    }
    
    .required:after {
        content: " *";
        color: var(--primary-red);
    }
    
    .input-wrapper {
        position: relative;
    }
    
    input, textarea {
        width: 100%;
        padding: 0.8rem 1rem 0.8rem 2.5rem;
        border: 1px solid var(--medium-gray);
        border-radius: 6px;
        font-size: 0.95rem;
        transition: var(--transition);
        background-color: var(--light-gray);
    }
    
    textarea {
        min-height: 100px;
        resize: vertical;
    }
    
    input:focus, textarea:focus {
        outline: none;
        border-color: var(--primary-red);
        box-shadow: 0 0 0 2px rgba(231, 76, 60, 0.2);
    }
    
    .input-icon {
        position: absolute;
        left: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--primary-red);
        font-size: 1rem;
    }
    
    textarea + .input-icon {
        top: 1.2rem;
    }
    
    .form-actions {
        text-align: center;
        margin-top: 1.5rem;
    }
    
    .elegant-submit-btn {
        background: linear-gradient(135deg, var(--primary-red), var(--dark-red));
        color: var(--white);
        border: none;
        padding: 0.8rem 2rem;
        border-radius: 30px;
        cursor: pointer;
        font-size: 1rem;
        font-weight: 500;
        transition: var(--transition);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        overflow: hidden;
        position: relative;
    }
    
    .elegant-submit-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
    }
    
    .btn-text {
        display: inline-block;
        transition: var(--transition);
    }
    
    .btn-icon {
        margin-left: 0.5rem;
        opacity: 0;
        transform: translateX(-10px);
        transition: var(--transition);
    }
    
    .elegant-submit-btn:hover .btn-text {
        transform: translateX(-5px);
    }
    
    .elegant-submit-btn:hover .btn-icon {
        opacity: 1;
        transform: translateX(0);
    }
    
    @media (max-width: 768px) {
        .form-row {
            flex-direction: column;
            gap: 1rem;
        }
        
        .elegant-form-container {
            padding: 1.5rem;
        }
    }
    /* style profile */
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
        color:#000;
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
    /* alert error and success */
    .alert {
        padding: 15px;
        margin-bottom: 20px;
        border-radius: 4px;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        line-height: 1.6;
    }
    
    .alert-success {
        background-color: #e8f5e9;
        color: #2e7d32;
        border: 1px solid #c8e6c9;
    }
    
    .alert-error {
        background-color: #ffebee;
        color: #c62828;
        border: 1px solid #ffcdd2;
    }
    
    .alert-title {
        font-weight: bold;
        margin-bottom: 10px;
        font-size: 18px;
    }
    
    .alert-list {
        margin-top: 8px;
        padding-left: 20px;
    }
    /* أنماط عامة لنموذج الحجز */
    .elegant-form-container {
        background-color: #ffffff;
        padding: 2rem;
        border-radius: 10px;
        box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
        margin-bottom: 30px;
        border: 1px solid #e0e0e0;
        transition: all 0.3s ease;
    }

    .elegant-form-container:hover {
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
    }

    .elegant-form-title {
        color: #e74c3c;
        text-align: center;
        margin-bottom: 1.8rem;
        font-size: 1.7rem;
        font-weight: 600;
        position: relative;
        padding-bottom: 0.8rem;
        font-family: 'Roboto', sans-serif;
    }

    .elegant-form-title:after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        width: 70px;
        height: 3px;
        background: linear-gradient(to right, #e74c3c, #f39c12);
        border-radius: 3px;
    }

    .elegant-client-form {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    /* أنماط الصفوف والمجموعات */
    .form-row {
        display: flex;
        gap: 1.5rem;
        width: 100%;
    }

    .form-group {
        flex: 1;
        position: relative;
        margin-bottom: 0.5rem;
    }

    .form-group.full-width {
        flex: 100%;
    }

    /* أنماط التسميات */
    label {
        display: block;
        margin-bottom: 0.6rem;
        font-weight: 500;
        color: #333;
        font-size: 0.92rem;
        font-family: 'Roboto', sans-serif;
    }

    label.required:after {
        content: " *";
        color: #e74c3c;
    }

    /* أنماط حقول الإدخال */
    .input-wrapper {
        position: relative;
        width: 100%;
    }

    select, input, textarea {
        width: 100%;
        padding: 0.85rem 1rem 0.85rem 2.8rem;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 0.95rem;
        transition: all 0.3s ease;
        background-color: #f9f9f9;
        font-family: 'Roboto', sans-serif;
        color: #555;
    }

    select {
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%23e74c3c'%3e%3cpath d='M7 10l5 5 5-5z'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 0.7rem top 50%;
        background-size: 1.2rem;
        padding-right: 2.5rem;
    }

    textarea {
        min-height: 120px;
        resize: vertical;
        padding-top: 1rem;
        line-height: 1.5;
    }

    .input-icon {
        position: absolute;
        left: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: #e74c3c;
        font-size: 1.1rem;
    }

    textarea + .input-icon {
        top: 1.5rem;
        transform: none;
    }

    /* تأثيرات التركيز */
    select:focus, input:focus, textarea:focus {
        outline: none;
        border-color: #e74c3c;
        box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.15);
        background-color: #fff;
    }

    /* زر الإرسال */
    .form-actions {
        text-align: center;
        margin-top: 1rem;
    }

    .elegant-submit-btn {
        background: linear-gradient(135deg, #e74c3c, #c0392b);
        color: white;
        border: none;
        padding: 0.9rem 2.5rem;
        border-radius: 30px;
        cursor: pointer;
        font-size: 1rem;
        font-weight: 500;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 15px rgba(231, 76, 60, 0.3);
        position: relative;
        overflow: hidden;
        font-family: 'Roboto', sans-serif;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .elegant-submit-btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(231, 76, 60, 0.4);
        background: linear-gradient(135deg, #c0392b, #e74c3c);
    }

    .elegant-submit-btn:active {
        transform: translateY(1px);
    }

    .btn-text {
        display: inline-block;
        transition: all 0.3s ease;
        position: relative;
        z-index: 2;
    }

    .btn-icon {
        margin-left: 0.8rem;
        opacity: 0;
        transform: translateX(-10px);
        transition: all 0.3s ease;
        position: relative;
        z-index: 2;
        font-size: 1.1rem;
    }

    .elegant-submit-btn:hover .btn-text {
        transform: translateX(-5px);
    }

    .elegant-submit-btn:hover .btn-icon {
        opacity: 1;
        transform: translateX(0);
    }

    /* تأثير الإضاءة عند التحويم */
    .elegant-submit-btn:after {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, rgba(255,255,255,0.2), transparent);
        transform: translateX(-100%);
        transition: all 0.4s ease;
    }

    .elegant-submit-btn:hover:after {
        transform: translateX(100%);
    }

    /* التكيف مع الشاشات الصغيرة */
    @media (max-width: 768px) {
        .form-row {
            flex-direction: column;
            gap: 1rem;
        }
        
        .elegant-form-container {
            padding: 1.5rem;
        }
        
        .elegant-form-title {
            font-size: 1.5rem;
        }
        
        select, input, textarea {
            padding: 0.8rem 1rem 0.8rem 2.5rem;
        }
    }

    /* رسائل التنبيه */
    .alert-booking {
        padding: 1rem;
        border-radius: 6px;
        margin-bottom: 1.5rem;
        font-family: 'Roboto', sans-serif;
        border-left: 4px solid;
    }

    .alert-success {
        background-color: #e8f5e9;
        border-color: #2e7d32;
        color: #2e7d32;
    }

    .alert-error {
        background-color: #ffebee;
        border-color: #c62828;
        color: #c62828;
    }

    /* تأثيرات للعناصر عند التحميل */
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .elegant-form-container {
        animation: fadeIn 0.5s ease-out;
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
        <?php
            include('sidebar.php');
        ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
        <?php
            include('top_bar.php');
        ?>

            <!-- Dashboard Content -->
            <div class="content">
                <div class="page-header">
                    <h1>Nouveau Rendez-vous</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Nouveau Rendez-vous</span>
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
                <!-- Ajoutez ceci dans votre section de contenu, après le formulaire client -->
                <div class="elegant-form-container" style="margin-top: 30px;">
                    <h2 class="elegant-form-title">Réservation en Ligne</h2>
                    
                    <form action="" method="post" class="elegant-client-form">
                        <!-- Section Client -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="client_id" class="required">Client</label>
                                <div class="input-wrapper">
                                    <!-- Liste des clients -->
                                    <select id="client_id" name="client_id" required>
                                        <option value="">Sélectionnez un client</option>
                                        <?php
                                        $clients = mysqli_query($conn, "SELECT client_id, CONCAT(Nome, ' ', Prenom) AS nom_complet FROM client");
                                        while($client = mysqli_fetch_assoc($clients)) {
                                            echo '<option value="'.$client['client_id'].'">'.$client['nom_complet'].'</option>';
                                        }
                                        ?>
                                    </select>
                                    <span class="input-icon">👤</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="voiture_id" class="required">Véhicule</label>
                                <div class="input-wrapper">
                                    <!-- Liste des véhicules dynamiquement mise à jour -->
                                    <select id="voiture_id" name="voiture_id" required>
                                        <option value="">Sélectionnez un véhicule</option>
                                    </select>
                                    <span class="input-icon">🚗</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Section Réservation -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="date_rdv" class="required">Date</label>
                                <div class="input-wrapper">
                                    <input type="date" id="date_rdv" name="date_rdv" min="<?= date('Y-m-d') ?>" required>
                                    <span class="input-icon">📅</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="heure_rdv" class="required">Heure</label>
                                <div class="input-wrapper">
                                    <select id="heure_rdv" name="heure_rdv" required>
                                        <option value="">--:--</option>
                                        <?php
                                        for($h=8; $h<=18; $h++) {
                                            for($m=0; $m<60; $m+=30) {
                                                $time = sprintf("%02d:%02d", $h, $m);
                                                echo '<option value="'.$time.'">'.$time.'</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <span class="input-icon">⏱️</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Section Services -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="type_reparation" class="required">Type d'intervention</label>
                                <div class="input-wrapper">
                                    <select id="type_reparation" name="type_reparation" required>
                                        <option value="">Sélectionnez un service</option>
                                        <?php
                                        $service = mysqli_query($conn, "SELECT * FROM service");
                                        while($row = mysqli_fetch_assoc($service)) {
                                            echo '<option value="'.$row['service_id'].'">'.$row['nom_service'].'</option>';
                                        }
                                        ?>
                                    </select>
                                    <span class="input-icon">🔧</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Notes -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="notes_rdv">Notes supplémentaires</label>
                                <div class="input-wrapper">
                                    <textarea id="notes_rdv" name="notes_rdv" rows="3"></textarea>
                                    <span class="input-icon">📝</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="elegant-submit-btn" name="book_appointment">
                                <span class="btn-text">Confirmer la réservation</span>
                                <span class="btn-icon">✓</span>
                            </button>
                        </div>
                    </form>
                </div>
   <!-- javaScript -->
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
          // Gestion du modal
          function openPasswordModal() {
                document.getElementById('passwordModal').style.display = 'flex';
            }
            
            function closePasswordModal() {
                document.getElementById('passwordModal').style.display = 'none';
            }
            
            // Fermer en cliquant à l'extérieur
            window.onclick = function(event) {
                if (event.target == document.getElementById('passwordModal')) {
                    closePasswordModal();
                }
            }
            // ============
            document.getElementById('client_id').addEventListener('change', function() {
            var clientId = this.value;
            var voitureSelect = document.getElementById('voiture_id');

            // تفريغ قائمة السيارات
            voitureSelect.innerHTML = '<option value="">Chargement...</option>';

            // إذا تم اختيار عميل
            if (clientId) {
                fetch('get_voitures_by_client.php?client_id=' + clientId)
                    .then(response => response.json())
                    .then(data => {
                        voitureSelect.innerHTML = '<option value="">Sélectionnez un véhicule</option>';
                        data.forEach(voiture => {
                            var option = document.createElement('option');
                            option.value = voiture.voiture_id;
                            option.textContent = voiture.nom_complet;
                            voitureSelect.appendChild(option);
                        });
                    })
                    .catch(error => {
                        console.error('Erreur AJAX:', error);
                        voitureSelect.innerHTML = '<option value="">Erreur lors du chargement</option>';
                    });
            } else {
                voitureSelect.innerHTML = '<option value="">Sélectionnez un véhicule</option>';
            }
        });
    </script>
     
    <script src="js/script.js"></script>
</body>
</html>