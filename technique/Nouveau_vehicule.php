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

    // جلب قائمة العملاء لعرضها في القائمة المنسدلة
    $clients = [];
    $select_clients = mysqli_query($conn, "SELECT client_id, Nome, Telephone, Prenom FROM client") or die('query failed');
    while($row = mysqli_fetch_assoc($select_clients)){
        $clients[] = $row;
    }

    // معالجة إرسال بيانات السيارة
    if(isset($_POST['submit_voiture'])){
        $client_id = $_POST['client_id'];
        $matricule = $_POST['matricule'];
        $marque = $_POST['marque'];
        $modele = $_POST['modele'];
        $annee = $_POST['annee'];
        $couleur = $_POST['couleur'];
        $type_carburant = $_POST['type_carburant'];
        $kilometrage = $_POST['kilometrage'];

        // إدخال البيانات في جدول السيارات
        $sql = "INSERT INTO voiture (client_id, matricule, marque, modele, annee, couleur, type_carburant, kilometrage, created_at, situation) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'en attente')";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('isssissi', $client_id, $matricule, $marque, $modele, $annee, $couleur, $type_carburant, $kilometrage);

        if($stmt->execute()){
            $success_msg = "✅ Véhicule enregistré avec succès. <br>
                            - Marque/Modèle: $marque $modele<br>
                            - Immatriculation: $matricule<br>
                            - Année: $annee<br>
                            - Kilométrage: $kilometrage km";
        } else {
            $error_msg = "❌ Erreur lors de l'enregistrement du véhicule. Veuillez :<br>
                        1) Vérifier les données saisies<br>
                        2) Réessayer<br>
                        3) Contacter le support technique si le problème persiste";
        }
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <!-- styles.css -->
    <style>
         :root {
        --primary-red: #e74c3c;
        --dark-red: #c0392b;
        --light-gray: #f5f5f5;
        --medium-gray: #e0e0e0;
        --dark-gray: #333333;
        --white: #ffffff;
        --shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        --transition: all 0.3s ease;
    }
    
    .elegant-form-container {
        background-color: var(--white);
        padding: 2.5rem;
        border-radius: 12px;
        box-shadow: var(--shadow);
        max-width: 900px;
        margin: 0 auto;
        border: 1px solid var(--medium-gray);
    }
    
    .elegant-form-title {
        color: var(--primary-red);
        text-align: center;
        margin-bottom: 2rem;
        font-size: 1.8rem;
        font-weight: 600;
        position: relative;
        padding-bottom: 1rem;
    }
    
    .elegant-form-title:after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        width: 80px;
        height: 3px;
        background: var(--primary-red);
    }
    
    .elegant-client-form {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }
    
    .form-row {
        display: flex;
        gap: 1.5rem;
    }
    
    .form-group {
        flex: 1;
        position: relative;
    }
    
    .form-group.full-width {
        flex: 100%;
    }
    
    label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: var(--dark-gray);
        font-size: 0.9rem;
    }
    
    .required:after {
        content: " *";
        color: var(--primary-red);
    }
    
    .input-wrapper {
        position: relative;
    }
    
    input, textarea {
        width: 100%;
        padding: 0.8rem 1rem 0.8rem 2.5rem;
        border: 1px solid var(--medium-gray);
        border-radius: 6px;
        font-size: 0.95rem;
        transition: var(--transition);
        background-color: var(--light-gray);
    }
    
    textarea {
        min-height: 100px;
        resize: vertical;
    }
    
    input:focus, textarea:focus {
        outline: none;
        border-color: var(--primary-red);
        box-shadow: 0 0 0 2px rgba(231, 76, 60, 0.2);
    }
    
    .input-icon {
        position: absolute;
        left: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--primary-red);
        font-size: 1rem;
    }
    
    textarea + .input-icon {
        top: 1.2rem;
    }
    
    .form-actions {
        text-align: center;
        margin-top: 1.5rem;
    }
    
    .elegant-submit-btn {
        background: linear-gradient(135deg, var(--primary-red), var(--dark-red));
        color: var(--white);
        border: none;
        padding: 0.8rem 2rem;
        border-radius: 30px;
        cursor: pointer;
        font-size: 1rem;
        font-weight: 500;
        transition: var(--transition);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        overflow: hidden;
        position: relative;
    }
    
    .elegant-submit-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
    }
    
    .btn-text {
        display: inline-block;
        transition: var(--transition);
    }
    
    .btn-icon {
        margin-left: 0.5rem;
        opacity: 0;
        transform: translateX(-10px);
        transition: var(--transition);
    }
    
    .elegant-submit-btn:hover .btn-text {
        transform: translateX(-5px);
    }
    
    .elegant-submit-btn:hover .btn-icon {
        opacity: 1;
        transform: translateX(0);
    }
    
    @media (max-width: 768px) {
        .form-row {
            flex-direction: column;
            gap: 1rem;
        }
        
        .elegant-form-container {
            padding: 1.5rem;
        }
    }
        /* إضافة أنماط إضافية لنموذج السيارة */
        .select-wrapper {
            position: relative;
        }
        
        .select-wrapper select {
            width: 100%;
            padding: 0.8rem 1rem 0.8rem 2.5rem;
            border: 1px solid var(--medium-gray);
            border-radius: 6px;
            font-size: 0.95rem;
            transition: var(--transition);
            background-color: var(--light-gray);
            appearance: none;
            -webkit-appearance: none;
        }
        
        .select-wrapper:after {
            content: "▼";
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-red);
            pointer-events: none;
        }
        
        .year-kilometrage {
            display: flex;
            gap: 1.5rem;
        }
        
        .year-kilometrage .form-group {
            flex: 1;
        }
         /* alert error and success */
    .alert {
        padding: 15px;
        margin-bottom: 20px;
        border-radius: 4px;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        line-height: 1.6;
    }
    
    .alert-success {
        background-color: #e8f5e9;
        color: #2e7d32;
        border: 1px solid #c8e6c9;
    }
    
    .alert-error {
        background-color: #ffebee;
        color: #c62828;
        border: 1px solid #ffcdd2;
    }
    
    .alert-title {
        font-weight: bold;
        margin-bottom: 10px;
        font-size: 18px;
    }
    
    .alert-list {
        margin-top: 8px;
        padding-left: 20px;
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
                    <?php if(isset($success_msg)): ?>
                        <div class="alert alert-success">
                            <div class="alert-title">✔ Enregistrement réussi</div>
                            <?php echo $success_msg; ?>
                        </div>
                    <?php endif; ?>

                    <?php if(isset($error_msg)): ?>
                        <div class="alert alert-error">
                            <div class="alert-title">✖ Erreur d'enregistrement</div>
                            <?php echo $error_msg; ?>
                        </div>
                    <?php endif; ?>
                    
                    <h1>Nouveau Véhicule</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Clients</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Nouveau Véhicule</span>
                    </div>
                </div>
                
                <!-- نموذج إضافة سيارة جديد -->
                <div class="elegant-form-container">
                    <h2 class="elegant-form-title">Nouveau Véhicule</h2>
                    
                    <form action="" method="post" class="elegant-client-form">
                        <!-- معلومات العميل -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="client_id" class="required">Client propriétaire</label>
                                <div class="select-wrapper">
                                    <select id="client_id" name="client_id" required>
                                        <option value="">Sélectionnez un client</option>
                                        <?php foreach($clients as $client): ?>
                                            <option value="<?php echo $client['client_id']; ?>">
                                                <?php echo $client['Telephone'] . ' || ' . $client['Nome'] . ' ' . $client['Prenom']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="input-icon">👤</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- معلومات السيارة الأساسية -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="matricule" class="required">Immatriculation</label>
                                <div class="input-wrapper">
                                    <input type="text" id="matricule" name="matricule" required placeholder="Ex: 12345-A-56">
                                    <span class="input-icon">🚗</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="marque" class="required">Marque</label>
                                <div class="input-wrapper">
                                    <input type="text" id="marque" name="marque" required placeholder="Ex: Renault">
                                    <span class="input-icon">🏭</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modele" class="required">Modèle</label>
                                <div class="input-wrapper">
                                    <input type="text" id="modele" name="modele" required placeholder="Ex: Clio">
                                    <span class="input-icon">🚘</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="couleur">Couleur</label>
                                <div class="input-wrapper">
                                    <input type="text" id="couleur" name="couleur" placeholder="Ex: Rouge">
                                    <span class="input-icon">🎨</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- السنة والكيلومترات -->
                        <div class="form-row year-kilometrage">
                            <div class="form-group">
                                <label for="annee">Année</label>
                                <div class="input-wrapper">
                                    <input type="number" id="annee" name="annee" min="1900" max="<?php echo date('Y') + 1; ?>" placeholder="Ex: 2020">
                                    <span class="input-icon">📅</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="kilometrage">Kilométrage</label>
                                <div class="input-wrapper">
                                    <input type="number" id="kilometrage" name="kilometrage" min="0" placeholder="Ex: 45000">
                                    <span class="input-icon">⏱️</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- نوع الوقود -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="type_carburant">Type de carburant</label>
                                <div class="select-wrapper">
                                    <select id="type_carburant" name="type_carburant">
                                        <option value="">Sélectionnez</option>
                                        <option value="Essence">Essence</option>
                                        <option value="Diesel">Diesel</option>
                                        <option value="Hybride">Hybride</option>
                                        <option value="Electrique">Électrique</option>
                                        <option value="GPL">GPL</option>
                                    </select>
                                    <span class="input-icon">⛽</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- زر الإرسال -->
                        <div class="form-actions">
                            <button type="submit" class="elegant-submit-btn" name="submit_voiture">
                                <span class="btn-text">Enregistrer le véhicule</span>
                                <span class="btn-icon">→</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script src="js/script.js"></script>
</body>
</html>