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
    $stmt = $conn->prepare("SELECT logo_data , Nom_brand FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $logo_data = $result->fetch_assoc();
            $Nom_brand = $logo_data['Nom_brand'];
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare logo query: " . $conn->error);
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <!-- <link rel="stylesheet" href="css/dashbord.css"> -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
</head>
<body>
    <div class="sidebar">
            <div class="logo-container">
            <?php if(!empty($logo_data['logo_data'])): ?>
                <img src="data:image/jpeg;base64,<?php echo base64_encode($logo_data['logo_data']); ?>" class="logo">
            <?php else: ?>
                <img decoding="async" src="images/logo.png"  alt="images admin"class="logo">
            <?php endif; ?>
                <span style="text-align: center;color:#000000;margin-right: 9px;" class="logo-text"><?php echo isset($Nom_brand) ? $Nom_brand : 'DIAG DRIVE AUTO'; ?></span>
            </div>
            <nav>
                <ul class="main-menu">
                    <li class="active">
                        <a href="Dashbord.php">
                            <i class="fas fa-tachometer-alt"></i>
                            <span class="menu-text">Tableau de Bord</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-users"></i>
                            <span class="menu-text">Clients</span>
                            <i class="fas fa-chevron-down arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="Nouveau_client.php"><i class="fas fa-user-plus"></i> Nouveau client</a></li>
                            <li><a href="liste_client.php"><i class="fas fa-users"></i> Liste des clients</a></li>
                            <li><a href="fideliet.php"><i class="fas fa-gift"></i> Fidélité</a></li>
                        </ul>
                    </li>
                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-car"></i>
                            <span class="menu-text">Véhicules</span>
                            <i class="fas fa-chevron-down arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="Nouveau_vehicule.php"><i class="fas fa-car"></i> Nouveau véhicule</a></li>
                            <li><a href="liste_vehicule.php"><i class="fas fa-list"></i> Liste des véhicules</a></li>
                            <li><a href="liste_dattente.php"><i class="fas fa-clock"></i> Gestion de la liste d'attente</a></li>
                            <li><a href="En_reparation.php"><i class="fas fa-wrench"></i> En réparation</a></li>
                            <li><a href="liste_reparation.php"><i class="fas fa-check-circle"></i> Véhicules réparés</a></li>
                            <li><a href="liste_vehicle_annule.php"><i class="fas fa-times-circle"></i> Véhicules annulés</a></li>
                        </ul>
                    </li>
                    <li>
                        <a href="liste_service.php">
                            <i class="fas fa-tools"></i>
                            <span class="menu-text">Liste service</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                    <li>
                        <a href="liste_piece.php">
                            <i class="fas fa-boxes"></i>
                            <span class="menu-text">Liste pièces</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="menu-text">Rendez-vous</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="nouveau_rendezvous.php"><i class="fas fa-calendar-plus"></i> Nouveau Rendez-vous</a></li>
                            <li><a href="liste_rendezvous.php"><i class="fas fa-calendar-alt"></i> Liste des Rendez-vous</a></li>
                            <li><a href="liste_rendezvous_annule.php"><i class="fas fa-calendar-times"></i> Rendez-vous Annulés</a></li>
                            <li><a href="liste_rendezvous_confirme.php"><i class="fas fa-calendar-check"></i> Rendez-vous Confirmés</a></li>
                        </ul>
                    </li>
                    <li>
                       <a href="liste_facture.php">
                            <i class="fas fa-file-invoice-dollar"></i>
                            <span class="menu-text">Factures</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li> 
                    <li>
                        <a href="liste_bon.php">
                            <i class="fas fa-receipt"></i>
                            <span class="menu-text">Bon de reparation</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-users-slash"></i>  <!-- أيقونة خاصة بأرشيف العملاء -->
                            <span class="menu-text">Archives Clients</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="liste_client_archive.php"><i class="fas fa-user-times"></i> Archives des clients supprimés</a></li>
                        </ul>
                    </li>

                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-trash-alt"></i>
                            <span class="menu-text">Archives Véhicules</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="liste_vehicule_archive.php"><i class="fas fa-car-crash"></i> Archives des véhicules supprimés</a></li>
                            <li><a href="liste_reparation_archive.php"><i class="fas fa-tools"></i> Archives véhicules réparés supprimés</a></li>
                            <li><a href="liste_vehicle_annule_archive.php"><i class="fas fa-ban"></i> Archives véhicules annulés supprimés</a></li>
                        </ul>
                    </li>

                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-calendar-alt"></i>  <!-- أيقونة خاصة بأرشيف المواعيد -->
                            <span class="menu-text">Archives Rendez-vous</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="liste_rendezvous_archive.php"><i class="far fa-calendar-times"></i> Archives rendezvous supprimés</a></li>
                            <li><a href="liste_rendezvous_annule_archive.php"><i class="fas fa-calendar-minus"></i> Archives rendezvous annulés supprimés</a></li>
                            <li><a href="liste_rendezvous_confirme_archive.php"><i class="fas fa-calendar-check"></i> Archives rendezvous Confirmés supprimés</a></li>
                        </ul>
                    </li>

                    <li class="has-submenu">
                        <a href="#">
                            <i class="fas fa-folder-minus"></i>  <!-- أيقونة خاصة بأرشيف المستندات -->
                            <span class="menu-text">Archives Documents</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                        <ul class="submenu">
                            <li><a href="liste_facture_archive.php"><i class="fas fa-file-invoice"></i> Archives Factures supprimées</a></li>
                            <li><a href="liste_bon_archive.php"><i class="fas fa-file-signature"></i> Archives bons réparation supprimés</a></li>
                        </ul>
                    </li>
                    <!-- <li>
                        <a href="#">
                            <i class="fas fa-chart-bar"></i>
                            <span class="menu-text">Statistiques</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li> -->
                    <li>
                        <a href="paramter.php">
                            <i class="fas fa-cog"></i>
                            <span class="menu-text">Paramètres</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                    <li>
                        <a href="Dashbord.php?logout">
                            <i class="fas fa-sign-out-alt"></i>
                            <span class="menu-text">Log Out</span>
                            <i class="fas fa-chevron-right arrow"></i>
                        </a>
                    </li>
                </ul>
            </nav>
            <div class="sidebar-footer">
                <div class="user-profile">
                    <?php if(!empty($fetch_admin['image_data'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="profile-img">
                    <?php else: ?>
                        <img decoding="async" src="images/admin.jpg"  alt="images admin"class="profile-img">
                    <?php endif; ?> 
                    <div class="profile-info"> 
                    <span class="profile-name"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></span>
                    <span style="margin-left:25px;" class="profile-role"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></span>
                    </div>
                    <i class="fas fa-ellipsis-v"></i>
                </div>
            </div>
        </div>
</body>
</html>