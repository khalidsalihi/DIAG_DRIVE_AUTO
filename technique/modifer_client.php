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

    // أرسال بينات العملاء إلى قاعدة البيانات

    if(isset($_POST['submit'])){
        // Création des variables
        $Nome = $_POST['Nome'];
        $Prenom = $_POST['Prenom'];
        $Telephone = $_POST['Telephone'];
        $email = $_POST['email'];
        $addresse = $_POST['addresse'];
        $notes = $_POST['notes'];
        
        // Requête d'insertion dans la base de données
        $sql = "INSERT INTO client(Nome, Prenom, Telephone, email, addresse, notes) VALUES(?,?,?,?,?,?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ssssss', $Nome, $Prenom, $Telephone, $email, $addresse, $notes);
        
        if($stmt->execute()){
            $success_msg = "Client enregistré avec succès. Détails :<br>
                          - Nom : $Nome $Prenom<br>
                          - Téléphone : $Telephone<br>
                          - Email : $email<br>
                          - Adresse : $addresse";
        }
        else{
            $error_msg = "Erreur lors de l'enregistrement du client. Veuillez :<br>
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
    /* style profile */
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
        color:#000;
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
                    <h1>Nouveau Client</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Nouveau Client</span>
                    </div>
                </div>
                <!-- ===== form Nouvau client ======== -->
                 <input type="button" onclick="openPasswordModal()" value="click">
                <div class="elegant-form-container" >
                    <h2 class="elegant-form-title">Nouveau Client</h2>
                    
                    <form action="" method="post" class="elegant-client-form" id="passwordModal">
                        <!-- الصف الأول -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="nom" class="required">Nom</label>
                                <div class="input-wrapper">
                                    <input type="text" id="nom" name="Nome" required>
                                    <span class="input-icon">👤</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="prenom" class="required">Prénom</label>
                                <div class="input-wrapper">
                                    <input type="text" id="prenom" name="Prenom" required>
                                    <span class="input-icon">👤</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- الصف الثاني -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="email">Email</label>
                                <div class="input-wrapper">
                                    <input type="email" id="email" name="email">
                                    <span class="input-icon">✉️</span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="telephone" class="required">Téléphone</label>
                                <div class="input-wrapper">
                                    <input type="tel" id="telephone" name="Telephone" required>
                                    <span class="input-icon">📱</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- الصف الثالث -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="adresse">Adresse</label>
                                <div class="input-wrapper">
                                    <input type="text" id="adresse" name="addresse">
                                    <span class="input-icon">🏠</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- الصف الرابع  -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="notes">Notes supplémentaires</label>
                                <div class="input-wrapper">
                                    <textarea id="notes" name="notes" rows="3"></textarea>
                                    <span class="input-icon">📝</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- زر الإرسال -->
                        <div class="form-actions">
                            <button type="submit" class="elegant-submit-btn" name="submit">
                                <span class="btn-text">Enregistrer</span>
                                <span class="btn-icon">→</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>   
            
        </div>
    </div>
   <!-- javaScript -->
    <script>
          // Gestion du modal
          function openPasswordModal() {
                document.getElementById('passwordModal').style.display = 'flex';
            }
            
            function closePasswordModal() {
                document.getElementById('passwordModal').style.display = 'none';
            }
            
            // Fermer en cliquant à l'extérieur
            window.onclick = function(event) {
                if (event.target == document.getElementById('passwordModal')) {
                    closePasswordModal();
                }
            }
    </script>
     
    <script src="js/script.js"></script>
</body>
</html>