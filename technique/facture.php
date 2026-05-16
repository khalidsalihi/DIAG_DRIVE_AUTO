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

    // Récupération des données de l'administrateur
    $fetch_admin = null;
    $stmt = $conn->prepare("SELECT * FROM `admin` WHERE admin_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if($result->num_rows > 0){
            $fetch_admin = $result->fetch_assoc();
        }
        $stmt->close();
    }

    // Taux de TVA par défaut
    $tva_rate = 20;
    $stmt = $conn->prepare("SELECT taux_tva FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if($result->num_rows > 0){
            $tva_data = $result->fetch_assoc();
            $tva_rate = (float)$tva_data['taux_tva'];
        }
        $stmt->close();
    }

    // Récupération des données du véhicule
    $voiture_id = isset($_GET['reparation']) ? (int)$_GET['reparation'] : null;
    $voiture_data = null;

    if ($voiture_id) {
        $stmt = $conn->prepare("
            SELECT v.*, c.Nome, c.Prenom, c.Telephone, c.email, c.ice
            FROM voiture v
            JOIN client c ON v.client_id = c.client_id
            WHERE v.voiture_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("i", $voiture_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $voiture_data = $result->fetch_assoc();
            $stmt->close();
        }
    }

    // Récupération des pièces détachées disponibles
    $pieces = [];
    $stmt = $conn->prepare("SELECT piece_id, reference, designation, prix_vente FROM piece WHERE quantite_stock > 0");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $pieces[] = $row;
        }
        $stmt->close();
    }

    // Récupération des services disponibles
    $services = [];
    $stmt = $conn->prepare("SELECT service_id, code_service, nom_service, prix_standard FROM service");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        $stmt->close();
    }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="hsla(6, 53.10%, 44.30%, 0.20)">
    <title>Facture de Réparation Automobile</title>
    <link rel="stylesheet" href="css/dashbord.css">
    <link rel="stylesheet" href="css/facture.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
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
    /* style facture */
    .item-selector {
            position: relative;
            width: 100%;
        }
        
        .item-selector select, 
        .item-selector input {
            width: 100%;
            padding: 8px;
            box-sizing: border-box;
        }
        
        .item-selector input[name="description[]"] {
            display: none;
        }
        
        #cheque-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-top: 10px;
        }
        
        #cheque-info .form-group {
            margin-bottom: 10px;
        }
        
        #search-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background: white;
            width: 80%;
            max-width: 800px;
            border-radius: 8px;
            overflow: hidden;
        }
        
        .modal-header {
            padding: 15px;
            background: #e74c3c;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5em;
            cursor: pointer;
        }
        
        .search-bar {
            padding: 15px;
            display: flex;
        }
        
        .search-bar input {
            flex: 1;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px 0 0 4px;
        }
        
        .search-bar button {
            padding: 8px 15px;
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 0 4px 4px 0;
            cursor: pointer;
        }
        
        .search-results {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .modal-footer {
            padding: 15px;
            text-align: right;
            border-top: 1px solid #eee;
        }
        /* changer le couleur de fond et couleur de text et couleur de button */
        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color:  #e74c3c;
            color: #fff;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: bold;
        }
        .search-btn {
            background-color:#e74c3c;
            color: #fff;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            margin-left: 10px;
            cursor: pointer;
            transition: var(--transition);
            font-size: 14px;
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
        <?php if (isset($_SESSION['notification'])): ?>
            <div id="notification" class="notification <?php echo $_SESSION['notification']['type']; ?>">
                <div class="notification-icon"><?php echo $_SESSION['notification']['icon']; ?></div>
                <div class="notification-content">
                    <h3><?php echo $_SESSION['notification']['title']; ?></h3>
                    <p><?php echo $_SESSION['notification']['message']; ?></p>
                    <?php if (!empty($_SESSION['notification']['details'])): ?>
                        <ul class="notification-details">
                            <?php foreach ($_SESSION['notification']['details'] as $label => $value): ?>
                                <li><strong><?php echo $label; ?>:</strong> <?php echo $value; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <span class="notification-close" onclick="hideNotification()">×</span>
            </div>
            <?php unset($_SESSION['notification']); ?>
        <?php endif; ?>
            <!-- Dashboard Content -->
            <div class="content">
                <div class="page-header">
                    <h1>Tableau de Bord</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Tableau de Bord</span>
                    </div>
                </div>
                
                <!-- Stats Cards -->
               <div class="body">
                <div class="invoice-container">
                    <div class="invoice-header">
                        <div>
                            <h1 class="invoice-title">Garage Automobile</h1>
                            <p class="invoice-subtitle">Facture de Réparation</p>
                        </div>
                        <div style="text-align: right;">
                            <p style="margin: 0;">Facture #<?php echo date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT); ?></p>
                            <p style="margin: 5px 0 0;">Date: <?php echo date('d/m/Y'); ?></p>
                        </div>
                    </div>
                    
                    <div class="invoice-body">
                        <form action="save_facture.php" method="POST">
                            <input type="hidden" name="voiture_id" value="<?php echo $voiture_id; ?>">
                            
                            <div class="form-grid">
                                <div class="info-card">
                                    <h3><i class="fas fa-user"></i> Informations Client</h3>
                                    <div class="form-group">
                                        <label>Nom Complet</label>
                                        <input type="text" name="client_name" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['Nome'] . ' ' . htmlspecialchars($voiture_data['Prenom'])) : ''; ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Téléphone</label>
                                        <input type="text" name="client_phone" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['Telephone']) : ''; ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Email</label>
                                        <input type="email" name="client_email" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['email'] ?? '') : ''; ?>">
                                    </div>
                                  <?php if(!empty($voiture_data['ice'])) { ?>
                                        <div class="form-group">
                                            <label>ICE</label>
                                            <input type="text" name="ice" value="<?php echo isset($voiture_data['ice']) ? htmlspecialchars($voiture_data['ice']) : ''; ?>">
                                        </div>
                                    <?php } ?>
                                </div>
                                
                                <div class="info-card">
                                    <h3><i class="fas fa-car"></i> Informations Véhicule</h3>
                                    <div class="form-group">
                                        <label>Marque</label>
                                        <input type="text" name="car_marque" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['marque']) : ''; ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Modèle</label>
                                        <input type="text" name="car_modele" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['modele']) : ''; ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Immatriculation</label>
                                        <input type="text" name="car_matricule" value="<?php echo $voiture_data ? htmlspecialchars($voiture_data['matricule']) : ''; ?>" required>
                                    </div>
                                </div>
                            </div>
                            
                            <h3 class="section-title"><i class="fas fa-tools"></i> Détails des Réparations</h3>
                            
                            <div class="table-container">
                                <table class="table" id="repairs-table">
                                <thead>
                                    <tr>
                                        <th width="15%">Type</th>
                                        <th width="25%">Description</th>
                                        <th width="10%">Qté</th>
                                        <th width="15%">Prix Unitaire</th>
                                        <th width="10%">Remise %</th>
                                        <th width="15%">Total</th>
                                        <th width="10%">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <select name="item_type[]" class="item-type" required onchange="updateItems(this)">
                                                <option value="">Sélectionner un type</option>
                                                <option value="service">Service</option>
                                                <option value="piece">Pièce</option>
                                                <option value="other">Autre</option>
                                            </select>
                                        </td>
                                        <td>
                                            <div class="item-selector">
                                                <select name="item_id[]" class="item-list" disabled required>
                                                    <option value="">Choisir d'abord un type</option>
                                                </select>
                                                <input type="text" name="description[]" style="display:none;">
                                            </div>
                                        </td>
                                        <td><input type="number" name="quantity[]" min="1" value="1" class="quantity" required></td>
                                        <td><input type="number" name="price[]" step="0.01" min="0" class="price" required></td>
                                        <td><input type="number" name="discount[]" min="0" max="100" value="0" class="discount"></td>
                                        <td class="total">0.00</td>
                                        <td>
                                            <button type="button" class="btn btn-secondary search-item">
                                                <i class="fas fa-search"></i>
                                            </button>
                                            <button type="button" class="btn remove-line">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                                </table>
                            </div>
                            
                            <div class="no-print" style="text-align: right; margin-bottom: 20px;">
                                <button type="button" class="btn" id="add-line">
                                    <i class="fas fa-plus"></i> Ajouter une Ligne
                                </button>
                            </div>
                            
                            <div class="total-section">
                                <div class="total-grid">
                                    <div>
                                    <div class="total-item">
                                        <label>Remise Globale (%)</label>
                                        <input type="number" name="global_discount" min="0" max="100" value="0" id="global-discount">
                                    </div>
                                        <div class="total-item">
                                            <label>Montant HT</label>
                                            <input type="text" id="total-ht" readonly value="0.00">
                                        </div>
                                    </div>
                                    <div>
                                        <div class="total-item">
                                            <label id="tva-label">TVA (<?php echo $tva_rate; ?>%)</label>
                                            <input type="text" id="total-tva" readonly value="0.00">
                                        </div>
                                        <div class="total-item">
                                            <label>Montant TTC</label>
                                            <input type="text" id="total-ttc" readonly value="0.00">
                                        </div>
                                    </div>
                                    <div>
                                        <div class="form-group">
                                            <label>Mode de Paiement</label>
                                            <select name="payment_method" required>
                                                <option value="Espèces">Espèces</option>
                                                <option value="Carte">Carte Bancaire</option>
                                                <option value="Chèque">Chèque</option>
                                                <option value="Virement">Virement</option>
                                                <option value="Autre">Autre</option>
                                            </select>
                                        </div>
                                        <div id="cheque-info" style="display:none;">
                                            <div class="form-group">
                                                <label>Numéro de Chèque</label>
                                                <input type="text" name="cheque_number">
                                            </div>
                                            <div class="form-group">
                                                <label>Banque</label>
                                                <input type="text" name="bank_name">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label>Montant Payé</label>
                                            <input type="number" name="amount_paid" step="0.01" min="0" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-group" style="margin-top: 15px;">
                                    <label>Notes</label>
                                    <textarea name="notes" rows="2" style="width: 100%; padding: 10px; border-radius: 4px; border: none; background-color: rgba(255, 255, 255, 0.1); color: white;"></textarea>
                                </div>
                            </div>
                            
                            <div class="action-buttons no-print">
                                <!-- <button type="button" class="btn btn-secondary" onclick="window.print()">
                                    <i class="fas fa-print"></i> Imprimer
                                </button> -->
                                <div>
                                    <button type="button" id="relod" class="btn btn-secondary" style="margin-right: 10px;">
                                        <i class="fas fa-redo"></i> Réinitialiser
                                    </button>
                                    <button type="submit" class="btn">
                                        <i class="fas fa-save"></i> Enregistrer la Facture
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Modal pour la recherche de services/pièces -->
                <div class="search-modal" id="search-modal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h3 style="margin: 0;" id="modal-title">Rechercher Services</h3>
                            <button class="close-modal">&times;</button>
                        </div>
                        <div class="modal-body">
                            <div class="search-bar">
                                <input type="text" id="search-input" placeholder="Rechercher...">
                                <button class="btn" id="search-button"><i class="fas fa-search"></i></button>
                            </div>
                            <div class="search-results">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Code</th>
                                            <th>Désignation</th>
                                            <th>Prix</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="search-results-body">
                                        <!-- Les résultats seront insérés ici -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-secondary close-modal">Fermer</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- javaScript -->

    <script>
        const notification = document.getElementById('notification');
        let timer;

        function hideNotification() {
            if (!notification) return;
            notification.style.animation = 'fadeOut 0.5s forwards';
            setTimeout(() => notification.remove(), 500);
            clearTimeout(timer);
        }

        if (notification) {
            timer = setTimeout(hideNotification, 5000);

            document.addEventListener('click', (e) => {
                if (!notification.contains(e.target)) {
                    hideNotification();
                }
            });
        }

    // Variables globales
    let currentRow = null;
    let currentSearchType = 'service';
    const services = <?php echo json_encode($services, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
    const pieces = <?php echo json_encode($pieces, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
    const tvaRate = <?php echo $tva_rate; ?>;

    // دالة لتحميل العناصر في القائمة المنسدلة
    function loadItemsToDropdown(items, dropdown, isService) {
        dropdown.innerHTML = '<option value="">Sélectionner</option>';
        
        if (!items || items.length === 0) {
            dropdown.innerHTML = '<option value="">Aucun élément trouvé</option>';
            return;
        }
        
        items.forEach(item => {
            const option = document.createElement('option');
            option.value = isService ? item.service_id : item.piece_id;
            
            const label = isService 
                ? `${item.nom_service || 'Sans nom'} (${item.prix_standard || 0} DH)`
                : `${item.designation || 'Sans nom'} (${item.prix_vente || 0} DH) [${item.reference || 'N/R'}]`;
            
            option.textContent = label;
            option.dataset.price = isService ? (item.prix_standard || 0) : (item.prix_vente || 0);
            option.dataset.desc = isService ? (item.nom_service || '') : (item.designation || '');
            
            dropdown.appendChild(option);
        });
    }

    // دالة لتحديث العناصر حسب النوع المختار
    function updateItems(select) {
        const type = select.value;
        const row = select.closest('tr');
        const itemList = row.querySelector('.item-list');
        const descInput = row.querySelector('input[name="description[]"]');
        const searchBtn = row.querySelector('.search-item');
            document.getElementById('relod').addEventListener('click', function() {
        location.reload();
    });
        
        // إعادة تعيين الحقول
        itemList.innerHTML = '<option value="">Sélectionner</option>';
        itemList.disabled = false;
        itemList.style.display = 'block';
        descInput.style.display = 'none';
        searchBtn.style.display = 'none';
        
        if (!type) {
            itemList.innerHTML = '<option value="">Choisir d\'abord un type</option>';
            itemList.disabled = true;
            return;
        }

        if (type === 'other') {
            itemList.style.display = 'none';
            descInput.style.display = 'block';
        } else {
            searchBtn.style.display = 'inline-block';
            
            // تحميل العناصر المناسبة حسب النوع
            const isService = type === 'service';
            const items = isService ? services : pieces;
            loadItemsToDropdown(items, itemList, isService);
            
            // إضافة حدث تغيير للعنصر المحدد
            itemList.onchange = function() {
                if (this.value) {
                    const selectedOption = this.options[this.selectedIndex];
                    const price = selectedOption.dataset.price;
                    const desc = selectedOption.dataset.desc;
                    
                    row.querySelector('.price').value = price;
                    row.querySelector('input[name="description[]"]').value = desc;
                    
                    calculateRowTotal.call(row.querySelector('.quantity'));
                }
            };
        }
    }

    // دالة لإضافة صف جديد
    function addNewRow() {
        const tbody = document.querySelector('#repairs-table tbody');
        const newRow = document.createElement('tr');
        
        newRow.innerHTML = `
            <td>
                <select name="item_type[]" class="item-type" required onchange="updateItems(this)">
                    <option value="">Sélectionner un type</option>
                    <option value="service">Service</option>
                    <option value="piece">Pièce</option>
                    <option value="other">Autre</option>
                </select>
            </td>
            <td>
                <div class="item-selector">
                    <select name="item_id[]" class="item-list" disabled required>
                        <option value="">Choisir d'abord un type</option>
                    </select>
                    <input type="text" name="description[]" style="display:none;">
                </div>
            </td>
            <td><input type="number" name="quantity[]" min="1" value="1" class="quantity" required></td>
            <td><input type="number" name="price[]" step="0.01" min="0" class="price" required></td>
            <td><input type="number" name="discount[]" min="0" max="100" value="0" class="discount"></td>
            <td class="total">0.00</td>
            <td>
                <button type="button" class="btn btn-secondary search-item" style="display:none;">
                    <i class="fas fa-search"></i>
                </button>
                <button type="button" class="btn remove-line">
                    <i class="fas fa-trash"></i>
                </button>
            </td>
        `;
        
        tbody.appendChild(newRow);
        addRowEvents(newRow);
    }

    // دالة لإضافة الأحداث للصف
    function addRowEvents(row) {
        // أحداث الحساب
        const inputs = row.querySelectorAll('.quantity, .price, .discount');
        inputs.forEach(input => {
            input.addEventListener('input', calculateRowTotal);
        });
        
        // حدث البحث
        row.querySelector('.search-item').addEventListener('click', function() {
            currentRow = row;
            const itemType = row.querySelector('.item-type').value;
            currentSearchType = itemType;
            
            document.getElementById('modal-title').textContent = 
                itemType === 'service' ? 'Rechercher Services' : 'Rechercher Pièces de Rechange';
            
            // عرض النتائج الأولية
            const items = currentSearchType === 'service' ? services : pieces;
            displaySearchResults(items);
            
            // عرض النافذة المنبثقة
            document.getElementById('search-modal').style.display = 'flex';
            document.getElementById('search-input').value = '';
            document.getElementById('search-input').focus();
        });
        
        // حدث حذف الصف
        row.querySelector('.remove-line').addEventListener('click', function() {
            row.remove(); // إزالة الصف من DOM
            calculateTotal(); // إعادة حساب المجموع الكلي إذا كان لديك هذه الدالة
        });
        
        // تحديث العناصر للصف الجديد
        updateItems(row.querySelector('.item-type'));
    }

    // دالة لعرض نتائج البحث
    function displaySearchResults(items) {
        const tbody = document.getElementById('search-results-body');
        tbody.innerHTML = '';
        
        if (!items || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center">Aucun résultat trouvé</td></tr>';
            return;
        }
        
        items.forEach(item => {
            const tr = document.createElement('tr');
            
            if (currentSearchType === 'service') {
                tr.innerHTML = `
                    <td>${item.code_service || 'N/A'}</td>
                    <td>${item.nom_service || 'Non spécifié'}</td>
                    <td>${(parseFloat(item.prix_standard) || 0).toFixed(2)} DH</td>
                    <td>
                        <button class="btn select-item" 
                                data-id="${item.service_id}" 
                                data-desc="${item.nom_service || ''}" 
                                data-price="${parseFloat(item.prix_standard) || 0}">
                            Sélectionner
                        </button>
                    </td>
                `;
            } else {
                tr.innerHTML = `
                    <td>${item.reference || 'N/A'}</td>
                    <td>${item.designation || 'Non spécifié'}</td>
                    <td>${(parseFloat(item.prix_vente) || 0).toFixed(2)} DH</td>
                    <td>
                        <button class="btn select-item" 
                                data-id="${item.piece_id}" 
                                data-desc="${item.designation || ''}" 
                                data-price="${parseFloat(item.prix_vente) || 0}">
                            Sélectionner
                        </button>
                    </td>
                `;
            }
            
            tbody.appendChild(tr);
        });
        
        // إضافة أحداث لأزرار التحديد
        document.querySelectorAll('.select-item').forEach(btn => {
            btn.addEventListener('click', function() {
                if (!currentRow) return;
                
                const id = this.getAttribute('data-id');
                const desc = this.getAttribute('data-desc');
                const price = this.getAttribute('data-price');
                
                // تحديث الصف الحالي
                const itemList = currentRow.querySelector('.item-list');
                const priceInput = currentRow.querySelector('.price');
                const descInput = currentRow.querySelector('input[name="description[]"]');
                
                if (itemList) itemList.value = id;
                if (priceInput) priceInput.value = price;
                if (descInput) descInput.value = desc;
                
                // إعادة حساب الإجمالي
                calculateRowTotal.call(currentRow.querySelector('.quantity'));
                
                // إغلاق النافذة المنبثقة
                document.getElementById('search-modal').style.display = 'none';
            });
        });
    }

   // دالة محسنة لحساب إجمالي الصف مع مراعاة الحالات المختلفة
function calculateRowTotal() {
    const row = this?.closest('tr');
    if (!row) return;
    
    // الحصول على القيم مع معالجة القيم الفارغة أو غير الصالحة
    const quantityInput = row.querySelector('.quantity');
    const priceInput = row.querySelector('.price');
    const discountInput = row.querySelector('.discount');
    const totalCell = row.querySelector('.total');
    
    // تحويل القيم مع التعامل مع القيم الفارغة أو غير الصالحة
    const quantity = parseFloat(quantityInput.value) || 0;
    const price = parseFloat(priceInput.value) || 0;
    let discount = parseFloat(discountInput.value) || 0;
    
    // التأكد من أن الخصم ضمن النطاق المسموح به (0-100)
    discount = Math.min(Math.max(discount, 0), 100);
    
    // إذا كانت قيمة السعر صفر، نجعل الإجمالي صفر
    let total = 0;
    if (price > 0 && quantity > 0) {
        total = (quantity * price) * (1 - discount / 100);
    }
    
    // تحديث القيم في الخانات
    if (discountInput.value !== discount.toString()) {
        discountInput.value = discount;
    }
    
    totalCell.textContent = total.toFixed(2);
    
    // إعادة حساب المجاميع الكلية
    calculateTotals();
}
    // دالة لحساب المجاميع الكلية
    function calculateTotals() {
        let totalHT = 0;
        
        // حساب مجموع جميع الصفوف
        document.querySelectorAll('#repairs-table tbody tr').forEach(row => {
            const rowTotal = parseFloat(row.querySelector('.total').textContent) || 0;
            totalHT += rowTotal;
        });
        
        // تطبيق الخصم العام
        const globalDiscount = parseFloat(document.getElementById('global-discount').value) || 0;
        const validGlobalDiscount = Math.min(Math.max(globalDiscount, 0), 100);
        const totalAfterDiscount = totalHT * (1 - validGlobalDiscount / 100);
        
        // حساب الضريبة والمجموع الكلي
        const tva = totalAfterDiscount * (tvaRate / 100);
        const totalTTC = totalAfterDiscount + tva;
        
        // تحديث قيم الحقول
        document.getElementById('total-ht').value = totalAfterDiscount.toFixed(2);
        document.getElementById('total-tva').value = tva.toFixed(2);
        document.getElementById('tva-label').textContent = `TVA (${tvaRate}%)`;
        document.getElementById('total-ttc').value = totalTTC.toFixed(2);
        
        // تعيين القيمة الافتراضية للمبلغ المدفوع
        const amountPaidInput = document.querySelector('input[name="amount_paid"]');
        if (!amountPaidInput.value) {
            amountPaidInput.value = totalTTC.toFixed(2);
        }
    }

    // دالة للتبديل بين عرض وإخفاء معلومات الشيك
    function toggleChequeInfo(paymentMethod) {
        const chequeInfo = document.getElementById('cheque-info');
        const chequeFields = chequeInfo.querySelectorAll('input');
        
        if (paymentMethod === 'Chèque') {
            chequeInfo.style.display = 'block';
            chequeFields.forEach(input => {
                input.required = true;
            });
        } else {
            chequeInfo.style.display = 'none';
            chequeFields.forEach(input => {
                input.required = false;
                input.value = '';
            });
        }
    }

    // دالة للبحث عن العناصر
    function performSearch() {
        const searchTerm = document.getElementById('search-input').value.trim().toLowerCase();
        const items = currentSearchType === 'service' ? services : pieces;
        
        // عرض جميع العناصر إذا كان البحث فارغًا
        if (searchTerm.length < 2) {
            displaySearchResults(items);
            return;
        }
        
        // تصفية العناصر وفقًا لمصطلح البحث
        const filteredItems = items.filter(item => {
            if (currentSearchType === 'service') {
                return (
                    (item.nom_service && String(item.nom_service).toLowerCase().includes(searchTerm)) || 
                    (item.code_service && String(item.code_service).toLowerCase().includes(searchTerm))
                );
            } else {
                return (
                    (item.designation && String(item.designation).toLowerCase().includes(searchTerm)) || 
                    (item.reference && String(item.reference).toLowerCase().includes(searchTerm))
                );
            }
        });
        
        displaySearchResults(filteredItems);
    }

    // تهيئة الصفحة عند التحميل
    document.addEventListener('DOMContentLoaded', function() {
        // تحديث تسمية ضريبة القيمة المضافة
        document.getElementById('tva-label').textContent = `TVA (${tvaRate}%)`;
        
        // إضافة الأحداث للصف الأول
        const firstRow = document.querySelector('#repairs-table tbody tr');
        if (firstRow) {
            addRowEvents(firstRow);
        }
        
        // أحداث البحث
        document.getElementById('search-input').addEventListener('input', performSearch);
        document.getElementById('search-button').addEventListener('click', performSearch);
        
        // أحداث النافذة المنبثقة
        const searchModal = document.getElementById('search-modal');
        searchModal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
        
        document.querySelectorAll('.close-modal').forEach(btn => {
            btn.addEventListener('click', function() {
                searchModal.style.display = 'none';
            });
        });
        
        // حدث إضافة صف جديد
        document.getElementById('add-line').addEventListener('click', addNewRow);
        
        // حدث طريقة الدفع
        document.querySelector('select[name="payment_method"]').addEventListener('change', function() {
            toggleChequeInfo(this.value);
        });
        
        // حدث الخصم العام
        document.getElementById('global-discount').addEventListener('input', calculateTotals);
        
        // التحقق من صحة النموذج قبل الإرسال
        document.querySelector('form').addEventListener('submit', function(e) {
            let isValid = true;
            let errorMessage = '';
            
            // التحقق من أن كل صف به بيانات صالحة
            document.querySelectorAll('#repairs-table tbody tr').forEach((row, index) => {
                const type = row.querySelector('.item-type').value;
                const description = row.querySelector('input[name="description[]"]').value;
                const quantity = row.querySelector('.quantity').value;
                const price = row.querySelector('.price').value;
                
                if (!type || !description || !quantity || !price) {
                    isValid = false;
                    row.style.backgroundColor = 'rgba(255, 0, 0, 0.1)';
                    errorMessage = `La ligne ${index + 1} n'est pas complètement remplie`;
                } else {
                    row.style.backgroundColor = '';
                }
            });
            
            // التحقق من معلومات الشيك إذا لزم الأمر
            const paymentMethod = document.querySelector('select[name="payment_method"]').value;
            if (paymentMethod === 'Chèque') {
                const chequeNumber = document.querySelector('input[name="cheque_number"]').value;
                const bankName = document.querySelector('input[name="bank_name"]').value;
                
                if (!chequeNumber || !bankName) {
                    isValid = false;
                    errorMessage = 'Veuillez remplir tous les champs concernant le chèque';
                }
            }
            
            if (!isValid) {
                e.preventDefault();
                alert(errorMessage || 'Veuillez remplir tous les champs obligatoires');
            }
        });
        
        // حساب المجاميع الأولية345.00
        calculateTotals();
    });
</script>
    <script src="js/script.js"></script>
</body>
</html>