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
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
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
                    <h1>Archives des Clients supprimés</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Liste des Clients supprimés</span>
                    </div>
                </div>
                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_client_archif_pdf.php" style="text-decoration: none;" class="btn btn-red"><i class="fas fa-file-pdf"></i> Export PDF</a>
                            <a href="generate_client_archif_excel.php" style="text-decoration: none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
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
                                <th>Email</th>
                                <th>Adresse</th>
                                <th>ICE</th>
                                <th>Date de création</th>
                                <th>Nombre de véhicules</th>
                                <th>Nombre de Factures</th>
                                <th>Total TTC</th>
                                <th>Payé</th>
                                <th>Reste</th>
                            </tr>
                        </thead>
                        <tbody>
                         <?php
                            // تحقق من وجود بحث
                            $search_filter = "";
                            if (!empty($_POST['serch'] ?? '')) {
                                $s = mysqli_real_escape_string($conn, trim($_POST['serch']));
                                $search_filter = "WHERE (
                                    c.Nome LIKE '%$s%' OR
                                    c.Prenom LIKE '%$s%' OR
                                    c.ice LIKE '%$s%' OR
                                    c.Telephone LIKE '%$s%' OR
                                    c.email LIKE '%$s%' OR
                                    c.addresse LIKE '%$s%'
                                )";
                            }

                            // استعلام SQL الأساسي
                            $query = "
                                SELECT 
                                    c.client_id,
                                    c.Nome,
                                    c.Prenom,
                                    c.Telephone,
                                    c.email,
                                    c.addresse,
                                    c.ice,
                                    c.created_at,
                                    COUNT(f.facture_id) AS factures_count,
                                    SUM(f.total_ttc) AS total_ttc,
                                    SUM(f.Paye) AS total_paye,
                                    SUM(f.montant_restant) AS total_restant
                                FROM client_archive c
                                LEFT JOIN facture_archive f ON c.client_id = f.client_id
                                $search_filter
                                GROUP BY c.client_id
                                ORDER BY c.created_at DESC
                            ";

                            // تنفيذ الاستعلام
                            $result = mysqli_query($conn, $query) or die('Erreur SQL: ' . mysqli_error($conn));

                            // عرض النتائج
                            if (mysqli_num_rows($result) > 0) {
                                while ($row = mysqli_fetch_assoc($result)) {
                                     // Compter les véhicules pour chaque client
                                    $client_id = $row['client_id'];
                                    $count_vehicles = mysqli_query($conn, "SELECT COUNT(*) as total FROM `voiture_archive` WHERE client_id = '$client_id'");
                                    $vehicles_count = mysqli_fetch_assoc($count_vehicles)['total'];

                                    // جلب عدد السيارات
                                    $veh_query = mysqli_query($conn, "SELECT COUNT(*) AS total FROM voiture_archive WHERE client_id = '$client_id'");
                                    $veh_total = mysqli_fetch_assoc($veh_query)['total'] ?? 0;

                                    $invoices_count = $row['factures_count'] ?? 0;
                                    $total_ttc = $row['total_ttc'] ?? 0;
                                    $total_paye = $row['total_paye'] ?? 0;
                                    $reste = $total_ttc - $total_paye;
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($row['Nome'] . ' ' . $row['Prenom']) ?></td>
                                <td><?= htmlspecialchars($row['Telephone']) ?></td>
                                <td><?= htmlspecialchars($row['email'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($row['addresse'] ?? 'N/A') ?></td>
                                <?php if (!empty($row['ice'])): ?>
                                    <td><?php echo htmlspecialchars($row['ice']); ?></td>
                                <?php else: ?>
                                    <td>N/A</td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($row['created_at']) ?></td>
                                <td class="text-center"><?= $veh_total ?></td>
                                <td class="text-center"><?= $invoices_count ?></td>
                                <td class="text-right"><?= number_format($total_ttc, 2) ?> DH</td>
                                <td style="color:green;" class="text-right"><?= number_format($total_paye, 2) ?> DH</td>
                                <td style="color:red;" class="text-right <?= ($reste > 0) ? 'text-danger' : '' ?>">
                                    <?= number_format($reste, 2) ?> DH
                                </td>
                            </tr>
                        <?php
                                }
                            } else {
                                echo '<tr><td colspan="10" class="text-center">Aucun client trouvé</td></tr>';
                            }
                        ?>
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
    <!-- javaScript -->
    <script src="js/script.js"></script>
</body>
</html>  