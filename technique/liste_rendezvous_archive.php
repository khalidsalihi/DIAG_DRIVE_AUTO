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
                    <h1>Archives des rendezvous</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Archives des rendezvous</span>
                    </div>
                </div>
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_RV_archive_pdf.php" class="btn btn-red" style="text-decoration: none;"><i class="fas fa-file-pdf"></i> Export PDF</a>
                            <a href="generate_RV_archive_excel.php" class="btn btn-gray" style="text-decoration: none;"><i class="fas fa-file-excel"></i> Export Excel</a>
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
                        FROM rendezvous_archive r
                        INNER JOIN client_archive c ON r.client_id = c.client_id
                        INNER JOIN voiture_archive v ON r.voiture_id = v.voiture_id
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
                                        </tr>
                                      
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="text-center text-danger py-3">Aucun rendez-vous trouvé</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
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
    
    <!-- javaScript -->

    <script src="js/script.js"></script>
</body>
</html>
