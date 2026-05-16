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

    // Mise à jour du profil
    if (isset($_POST['update_profile'])) {
        $prenom = mysqli_real_escape_string($conn, $_POST['prenom']);
        $nom = mysqli_real_escape_string($conn, $_POST['nom']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $telephone = mysqli_real_escape_string($conn, $_POST['telephone']);

        // Image de profil
        $image_data = null;
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
            $image_tmp = $_FILES['profile_image']['tmp_name'];
            $image_data = file_get_contents($image_tmp);
            $image_data = mysqli_real_escape_string($conn, $image_data);
        }

        // Requête de mise à jour
        $update_query = "UPDATE `admin` SET 
                        Prenom = '$prenom',
                        Nome = '$nom',
                        Email = '$email',
                        Telephone = '$telephone'";

        if ($image_data !== null) {
            $update_query .= ", image_data = '$image_data'";
        }

        $update_query .= " WHERE admin_id = '$admin_id'";

        $result = mysqli_query($conn, $update_query);

        if ($result) {
            $success_msg = "Profil mis à jour avec succès !";
            // Recharger les données
            $select_admin = mysqli_query($conn, "SELECT * FROM `admin` WHERE admin_id = '$admin_id'") or die('Échec de la requête');
            if (mysqli_num_rows($select_admin) > 0) {
                $fetch_admin = mysqli_fetch_assoc($select_admin);
            }
        } else {
            $error_msg = "Erreur lors de la mise à jour du profil : " . mysqli_error($conn);
        }
    }

    // Changement de mot de passe
    if (isset($_POST['change_password'])) {
        $current_password = mysqli_real_escape_string($conn, $_POST['current_password']);
        $new_password = mysqli_real_escape_string($conn, $_POST['new_password']);
        $confirm_password = mysqli_real_escape_string($conn, $_POST['confirm_password']);

        // Vérification de l'ancien mot de passe
        $check_password = mysqli_query($conn, "SELECT * FROM `admin` WHERE admin_id = '$admin_id' AND passwords = '$current_password'");

        if (mysqli_num_rows($check_password) > 0) {
            if ($new_password == $confirm_password) {
                $update_password = mysqli_query($conn, "UPDATE `admin` SET passwords = '$new_password' WHERE admin_id = '$admin_id'");
                if ($update_password) {
                    $success_msg = "Mot de passe modifié avec succès !";
                } else {
                    $error_msg = "Erreur lors du changement du mot de passe : " . mysqli_error($conn);
                }
            } else {
                $error_msg = "Les nouveaux mots de passe ne correspondent pas !";
            }
        } else {
            $error_msg = "Ancien mot de passe incorrect !";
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
    <link rel="stylesheet" href="css/paramter.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <!-- styles css -->
    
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
                        <h1>Paramètres</h1>
                        <div class="breadcrumb">
                            <span>Accueil</span>
                            <i class="fas fa-chevron-right"></i>
                            <span class="active">Paramètres</span>
                        </div>
                    </div>

                    <!-- Messages d'alerte -->
                    <?php if(isset($success_msg)): ?>
                        <div class="alert-success"><?php echo $success_msg; ?></div>
                    <?php endif; ?>
                    
                    <?php if(isset($error_msg)): ?>
                        <div class="alert-error"><?php echo $error_msg; ?></div>
                    <?php endif; ?>

                    <!-- Profile Container -->
                    <!-- Profile Container -->
                    <div class="profile-container" >
                        <form method="post" action="" enctype="multipart/form-data">
                            <div class="profile-header">
                                <div class="profile-picture">
                                    <?php if(!empty($fetch_admin['image_data'])): ?>
                                        <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>">
                                    <?php else: ?>
                                        <?php echo substr(htmlspecialchars($fetch_admin['Prenom']), 0, 1) . substr(htmlspecialchars($fetch_admin['Nome']), 0, 1); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="profile-info">
                                    <h2><?php echo htmlspecialchars($fetch_admin['Prenom'] . ' ' . $fetch_admin['Nome']); ?></h2>
                                    <p><?php echo htmlspecialchars($fetch_admin['role'])?></p>
                                </div>
                            </div>

                            <div class="setting-group">
                                <h3>Informations Personnelles</h3>
                                
                                <div class="setting-item">
                                    <div class="setting-label">Photo de profil</div>
                                    <div class="setting-value">
                                        <input type="file" name="profile_image" accept="image/*">
                                    </div>
                                </div>
                                
                                <div class="setting-item">
                                    <div class="setting-label">Prénom</div>
                                    <div class="setting-value">
                                        <input type="text" name="prenom" value="<?php echo htmlspecialchars($fetch_admin['Prenom']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="setting-item">
                                    <div class="setting-label">Nom</div>
                                    <div class="setting-value">
                                        <input type="text" name="nom" value="<?php echo htmlspecialchars($fetch_admin['Nome']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="setting-item">
                                    <div class="setting-label">Email</div>
                                    <div class="setting-value">
                                        <input type="email" name="email" value="<?php echo htmlspecialchars($fetch_admin['Email']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="setting-item">
                                    <div class="setting-label">Téléphone</div>
                                    <div class="setting-value">
                                        <input type="text" name="telephone" value="<?php echo htmlspecialchars($fetch_admin['Telephone'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" name="update_profile" class="btn-edit">Enregistrer les modifications</button>
                                </div>
                            </div>
                        </form>

                        <div class="setting-group">
                            <h3>Sécurité</h3>
                            <button type="button" class="btn-edit" onclick="openPasswordModal()">Changer le mot de passe</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Password Change Modal -->
        <div id="passwordModal" class="modal">
            <div class="modal-content">
                <h2>Changer le mot de passe</h2>
                <form method="post" action="">
                    <div class="form-group">
                        <label>Mot de passe actuel</label>
                        <input type="password" name="current_password" required>
                    </div>
                    <div class="form-group">
                        <label>Nouveau mot de passe</label>
                        <input type="password" name="new_password" required>
                    </div>
                    <div class="form-group">
                        <label>Confirmer le mot de passe</label>
                        <input type="password" name="confirm_password" required>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn-edit" onclick="closePasswordModal()">Annuler</button>
                        <button type="submit" name="change_password" class="btn-edit">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>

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
            
            // Gestion des dropdowns
            document.querySelectorAll('.dropdown').forEach(dropdown => {
                dropdown.addEventListener('click', function(e) {
                    e.stopPropagation();
                    this.classList.toggle('active');
                });
            });
            
            // Fermer les dropdowns en cliquant ailleurs
            document.addEventListener('click', function() {
                document.querySelectorAll('.dropdown').forEach(dropdown => {
                    dropdown.classList.remove('active');
                });
            });

            // إضافة تأثيرات عند تحميل الصفحة
            document.addEventListener('DOMContentLoaded', function() {
                // تأثير ظهور العناصر تدريجياً
                const elements = document.querySelectorAll('.profile-header, .setting-group');
                elements.forEach((el, index) => {
                    setTimeout(() => {
                        el.style.opacity = '1';
                        el.style.transform = 'translateY(0)';
                    }, index * 100);
                });
                
                // إضافة تأثير عند اختيار صورة
                const fileInput = document.querySelector('input[type="file"]');
                if(fileInput) {
                    fileInput.addEventListener('change', function(e) {
                        if (e.target.files && e.target.files[0]) {
                            const reader = new FileReader();
                            reader.onload = function(event) {
                                const profilePic = document.querySelector('.profile-picture img') || 
                                                document.querySelector('.profile-picture');
                                if(profilePic.tagName === 'IMG') {
                                    profilePic.src = event.target.result;
                                } else {
                                    profilePic.innerHTML = '';
                                    const img = document.createElement('img');
                                    img.src = event.target.result;
                                    profilePic.appendChild(img);
                                }
                                
                                // تأثير عند تغيير الصورة
                                profilePic.style.transform = 'scale(0.8)';
                                setTimeout(() => {
                                    profilePic.style.transform = 'scale(1)';
                                }, 300);
                            };
                            reader.readAsDataURL(e.target.files[0]);
                        }
                    });
                }
            });
        </script>
            </div>
        </div>
    </div>

    <!-- javaScript -->
    <script src="js/script.js"></script>
</body>
</html>