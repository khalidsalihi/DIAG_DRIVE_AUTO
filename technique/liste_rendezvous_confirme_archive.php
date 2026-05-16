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
    <meta name="theme-color" content="hsla(6, 59.40%, 57.50%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/table.css">
    <!-- <link rel="stylesheet" href="css/paramter.css"> -->
    <!-- <link rel="stylesheet" href="css/list_client.css"> -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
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
            <!-- في قسم content داخل الصفحة -->
            <div class="content">
                <div class="page-header">
                    <h1>Archives des rendez-vous confirmés</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Archives des rendez-vous confirmés</span>
                    </div>
                </div>
                <!-- جدول العملاء -->
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_RCarchive_pdf.php" style="text-decoration:none;" class="btn btn-red"><i class="fas fa-file-pdf"></i> Export PDF</a>
                            <a href="generate_RCarchive_excel.php" style="text-decoration:none;" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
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
                                    <th>Modèle</th>
                                    <th>Année</th>
                                    <th>Couleur</th>
                                    <th>Type Carburant</th>
                                    <th>Kilométrage</th>
                                    <th>Factures</th>
                                    <th>Total TTC</th>
                                    <th>Payé</th>
                                    <th>Reste</th>
                                    <th>Date rendez vous</th>
                                    <th>Heure rendez vous</th>
                                    <th>Type réparation</th>
                                    <th>Notes rendez vous</th>
                                    <th>Date confirmation</th>
                                    <th>Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php
                            // تحقق من اتصال قاعدة البيانات أولاً
                            if (!$conn) {
                                echo '<tr><td colspan="20" class="text-center text-danger py-3">Erreur de connexion à la base de données</td></tr>';
                            } else {
                                // الاستعلام الأساسي المعدل
                                $base_query = "
                                    SELECT
                                        a.confirmed_id,
                                        a.voiture_id,
                                        a.date_rdv,
                                        a.heure_rdv,
                                        a.created_at,
                                        a.type_reparation,
                                        a.notes_rdv,
                                        a.status,
                                        v.marque,
                                        v.matricule,
                                        v.modele,
                                        v.annee,
                                        v.couleur,
                                        v.type_carburant,
                                        v.kilometrage,
                                        c.client_id,
                                        c.Nome,
                                        c.Prenom,
                                        c.Telephone,
                                        s.nom_service
                                    FROM rendezvous_confirmed_archive a
                                    INNER JOIN client_archive c ON a.client_id = c.client_id
                                    INNER JOIN voiture_archive v ON a.voiture_id = v.voiture_id
                                    LEFT JOIN service s ON a.type_reparation = s.service_id
                                    WHERE a.status = 'confirmé'
                                ";

                                // شرط البحث
                                if (!empty($_POST['serch'] ?? '')) {
                                    $s = mysqli_real_escape_string($conn, trim($_POST['serch']));
                                    $base_query .= " AND (
                                        v.matricule LIKE '%$s%' OR
                                        c.Nome LIKE '%$s%' OR
                                        c.Prenom LIKE '%$s%' OR
                                        c.Telephone LIKE '%$s%' OR
                                        v.marque LIKE '%$s%' OR
                                        v.modele LIKE '%$s%' OR
                                        s.nom_service LIKE '%$s%'
                                    )";
                                }

                                $base_query .= " ORDER BY a.created_at DESC";

                                $select_vehicles = mysqli_query($conn, $base_query);

                                if (!$select_vehicles) {
                                    // عرض خطأ SQL إذا فشل الاستعلام
                                    echo '<tr><td colspan="20" class="text-center text-danger py-3">Erreur de requête: '.mysqli_error($conn).'</td></tr>';
                                } elseif (mysqli_num_rows($select_vehicles) > 0) {
                                    while ($veh = mysqli_fetch_assoc($select_vehicles)) {
                                        $voiture_id = (int)$veh['voiture_id'];

                                        // جلب بيانات الفواتير
                                        $invoice_query = "
                                            SELECT
                                                COUNT(*) AS invoices_count,
                                                SUM(total_ttc) AS total_amount,
                                                SUM(Paye) AS amount_paid
                                            FROM facture
                                            WHERE voiture_id = $voiture_id
                                        ";
                                        $invoice_result = mysqli_query($conn, $invoice_query);
                                        
                                        if ($invoice_result && mysqli_num_rows($invoice_result) > 0) {
                                            $inv = mysqli_fetch_assoc($invoice_result);
                                            $count_inv = $inv['invoices_count'] ?? 0;
                                            $sum_ttc = $inv['total_amount'] ?? 0;
                                            $sum_paid = $inv['amount_paid'] ?? 0;
                                            $remaining = $sum_ttc - $sum_paid;
                                        } else {
                                            $count_inv = 0;
                                            $sum_ttc = 0;
                                            $sum_paid = 0;
                                            $remaining = 0;
                                        }

                                        $type_reparation = !empty($veh['nom_service']) ? $veh['nom_service'] : $veh['type_reparation'];
                            ?>
                            <tr>
                                <td><?= htmlspecialchars(($veh['Nome'] ?? '') . ' ' . ($veh['Prenom'] ?? '')) ?></td>
                                <td><?= htmlspecialchars($veh['Telephone'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['marque'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['matricule'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['modele'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['annee'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['couleur'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['type_carburant'] ?? '') ?></td>
                                <td><?= htmlspecialchars($veh['kilometrage'] ?? '') ?></td>
                                <td class="text-center"><?= $count_inv ?></td>
                                <td class="text-right"><?= number_format($sum_ttc, 2) ?> DH</td>
                                <td style="color:green;" class="text-right"><?= number_format($sum_paid, 2) ?> DH</td>
                                <td style="color:red;" class="text-right <?= $remaining > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                                    <?= number_format($remaining, 2) ?> DH
                                </td>
                                <td><?= !empty($veh['date_rdv']) ? date('d/m/Y', strtotime($veh['date_rdv'])) : '' ?></td>
                                <td><?= !empty($veh['heure_rdv']) ? date('H:i', strtotime($veh['heure_rdv'])) : '' ?></td>
                                <td><?= htmlspecialchars($type_reparation ?? 'Non spécifié') ?></td>
                                <td><?= htmlspecialchars($veh['notes_rdv'] ?? '') ?></td>
                                <td><?= !empty($veh['created_at']) ? date('d/m/Y H:i', strtotime($veh['created_at'])) : '' ?></td>
                                <td><?= htmlspecialchars($veh['status'] ?? '') ?></td>
                            </tr>
                            <?php
                                    }
                                } else {
                                    echo '<tr><td colspan="20" class="text-center text-danger py-3">Aucun rendez-vous annulé trouvé</td></tr>';
                                }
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
                            <button class="btn-pagination">
                                <i class="fas fa-chevron-right"></i>
                            </button>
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