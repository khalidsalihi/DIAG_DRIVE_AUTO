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

    // إرسال بيانات السيارة التي تم إصلاحها
    if (isset($_GET['reparation'])) {
        $reparation_id = (int)$_GET['reparation'];
        $no_difo = 'no_difo';

        // جلب بيانات السيارة
        $query = "SELECT * FROM `voiture` WHERE voiture_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $reparation_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            if ($result && mysqli_num_rows($result) > 0) {
                $voiture = mysqli_fetch_assoc($result);
            }
        }

        if (isset($voiture)) {
            $client_id = $voiture['client_id'];
            $matricule = $voiture['matricule'];
            $marque = $voiture['marque'];
            $modele = $voiture['modele'];
            $annee = $voiture['annee'];
            $couleur = $voiture['couleur'];
            $type_carburant = $voiture['type_carburant'];
            $kilometrage = $voiture['kilometrage'];
            $situation = "réparation_terminée";
            $difo = $voiture['difo'];
            $date_entree_repare = $voiture['date_entree_repare'];

            // إدخال البيانات في جدول réparation
            $query_annulee = "INSERT INTO `reparation` 
                (voiture_id, client_id, matricule, marque, modele, annee, couleur, type_carburant, kilometrage, situation, difo, date_entree_repare) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = mysqli_prepare($conn, $query_annulee);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "iisssississs",
                    $reparation_id, $client_id, $matricule, $marque, $modele,
                    $annee, $couleur, $type_carburant, $kilometrage, $situation, $difo,
                    $date_entree_repare
                );
                mysqli_stmt_execute($stmt);
            }

            // تحديث حالة difo
            $query_update = "UPDATE `voiture` SET difo = ? WHERE voiture_id = ?";
            $stmt = mysqli_prepare($conn, $query_update);

            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "si", $no_difo, $reparation_id);
                $result = mysqli_stmt_execute($stmt);

                if ($result) {
                    $_SESSION['success_msg'] = "
                    <div class='alert alert-success alert-dismissible fade show' role='alert'>
                        <div class='d-flex align-items-center'>
                            <i class='fas fa-check-circle me-2'></i>
                            <strong>Opération réussie</strong>
                        </div>
                        <hr>
                        <p class='mb-0'>
                            <i class='fas fa-car me-2'></i> La voiture a été terminée avec succès.
                        </p>
                    </div>";
                    header('Location: En_reparation.php');
                    exit();
                } else {
                    $_SESSION['error_msg'] = "
                    <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                        <div class='d-flex align-items-center'>
                            <i class='fas fa-exclamation-triangle me-2'></i>
                            <strong>Erreur technique</strong>
                        </div>
                        <hr>
                        <p class='mb-1'>
                            <i class='fas fa-info-circle me-2'></i> Échec de la terminaison de la voiture.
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
        } else {
            $_SESSION['error_msg'] = "
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <strong>Erreur :</strong> La voiture avec ID $reparation_id n'existe pas ou n'a pas pu être chargée.
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>";
        }

        header('Location: En_reparation.php');
        exit();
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
    <link rel="stylesheet" href="css/table.css">
    <link rel="stylesheet" href="css/paramter.css">
    <link rel="stylesheet" href="css/list_client.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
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
    /* Styles de base */
    .modal-content {
        border-radius: 12px;
        overflow: hidden;
        transition: all 0.3s ease;
    }

    .modal-header {
        padding: 1.2rem 1.5rem;
        background: linear-gradient(135deg,rgb(82, 243, 104) 0%, #218838 100%);
        text-align:center;
        border-top-right-radius: 8px;
        border-top-left-radius: 8px;}

    .modal-title {
        font-size: 1.29rem;
        position: relative;
        z-index: 2;
        color:#fff;
    }

    .modal-body {
        padding: 2rem;
    }

    /* Icônes et animations */
    .icon-wrapper {
        position: relative;
        width: 100px;
        height: 100px;
        margin: 0 auto;
    }

    .check-bg {
        position: absolute;
        font-size: 100px;
        opacity: 0.2;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        animation: pulse 2s infinite;
    }

    .car-icon {
        position: absolute;
        font-size: 50px;
        top: 25px;
        left: 25px;
        z-index: 2;
        color: #2c3e50;
        transform: translateX(-5px);
        transition: all 0.3s ease;
    }

    .tools-icon {
        position: absolute;
        font-size: 30px;
        top: 15px;
        right: 15px;
        z-index: 3;
        color: #f39c12;
        transform: rotate(-30deg);
        animation: toolAnimation 1.5s infinite alternate;
    }

    .confirmation-box {
        border-left: 4px solid #28a745;
        transition: all 0.3s ease;
    }

    .confirmation-box:hover {
        transform: translateY(-3px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }

    /* Boutons */
    .btn {
        font-weight: 500;
        transition: all 0.3s ease;
        border-radius: 8px;
        gap:8px;
    }

    .btn-outline-secondary {
        background: linear-gradient(135deg, rgb(231 132 132) 0%, rgb(199 15 15) 100%);
        border: 2px solid rgb(255, 255, 255);
        width: 48%;
        margin: 0 5px 0 0;
        text-align: center;
        color: #fff;
        padding:11px 30px;
    }

    .btn-success {
        background: linear-gradient(135deg,rgb(79, 236, 116) 0%, #218838 100%);
        border: none;
        box-shadow: 0 4px 6px rgba(40, 167, 69, 0.3);
        width: 48%;
        text-decoration:none;
        color:#fff;
    }

    .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 7px 14px rgba(0,0,0,0.1);
    }

    .cancel-btn:hover {
        background-color: #f8f9fa;
    }

    .confirm-btn:hover {
        box-shadow: 0 7px 14px rgba(40, 167, 69, 0.4);
    }

    /* Animations */
    @keyframes pulse {
        0% { transform: scale(1); opacity: 0.2; }
        50% { transform: scale(1.05); opacity: 0.3; }
        100% { transform: scale(1); opacity: 0.2; }
    }

    @keyframes toolAnimation {
        0% { transform: rotate(-30deg) translateY(0); }
        100% { transform: rotate(-20deg) translateY(-5px); }
    }

    /* Responsive */
    @media (max-width: 576px) {
        .modal-footer {
            flex-direction: column;
            gap: 10px;
        }

        
        .btn {
            width: 100%;
        }
    }
    /* les button repare et button view */
    .btn-view {
        background: linear-gradient(to right, #f0ed43, #cd900b);
        padding:10px 10px;
        border-radius:50%;
        margin-bottom:3px;
        }

    .btn-view:hover {
        background: linear-gradient(to right, #f0ed43, #cd900b);
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(228, 240, 67, 0.3);
    }
    .btn-repare {
        background: linear-gradient(to right,rgb(130, 240, 67),rgb(105, 205, 11));
        padding:8px 8px;
        border-radius:50%;
        margin-bottom:3px;
        color:#fff;
    }

    .btn-repare:hover {
        background: linear-gradient(to right,rgb(130, 240, 67),rgb(105, 205, 11));
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(130, 240, 67, 0.3);
    }
    .btn-repare-terminer{
        background: linear-gradient(to right,rgb(67, 240, 231),rgb(11, 199, 205));
        padding: 8px 8px;
        border-radius: 50%;
        margin-bottom: 3px;
        color: #fff;
    }
    .btn-repare-terminer:hover{
        background: linear-gradient(to right,rgb(67, 240, 231),rgb(11, 199, 205));
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(67, 220, 240, 0.3);
    }
    .footer{
        /* border:1px solid; */
        width: 100%;
        display:flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        height: auto;
        }
        /* Modal Styles */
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
     .modal-content {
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
    /* أنماط النافذة المنبثقة */
    .modal-confirmation-reparation {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    animation: fadeInModalReparation 0.3s;
    }

    .modal-content-reparation {
    background-color: #f8f9fa;
    margin: 10% auto;
    padding: 20px;
    border-radius: 8px;
    width: 400px;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
    border-top: 4px solid #28a745;
    }

    .modal-header-reparation {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    }

    .modal-header-reparation h3 {
    color: #2c3e50;
    margin: 0;
    font-size: 1.4rem;
    }

    .close-modal-reparation {
    color: #aaa;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
    }

    .close-modal-reparation:hover {
    color: #333;
    }

    .modal-body-reparation {
    text-align: center;
    padding: 20px 0;
    }

    .icon-success {
    font-size: 60px;
    color: #28a745;
    margin-bottom: 20px;
    }

    .modal-body-reparation p {
    color: #495057;
    font-size: 1.1rem;
    margin: 0;
    }

    .modal-footer-reparation {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
    }

    .btn-confirm-reparation {
    background-color: #28a745;
    color: white;
    border: none;
    padding: 8px 20px;
    border-radius: 4px;
    cursor: pointer;
    transition: background-color 0.3s;
    }

    .btn-confirm-reparation:hover {
    background-color: #218838;
    }

    .btn-cancel-reparation {
    background-color: #6c757d;
    color: white;
    border: none;
    padding: 8px 20px;
    border-radius: 4px;
    cursor: pointer;
    transition: background-color 0.3s;
    }

    .btn-cancel-reparation:hover {
    background-color: #5a6268;
    }

    @keyframes fadeInModalReparation {
    from { opacity: 0; }
    to { opacity: 1; }
    }
    /* أنماط الأيقونات المتحركة */
    .animated-check-container {
    position: relative;
    width: 120px;
    height: 120px;
    margin: 0 auto 25px;
    }

    .animated-check {
    width: 100%;
    height: 100%;
    }

    .animated-check-path {
    stroke-dasharray: 100;
    stroke-dashoffset: 100;
    animation: drawCheck 0.8s ease-in-out forwards 0.5s;
    }

    .animated-check-circle {
    stroke-dasharray: 100;
    stroke-dashoffset: 100;
    animation: drawCircle 0.8s ease-in-out forwards;
    }

    .animated-car {
    position: absolute;
    top: 50%;
    left: 30%;
    transform: translate(-50%, -50%);
    font-size: 30px;
    color: #2c3e50;
    animation: carMove 1.5s ease-in-out forwards;
    }

    .animated-tools {
    position: absolute;
    top: 50%;
    left: 70%;
    transform: translate(-50%, -50%);
    font-size: 30px;
    color: #f39c12;
    animation: toolsMove 1.5s ease-in-out forwards;
    }

    @keyframes drawCheck {
    to {
        stroke-dashoffset: 0;
    }
    }

    @keyframes drawCircle {
    to {
        stroke-dashoffset: 0;
    }
    }

    @keyframes carMove {
    0% { left: 10%; opacity: 0; }
    50% { left: 30%; opacity: 1; }
    100% { left: 30%; opacity: 1; }
    }

    @keyframes toolsMove {
    0% { left: 90%; opacity: 0; }
    50% { left: 70%; opacity: 1; }
    100% { left: 70%; opacity: 1; }
    }

    .icon-success {
    display: none; 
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
                    <!-- test this parter -->
                    <?php if(isset($success_msg)): ?>
                            <div class="alert alert-success">
                                <div class="alert-title">✔ Enregistrement réussi</div>
                                <?php echo $success_msg; ?>
                            </div>
                        <?php endif; ?>

                        <?php if(isset($error_msg)): ?>
                            <div class="alert alert-error">
                                <div class="alert-title">✖ Erreur d'enregistrement</div>
                                <?php echo $error_msg; ?>
                            </div>
                    <?php endif; ?>
                    <h1>Gestion des vehicules En reparation</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Gestion des vehicules En reparation</span>
                    </div>
                </div>
              

                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_Enrepare_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a href="generate_Enrepara_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="serch" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="client-table">
                        <thead>
                            <tr>
                                <th>Nom Complet</th>
                                <th>Téléphone</th>
                                <th>Marque</th>
                                <th>Matricule</th>
                                <th>Modele</th>
                                <th>Annee</th>
                                <th>Couleur</th>
                                <th>Type Carburant</th>
                                <th>Kilometrage</th>
                                <th>Date Réparation</th>
                                <th>Les Factures</th>
                                <th>Total ttc</th>
                                <th>Payé</th>
                                <th>Reste</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        // استعلام أساسي لجميع المركبات تحت الإصلاح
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
                                v.created_at as date_reparation,
                                c.client_id,
                                c.Nome,
                                c.Prenom,
                                c.Telephone
                            FROM voiture v
                            INNER JOIN client c ON v.client_id = c.client_id
                            WHERE v.situation = 'reparation'
                        ";

                        // إضافة شرط البحث إن وُجد
                        if (isset($_POST['serch']) && !empty(trim($_POST['serch']))) {
                            $search = mysqli_real_escape_string($conn, trim($_POST['serch']));
                            $base_query .= " AND (
                                v.matricule LIKE '%$search%' 
                                OR c.Nome LIKE '%$search%' 
                                OR c.Prenom LIKE '%$search%' 
                                OR c.Telephone LIKE '%$search%'
                                OR v.marque LIKE '%$search%'
                            )";
                        }

                        $base_query .= " ORDER BY v.created_at DESC";

                        $select_vehicles = mysqli_query($conn, $base_query);

                        if ($select_vehicles && mysqli_num_rows($select_vehicles) > 0) {
                            while ($vehicle = mysqli_fetch_assoc($select_vehicles)) {
                                $voiture_id = $vehicle['voiture_id'];
                                // $client_id = $vehicle['client_id'];
                                
                                // الفواتير
                                $stmt_invoices = mysqli_prepare($conn, "
                                    SELECT 
                                        COUNT(*) as invoices_count, 
                                        SUM(total_ttc) as total_amount, 
                                        SUM(Paye) as amount_paid 
                                    FROM facture 
                                    WHERE voiture_id = ?
                                ");
                                mysqli_stmt_bind_param($stmt_invoices, "i", $voiture_id);
                                mysqli_stmt_execute($stmt_invoices);
                                $invoices_result = mysqli_stmt_get_result($stmt_invoices);
                                $invoices_data = mysqli_fetch_assoc($invoices_result);
                                mysqli_stmt_close($stmt_invoices);
                                
                                $invoices_count = $invoices_data['invoices_count'] ?? 0;
                                $total_amount = $invoices_data['total_amount'] ?? 0;
                                $amount_paid = $invoices_data['amount_paid'] ?? 0;
                                $remaining = $total_amount - $amount_paid;
                        ?>
                            <tr>
                                <td><?= htmlspecialchars(($vehicle['Nome'] ?? '') . ' ' . ($vehicle['Prenom'] ?? '')) ?></td>
                                <td><?= htmlspecialchars($vehicle['Telephone'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['marque'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['matricule'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['modele'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['annee'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['couleur'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['type_carburant'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($vehicle['kilometrage'] ?? 'N/A') ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($vehicle['date_reparation'])) ?></td>
                                <td class="text-center"><?= $invoices_count ?></td>
                                <td class="text-right"><?= number_format($total_amount, 2) ?> DH</td>
                                <td style="color:green;" class="text-right"><?= number_format($amount_paid, 2) ?> DH</td>
                                <td style="color:red;" class="text-right <?= ($remaining > 0) ? 'text-danger fw-bold' : 'text-success' ?>">
                                    <?= number_format($remaining, 2) ?> DH
                                </td>
                                <td class="actions">
                                        <a href="details_vehicle.php?voiture_id=<?= $vehicle['voiture_id'] ?>" class="btn-view" title="Voir détails" style="text-decoration:none;">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <button class="btn btn-sm btn-repare-terminer" title="Terminer réparation" onclick="openRéparation(<?= $voiture_id ?>)">
                                            <i class="fas fa-tools" style="color: #fff;"></i>
                                        </button>
                                        <button class="btn btn-sm btn-repare"
                                            title="Creer facture" 
                                            onclick="openReparation(<?= $voiture_id ?>)">
                                            <i class="fas fa-money-bill-wave"></i>
                                        </button>
                                </td>
                            </tr>
                        <?php
                            }
                        } else {
                            echo '<tr><td colspan="16" class="text-center text-danger py-3">Aucun véhicule en réparation trouvé</td></tr>';
                        }
                        ?>
                        </tbody>
                        <!-- Modal de confirmation de la creation d'un facture -->
                        <div id="archiveConfirmationModal" class="modal fade" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow-lg">
                                    <div class="modal-header bg-gradient-success text-white border-0 position-relative">
                                        <div class="position-absolute top-0 start-0 w-100 h-100 bg-success opacity-10"></div>
                                        <h5 class="modal-title fw-bold z-1">
                                            <i class="fas fa-file-invoice me-2"></i> Création Facture
                                        </h5>
                                        <button type="button" style="margin:0 0 0 3px;" class="btn-close btn-close-white z-1" id="cancelDelete" data-bs-dismiss="modal" aria-label="Close">X</button>
                                    </div>
                                    
                                    <div class="modal-body text-center py-4 px-5">
                                        <div class="icon-wrapper mb-4">
                                            <div class="check-bg animate__animated animate__pulse">
                                                <i class="fas fa-file-invoice-dollar text-success"></i>
                                            </div>
                                            <i class="fas fa-car-side text-primary car-icon"></i>
                                            <i class="fas fa-money-bill-wave text-success money-icon"></i>
                                        </div>
                                        
                                        <h4 class="fw-bold text-dark mb-3">Prêt à générer la facture</h4>
                                        <p class="text-muted mb-4">La réparation est terminée, vous pouvez maintenant créer la facture pour le client.</p>
                                        
                                        <div class="confirmation-box bg-light p-3 rounded mb-4">
                                            <p class="fw-semibold mb-0">
                                                <i class="fas fa-question-circle text-primary me-2"></i>
                                                Êtes-vous sûr de vouloir créer cette facture ?
                                            </p>
                                            <small class="text-muted">La facture sera envoyée au client</small>
                                        </div>
                                    </div>
                                    
                                    <div class="footer">
                                        <button type="button" id="cancelDeletet" class="btn btn-outline-secondary px-4 py-2 me-3 cancel-btn" data-bs-dismiss="modal">
                                            <i class="fas fa-times me-2"></i> Annuler
                                        </button>
                                        <a href="#" class="btn btn-success px-4 py-2 confirm-btn" id="confirmDelete">
                                            <i class="fas fa-file-invoice me-2"></i> Créer Facture
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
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
                       <!-- Modal تأكيد إنهاء الإصلاح -->
                        <div id="confirmationFinReparationModal" class="modal-confirmation-reparation">
                        <div class="modal-content-reparation">
                            <div class="modal-header-reparation">
                            <h3>Confirmation de fin de réparation</h3>
                            <span class="close-modal-reparation">&times;</span>
                            </div>
                            <div class="modal-body-reparation">
                            <div class="animated-check-container">
                                <svg class="animated-check" viewBox="0 0 24 24">
                                <path class="animated-check-path" fill="none" stroke="#28a745" stroke-width="3" d="M3,12 l5,5 l10,-10"/>
                                <circle class="animated-check-circle" cx="12" cy="12" r="10" fill="none" stroke="#28a745" stroke-width="2"/>
                                </svg>
                                <i class="fas fa-car animated-car"></i>
                                <i class="fas fa-tools animated-tools"></i>
                            </div>
                            <p>Êtes-vous sûr que la réparation du véhicule est bien terminée ?</p>
                            </div>
                            <div class="modal-footer-reparation">
                            <a href=""
                             class="btn-confirm-reparation" style="text-decoration: none;" id="confirmReparation">
                             Confirmer
                            </a>
                            <button class="btn-cancel-reparation">Annuler</button>
                            </div>
                        </div>
                        </div>
    <!-- javaScript -->
    <script>
        // Fonction pour afficher le modal
        function openReparation(voitureId) {
            document.getElementById('archiveConfirmationModal').style.display = 'flex';
            const confirmBtn = document.getElementById('confirmDelete');
            confirmBtn.href = 'facture.php?reparation=' + voitureId;
        }
        
        // Fonction pour cacher le modal
        function hideDeleteConfirmation() {
            document.getElementById('archiveConfirmationModal').style.display = 'none';
        }
        
        // Écouteurs d'événements
        document.getElementById('cancelDelete').addEventListener('click', hideDeleteConfirmation);
        document.getElementById('cancelDeletet').addEventListener('click', hideDeleteConfirmation);
        
        // ==========================
       // فتح النافذة المنبثقة مع تمرير voitureId
        let selectedVoitureId = null;
        function openRéparation(voitureId) {
            selectedVoitureId = voitureId; // حفظ المعرف لاستخدامه لاحقًا
            const modal = document.getElementById('confirmationFinReparationModal');
            modal.style.display = 'block';
        }

        // إغلاق النافذة المنبثقة
        document.querySelector('.close-modal-reparation').addEventListener('click', function() {
            const modal = document.getElementById('confirmationFinReparationModal');
            modal.style.display = 'none';
        });

        // زر الإلغاء
        document.querySelector('.btn-cancel-reparation').addEventListener('click', function() {
            const modal = document.getElementById('confirmationFinReparationModal');
            modal.style.display = 'none';
        });

        // زر التأكيد
        document.querySelector('.btn-confirm-reparation').addEventListener('click', function() {
            if (selectedVoitureId !== null) {
                const confirmBtnReparation = document.getElementById('confirmReparation');
                confirmBtnReparation.href = 'En_reparation.php?reparation=' + selectedVoitureId;
                // alert('La réparation a été marquée comme terminée avec succès !');
                const modal = document.getElementById('confirmationFinReparationModal');
                modal.style.display = 'none';
            } else {
                alert('Erreur : voitureId introuvable.');
            }
        });

        // إغلاق النافذة عند النقر خارجها
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('confirmationFinReparationModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });

    </script>
    <script src="js/script.js"></script>
</body>
</html>  