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
        $ice = isset($_POST['ice']) ? $_POST['ice'] : null;

        // Requête d'insertion dans la base de données
        $sql = "INSERT INTO client(Nome, Prenom, Telephone, email, addresse, notes, ice) VALUES(?,?,?,?,?,?,?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('sssssss', $Nome, $Prenom, $Telephone, $email, $addresse, $notes, $ice);

        if($stmt->execute()){
            $success_msg = "Client enregistré avec succès. Détails :<br>
                          - Nom : $Nome $Prenom<br>
                          - Téléphone : $Telephone<br>
                          - Email : $email<br>
                          - Adresse : $addresse<br>"
                          . (!empty($ice) ? "- ICE : $ice<br>" : "");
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
    <link rel="stylesheet" href="css/list_client.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <!-- styles.css -->
     <style>
        /* Style spécifique pour le champ ICE et type de client */
        #ice-field {
            opacity: 0;
            height: 0;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.65, 0, 0.35, 1);
            transform: translateX(-10px);
            margin-left: -15px;
        }

        #ice-field.visible {
            opacity: 1;
            height: auto;
            transform: translateX(0);
            margin-left: 0;
            display: block !important; /* Override le style inline */
        }

        /* Style du label ICE */
        #ice-field label {
            color: #2c3e50;
            font-weight: 600;
            display: block;
            margin-bottom: 8px;
            transition: all 0.3s;
        }

        /* Style de l'input ICE */
        #ice-field input {
            width: 100%;
            padding: 12px 15px 12px 40px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            background-color: #f8f9fa;
            transition: all 0.3s;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.05);
        }

        #ice-field input:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
            background-color: #fff;
        }

        /* Style de l'icône ICE */
        #ice-field .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 16px;
            color: #7f8c8d;
            transition: all 0.3s;
        }

        #ice-field input:focus + .input-icon {
            color: #3498db;
        }

        /* Animation lorsque le champ devient visible */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        #ice-field.visible {
            animation: slideIn 0.4s forwards;
        }

        /* Style pour le select du type de client */
        #client_type {
            padding: 12px 15px 12px 40px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            appearance: none;
            background-color: #f8f9fa;
            cursor: pointer;
        }

        #client_type:focus {
            border-color: #3498db;
            outline: none;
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
                <div class="elegant-form-container">
                    <h2 class="elegant-form-title">Nouveau Client</h2>
                    
                    <form action="" method="post" class="elegant-client-form">
                        <!-- الصف الأول -->
                        <div class="form-row">
                            <div class="form-group">
                                <label for="client_type" class="required">Type de client</label>
                                <div class="input-wrapper">
                                    <select id="client_type" name="client_type" required onchange="toggleIceField()">
                                        <option value="particulier">Particulier</option>
                                        <option value="entreprise">Entreprise</option>
                                    </select>
                                    <span class="input-icon">🏢</span>
                                </div>
                            </div>
                            
                            <div class="form-group" id="ice-field" style="display:none;">
                                <label for="ice" class="required">ICE</label>
                                <div class="input-wrapper">
                                    <input type="text" id="ice" name="ice" pattern="[0-9]{15}" title="L'ICE doit contenir 15 chiffres">
                                    <span class="input-icon">🔢</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- الصف الثاني -->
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
                        
                        <!-- الصف الثالث -->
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
                                    <input type="tel" id="telephone" name="Telephone" value="+212" oninput="if(!this.value.startsWith('+212')) this.value = '+212'" required>
                                    <span class="input-icon">📱</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- الصف الرابع -->
                        <div class="form-row">
                            <div class="form-group full-width">
                                <label for="adresse">Adresse</label>
                                <div class="input-wrapper">
                                    <input type="text" id="adresse" name="addresse">
                                    <span class="input-icon">🏠</span>
                                </div>
                            </div>
                        </div>

                        <!-- الصف الخامس -->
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
        function toggleIceField() {
        const iceContainer = document.getElementById('ice_field_container');
        if (document.getElementById('has_ice_yes').checked) {
            iceContainer.style.display = 'block';
        } else {
            iceContainer.style.display = 'none';
            document.getElementById('ICE').value = ''; // إفراغ الحقل عند الإخفاء
        }
        }
        // ==========
         const phoneInput = document.getElementById('telephone');

            // عندما يتم تحميل الصفحة، تأكد أن القيمة تبدأ بـ +212
            window.addEventListener('DOMContentLoaded', () => {
                if (!phoneInput.value.startsWith('+212')) {
                    phoneInput.value = '+212';
                }
            });

            // عندما يضغط المستخدم داخل الحقل، لا تسمح له بمسح +212
            phoneInput.addEventListener('input', function () {
                if (!this.value.startsWith('+212')) {
                    this.value = '+212';
                }
            });

            // ضع المؤشر دائماً بعد +212 عند الضغط على الحقل
            phoneInput.addEventListener('focus', function () {
                const prefix = '+212';
                if (this.value.length <= prefix.length) {
                    this.setSelectionRange(prefix.length, prefix.length);
                }
            });
            // ============
            function toggleIceField() {
                const clientType = document.getElementById('client_type').value;
                const iceField = document.getElementById('ice-field');
                const iceInput = document.getElementById('ice');
                
                if (clientType === 'entreprise') {
                    iceField.style.display = 'block';
                    iceInput.setAttribute('required', 'required');
                } else {
                    iceField.style.display = 'none';
                    iceInput.removeAttribute('required');
                    iceInput.value = '';
                }
            }

            function toggleIceField() {
                const clientType = document.getElementById('client_type').value;
                const iceField = document.getElementById('ice-field');
                
                if (clientType === 'entreprise') {
                    iceField.classList.add('visible');
                    document.getElementById('ice').setAttribute('required', 'required');
                } else {
                    iceField.classList.remove('visible');
                    document.getElementById('ice').removeAttribute('required');
                }
            }
    </script>
     
    <script src="js/script.js"></script>
</body>
</html>