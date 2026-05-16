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
                    <h1>Archives Reçu de Paiement supprimées</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Archives Reçu de Paiement supprimées</span>
                    </div>
                </div>
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_recu_archive_pdf.php" style="text-decoration:none;" class="btn btn-red"><i class="fas fa-file-pdf"></i> Export PDF</a>
                            <a href="generate_recu_archive_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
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
                                        <th>Numero Reçu</th>
                                        <th>Nom Complet</th>
                                        <th>Téléphone</th>
                                        <th>Marque</th>
                                        <th>Modèle</th>
                                        <th>Matricule</th>
                                        <th>Total de la Facture</th>
                                        <th>Payé</th>
                                        <th>Reste</th>
                                        <th>Moyen de Paiement</th>
                                        <th>Détails</th>
                                        <th>Date de Paiement</th>
                                        <th>Date de Mes à jour</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    // استعلام لجلب إيصالات الدفع المؤرشفة مع تفاصيل مرتبطة حتى لو لم تكن السيارة أو العميل موجودين
                                    $query = "
                                        SELECT 
                                            p.*, 
                                            f.numero_facture, 
                                            f.total_ttc, 
                                            f.montant_restant AS resete, 
                                            c.Nome AS client_nom, 
                                            c.Prenom AS client_prenom, 
                                            c.Telephone,
                                            a.Nome AS admin_nom, 
                                            a.Prenom AS admin_prenom, 
                                            v.marque, 
                                            v.modele,
                                            v.matricule
                                        FROM paiement_archive p
                                        LEFT JOIN facture_archive f ON p.facture_id = f.facture_id
                                        LEFT JOIN voiture_archive v ON f.voiture_id = v.voiture_id
                                        LEFT JOIN client_archive c ON f.client_id = c.client_id
                                        LEFT JOIN admin a ON p.admin_id = a.admin_id
                                        WHERE 1=1
                                    ";
                                    // إضافة شرط البحث إذا وُجد
                                    if (!empty($_POST['serch'] ?? '')) {
                                        $search = mysqli_real_escape_string($conn, trim($_POST['serch']));
                                        $query .= " AND (
                                            p.paiement_id LIKE '%$search%' OR
                                            f.numero_facture LIKE '%$search%' OR
                                            v.matricule LIKE '%$search%' OR
                                            c.Nome LIKE '%$search%' OR
                                            c.Prenom LIKE '%$search%' OR
                                            c.Telephone LIKE '%$search%' OR
                                            v.marque LIKE '%$search%'
                                        )";
                                    }

                                    $query .= " ORDER BY p.created_at DESC";

                                    $result = mysqli_query($conn, $query);

                                    if ($result && mysqli_num_rows($result) > 0):
                                        while ($row = mysqli_fetch_assoc($result)):
                                    ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['numero_facture'] ?? '---') ?></td>
                                            <td>N°<?= htmlspecialchars($row['paiement_id'] ?? '---') ?></td>
                                            <td><?= htmlspecialchars(($row['client_nom'] ?? '---') . ' ' . ($row['client_prenom'] ?? '')) ?></td>
                                            <td><?= htmlspecialchars($row['Telephone'] ?? '---') ?></td>
                                            <td><?= htmlspecialchars($row['marque'] ?? '---') ?></td>
                                            <td><?= htmlspecialchars($row['modele'] ?? '---') ?></td>
                                            <td><?= htmlspecialchars($row['matricule'] ?? '---') ?></td>
                                            <td class="text-right"><?= number_format($row['total_ttc'] ?? 0, 2) ?> DH</td>
                                            <td class="text-right text-success"><?= number_format($row['montant'] ?? 0, 2) ?> DH</td>
                                            <td class="text-right <?= ($row['resete'] ?? 0) > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                                                <?= number_format($row['resete'] ?? 0, 2) ?> DH
                                            </td>
                                            <td><?= htmlspecialchars($row['mode_paiement'] ?? '---') ?></td>
                                            <td><?= htmlspecialchars($row['details'] ?? '') ?></td>
                                            <td><?= !empty($row['created_at']) ? date('d/m/Y H:i', strtotime($row['created_at'])) : '---' ?></td>
                                            <td><?= !empty($row['updated_at']) ? date('d/m/Y H:i', strtotime($row['updated_at'])) : '---' ?></td>
                                        </tr>
                                    <?php
                                        endwhile;
                                    else:
                                    ?>
                                        <tr>
                                            <td colspan="17" class="text-center text-danger py-3">Aucune Reçu de Paiement trouvée</td>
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

    <script src="js/script.js"></script>
</body>
</html>