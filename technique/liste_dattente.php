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

   // إرسال بيانات السيارة للإصلاح
    if(isset($_GET['reparation'])) {
        $reparation_id = (int)$_GET['reparation'];
        $reparation = 'reparation';
        $no_difo = 'no_difo';


        // استعلام محمي ضد حقن SQL
        $query = "UPDATE `voiture` SET situation = ? , date_entree_repare = NOW(), difo = ? WHERE voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssi" , $reparation, $no_difo, $reparation_id);
            $result = mysqli_stmt_execute($stmt);
            
            if($result) {
                // رسالة النجاح التفصيلية
                $_SESSION['success_msg'] = "
                <div class='alert alert-success alert-dismissible fade show' role='alert'>
                    <div class='d-flex align-items-center'>
                        <i class='fas fa-check-circle me-2'></i>
                        <strong>Opération réussie</strong>
                    </div>
                    <hr>
                    <p class='mb-0'>
                        <i class='fas fa-car me-2'></i> La voiture a été envoyée en réparation avec succès.
                    </p>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>";
                
                header('Location: liste_dattente.php');
                exit();
            } else {
                // رسالة الخطأ التفصيلية
                $_SESSION['error_msg'] = "
                <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                    <div class='d-flex align-items-center'>
                        <i class='fas fa-exclamation-triangle me-2'></i>
                        <strong>Erreur technique</strong>
                    </div>
                    <hr>
                    <p class='mb-1'>
                        <i class='fas fa-info-circle me-2'></i> Échec de l'envoi en réparation.
                    </p>
                    <ul class='mb-1 ps-3'>
                        <li>Vérifiez la connexion à la base de données</li>
                        <li>Contactez le support technique</li>
                        <li>Code d'erreur: " . mysqli_errno($conn) . "</li>
                    </ul>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>";
            }
        } else {
            $_SESSION['error_msg'] = "
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <div class='d-flex align-items-center'>
                    <i class='fas fa-database me-2'></i>
                    <strong>Erreur de préparation</strong>
                </div>
                <hr>
                <p class='mb-0'>
                    <i class='fas fa-bug me-2'></i> Erreur dans la requête SQL: " . htmlspecialchars(mysqli_error($conn)) . "
                </p>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>";
        }
        
        // إعادة التوجيه مع رسائل الخطأ
        header('Location: liste_dattente.php');
        exit();
    }
    // جلب بينات السيارت تم تعديل عليها و إرسالها إلى جدوال إلغاء الإصلاحات
    if(isset($_GET['Cancel'])) {
        $cancel_id = (int)$_GET['Cancel'];
        $no_difo = 'no_difo';

        
        // بدء جلسة إذا لم تكن بدأت
        if(session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        // جلب بيانات السيارة
        $query = "SELECT * FROM `voiture` WHERE voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $cancel_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            if ($result && mysqli_num_rows($result) > 0) {
                $voiture = mysqli_fetch_assoc($result);
            }
        }
        $client_id = $voiture['client_id'] ?? null;


        // إرسال بينات السيارة إلى خدوال reparation_annulee

        $query_annulee = "INSERT INTO `reparation_annulee` (voiture_id, client_id) VALUES (?, ?)";
        $stmt = mysqli_prepare($conn, $query_annulee);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ii", $cancel_id, $client_id);
            mysqli_stmt_execute($stmt);
        }

        // استعلام محمي ضد حقن SQL
        $query_update = "UPDATE `voiture` SET difo = ? WHERE voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query_update);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "si" , $no_difo, $cancel_id);
            $result = mysqli_stmt_execute($stmt);
            
            if($result) {
                // رسالة النجاح التفصيلية
                $_SESSION['success_msg'] = "
                <div class='alert alert-success alert-dismissible fade show' role='alert'>
                    <div class='d-flex align-items-center'>
                        <i class='fas fa-check-circle me-2'></i>
                        <strong>Opération réussie</strong>
                    </div>
                    <hr>
                    <p class='mb-0'>
                        <i class='fas fa-car me-2'></i> La voiture a été envoyée en réparation avec succès.
                    </p>
                </div>";
                
                header('Location: liste_dattente.php');
                exit();
            } else {
                // رسالة الخطأ التفصيلية
                $_SESSION['error_msg'] = "
                <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                    <div class='d-flex align-items-center'>
                        <i class='fas fa-exclamation-triangle me-2'></i>
                        <strong>Erreur technique</strong>
                    </div>
                    <hr>
                    <p class='mb-1'>
                        <i class='fas fa-info-circle me-2'></i> Échec de l'envoi en réparation.
                    </p>
                    <ul class='mb-1 ps-3'>
                        <li>Vérifiez la connexion à la base de données</li>
                        <li>Contactez le support technique</li>
                        <li>Code d'erreur: " . mysqli_errno($conn) . "</li>
                    </ul>
                </div>";
            }
        } else {
            $_SESSION['error_msg'] = "
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <div class='d-flex align-items-center'>
                    <i class='fas fa-database me-2'></i>
                    <strong>Erreur de préparation</strong>
                </div>
                <hr>
                <p class='mb-0'>
                    <i class='fas fa-bug me-2'></i> Erreur dans la requête SQL: " . htmlspecialchars(mysqli_error($conn)) . "
                </p>
            </div>";
        }
        
        // إعادة التوجيه مع رسائل الخطأ
        header('Location: liste_dattente.php');
        exit();
    }
                   // <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                    // <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                    // <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 59.40%, 57.50%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/table.css">
    <link rel="stylesheet" href="css/paramter.css">
    <link rel="stylesheet" href="css/list_client.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <!-- <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script> -->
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
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
    
    .elegant-form-container {
        background: white;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        width: 400px;
        max-width: 90%;
    }
    
    .elegant-form-title {
        text-align: center;
        color: #e74c3c;
        margin-bottom: 20px;
        font-size: 1.5em;
    }
    
    .confirmation-content {
        text-align: center;
        margin-bottom: 25px;
    }
    
    .confirmation-icon {
        margin-bottom: 15px;
    }
    
    .confirmation-message {
        font-size: 1.1em;
        margin-bottom: 10px;
        color: #333;
    }
    
    .confirmation-warning {
        font-size: 0.9em;
        color: #e74c3c;
        font-weight: bold;
    }
    
    .confirmation-actions {
        display: flex;
        justify-content: space-between;
        gap: 15px;
    }
    
    .elegant-cancel-btn, .elegant-delete-btn {
        flex: 1;
        padding: 12px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
    }
    
    .elegant-cancel-btn {
        background-color: #ecf0f1;
        color: #7f8c8d;
    }
    
    .elegant-cancel-btn:hover {
        background-color: #bdc3c7;
    }
    
    .elegant-delete-btn {
        background-color: #e74c3c;
        color: white;
        text-decoration:none;
    }
    
    .elegant-delete-btn:hover {
        background-color: #c0392b;
        text-decoration:none;
    }
    
    .btn-text {
        margin-right: 8px;
    }
    
    .btn-icon {
        font-size: 1.1em;
    }
    /* style de confirmation */
    /* Animation de succès */
    .success-animation {
        margin: 0 auto;
        width: 80px;
        height: 80px;
    }

    .checkmark {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        display: block;
        stroke-width: 3;
        stroke: #28a745;
        stroke-miterlimit: 10;
        box-shadow: 0 0 0 rgba(40, 167, 69, 0.4);
        animation: fill .4s ease-in-out .4s forwards, scale .3s ease-in-out .9s both;
    }

    .checkmark__circle {
        stroke-dasharray: 166;
        stroke-dashoffset: 166;
        stroke-width: 3;
        stroke-miterlimit: 10;
        stroke: #28a745;
        fill: none;
        animation: stroke .6s cubic-bezier(0.65, 0, 0.45, 1) forwards;
    }

    .checkmark__check {
        transform-origin: 50% 50%;
        stroke-dasharray: 48;
        stroke-dashoffset: 48;
        animation: stroke .3s cubic-bezier(0.65, 0, 0.45, 1) .8s forwards;
    }

    @keyframes stroke {
        100% {
            stroke-dashoffset: 0;
        }
    }

    @keyframes scale {
        0%, 100% {
            transform: none;
        }
        50% {
            transform: scale3d(1.1, 1.1, 1);
        }
    }

    @keyframes fill {
        100% {
            box-shadow: inset 0 0 0 100px rgba(40, 167, 69, 0.1);
        }
    }

    /* Styles modernes pour la modal */
    .modal-content {
        border-radius: 12px;
        overflow: hidden;
        transition: all 0.3s ease;
    }

    .modal-header {
        padding: 1.2rem 1.5rem;
    }

    .modal-title {
        font-size: 1.27rem;
        color: #28a745;
        text-align:center;
    }

    .modal-body {
        padding: 2rem;
    }

    .progress-info {
        background-color: rgba(40, 167, 69, 0.1);
        transition: all 0.3s ease;
    }

    .btn_footer{
        width: 100%;
        height: auto;
        /* border:1px solid; */
        display:flex;
        flex-direction:row;
        align-items: center;
        justify-content: center;
    }
    .btn_con{
        width: 50%;
        height: 100%;
        color:#fff;
        text-decoration:none;
        background-color: #28a745;
        border: none;
        padding: 0.5rem 0.5rem;
        font-weight: 500;
        transition: all 0.3s ease;
        border-radius:8px;
        text-align:center;
        margin:0 0 0 3px;
    }
    .btn_con:hover{
        background-color: #218838;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        margin:0 0 0 3px;
    }
    /* dipane pupap confirmer*/
    .modal-content {
        border-radius: 12px;
        overflow: hidden;
        transition: all 0.3s ease;
        width: 800px;
        margin: auto;
        text-align: center;
        margin-top: 15vh;
    }  
     /* تصميم النافذة المنبثقة للإلغاء */
    .cancel-repair-modal {
        display: none;
        position: fixed;
        z-index: 1050;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        overflow: hidden;
        background-color: rgba(0,0,0,0.5);
    }

    .cancel-repair-content {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        margin: 10% auto;
        padding: 25px;
        border-radius: 10px;
        box-shadow: 0 5px 30px rgba(0,0,0,0.3);
        width: 400px;
        max-width: 90%;
        border: none;
        position: relative;
        animation: modalFadeIn 0.3s;
    }

    @keyframes modalFadeIn {
        from {opacity: 0; transform: translateY(-50px);}
        to {opacity: 1; transform: translateY(0);}
    }

    .cancel-repair-header {
        border-bottom: 1px solid #dee2e6;
        padding-bottom: 15px;
        margin-bottom: 20px;
    }

    .cancel-repair-title {
        color: #dc3545;
        font-size: 1.5rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .cancel-repair-body {
        padding: 15px 0;
        font-size: 1.1rem;
        color: #495057;
    }

    .cancel-repair-footer {
        border-top: 1px solid #dee2e6;
        padding-top: 20px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .cancel-repair-btn {
        padding: 8px 20px;
        border-radius: 5px;
        font-weight: 500;
        transition: all 0.2s;
        border: none;
    }

    .cancel-repair-confirm {
        background-color: #dc3545;
        color: white;
    }

    .cancel-repair-confirm:hover {
        background-color: #c82333;
        transform: translateY(-2px);
    }

    .cancel-repair-cancel {
        background-color: #6c757d;
        color: white;
    }

    .cancel-repair-cancel:hover {
        background-color: #5a6268;
        transform: translateY(-2px);
    }

    .fab-danger {
    background: linear-gradient(135deg, #e74c3c, #c0392b);
    box-shadow: 0 4px 12px rgba(231, 76, 60, 0.3);
    }
    .fab-danger:hover{
        background: linear-gradient(135deg, #c0392b, #e74c3c);
    }
    /* la parter de modal view ditail voiture */
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
     .modals-contents {
        background-color: #f8f9fa;
        margin: 1% auto;
        padding: 0;
        width: 80%;
        max-width: 900px;
        border-radius: 8px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        overflow: hidden;
    } 

    .modal-header {
        padding: 15px 20px;
        background: linear-gradient(135deg,rgb(219, 52, 52),rgb(185, 106, 41));
        color: white;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h2 {
        margin: 0;
        font-size: 1.5em;
    }

    .close {
        font-size: 28px;
        font-weight: bold;
        cursor: pointer;
    }

    .close:hover {
        color: #ecf0f1;
    }

    .modal-body {
        padding: 20px;
        max-height: 70vh;
        overflow-y: auto;
    }

    /* Client Info Grid */
    .client-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .info-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .financial-section {
        background: #f1f8e9;
    }

    .info-section h3 {
        margin-top: 0;
        color: #2c3e50;
        font-size: 1.2em;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }

    .info-row {
        display: flex;
        margin: 10px 0;
    }

    .info-label {
        font-weight: 600;
        min-width: 150px;
        color: #7f8c8d;
    }

    .info-value {
        color: #2c3e50;
    }

    .highlight .info-value {
        font-weight: bold;
        color: #e74c3c;
    }
     /* Vehicles Section */
    .vehicles-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .vehicles-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        gap: 15px;
        margin-top: 15px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 12px;
        border-radius: 5px;
        border-left: 4px solid #3498db;
    }

    .vehicle-card h4 {
        margin: 0 0 8px 0;
        color: #2c3e50;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
        font-size: 0.9em;
    }

    .vehicle-detail-label {
        font-weight: 600;
        min-width: 80px;
        color: #7f8c8d;
    }

    /* Modal Footer */
    .modal-footer {
        padding: 15px 20px;
        background: #ecf0f1;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .btn-print, .btn-close {
        padding: 8px 15px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        font-weight: 500;
    }

    .btn-print {
        background-color: #3498db;
        color: white;
    }

    .btn-close {
        background-color: #95a5a6;
        color: white;
    }

    /* Animations */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    .loading {
    text-align: center;
    padding: 20px;
    color: #666;
    }

    .error {
        text-align: center;
        padding: 20px;
        color: #e74c3c;
    }

    .error i {
        font-size: 24px;
        margin-bottom: 10px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 10px;
        border-left: 4px solid #3498db;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
    }

    .vehicle-detail-label {
        font-weight: bold;
        min-width: 120px;
        color: #7f8c8d;
    }
    .modal-content h2 {
        color: #f7eded;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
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
            <!-- في قسم content داخل الصفحة -->
            <div class="content">
                <div class="page-header">
                    <h1>Gestion de liste d'attente</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Gestion de liste d'attente</span>
                    </div>
                </div>
                <?php
                // بدء الجلسة
                if(session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                // عرض رسائل النجاح
                if(isset($_SESSION['success_msg'])) {
                    echo $_SESSION['success_msg'];
                    unset($_SESSION['success_msg']);
                }

                // عرض رسائل الخطأ
                if(isset($_SESSION['error_msg'])) {
                    echo $_SESSION['error_msg'];
                    unset($_SESSION['error_msg']);
                }
                ?>

                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_LD_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a  href="generate_LD_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="serch" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>

                   <div class="table-responsive">
                        <table class="client-table table table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Nom Complet</th>
                                    <th>Téléphone</th>
                                    <th>Marque</th>
                                    <th>Matricule</th>
                                    <th>Modèle</th>
                                    <th>Année</th>
                                    <th>Couleur</th>
                                    <th>Type Carburant</th>
                                    <th>Kilométrage</th>
                                    <th>Date entre liste dattente</th>
                                    <th>Les Factures</th>
                                    <th>Total ttc</th>
                                    <th>Payé</th>
                                    <th>Reste</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php
                            // الاستعلام الأساسي
                            $base_query = "
                                SELECT
                                    v.voiture_id,
                                    v.marque,
                                    v.matricule,
                                    v.modele,
                                    v.annee,
                                    v.couleur,
                                    v.type_carburant,
                                    v.kilometrage,
                                    v.date_entre_lise_dattente AS date_reparation,
                                    c.client_id,
                                    c.Nome,
                                    c.Prenom,
                                    c.Telephone
                                FROM voiture v
                                INNER JOIN client c ON v.client_id = c.client_id
                                WHERE v.difo = 'difo'
                            ";

                            // شرط البحث
                            if (!empty($_POST['serch'] ?? '')) {
                                $s = mysqli_real_escape_string($conn, trim($_POST['serch']));
                                $base_query .= " AND (
                                    v.matricule LIKE '%$s%' OR
                                    c.Nome     LIKE '%$s%' OR
                                    c.Prenom   LIKE '%$s%' OR
                                    c.Telephone LIKE '%$s%' OR
                                    v.marque   LIKE '%$s%'
                                )";
                            }

                            $base_query .= " ORDER BY v.created_at DESC";

                            $select_vehicles = mysqli_query($conn, $base_query);

                            if ($select_vehicles && mysqli_num_rows($select_vehicles) > 0):
                                while ($veh = mysqli_fetch_assoc($select_vehicles)):
                                    $voiture_id = (int)$veh['voiture_id'];
                                    // جلب بيانات الفواتير عن طريق voiture_id
                                    $stmt_inv = mysqli_prepare($conn, "
                                        SELECT
                                            COUNT(*)    AS invoices_count,
                                            SUM(total_ttc) AS total_amount,
                                            SUM(Paye)      AS amount_paid
                                        FROM facture
                                        WHERE voiture_id = ?
                                    ");
                                    mysqli_stmt_bind_param($stmt_inv, "i", $voiture_id);
                                    mysqli_stmt_execute($stmt_inv);
                                    $inv = mysqli_stmt_get_result($stmt_inv)->fetch_assoc();
                                    mysqli_stmt_close($stmt_inv);

                                    $count_inv   = $inv['invoices_count'] ?? 0;
                                    $sum_ttc     = $inv['total_amount']    ?? 0;
                                    $sum_paid    = $inv['amount_paid']     ?? 0;
                                    $remaining   = $sum_ttc - $sum_paid;
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($veh['Nome'] . ' ' . $veh['Prenom']) ?></td>
                                    <td><?= htmlspecialchars($veh['Telephone']) ?></td>
                                    <td><?= htmlspecialchars($veh['marque']) ?></td>
                                    <td><?= htmlspecialchars($veh['matricule']) ?></td>
                                    <td><?= htmlspecialchars($veh['modele']) ?></td>
                                    <td><?= htmlspecialchars($veh['annee']) ?></td>
                                    <td><?= htmlspecialchars($veh['couleur']) ?></td>
                                    <td><?= htmlspecialchars($veh['type_carburant']) ?></td>
                                    <td><?= htmlspecialchars($veh['kilometrage']) ?> km</td>
                                    <td><?= date('d/m/Y H:i', strtotime($veh['date_reparation'])) ?></td>
                                    <td class="text-center"><?= $count_inv ?></td>
                                    <td class="text-right"><?= number_format($sum_ttc, 2) ?> DH</td>
                                    <td style="color:green;" class="text-right"><?= number_format($sum_paid, 2) ?> DH</td>
                                    <td style="color:red;" class="text-right <?= $remaining > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                                        <?= number_format($remaining, 2) ?> DH
                                    </td>
                                    <td class="actions">
                                        <div class="btn-group">
                                            <a href="details_vehicle.php?voiture_id=<?= $veh['voiture_id'] ?>" class="btn btn-primary btn-sm btn-Edit" style="text-decoration:none; border-radius:8px;padding:15px 55px;margin:0 0 10px 0;" title="Voir détails" style="text-decoration:none;">
                                                <i class="fas fa-eye"></i>view
                                            </a>
                                            <button style="border-radius:8px;padding:15px 55px;margin: 10px 0 0 0;"
                                                class="btn btn-primary btn-sm btn-view"
                                                title="Réparation" 
                                                onclick="openReparation(<?= $voiture_id ?>)">
                                                <i class="fas fa-tools"></i> Réparation
                                            </button>
                                            <button style="border-radius:8px;padding:15px 55px;margin: 10px 0 0 0;"
                                                class="btn btn-primary btn-sm btn-view fab-danger"
                                                title="Annuler la réparation" 
                                                data-tooltip="Annuler la réparation"
                                                onclick="openCancelRepairModal(<?= $voiture_id ?>)">
                                                <i class="fas fa-times-circle"></i> Annuler
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php
                                endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="16" class="text-center text-danger py-3">
                                        Aucun véhicule en réparation trouvé
                                    </td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Modal unique -->
                    <div class="modal fade" id="deleteConfirmationModal" tabindex="-1">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow-lg" style="padding:0px;">
                                <div class="modal-header bg-success text-white border-0">
                                    <h5 class="modal-title fw-bold" style="color:#fff;">
                                        <i class="fas fa-check-circle me-2"></i>Confirmation de Réparation
                                    </h5>
                                    <!-- <button type="button" class="btn-close btn-close-white" style="color:#fff;" data-bs-dismiss="modal"></button> -->
                                </div>
                                <div class="modal-body text-center py-4">
                                    <div class="success-animation mb-4">
                                        <svg class="checkmark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
                                            <circle class="checkmark__circle" cx="26" cy="26" r="25" fill="none"/>
                                            <path class="checkmark__check" fill="none" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
                                        </svg>
                                    </div>
                                    <h4 class="fw-bold text-success mb-3">Réparation confirmée</h4>
                                    <p class="text-muted mb-0">Le véhicule a été envoyé en réparation avec succès.</p>
                                    <p class="text-muted">Les données ont été archivées dans l'historique des interventions.</p>
                                    <div class="d-flex justify-content-center mt-3">
                                        <div class="progress-info bg-light-success p-2 rounded">
                                            <i class="fas fa-clock text-success me-2"></i>
                                            <span class="text-success fw-semibold">Redirection en cours...</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="btn_footer">
                                    <button
                                        type="button"
                                        class="elegant-cancel-btn"
                                        id="cancelDelete"
                                        data-bs-dismiss="modal">
                                        <i class="fas fa-times"></i> Annuler
                                    </button>
                                    <a
                                        href="#"
                                        id="confirmDelete"
                                        class="btn_con">
                                        <i class="fas fa-thumbs-up me-2"></i> Confirmer
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Fenêtre d'annulation de réparation -->
                    <div id="cancelRepairModal" class="cancel-repair-modal">
                    <div class="cancel-repair-content">
                        <div class="cancel-repair-header">
                        <h3 class="cancel-repair-title">
                            <i class="fas fa-exclamation-triangle"></i>
                            Confirmation de l'annulation
                        </h3>
                        </div>
                        <div class="cancel-repair-body">
                        <p>Êtes-vous sûr de vouloir annuler la réparation de ce véhicule ?</p>
                        <p class="text-muted">Cette action est irréversible.</p>
                        </div>
                        <div class="cancel-repair-footer">
                        <button class="cancel-repair-btn cancel-repair-cancel" onclick="closeCancelRepairModal()">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <a
                            href="#" 
                            id="confirmCancel" style="text-decoration:none;"
                            class="cancel-repair-btn cancel-repair-confirm" onclick="confirmCancelRepair()">
                            <i class="fas fa-check"></i> Confirmer l'annulation
                        </a>
                        </div>
                    </div>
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
    <!-- javaScript -->
      <!-- Bootstrap 5 JS Bundle -->
                    <script>
                        // يفتح المودال ويحدّث رابط التأكيد
                        function openReparation(voitureId) {
                            const modalEl = document.getElementById('deleteConfirmationModal');
                            const confirmBtn = document.getElementById('confirmDelete');
                            confirmBtn.href = 'liste_dattente.php?reparation=' + voitureId;

                            const bsModal = new bootstrap.Modal(modalEl);
                            bsModal.show();
                        }

                        // يمكن إضافة إيماءات للغلق حسب الحاجة
                        document.getElementById('cancelDelete').addEventListener('click', () => {
                            const modalEl = document.getElementById('deleteConfirmationModal');
                            bootstrap.Modal.getInstance(modalEl).hide();
                        });
                        // Variable pour stocker l'identifiant du véhicule
                       let currentVehicleId = null;

                        // Ouvrir la fenêtre d'annulation
                        function openCancelRepairModal(vehicleId) {
                        currentVehicleId = vehicleId;
                        document.getElementById('cancelRepairModal').style.display = 'block';
                        document.body.style.overflow = 'hidden'; // Désactiver le défilement lors de l'ouverture de la fenêtre

                        // Mettre à jour le lien de confirmation
                        const confirmCancelBtn = document.getElementById('confirmCancel');
                        confirmCancelBtn.href = 'liste_dattente.php?Cancel=' + currentVehicleId;
                        }

                        // Confirmer l'annulation
                        function confirmCancelRepair() {
                        if (!currentVehicleId) return;

                        // Afficher le chargement
                        const confirmBtn = document.querySelector('.cancel-repair-confirm');
                        confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Annulation en cours...';
                        // confirmBtn.disabled = true;

                        // Vous pouvez aussi rediriger manuellement si nécessaire :
                        // window.location.href = 'liste_dattente.php?Cancel=' + currentVehicleId;
                        }

                        // Fermer la fenêtre d'annulation
                        function closeCancelRepairModal() {
                        document.getElementById('cancelRepairModal').style.display = 'none';
                        document.body.style.overflow = 'auto'; // Réactiver le défilement
                        }

                        // Fermer la fenêtre en cliquant à l'extérieur
                        window.onclick = function(event) {
                        const modal = document.getElementById('cancelRepairModal');
                        if (event.target === modal) {
                            closeCancelRepairModal();
                        }
                        }

                        // Fermer la fenêtre avec la touche Échap
                        document.addEventListener('keydown', function(event) {
                        if (event.key === 'Escape') {
                            closeCancelRepairModal();
                        }
                        });
                        // les messages de succes et d'erreur and messages d' assucces 
                        class FlashMessage {
                        constructor() {
                            this.init();
                        }
                        
                        init() {
                            this.setupAutoDismiss();
                            this.setupCloseButtons();
                        }
                        
                        setupAutoDismiss() {
                            document.querySelectorAll('.alert-dismissible').forEach(alert => {
                                const isError = alert.classList.contains('alert-danger');
                                this.dismissAfter(alert, isError ? 8000 : 5000);
                            });
                        }
                        
                        setupCloseButtons() {
                            document.addEventListener('click', (e) => {
                                if (e.target.closest('.btn-close')) {
                                    this.hideAlert(e.target.closest('.alert'));
                                }
                            });
                        }
                        
                        dismissAfter(alert, delay) {
                            setTimeout(() => this.hideAlert(alert), delay);
                        }
                        
                        hideAlert(alert) {
                            alert.style.opacity = '0';
                            setTimeout(() => alert.remove(), 300);
                        }
                    }

                    // تشغيل عند تحميل الصفحة
                    document.addEventListener('DOMContentLoaded', () => new FlashMessage());
                    </script>

    <script src="js/script.js"></script>
    <script src="js/bootstrap.js"></script>
</body>
</html>  