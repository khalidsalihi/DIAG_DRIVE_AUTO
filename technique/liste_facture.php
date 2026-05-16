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

    // التأكد من وجود الجدول
function table_exists($conn, $table_name) {
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$table_name'");
    return $result && mysqli_num_rows($result) > 0;
}

// تحضير آمن مع التحقق
function safe_query($conn, $sql, $context) {
    $res = mysqli_query($conn, $sql);
    if (!$res) {
        throw new Exception("Erreur [$context] : " . mysqli_error($conn));
    }
    return $res;
}

if (isset($_GET['delet'])) {
    $delet_id = (int)$_GET['delet'];

    // تحقق من وجود الفاتورة
    $stmt = $conn->prepare("SELECT facture_id FROM facture WHERE facture_id = ?");
    $stmt->bind_param("i", $delet_id);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows === 0) {
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Facture introuvable',
            'message' => 'La facture spécifiée est introuvable.',
            'icon' => '✗',
            'details' => ['Référence' => $delet_id]
        ];
        header("Location: liste_facture.php");
        exit;
    }
    $stmt->close();

    // بدء المعاملة
    mysqli_begin_transaction($conn);
    mysqli_autocommit($conn, false);

    try {
        // 1. أرشفة الفاتورة
        if (table_exists($conn, 'facture_archive')) {
            safe_query($conn, "DELETE FROM facture_archive WHERE facture_id = $delet_id", "delete facture_archive");
            safe_query($conn, "INSERT INTO facture_archive SELECT * FROM facture WHERE facture_id = $delet_id", "archive facture");
        }

        // 2. أرشفة المدفوعات
        if (table_exists($conn, 'paiement_archive')) {
            safe_query($conn, "DELETE FROM paiement_archive WHERE facture_id = $delet_id", "delete paiement_archive");
            safe_query($conn, "
                INSERT INTO paiement_archive 
                SELECT * FROM paiements WHERE facture_id = $delet_id", 
                "archive paiements");
        }

        // 3. أرشفة تفاصيل الفاتورة
        if (table_exists($conn, 'facture_details') && table_exists($conn, 'facture_details_archive')) {
            safe_query($conn, "DELETE FROM facture_details_archive WHERE facture_id = $delet_id", "delete details_archive");
            safe_query($conn, "
                INSERT INTO facture_details_archive 
                SELECT * FROM facture_details WHERE facture_id = $delet_id", 
                "archive details");
        }

        // 4. حذف البيانات الأصلية
        safe_query($conn, "DELETE FROM paiements WHERE facture_id = $delet_id", "delete paiements");
        if (table_exists($conn, 'facture_details')) {
            safe_query($conn, "DELETE FROM facture_details WHERE facture_id = $delet_id", "delete details");
        }
        safe_query($conn, "DELETE FROM facture WHERE facture_id = $delet_id", "delete facture");

        // تأكيد
        mysqli_commit($conn);

        $_SESSION['notification'] = [
            'type' => 'success',
            'title' => 'Suppression réussie',
            'message' => 'La facture et toutes ses données ont été archivées et supprimées avec succès.',
            'icon' => '✓',
            'details' => [
                'Facture N°' => $delet_id,
                'Date' => date('d/m/Y H:i'),
                'Archivage facture' => table_exists($conn, 'facture_archive') ? 'Oui' : 'Non',
                'Archivage paiements' => table_exists($conn, 'paiement_archive') ? 'Oui' : 'Non',
                'Archivage détails' => table_exists($conn, 'facture_details_archive') ? 'Oui' : 'Non'
            ]
        ];

    } catch (Exception $e) {
        mysqli_rollback($conn);
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur de suppression',
            'message' => 'Une erreur est survenue : ' . $e->getMessage(),
            'icon' => '✗',
            'details' => [
                'Référence' => $delet_id,
                'Erreur' => mysqli_error($conn)
            ]
        ];
    }

    header("Location: liste_facture.php");
    exit;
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
    /* Animation */
    @import url('https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css');

    /* Modal */
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.7);
        backdrop-filter: blur(5px);
        animation: fadeIn 0.3s;
    }

    .modal-content {
        background: white;
        margin: 10% auto;
        padding: 0;
        height: 350px;
        width: 90%;
        max-width: 450px;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    }

    /* Conteneur du formulaire */
    .elegant-form-container {
        padding: 30px;
        text-align: center;
    }

    .elegant-form-title {
        color: #e74c3c;
        margin-bottom: 20px;
        font-size: 1.5rem;
        font-weight: 600;
    }

    /* Contenu de confirmation */
    .confirmation-content {
        margin: 20px 0;
    }

    .confirmation-icon svg {
        margin-bottom: 15px;
        transition: all 0.3s;
    }

    .confirmation-message {
        color: #333;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .confirmation-warning {
        color: #e74c3c;
        font-size: 0.9rem;
        font-style: italic;
    }

    /* Actions de confirmation */
    .confirmation-actions {
        display: flex;
        justify-content: center;
        gap: 15px;
        margin-top: 25px;
    }

    .elegant-cancel-btn, .elegant-delete-btn {
        padding: 12px 25px;
        border: none;
        border-radius: 6px;
        font-size: 1rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        transition: all 0.3s ease;
    }

    .elegant-cancel-btn {
        background: #f1f1f1;
        color: #333;
    }

    .elegant-cancel-btn:hover {
        background: #ddd;
        transform: translateY(-2px);
    }

    .elegant-delete-btn {
        background: #e74c3c;
        color: white;
    }

    .elegant-delete-btn:hover {
        background: #c0392b;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(231, 76, 60, 0.4);
    }

    .btn-text {
        margin-right: 8px;
    }

    .btn-icon {
        font-size: 1.2rem;
    }

    /* Animation personnalisée */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); }
        100% { transform: scale(1); }
    }

    /* Responsive */
    @media (max-width: 600px) {
        .modal-content {
            margin: 20% auto;
            width: 95%;
        }
        
        .confirmation-actions {
            flex-direction: column;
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
    /* btn payer la facture */
    .btn-payer{
        background: linear-gradient(to right,rgb(178, 238, 138),rgb(61, 146, 5));
        color:#fff;
        border-radius:50%;
        border:none;
        width: 30px;
        height: 30px;
        transition: 0.2s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
    }

    .btn-payer:hover {
        background: linear-gradient(to right,rgb(178, 238, 138),rgb(61, 146, 5));
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(47, 156, 43, 0.3);
    }
    .btn-print{
        background: linear-gradient(to right,rgb(177, 161, 236),rgb(73, 8, 179));
        color:#fff;
        border-radius:50%;
        border:none;
        transition: 0.2s ease;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
    }

    .btn-print:hover {
        background: linear-gradient(to right,rgb(177, 161, 236),rgb(73, 8, 179));
        transform: translateY(-2px);
        box-shadow: 0 4px 10px rgba(77, 43, 156, 0.3);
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
                    <h1>Liste des Factures</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Liste des Factures</span>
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
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_facture_pdf.php" style="text-decoration:none;" class="btn btn-red" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                            <a href="generate_facture_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="serch" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>
    
                        <div class="table-responsive" >
                            <table class="client-table">
                                <thead>
                                    <tr>
                                        <th>Numero facture</th>
                                        <th>Nom Complet</th>
                                        <th>Téléphone</th>
                                        <th>Marque</th>
                                        <th>Matricule</th>
                                        <th>Modèle</th>
                                        <th>Total HT</th>
                                        <th>Total TVA</th>
                                        <th>Total TTC</th>
                                        <th>Remise Globale</th>
                                        <th>Total apres remise</th>
                                        <th>Payé</th>
                                        <th>Reste</th>
                                        <th>Date de Création</th>
                                        <th>Date de mise à jour</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php
                                // استعلام لجلب جميع الفواتير مع بيانات السيارة والعميل
                                $query = "
                                    SELECT 
                                        f.facture_id,
                                        f.numero_facture,
                                        f.total_ht,
                                        f.total_tva,
                                        f.total_ttc,
                                        f.remise_globale,
                                        f.total_apres_remise,
                                        f.Paye,
                                        (f.total_ttc - f.Paye) AS Reste,
                                        f.date_creation,
                                        f.updated_at,
                                        v.voiture_id,
                                        v.marque,
                                        v.matricule,
                                        v.modele,
                                        c.client_id,
                                        c.Nome,
                                        c.Prenom,
                                        c.Telephone
                                    FROM facture f
                                    INNER JOIN voiture v ON f.voiture_id = v.voiture_id
                                    INNER JOIN client c ON v.client_id = c.client_id
                                    WHERE 1=1
                                ";


                                // إضافة شرط البحث إذا وجد
                                if (!empty($_POST['serch'] ?? '')) {
                                    $search = mysqli_real_escape_string($conn, trim($_POST['serch']));
                                    $query .= " AND (
                                        f.numero_facture LIKE '%$search%' OR
                                        v.matricule LIKE '%$search%' OR
                                        c.Nome LIKE '%$search%' OR
                                        c.Prenom LIKE '%$search%' OR
                                        c.Telephone LIKE '%$search%' OR
                                        v.marque LIKE '%$search%'
                                    )";
                                }

                                $query .= " ORDER BY f.date_creation DESC";

                                $result = mysqli_query($conn, $query);

                                if ($result && mysqli_num_rows($result) > 0):
                                    while ($row = mysqli_fetch_assoc($result)):
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['numero_facture']) ?></td>
                                        <td><?= htmlspecialchars($row['Nome'] . ' ' . $row['Prenom']) ?></td>
                                        <td><?= htmlspecialchars($row['Telephone']) ?></td>
                                        <td><?= htmlspecialchars($row['marque']) ?></td>
                                        <td><?= htmlspecialchars($row['matricule']) ?></td>
                                        <td><?= htmlspecialchars($row['modele']) ?></td>
                                        <td><?= number_format($row['total_ht'], 2) ?> DH</td>
                                        <td><?= number_format($row['total_tva'], 2) ?> DH</td>
                                        <td class="text-right"><?= number_format($row['total_ttc'], 2) ?> DH</td>
                                        <td><?= number_format($row['remise_globale'], 2) ?> DH</td>
                                        <td><?= number_format($row['total_apres_remise'], 2) ?> DH</td>
                                        <td style="color: green;" class="text-right"><?= number_format($row['Paye'], 2) ?> DH</td>
                                        <td style="color: red;" class="text-right <?= $row['Reste'] > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                                            <?= number_format($row['Reste'], 2) ?> DH
                                        </td>
                                        <td><?= date('d/m/Y H:i', strtotime($row['date_creation'])) ?></td>
                                        <td><?= date('d/m/Y H:i', strtotime($row['updated_at'])) ?></td>
                                        <td class="actions">
                                            <a style="text-decoration:none;" href="view_facture.php?print=<?php echo $row['facture_id']; ?>" class="btn-view" title="Voir détails">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a style="text-decoration:none;" href="update_facture.php?update=<?php echo $row['facture_id']; ?>" class="btn-Edit" title="Modifier" onclick="editInvoice(<?= $row['facture_id'] ?>)">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="view_paiement.php?payer=<?php echo $row['facture_id']; ?>" class="btn-payer" title="Payer la facture">
                                                <i class="fas fa-credit-card"></i> 
                                            </a>
                                            <a href="print_facture.php?print=<?php echo $row['facture_id']; ?>" class="btn-print" title="Imprimer la facture" target="_blank">
                                                <i class="fas fa-print"></i> 
                                            </a>
                                            <button class="btn-delete" title="Supprimer" onclick="showDeleteConfirmation(<?= $row['facture_id'] ?>)">
                                                <i class="fas fa-trash-alt"></i> 
                                            </button>
                                        </td>
                                    </tr>
                                    <!-- Modal de confirmation -->
                                    <div id="deleteConfirmationModal" class="modal">
                                        <div class="modal-content animate__animated animate__bounceIn">
                                            <div class="elegant-form-container">
                                                <h2 class="elegant-form-title">Confirmation de suppression</h2>
                                                
                                                <div class="confirmation-content">
                                                    <div class="confirmation-icon animate__animated animate__heartBeat animate__infinite">
                                                        <!-- أيقونة SVG متحركة -->
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#e74c3c" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                            <path d="M3 6h18"></path>
                                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                            <line x1="10" y1="11" x2="10" y2="17"></line>
                                                            <line x1="14" y1="11" x2="14" y2="17"></line>
                                                        </svg>
                                                    </div>
                                                    <p class="confirmation-message">Êtes-vous sûr de vouloir supprimer cette facture ?</p>
                                                    <p class="confirmation-warning">Cette action est irréversible.</p>
                                                </div>
                                                
                                                <div class="confirmation-actions">
                                                    <button type="button" class="elegant-cancel-btn" id="cancelDelete">
                                                        <span class="btn-text">Annuler</span>
                                                        <span class="btn-icon">×</span>
                                                    </button>
                                                    <a style="text-decoration: none;" href="#" id="confirmDelete" class="elegant-delete-btn">
                                                        <span class="btn-text">Oui, supprimer</span>
                                                        <span class="btn-icon animate__animated animate__swing animate__infinite">→</span>
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php
                                    endwhile;
                                else:
                                ?>
                                    <tr>
                                        <td colspan="17" class="text-center text-danger py-3">Aucune facture trouvée</td>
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
                                Affichage de 1 à 10 sur entrées
                            </div>
                        </div>
                </div>
            </div>
        </div>
    </div>
    

    <!-- javaScript -->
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
    // متغير لتخزين معرف الفاتورة
        let currentInvoiceId = null;

        // إظهار المودال مع تأثير
        function showDeleteConfirmation(invoiceId) {
            currentInvoiceId = invoiceId;
            const modal = document.getElementById('deleteConfirmationModal');
            const modalContent = modal.querySelector('.modal-content');

            modal.style.display = 'flex';
            modalContent.classList.add('animate__bounceIn');

            setTimeout(() => {
                modalContent.classList.remove('animate__bounceIn');
            }, 500);
        }

        // إخفاء المودال مع تأثير
        function hideDeleteConfirmation() {
            const modal = document.getElementById('deleteConfirmationModal');
            const modalContent = modal.querySelector('.modal-content');

            modalContent.classList.add('animate__bounceOut');

            setTimeout(() => {
                modal.style.display = 'none';
                modalContent.classList.remove('animate__bounceOut');
            }, 500);
        }

        // تأكيد الحذف
        function confirmDelete() {
            if (currentInvoiceId) {
                deleteInvoice(currentInvoiceId); // تنفيذ الحذف
                hideDeleteConfirmation(); // إغلاق المودال
            }
        }

        // تنفيذ الحذف (AJAX أو غيره)
       function deleteInvoice(invoiceId) {
            window.location.href = `?delet=${invoiceId}`;
        }


        // الاستماع للأزرار بعد تحميل الصفحة
        window.onload = function () {
            const cancelDeleteBtn = document.getElementById('cancelDelete');
            const confirmDeleteBtn = document.getElementById('confirmDelete');

            if (cancelDeleteBtn) {
                cancelDeleteBtn.addEventListener('click', hideDeleteConfirmation);
            }

            if (confirmDeleteBtn) {
                confirmDeleteBtn.addEventListener('click', confirmDelete);
            }

            // إغلاق المودال عند النقر خارج المحتوى
            window.addEventListener('click', function (event) {
                const modal = document.getElementById('deleteConfirmationModal');
                if (event.target === modal) {
                    hideDeleteConfirmation();
                }
            });
        };
    </script>

    <script src="js/script.js"></script>
</body>
</html>