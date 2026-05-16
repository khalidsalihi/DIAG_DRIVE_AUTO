<?php
// session_start();
include('Config.php');

// مثال: التحقق من وجود عميل مسجل دخول
if (isset($_SESSION['client_id'])) {
    $client_id = intval($_SESSION['client_id']); // أمان المتغير

    // جلب موعد الحجز القادم (pending وأقرب موعد)
    $sql = "SELECT Nome, Prenom, Telephone, marque, modele, matricule, date_rdv, heure_rdv, type_reparation
            FROM rendezvous 
            WHERE client_id = $client_id AND status = 'pending' 
            ORDER BY date_rdv ASC, heure_rdv ASC LIMIT 1";

    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();

        // تخزين كل البيانات في الجلسة
        $_SESSION['rdv_notification'] = [
            'Nome' => $row['Nome'],
            'Prenom' => $row['Prenom'],
            'Telephone' => $row['Telephone'],
            'Marque' => $row['marque'],
            'Modele' => $row['modele'],
            'matricule' => $row['matricule'],
            'date_rdv' => $row['date_rdv'],
            'heure_rdv' => $row['heure_rdv'],
            'type_reparation' => $row['type_reparation'],
        ];
    } else {
        unset($_SESSION['rdv_notification']);
    }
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
    <header class="top-bar">
                <button class="menu-toggle" id="menuToggle" style="width: 40px; height: 40px;font-size: 20px;
                 background-color: transparent; border: none; cursor: pointer;border-radius: 50%; display: flex;
                  align-items: center; justify-content: center;background-color: #f8f9fa; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);">
                    <i style="color:rgb(201, 61, 51);" class="fas fa-bars"></i>
                </button>
                <!-- <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" placeholder="Rechercher un véhicule, client...">
                    <button class="search-btn">Rechercher</button>
                </div> -->
                <div class="top-bar-right">
                    <!-- <div class="notifications dropdown">
                        <i class="fas fa-bell"></i>
                        <span class="notification-count">3</span>
                        <div class="dropdown-content">
                            <div class="notification-item">
                                <i class="fas fa-car red"></i>
                                <div class="notification-text">
                                    <p>Nouveau véhicule ajouté</p>
                                    <span class="notification-time">Il y a 10 min</span>
                                </div>
                            </div>
                            <div class="notification-item">
                                <i class="fas fa-check-circle green"></i>
                                <div class="notification-text">
                                    <p>Réparation #4587 terminée</p>
                                    <span class="notification-time">Il y a 35 min</span>
                                </div>
                            </div>
                            <div class="notification-item">
                                <i class="fas fa-exclamation-triangle orange"></i>
                                <div class="notification-text">
                                    <p>Stock critique: Pièce #2451</p>
                                    <span class="notification-time">Hier, 16:20</span>
                                </div>
                            </div>
                            <a href="#" class="view-all-notifications">Voir toutes les notifications</a>
                        </div>
                    </div> -->
                    <div class="user-profile dropdown" id="profileDropdown">
                        <div class="profile-info">
                            <span class="profile-name"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></span>
                            <span style="text-align:center;" class="profile-role"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></span>
                        </div> 
                            <?php if(!empty($fetch_admin['image_data'])): ?>
                                <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="profile-img">
                            <?php else: ?>
                                <img decoding="async" src="images/admin.jpg"  alt="images admin"class="profile-img">
                            <?php endif; ?>
                        <div class="dropdown-content">
                            <a href="profile.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 transition">
                                <i class="fas fa-user mr-2"></i> Mon profil
                            </a> 
                            <a href="paramter.php"><i class="fas fa-cog"></i> Paramètres</a>
                            <a href="#"><i class="fas fa-question-circle"></i> Aide</a>
                            <div class="dropdown-divider"></div>
                            <a href="Dashbord.php?logout" class="logout"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
                        </div>
                    </div>
                </div>
            </header>
            <!-- javaScript -->
</body>
</html>