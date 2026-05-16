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
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Tableau de Bord - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/profile.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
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

            <div class="workshop-body">
                <div class="workshop-container">
                    <form method="post">
                        <div class="workshop-header">
                            <div class="workshop-logo">
                                <img src="data:image/jpeg;base64,<?php echo base64_encode($logo_data['logo_data']); ?>" alt="Logo de l'atelier">
                            </div>

                            <div class="workshop-info">
                                <h1 class="workshop-name"><?php echo htmlspecialchars($fetch_admin['Prenom']) . ' ' . htmlspecialchars($fetch_admin['Nome']); ?></h1>
                                <h2 class="workshop-specialty">Spécialiste en réparation vehicule</h2>
                                <div class="workshop-rating">NOTE CLIENTS : <span>4.8/5</span></div>
                                
                                <div class="workshop-tabs">
                                    <div class="workshop-tab active" data-tab="info">Informations</div>
                                    <div class="workshop-tab" data-tab="stats">Statistiques</div>
                                </div>
                            </div>
                            
                            <div class="workshop-edit">
                                <a href="paramter.php" style="text-decoration: none;font-size: 15px;" class="workshop-edit-btn" name="btnEdit">Modifier les informations</a>
                            </div>
                        </div>
                        
                        <div class="workshop-content">
                            <div class="workshop-details">
                                <h3 class="details-title">CONTACT</h3>
                                <div class="details-list">
                                    <a href="#" class="details-item">Page Instagram</a>
                                    <a href="#" class="details-item">Page Facebook</a>
                                    <a href="#" class="details-item">Google Business</a>
                                </div>
                                
                                <h3 class="details-title">SPÉCIALITÉS</h3>
                                <div class="details-list">
                                    <a href="#" class="details-item">Réparation moteur</a>
                                    <a href="#" class="details-item">Diagnostic électronique</a>
                                    <a href="#" class="details-item">Carrosserie</a>
                                    <a href="#" class="details-item">Vidange et entretien</a>
                                    <a href="#" class="details-item">Climatisation</a>
                                </div>
                            </div>
                            
                            <div class="workshop-main">
                                <div class="workshop-panel active" id="info">
                                    <div class="workshop-field">
                                        <div class="field-label">Nom de l'atelier</div>
                                        <div class="field-value"><?php echo isset($Nom_brand) ? $Nom_brand : 'Guest'; ?></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Nome</div>
                                        <div class="field-value"><span><?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></span></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Prenom</div>
                                        <div class="field-value"><span><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?></span></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Rôle</div>
                                        <div class="field-value"><span><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></span></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Email</div>
                                        <div class="field-value"><span><?php echo isset($fetch_admin['Email']) ? $fetch_admin['Email'] : 'Guest'; ?></span></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Téléphone</div>
                                        <div class="field-value"><span><?php echo isset($fetch_admin['Telephone']) ? $fetch_admin['Telephone'] : 'Guest'; ?></span></div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Adresse</div>
                                        <div class="field-value">MOKHTAR SOUSSI, N11, 1 Ave Abderrahim Boubid, Agadir 80000</div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Horaires</div>
                                        <div class="field-value">Lundi-Vendredi: 9h-18:30h, Samedi: 9h-18:30h ,Dimanche :Fermé</div>
                                    </div>
                                </div>
                                
                                <div class="workshop-panel" id="stats">
                                    <div class="workshop-field">
                                        <div class="field-label">Années d'expérience</div>
                                        <div class="field-value">20 ans</div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Réparations/mois</div>
                                        <div class="field-value">120+</div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Clients satisfaits</div>
                                        <div class="field-value">95%</div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Marques spécialisées</div>
                                        <div class="field-value">tout les mar</div>
                                    </div>
                                    <div class="workshop-field">
                                        <div class="field-label">Description</div>
                                        <div class="field-value">
                                            Atelier mécanique spécialisé dans la réparation et l'entretien de véhicules avec une équipe de techniciens certifiés et des équipements de diagnostic modernes.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
        </div>
            <!-- Dashboard Content -->
    <!-- javaScript -->
    <script>
        // Gestion des onglets
        document.querySelectorAll('.workshop-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                // Désactiver tous les onglets
                document.querySelectorAll('.workshop-tab').forEach(t => t.classList.remove('active'));
                document.querySelectorAll('.workshop-panel').forEach(p => p.classList.remove('active'));
                
                // Activer l'onglet cliqué
                this.classList.add('active');
                const tabId = this.getAttribute('data-tab');
                document.getElementById(tabId).classList.add('active');
            });
        });
    </script>
    <script src="js/script.js"></script>
</body>
</html>