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

    // التحقق من وجود voiture_id سواء في POST أو GET
    if (!isset($_REQUEST['voiture_id']) || !is_numeric($_REQUEST['voiture_id'])) {
        echo json_encode(['success' => false, 'message' => 'ID véhicule manquant ou invalide']);
        exit();
    }

    $voiture_id = (int)$_REQUEST['voiture_id']; // ✅ تصحيح هنا

    // استخدام Prepared Statements للحماية من SQL Injection
    $query = "SELECT * FROM `voiture` WHERE voiture_id = ?";
    $stmt = $conn->prepare($query);

    if ($stmt === false) {
        die('Erreur préparation de la requête: ' . $conn->error);
    }

    $stmt->bind_param("i", $voiture_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $vehicle = $result->fetch_assoc();

    $stmt->close(); //prepared statement
    $client = null;
    if ($vehicle && isset($vehicle['client_id'])) {
        $client_id = (int)$vehicle['client_id'];
    $query_client = "SELECT * FROM client WHERE client_id = ?";
    $stmt_client = $conn->prepare($query_client);

    if ($stmt_client === false) {
        die('Erreur préparation de la requête client: ' . $conn->error);
    }

    $stmt_client->bind_param("i", $client_id);
    $stmt_client->execute();
    $result_client = $stmt_client->get_result();
    $client = $result_client->fetch_assoc();

    $stmt_client->close();
    }

    $repairs = [];
    $query = "
        SELECT
            r.reparation_id,
            r.voiture_id,
            r.date_entree_repare,
            r.matricule,
            r.marque,
            r.modele,
            r.annee,
            r.couleur,
            f.facture_id,
            f.numero_facture,
            f.date_creation,
            f.total_ttc,
            f.Paye,
            f.montant_restant,
            f.statut_paiement
        FROM
            reparation r
        LEFT JOIN
            facture f ON f.voiture_id = r.voiture_id
        WHERE
            r.voiture_id = ?
        ORDER BY
            r.date_entree_repare DESC, f.date_creation DESC
    ";

    $stmt = $conn->prepare($query);
    if ($stmt === false) {
        die('Erreur préparation de la requête: ' . $conn->error);
    }

    $stmt->bind_param("i", $voiture_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $repairs[] = $row;
    }

    $stmt->close();
    
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Détail vehicle - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <style>
        :root {
            --primary-color: #e74c3c;
            --primary-light: #fdecea;
            --dark-color: #2c3e50;
            --gray-color: #7f8c8d;
            --light-gray: #ecf0f1;
            --white-color: #ffffff;
            --black-color: #000000;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background-color: #f5f5f5;
            color: var(--dark-color);
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .vehicle-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
            background-color:rgb(255, 255, 255);
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 25px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        /* .vehicle-header:hover{
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        } */
        
        .vehicle-title {
            font-size: 28px;
            color: var(--dark-color);
            font-weight: 700;
        }
        
        .vehicle-id {
            color: var(--gray-color);
            font-size: 16px;
            font-weight: 400;
        }
        
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background-color: var(--primary-color);
            color: white;
            border-radius: 5px;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .back-btn:hover {
            background-color: #c0392b;
            transform: translateY(-2px);
        }
        
        .vehicle-details-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 40px;
        }
        
        .detail-card {
            background-color: var(--white-color);
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 25px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .detail-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .card-icon {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--primary-light);
            color: var(--primary-color);
            border-radius: 50%;
            margin-right: 15px;
            font-size: 18px;
        }
        
        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .detail-row {
            display: flex;
            margin-bottom: 15px;
        }
        
        .detail-label {
            flex: 0 0 150px;
            font-weight: 500;
            color: var(--gray-color);
        }
        
        .detail-value {
            flex: 1;
            font-weight: 400;
        }
        
        .highlight-value {
            color: var(--primary-color);
            font-weight: 500;
        }
        
        .repairs-section {
            background-color: var(--white-color);
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 25px;
            margin-top: 20px;
        }
        
        .repair-item {
            padding: 20px;
            border-bottom: 1px solid var(--light-gray);
            transition: background-color 0.3s;
        }
        
        .repair-item:hover {
            background-color: var(--primary-light);
        }
        
        .repair-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        
        .repair-date {
            color: var(--gray-color);
            font-size: 14px;
        }
        
        .repair-cost {
            background-color: var(--primary-color);
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .repair-description {
            color: var(--dark-color);
            line-height: 1.6;
        }
        
        .no-repairs {
            text-align: center;
            padding: 30px;
            color: var(--gray-color);
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .status-active {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .status-inactive {
            background-color: #ffebee;
            color: #c62828;
        }
        
        @media (max-width: 768px) {
            .vehicle-details-container {
                grid-template-columns: 1fr;
            }
            
            .detail-row {
                flex-direction: column;
            }
            
            .detail-label {
                margin-bottom: 5px;
            }
        }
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
        <?php include('sidebar.php'); ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
            <?php include('top_bar.php'); ?>

            <!-- Dashboard Content -->
            <div class="content">
                <div class="page-header">
                    <h1>Détails du Véhicules</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Clients</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Détails</span>
                    </div>
                </div>
                
                <?php if(isset($_SESSION['notification'])): ?>
                    <div id="notification" class="notification <?= $_SESSION['notification']['type'] ?>">
                        <div class="notification-icon"><?= $_SESSION['notification']['icon'] ?></div>
                        <div class="notification-content">
                            <div class="notification-title">
                                <?= $_SESSION['notification']['title'] ?>
                                <span class="notification-close" onclick="document.getElementById('notification').remove()">×</span>
                            </div>
                            <div class="notification-message"><?= $_SESSION['notification']['message'] ?></div>
                            <div class="notification-timer">
                                <div class="notification-progress"></div>
                            </div>
                        </div>
                    </div>
                    <?php unset($_SESSION['notification']); ?>
                <?php endif; ?>
        <div class="container">
            <div class="vehicle-header">
                <div>
                    <h1 class="vehicle-title"><?= htmlspecialchars($vehicle['marque']) ?> <?= htmlspecialchars($vehicle['modele']) ?></h1>
                </div>
                <a href="details_client.php?view_details=<?php echo $client['client_id']; ?>" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Retour
                </a>
            </div>
            
            <div class="vehicle-details-container">
                <!-- Informations sur la voiture -->
                <div class="detail-card">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-car"></i>
                        </div>
                        <h2 class="card-title">Détails du Véhicule</h2>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-car-side"></i> Marque:</span>
                        <span class="detail-value"><?= htmlspecialchars($vehicle['marque']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-car-alt"></i> Modèle:</span>
                        <span class="detail-value"><?= htmlspecialchars($vehicle['modele']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-calendar-alt"></i> Année:</span>
                        <span class="detail-value"><?= htmlspecialchars($vehicle['annee']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-id-card"></i> Immatriculation:</span>
                        <span class="detail-value highlight-value"><?= htmlspecialchars($vehicle['matricule']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-tachometer-alt"></i> Kilométrage:</span>
                        <span class="detail-value"><?= number_format($vehicle['kilometrage'], 0, ',', ' ') ?> km</span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-gas-pump"></i> Type de carburant:</span>
                        <span class="detail-value"><?= htmlspecialchars($vehicle['type_carburant']) ?></span>
                    </div>
                </div>
                
                <!-- Informations sur le client -->
                <div class="detail-card">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-user"></i>
                        </div>
                        <h2 class="card-title">Propriétaire</h2>
                    </div>
                    
                    <?php if($client): ?>
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-signature"></i> Nom complet:</span>
                        <span class="detail-value highlight-value"><?= htmlspecialchars($client['Nome']) ?> <?= htmlspecialchars($client['Prenom']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-phone"></i> Téléphone:</span>
                        <span class="detail-value"><?= htmlspecialchars($client['Telephone']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-envelope"></i> Email:</span>
                        <span class="detail-value"><?= htmlspecialchars($client['email']) ?></span>
                    </div>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-map-marker-alt"></i> Adresse:</span>
                        <span class="detail-value"><?= htmlspecialchars($client['addresse']) ?></span>
                    </div>

                    <?php if (!empty($client['ice'])): ?>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-map-marker-alt"></i> ICE:</span>
                            <span class="detail-value"><?= htmlspecialchars($client['ice']) ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-calendar-alt"></i> Date d'enregistrement:</span>
                        <span class="detail-value"><?= date('d/m/Y', strtotime($client['created_at'])) ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label"><i class="fas fa-history"></i> Date mes à jour:</span>
                        <span class="detail-value"><?= date('d/m/Y', strtotime($client['updated_at'])) ?></span>
                    </div>
                    <?php else: ?>
                    <div class="detail-row">
                        <span class="detail-value">Aucune information sur le propriétaire disponible</span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Historique des réparations -->
            <div class="repairs-section">
                <div class="card-header">
                    <div class="card-icon">
                        <i class="fas fa-tools"></i>
                    </div>
                    <h2 class="card-title">Historique des Réparations</h2>
                </div>
                
                <?php if(!empty($repairs)): ?>
               <?php foreach($repairs as $item): ?>
                    <div class="repair-item">
                        <div class="repair-header">
                            <span class="repair-date">
                                <i class="far fa-calendar-alt"></i>
                                <?php
                                    if (!empty($item['date_creation'])) {
                                        echo date('d/m/Y H:i:s', strtotime($item['date_creation']));
                                    } else {
                                        echo 'Date inconnue';
                                    }
                                ?>
                            </span>
                            <span class="invoice-number">
                                <strong>Facture N°: </strong>
                                <?= htmlspecialchars($item['numero_facture'] ?? '---') ?>
                            </span>
                            <span class="repair-cost">
                                <strong>Total TTC: </strong>
                                <?= number_format($item['total_ttc'] ?? 0, 2, ',', ' ') ?> DH
                            </span>
                            <span class="payment-status">
                                <strong>Statut Paiement: </strong>
                                <?= htmlspecialchars($item['statut_paiement'] ?? '---') ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-repairs">
                    <i class="fas fa-info-circle" style="font-size: 24px; margin-bottom: 10px;"></i>
                    <p>Aucune réparation enregistrée pour ce véhicule</p>
                </div>
            <?php endif; ?>
            </div>
        </div>
        </div>
    </div>
    <script src="js/script.js"></script>

</body>
</html>