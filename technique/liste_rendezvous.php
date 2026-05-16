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

    // إلغاء الموعد
    if (isset($_GET['annuler'])) {
        $rdv_id = intval($_GET['annuler']); // الحماية ضد الحقن SQL

        // التحقق من وجود الموعد
        $check_query = "SELECT * FROM rendezvous WHERE rdv_id = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("i", $rdv_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            $rendezvous = $check_result->fetch_assoc();

            $client_id = $rendezvous['client_id'];
            $voiture_id = $rendezvous['voiture_id'];
            $date_rdv = $rendezvous['date_rdv'];
            $heure_rdv = $rendezvous['heure_rdv'];
            $type_reparation = $rendezvous['type_reparation'];
            $notes_rdv = $rendezvous['notes_rdv'];
            $created_at = $rendezvous['created_at'];
            $status = 'annulé';

            // معالجة النص لحماية من apostrophe
            $notes_rdv_escaped = mysqli_real_escape_string($conn, $notes_rdv);
            $type_reparation_escaped = mysqli_real_escape_string($conn, $type_reparation);

            // إدراج في جدول الإلغاء باستخدام Prepared Statement
            $insert_query = "INSERT INTO Annulation_rendezvous (
                client_id, voiture_id, date_rdv, heure_rdv, type_reparation, notes_rdv, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("iissssss", 
                $client_id, $voiture_id, $date_rdv, $heure_rdv, 
                $type_reparation_escaped, $notes_rdv_escaped, $status, $created_at
            );

            if ($insert_stmt->execute()) {
                // حذف الموعد بعد الإلغاء
                $delete_query = "DELETE FROM rendezvous WHERE rdv_id = ?";
                $delete_stmt = $conn->prepare($delete_query);
                $delete_stmt->bind_param("i", $rdv_id);
                
                if ($delete_stmt->execute()) {
                    $_SESSION['notification'] = [
                        'type' => 'success',
                        'title' => 'Annulation réussie',
                        'message' => 'Le rendez-vous a été annulé avec succès',
                        'icon' => '✓',
                        'details' => [
                            'Référence rendez-vous' => $rdv_id,
                            'Date' => date('d/m/Y H:i')
                        ]
                    ];
                    header('Location: liste_rendezvous.php');
                    exit();
                } else {
                    $_SESSION['notification'] = [
                        'type' => 'error',
                        'title' => 'Erreur d\'annulation',
                        'message' => 'Échec de l\'annulation : ' . $delete_stmt->error,
                        'icon' => '✗',
                        'details' => [
                            'Référence' => $rdv_id,
                            'Code erreur' => $delete_stmt->errno
                        ]
                    ];
                }
                $delete_stmt->close();
            } else {
                $_SESSION['notification'] = [
                    'type' => 'error',
                    'title' => 'Erreur d\'historique',
                    'message' => 'Erreur lors de l\'enregistrement dans l\'historique: ' . $insert_stmt->error,
                    'icon' => '✗'
                ];
            }
            $insert_stmt->close();
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Rendez-vous introuvable',
                'message' => 'Le rendez-vous avec l\'ID ' . $rdv_id . ' n\'existe pas',
                'icon' => '✗'
            ];
        }
        $check_stmt->close();
        
        // التوجيه لتجنب إعادة الإرسال
        header('Location: liste_rendezvous.php');
        exit();
    }

    // تأكيد الموعد
    if (isset($_GET['confirmer'])) {
        $rdv_id = intval($_GET['confirmer']); // الحماية ضد الحقن SQL

        // التحقق من وجود الموعد
        $check_query = "SELECT * FROM rendezvous WHERE rdv_id = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("i", $rdv_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            $rendezvous = $check_result->fetch_assoc();

            $client_id = $rendezvous['client_id'];
            $voiture_id = $rendezvous['voiture_id'];
            $date_rdv = $rendezvous['date_rdv'];
            $heure_rdv = $rendezvous['heure_rdv'];
            $type_reparation = $rendezvous['type_reparation'];
            $notes_rdv = $rendezvous['notes_rdv'];
            $created_at = $rendezvous['created_at'];
            $status = 'confirmé';

            // معالجة النص لحماية من apostrophe
            $notes_rdv_escaped = mysqli_real_escape_string($conn, $notes_rdv);
            $type_reparation_escaped = mysqli_real_escape_string($conn, $type_reparation);

            // إدراج في جدول التأكيد باستخدام Prepared Statement
            $insert_query = "INSERT INTO confirmed_rendezvous (
                client_id, voiture_id, date_rdv, heure_rdv, type_reparation, notes_rdv, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("iissssss", 
                $client_id, $voiture_id, $date_rdv, $heure_rdv, 
                $type_reparation_escaped, $notes_rdv_escaped, $status, $created_at
            );

            if ($insert_stmt->execute()) {
                // حذف الموعد بعد التأكيد
                $delete_query = "DELETE FROM rendezvous WHERE rdv_id = ?";
                $delete_stmt = $conn->prepare($delete_query);
                $delete_stmt->bind_param("i", $rdv_id);
                
                if ($delete_stmt->execute()) {
                    $_SESSION['notification'] = [
                        'type' => 'success',
                        'title' => 'Confirmation réussie',
                        'message' => 'Le rendez-vous a été confirmé avec succès',
                        'icon' => '✓',
                        'details' => [
                            'Référence rendez-vous' => $rdv_id,
                            'Date' => date('d/m/Y H:i')
                        ]
                    ];
                    header('Location: liste_rendezvous.php');
                    exit();
                } else {
                    $_SESSION['notification'] = [
                        'type' => 'error',
                        'title' => 'Erreur de confirmation',
                        'message' => 'Échec de la confirmation : ' . $delete_stmt->error,
                        'icon' => '✗',
                        'details' => [
                            'Référence' => $rdv_id,
                            'Code erreur' => $delete_stmt->errno
                        ]
                    ];
                }
                $delete_stmt->close();
            } else {
                $_SESSION['notification'] = [
                    'type' => 'error',
                    'title' => 'Erreur d\'historique',
                    'message' => 'Erreur lors de l\'enregistrement dans l\'historique: ' . $insert_stmt->error,
                    'icon' => '✗'
                ];
            }
            $insert_stmt->close();
        } else {
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Rendez-vous introuvable',
                'message' => 'Le rendez-vous avec l\'ID ' . $rdv_id . ' n\'existe pas',
                'icon' => '✗'
            ];
        }
        $check_stmt->close();
        
        // التوجيه لتجنب إعادة الإرسال
        header('Location: liste_rendezvous.php');
        exit();
    }
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/table.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <!-- <link rel="icon" href="images/logo.png" type="image/png"> -->
    <!-- styles css -->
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
     .btn-add {
        background: linear-gradient(135deg,rgb(88, 244, 31),rgb(55, 123, 37));
        color: white;
        border: none;
        padding: 8px 8px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
        border-radius:50px;
    }
    .btn-add:hover {
        background: linear-gradient(135deg,rgb(88, 244, 31),rgb(55, 123, 37));
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(102, 240, 67, 0.3);
    }
    /* Style de base pour le modal d'annulation de rendez-vous */
    .modal-annuler-rdv {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        backdrop-filter: blur(5px);
        animation: fadeIn 0.3s ease-in-out;
    }

    .modal-content {
        position: relative;
        background-color: #fff;
        margin: 10% auto;
        padding: 30px;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        width: 90%;
        height: 350px;
        max-width: 450px;
        transform: translateY(-20px);
        animation: slideUp 0.4s ease-out forwards;
        border-top: 4px solid #ff4757;
    }

    /* Animation de l'icône */
    .modal-icon {
        text-align: center;
        margin: 20px 0;
    }

    .modal-icon svg {
        width: 80px;
        height: 80px;
        animation: bounce 1.5s infinite, shake 0.5s 0.3s;
    }

    .modal-icon path {
        fill: #ff4757;
    }

    /* Titre et texte */
    .modal-title {
        color: #333;
        font-size: 24px;
        font-weight: 600;
        margin-bottom: 15px;
        text-align: center;
    }

    .modal-text {
        color: #666;
        font-size: 16px;
        line-height: 1.5;
        margin-bottom: 25px;
        text-align: center;
    }

    /* Boutons */
    .modal-buttons {
        display: flex;
        justify-content: center;
        gap: 15px;
        margin-top: 20px;
    }

    .btn-confirm, .btn-cancel {
        padding: 12px 25px;
        border-radius: 6px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.3s ease;
        border: none;
        font-size: 15px;
    }

    .btn-confirm {
        background-color: #ff4757;
        color: white;
    }

    .btn-confirm:hover {
        background-color: #e8413a;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(255, 71, 87, 0.3);
    }

    .btn-cancel {
        background-color: #f1f2f6;
        color: #333;
    }

    .btn-cancel:hover {
        background-color: #dfe4ea;
        transform: translateY(-2px);
    }

    /* Animation du bouton de confirmation au survol */
    .btn-confirm:hover {
        animation: pulse 1s infinite;
    }

    /* Animations */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    @keyframes slideUp {
        from { transform: translateY(20px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }

    @keyframes bounce {
        0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
        40% { transform: translateY(-20px); }
        60% { transform: translateY(-10px); }
    }

    @keyframes shake {
        0%, 100% { transform: rotate(0deg); }
        20% { transform: rotate(-10deg); }
        40% { transform: rotate(10deg); }
        60% { transform: rotate(-5deg); }
        80% { transform: rotate(5deg); }
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); }
        100% { transform: scale(1); }
    }

    /* Responsive */
    @media (max-width: 576px) {
        .modal-content {
            margin: 20% auto;
            padding: 20px;
            width: 85%;
        }
        
        .modal-buttons {
            flex-direction: column;
        }
        
        .btn-confirm, .btn-cancel {
            width: 100%;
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
    /* Style de base pour le modal de confirmation */
    .car-modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(5px);
        animation: fadeIn 0.3s ease-out;
    }
    .car-modal-content {
        position: relative;
        background-color: #fff;
        margin: 10% auto;
        padding: 0;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
        width: 90%;
        height: 350px;
        max-width: 500px;
        overflow: hidden;
        transform: translateY(-30px);
        animation: slideUp 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
    }

    /* En-tête du modal */
    .car-modal-header {
        padding: 20px;
        background-color: #4CAF50;
        color: white;
        position: relative;
    }

    .car-modal-header h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 600;
    }

    .car-close-modal {
        position: absolute;
        right: 20px;
        top: 20px;
        font-size: 24px;
        font-weight: bold;
        cursor: pointer;
        transition: transform 0.2s;
    }

    .car-close-modal:hover {
        transform: rotate(90deg);
        color: #e0e0e0;
    }

    /* Corps du modal */
    .car-modal-body {
        padding: 30px 25px;
        text-align: center;
    }

    .car-modal-icon {
        margin-bottom: 20px;
        position: relative;
    }

    .car-modal-icon i {
        font-size: 70px;
        color: #4CAF50;
        animation: pulse 1.5s infinite, float 3s ease-in-out infinite;
    }

    .car-modal-body p {
        color: #555;
        font-size: 16px;
        line-height: 1.6;
        margin: 0;
    }

    /* Pied de page du modal */
    .car-modal-footer {
        display: flex;
        justify-content: flex-end;
        padding: 15px 20px;
        background-color: #f9f9f9;
        border-top: 1px solid #eee;
    }

    .car-btn {
        padding: 10px 20px;
        border-radius: 6px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.3s ease;
        font-size: 14px;
        border: none;
        margin-left: 10px;
    }

    .car-btn-cancel {
        background-color: #f1f1f1;
        color: #333;
    }

    .car-btn-cancel:hover {
        background-color: #e0e0e0;
        transform: translateY(-2px);
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    .car-btn-confirm {
        background-color: #4CAF50;
        color: white;
    }

    .car-btn-confirm:hover {
        background-color: #3d8b40;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(76, 175, 80, 0.3);
        animation: pulse 1s infinite;
    }

    /* Animations */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    @keyframes slideUp {
        from { transform: translateY(30px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.1); }
        100% { transform: scale(1); }
    }

    @keyframes float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-10px); }
    }

    /* Responsive */
    @media (max-width: 576px) {
        .car-modal-content {
            margin: 20% auto;
            width: 85%;
        }
        
        .car-modal-footer {
            justify-content: center;
        }
        
        .car-btn {
            padding: 12px 18px;
            margin: 0 5px;
        }
        
        .car-modal-icon i {
            font-size: 60px;
        }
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
            <div class="content" >
                <div class="page-header">
                    <h1>Liste des rendezvous</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Liste des rendezvous</span>
                    </div>
                </div>
                <?php
                    // بدء الجلسة
                    if (session_status() === PHP_SESSION_NONE) {
                        session_start();
                    }

                    // عرض رسائل النجاح
                    if (isset($_SESSION['notification'])):
                        $notif = $_SESSION['notification'];
                        unset($_SESSION['notification']);
                    ?>
                        <div id="notification" class="notification <?= $notif['type']; ?>">
                            <div class="notification-icon"><?= $notif['icon']; ?></div>
                            <div class="notification-content">
                                <div class="notification-title"><?= $notif['title']; ?></div>
                                <div class="notification-message"><?= $notif['message']; ?></div>
                                <div class="notification-timer">
                                    <div class="notification-progress"></div>
                                </div>
                            </div>
                            <div class="notification-close" onclick="document.getElementById('notification').remove()">×</div>
                        </div>
                    <?php endif; ?>

                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_RV_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a href="generate_RV_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="search" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <?php
                        $base_query = "SELECT 
                            r.rdv_id,
                            r.client_id,
                            r.voiture_id,
                            r.date_rdv,
                            r.heure_rdv,
                            r.type_reparation,
                            r.notes_rdv,
                            r.status,
                            r.created_at,
                            r.updated_at,
                            CONCAT(c.Nome, ' ', c.Prenom) AS client_name,
                            v.marque AS marque_compatible,
                            v.modele AS modele_compatible,
                            v.matricule,
                            s.nom_service
                        FROM rendezvous r
                        INNER JOIN client c ON r.client_id = c.client_id
                        INNER JOIN voiture v ON r.voiture_id = v.voiture_id
                        INNER JOIN service s ON s.service_id = r.type_reparation";

                        // Search condition     r.updated_at,
                        if (!empty($_POST['search'] ?? '')) {
                            $s = mysqli_real_escape_string($conn, trim($_POST['search']));
                            $base_query .= " WHERE 
                                CONCAT(c.Nome, ' ', c.Prenom) LIKE '%$s%' OR
                                r.date_rdv LIKE '%$s%' OR
                                r.status LIKE '%$s%' OR
                                v.marque LIKE '%$s%' OR
                                v.modele LIKE '%$s%' OR
                                s.nom_service LIKE '%$s%'";
                        }

                        $result = mysqli_query($conn, $base_query);
                    ?>


                    <div class="table-responsive">
                        <table class="client-table">
                            <thead >
                                <tr>
                                    <th>Nom Complet</th>
                                    <th>Marque</th>
                                    <th>Modèle</th>
                                    <th>Date RDV</th>
                                    <th>Heure RDV</th>
                                    <th>Type Réparation</th>
                                    <th>Notes</th>
                                    <th>Statut</th>
                                    <th>Créé le</th>
                                    <th>Mis à jour le</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result && mysqli_num_rows($result) > 0): ?> 
                                    <?php while ($rendezvous = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($rendezvous['client_name'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['marque_compatible'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['modele_compatible'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['date_rdv'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['heure_rdv'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['nom_service'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['notes_rdv'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($rendezvous['status'] ?? '') ?></td>
                                            <td><?= !empty($rendezvous['created_at']) ? date('d/m/Y H:i', strtotime($rendezvous['created_at'])) : '' ?></td>
                                            <td><?= !empty($rendezvous['updated_at']) ? date('d/m/Y H:i', strtotime($rendezvous['updated_at'])) : '' ?></td>
                                            <td class="actions">
                                                <a href="update_rendezvous.php?rdv_id=<?php echo $rendezvous['rdv_id']; ?>" class="btn-Edit" title="Modifier">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <button class="btn-add" title="Confirmer rendez-vous" onclick="showConfirmAddCarModal()">
                                                    <i class="fas fa-calendar-check"></i>
                                                </button>
                                                <button class="btn-delete" title="Annuler rendez-vous"  onclick="showDeleteConfirmation()">
                                                    <i class="fas fa-calendar-times"></i> 
                                                </button>
                                            </td>
                                        </tr>
                                        <!-- Modal d'annulation de rendez-vous -->
                                        <div class="modal-annuler-rdv" id="annulerRdvModal">
                                            <div class="modal-content">
                                                <div class="modal-icon">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                                                    </svg>
                                                </div>
                                                <h3 class="modal-title">Annuler le rendez-vous</h3>
                                                <p class="modal-text">Êtes-vous sûr de vouloir annuler ce rendez-vous ? Cette action est irréversible.</p>
                                                <div class="modal-buttons">
                                                    <a href="liste_rendezvous.php?annuler=<?php echo $rendezvous['rdv_id']; ?>" style="text-decoration:none;" id="confirmDelete" onclick="showDeleteConfirmation()" title="Annuler le rendez-vous" class="btn-confirm">
                                                        <span class="btn-text">Confirmer l'annulation</span>
                                                    </a>
                                                    <button type="button" class="btn-cancel" id="cancelDelete">Annuler</button>
                                                </div>
                                            </div>
                                        </div>
                                       <!-- Fenêtre contextuelle de confirmation -->
                                        <div id="confirmAddCarModal" class="car-modal" style="display: none;">
                                            <div class="car-modal-content">
                                                <div class="car-modal-header">
                                                    <h3>Confirmer la réservation</h3>
                                                    <span class="car-close-modal" id="closeModalBtn">&times;</span>
                                                </div>
                                                <div class="car-modal-body">
                                                    <div class="car-modal-icon">
                                                        <i class="fas fa-calendar-check"></i>
                                                    </div>
                                                    <p>Êtes-vous sûr de vouloir réserver ce rendez-vous ? Il sera ajouté à votre liste de rendez-vous.</p>
                                                </div>
                                                <div class="car-modal-footer">
                                                    <button class="car-btn car-btn-cancel" id="cancelrendezvous">
                                                        Annuler
                                                    </button>
                                                    <button class="car-btn car-btn-confirm" id="confirmrendezvous" data-id="<?php echo $rendezvous['rdv_id']; ?>">
                                                        Confirmer la réservation
                                                    </button>

                                                </div>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="text-center text-danger py-3">Aucun rendez-vous trouvé</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                        <!-- Pagination -->
                        <div class="table-footer">
                            <div class="pagination">
                                <button class="btn-pagination"><i class="fas fa-chevron-left"></i></button>
                                <span class="page-number">1</span>
                                <button class="btn-pagination"><i class="fas fa-chevron-right"></i></button>
                            </div>
                            <div class="table-info">
                                Affichage de 1 à 10 sur 25 entrées
                            </div>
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

        // إغلاق عند النقر خارج الإشعار
        document.addEventListener('click', (e) => {
            if (!notification.contains(e.target)) {
                hideNotification();
            }
        });
    }
     window.onload = function () {
        // ------- Modal d'annulation -------
        const annulerRdvModal = document.getElementById('annulerRdvModal');
        const cancelDeleteBtn = document.getElementById('cancelDelete');
        const confirmDeleteBtn = document.getElementById('confirmDelete');

        // Fonction pour afficher le modal d'annulation
        function showDeleteConfirmation() {
            annulerRdvModal.style.display = 'flex';
        }

        // Fonction pour cacher le modal d'annulation
        function hideDeleteConfirmation() {
            annulerRdvModal.style.display = 'none';
        }

        // Attacher les événements au modal d'annulation
        if (cancelDeleteBtn) {
            cancelDeleteBtn.addEventListener('click', hideDeleteConfirmation);
        }
        if (confirmDeleteBtn) {
            confirmDeleteBtn.addEventListener('click', function (e) {
                // Facultatif : laisser le lien rediriger
                // e.preventDefault();
                // alert("Rendez-vous annulé avec succès !");
                hideDeleteConfirmation();
            });
        }

        // ------- Modal de confirmation -------
        const confirmAddCarModal = document.getElementById('confirmAddCarModal');
        const cancelrendezvous = document.getElementById('cancelrendezvous');
        const confirmrendezvous = document.getElementById('confirmrendezvous');
        const closeModalBtn = document.getElementById('closeModalBtn');

        function showConfirmAddCarModal() {
            confirmAddCarModal.style.display = 'flex';
        }

        function hideConfirmAddCarModal() {
            confirmAddCarModal.style.display = 'none';
        }

        if (cancelrendezvous) {
            cancelrendezvous.addEventListener('click', hideConfirmAddCarModal);
        }

        if (closeModalBtn) {
            closeModalBtn.addEventListener('click', hideConfirmAddCarModal);
        }

        if (confirmrendezvous) {
            confirmrendezvous.addEventListener('click', function (e) {
                e.preventDefault();
                const rdvId = this.getAttribute('data-id');
                window.location.href = `liste_rendezvous.php?confirmer=${rdvId}`;
            });
        }

        // Exposer la fonction pour le bouton externe
        window.showDeleteConfirmation = showDeleteConfirmation;
        window.showConfirmAddCarModal = showConfirmAddCarModal;
    };
    </script>
    <!-- javaScript -->
    <script src="js/script.js"></script>
</body>
</html>
