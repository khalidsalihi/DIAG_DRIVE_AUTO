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

    // Vérifier que l'ID de la facture est présent
    if(!isset($_GET['payer']) || !is_numeric($_GET['payer'])){
        header('location:dashboard.php');
        exit();
    }

    $payer_id = intval($_GET['payer']);

    // Récupérer la facture et vérifier qu'elle existe
    $select_facture = mysqli_query($conn, "SELECT * FROM `facture` WHERE facture_id = '$payer_id' LIMIT 1");
    if(mysqli_num_rows($select_facture) == 0){
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur',
            'message' => 'La facture est introuvable',
            'icon' => '✗'
        ];
        header('location:dashboard.php');
        exit();
    }

    $row = mysqli_fetch_assoc($select_facture);

    // Récupérer le dernier paiement (s'il existe)
    $select_last_paiement = mysqli_query($conn, 
        "SELECT * FROM `paiements` 
        WHERE facture_id = '".$row['facture_id']."' 
        ORDER BY paiement_id DESC LIMIT 1"
    );

    $row_pai = null;
    if(mysqli_num_rows($select_last_paiement) > 0){
        $row_pai = mysqli_fetch_assoc($select_last_paiement);
    }

    // Traitement du paiement
    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_paiement'])){
        $facture_id = intval($_POST['facture_id']);
        $montant_paye = floatval($_POST['montant_a_payer']);
        $mode_paiement = mysqli_real_escape_string($conn, $_POST['mode_paiement']);
        $details = isset($_POST['details']) ? mysqli_real_escape_string($conn, $_POST['details']) : '';
        
        // Vérification du montant
        if($montant_paye <= 0){
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de paiement',
                'message' => 'Le montant doit être supérieur à zéro',
                'icon' => '✗'
            ];
            header('location: view_paiement.php?payer='.$facture_id);
            exit();
        }

        // Démarrer la transaction
        mysqli_begin_transaction($conn);

        try {
            // Vérifier que le montant ne dépasse pas le restant
            $select_restant = mysqli_query($conn, 
                "SELECT montant_restant FROM `facture` 
                WHERE facture_id = $facture_id FOR UPDATE"
            );
            
            $restant = mysqli_fetch_assoc($select_restant)['montant_restant'];
            
            if($montant_paye > $restant){
                throw new Exception("Le montant saisi dépasse le montant restant à payer");
            }

            // Mettre à jour la facture
            $update_facture = mysqli_query($conn, 
                "UPDATE `facture` 
                SET Paye = Paye + $montant_paye, 
                    montant_restant = montant_restant - $montant_paye 
                WHERE facture_id = $facture_id"
            );
            
            if(!$update_facture){
                throw new Exception("Erreur lors de la mise à jour de la facture: ".mysqli_error($conn));
            }

            // Enregistrer le paiement
            $insert_paiement = mysqli_query($conn, 
                "INSERT INTO `paiements` 
                (facture_id, montant, mode_paiement, details, admin_id) 
                VALUES ($facture_id, $montant_paye, '$mode_paiement', '$details', '$admin_id')"
            );
            
            if(!$insert_paiement){
                throw new Exception("Erreur lors de l'enregistrement du paiement: ".mysqli_error($conn));
            }

            // Commit de la transaction
            mysqli_commit($conn);

            // Récupérer le paiement nouvellement enregistré
            $select_paiement = mysqli_query($conn, 
                "SELECT * FROM `paiements` 
                WHERE facture_id = '$facture_id' 
                ORDER BY paiement_id DESC LIMIT 1"
            );
            
            if(mysqli_num_rows($select_paiement) > 0){
                $row_pai = mysqli_fetch_assoc($select_paiement);
            }

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Paiement réussi',
                'message' => 'Le paiement a été enregistré avec succès',
                'icon' => '✓',
                'details' => [
                    'Numéro de facture' => $facture_id,
                    'Montant' => number_format($montant_paye, 2).' MAD'
                ]
            ];
            
            header('location: view_paiement.php?payer='.$facture_id);
            exit();
            
        } catch(Exception $e) {
            mysqli_rollback($conn);
            
            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de paiement',
                'message' => $e->getMessage(),
                'icon' => '✗',
                'details' => [
                    'Numéro de facture' => $facture_id,
                    'Code d\'erreur' => mysqli_errno($conn)
                ]
            ];
            
            header('location: view_paiement.php?payer='.$facture_id);
            exit();
        }
    }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Paiement de Facture - Atelier Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <style>
        /* Styles spécifiques à la page de paiement */
        .paiement-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 25px;
            margin-top: 20px;
        }
        
        .paiement-header {
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        
        .paiement-header h2 {
            color: #2c3e50;
            margin: 0;
            font-size: 1.5em;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-facture-section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        
        .info-facture-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 12px;
            border-radius: 4px;
            background: white;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
        }
        
        .info-value {
            font-weight: 500;
        }
        
        .highlight {
            background: #e6f7ff;
            border-left: 3px solid #1890ff;
        }
        
        .paid {
            background: #e6ffed;
            border-left: 3px solid #52c41a;
        }
        
        .remaining {
            background: #fff1f0;
            border-left: 3px solid #ff4d4f;
        }
        
        .form-section {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #34495e;
            font-weight: 600;
        }
        
        .montant-input {
            display: flex;
            align-items: center;
        }
        
        .input-paiement {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
            margin-right: 10px;
        }
        
        .select-paiement {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
            background-color: white;
        }
        
        .textarea-paiement {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
            min-height: 80px;
            resize: vertical;
        }
        
        .paiement-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 30px;
        }
        
        .btn-confirmer-paiement, .btn-annuler-paiement {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn-confirmer-paiement {
            background-color: #2ecc71;
            color: white;
        }
        
        .btn-confirmer-paiement:hover {
            background-color: #27ae60;
        }
        
        .btn-annuler-paiement {
            background-color: #e74c3c;
            color: white;
        }
        
        .btn-annuler-paiement:hover {
            background-color: #c0392b;
        }
        
        .hint {
            display: block;
            margin-top: 5px;
            color: #6c757d;
            font-size: 0.85em;
        }
        
        @media (max-width: 767px) {
            .info-facture-grid {
                grid-template-columns: 1fr;
            }
            
            .paiement-footer {
                flex-direction: column;
            }
            
            .btn-confirmer-paiement, 
            .btn-annuler-paiement {
                width: 100%;
                margin-bottom: 10px;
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
    .btn-create {
        background-color:rgb(231, 185, 60); /* Rouge */
        color: white;
        padding: 10px 15px;
        border-radius: 5px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        text-decoration:none;
    }
    .btn-create:hover{
        background-color:rgb(194, 155, 47); /* Rouge */
        transition: 0.3s;
    }
    </style>
</head>
<body>
    <!-- la parter de notification -->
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

    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php include('sidebar.php'); ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
            <?php include('top_bar.php'); ?>

            <!-- Contenu de la page de paiement -->
            <div class="content">
                <div class="page-header">
                    <h1>Paiement de Facture</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Factures</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Paiement</span>
                    </div>
                </div>

                <!-- Section de paiement intégrée -->
                <div class="paiement-container">
                    <div class="paiement-header">
                        <h2><i class="fas fa-credit-card"></i> Paiement de la facture</h2>
                        <p>Facture N°: <strong><?php echo htmlspecialchars($row['numero_facture']); ?></strong> | Date: <?php echo date('d/m/Y', strtotime($row['date_creation'])); ?></p>
                    </div>
                    
                    <div class="paiement-body">
                        <!-- Informations sur la facture -->
                        <div class="info-facture-section">
                            <div class="info-facture-grid">
                                <div class="info-item">
                                    <span class="info-label">Total HT:</span>
                                    <span class="info-value"><?php echo number_format($row['total_ht'], 2); ?> DH</span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">TVA:</span>
                                    <span class="info-value"><?php echo number_format($row['total_tva'], 2); ?> DH</span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">Remise:</span>
                                    <span class="info-value"><?php echo number_format($row['remise_globale'], 2); ?> DH</span>
                                </div>
                                <div class="info-item highlight">
                                    <span class="info-label">Total TTC:</span>
                                    <span class="info-value"><?php echo number_format($row['total_ttc'], 2); ?> DH</span>
                                </div>
                                <div class="info-item paid">
                                    <span class="info-label">Déjà payé:</span>
                                    <span class="info-value">
                                        <?php echo number_format($row['Paye'], 2); ?> DH
                                    </span>
                                </div>
                                <div class="info-item remaining">
                                    <span class="info-label">Reste à payer:</span>
                                    <span class="info-value">
                                        <?php echo number_format($row['montant_restant'], 2); ?> DH
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Formulaire de paiement -->
                        <form id="formPaiement" method="post" action="">
                            <input type="hidden" name="facture_id" value="<?php echo $row['facture_id']; ?>">
                            
                            <!-- Montant à payer -->
                            <div class="form-section">
                                <label for="montant">Montant à payer:</label>
                                <div class="montant-input">
                                    <?php if ($row['montant_restant'] <= 0): ?>
                                        <span class="info-value" style="color: red; font-weight: bold;">Aucun montant restant à payer</span>
                                    <?php else: ?>
                                    <input type="number" step="0.01" id="montant" name="montant_a_payer" 
                                        placeholder="Entrez le montant à payer" 
                                        value="<?php echo ($row['montant_restant'] > 0) ? $row['montant_restant'] : 0; ?>" 
                                        min="0" max="<?php echo $row['montant_restant']; ?>" 
                                        class="input-paiement" required>
                                    <span>DH</span>
                                    <?php endif; ?>
                                </div>
                                <small class="hint">Maximum: <?php echo number_format($row['montant_restant'], 2); ?> DH</small>
                            </div>
                            
                            <!-- Mode de paiement -->
                            <div class="form-section">
                                <label for="mode_paiement">Mode de paiement:</label>
                                <select id="mode_paiement" name="mode_paiement" class="select-paiement" required>
                                    <option value="espèces">Espèces</option>
                                    <option value="carte">Carte Bancaire</option>
                                    <option value="virement">Virement Bancaire</option>
                                    <option value="chèque">Chèque</option>
                                    <option value="autre">Autre moyen</option>
                                </select>
                            </div>
                            
                            <!-- Détails supplémentaires -->
                            <div class="form-section">
                                <label for="details">Informations supplémentaires:</label>
                                <textarea id="details" name="details" class="textarea-paiement" 
                                    placeholder="Référence de paiement, numéro de chèque..."></textarea>
                            </div>
                            
                            <!-- Boutons d'action -->
                            <div class="paiement-footer">
                                <a style="text-decoration: none;" href="liste_facture.php" class="btn-annuler-paiement">
                                    <i class="fas fa-times-circle"></i> Retour à la liste des factures
                                </a>
                                <button type="submit" name="submit_paiement" class="btn-confirmer-paiement">
                                    <i class="fas fa-check-circle"></i> Enregistrer le paiement
                                </button>
                                <?php if($row_pai): ?>
                                    <a href="create_bon.php?bon_repara=<?php echo $row_pai['paiement_id']; ?>" class="btn-create" title="Créer un bon">
                                        <i class="fas fa-file-invoice"></i> Nouveau Bon
                                    </a>
                                    <?php else: ?>
                                    <span class="btn-create" style="opacity:0.5; cursor:not-allowed;" title="Aucun paiement enregistré">
                                        <i class="fas fa-file-invoice"></i> Nouveau Bon
                                    </span>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script src="js/script.js"></script>
    <script src="js/print.js"></script>
    <script>
    // Validation du formulaire
    document.getElementById('formPaiement').addEventListener('submit', function(e) {
        const montant = parseFloat(document.getElementById('montant').value);
        const reste = parseFloat(<?php echo $row['Reste']; ?>);

        if (montant > reste) {
            e.preventDefault();
            alert('Le montant saisi dépasse le reste à payer.');
            return false;
        }
            
            if (montant <= 0) {
                e.preventDefault();
                alert('Veuillez saisir un montant valide.');
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>