<?php
    include('Config.php');

    // بدء الجلسة بشكل آمن
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

   // التحقق من جلسة Patron
    if (!isset($_SESSION['patron_data'])) {
        header('location:login.php');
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
    $patron_data = $_SESSION['patron_data'];
    $admin_id = $patron_data['admin_id'];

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

    // معالجة حذف العميل
    if (isset($_GET['delet'])) {
        $client_id = (int)$_GET['delet'];

        // بدء المعاملة
        mysqli_begin_transaction($conn);
        mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");

        try {
            // 1. التحقق من وجود العميل
            $check_client = mysqli_query($conn, "SELECT * FROM client WHERE client_id = $client_id");
            if (mysqli_num_rows($check_client) == 0) {
                throw new Exception("Client non trouvé.");
            }
            $client_data = mysqli_fetch_assoc($check_client);

            // 2. أرشفة العميل
            if (mysqli_query($conn, "SHOW TABLES LIKE 'client_archive'")->num_rows > 0) {
                mysqli_query($conn, "DELETE FROM client_archive WHERE client_id = $client_id");
                mysqli_query($conn, "INSERT INTO client_archive SELECT * FROM client WHERE client_id = $client_id");
            }

            // 3. جلب جميع سيارات العميل
            $vehicles = mysqli_query($conn, "SELECT voiture_id FROM voiture WHERE client_id = $client_id");
            while ($vehicle = mysqli_fetch_assoc($vehicles)) {
                $vehicle_id = $vehicle['voiture_id'];

                // أرشفة بيانات السيارة
                if (mysqli_query($conn, "SHOW TABLES LIKE 'voiture_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM voiture_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO voiture_archive SELECT * FROM voiture WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة بيانات السيارةالتي تم إصلاحها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'reparation_terminer_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM reparation_terminer_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO reparation_terminer_archive SELECT * FROM reparation WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة بيانات السيارةالتي تم إلغاء إصلاحها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'reparation_annule_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM reparation_annule_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO reparation_annule_archive SELECT * FROM reparation_annulee WHERE voiture_id = $vehicle_id");
                }

                // أرشفة الفواتير
                if (mysqli_query($conn, "SHOW TABLES LIKE 'facture_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM facture_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO facture_archive SELECT * FROM facture WHERE voiture_id = $vehicle_id");
                }

                // أرشفة الفواتير خصائصها
                if (mysqli_query($conn, "SHOW TABLES LIKE 'facture_details_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM facture_details_archive WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                    mysqli_query($conn, "INSERT INTO facture_details_archive SELECT fd.* FROM facture_details fd JOIN facture f ON fd.facture_id = f.facture_id WHERE f.voiture_id = $vehicle_id");
                }

                // أرشفة الحجوزات
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_archive SELECT * FROM rendezvous WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة الحجوزات الملغية
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_annuler_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_annuler_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_annuler_archive SELECT * FROM annulation_rendezvous WHERE voiture_id = $vehicle_id");
                }

                //  أرشفة الحجوزات و المؤكدة
                if (mysqli_query($conn, "SHOW TABLES LIKE 'rendezvous_confirmed_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM rendezvous_confirmed_archive WHERE voiture_id = $vehicle_id");
                    mysqli_query($conn, "INSERT INTO rendezvous_confirmed_archive SELECT * FROM confirmed_rendezvous WHERE voiture_id = $vehicle_id");
                }

                // أرشفة المدفوعات
                if (mysqli_query($conn, "SHOW TABLES LIKE 'paiement_archive'")->num_rows > 0) {
                    mysqli_query($conn, "DELETE FROM paiement_archive WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                    mysqli_query($conn, "INSERT INTO paiement_archive SELECT p.* FROM paiements p JOIN facture f ON p.facture_id = f.facture_id WHERE f.voiture_id = $vehicle_id");
                }

                // حذف البيانات المرتبطة بالسيارة
                mysqli_query($conn, "DELETE FROM notifications WHERE rdv_id IN (SELECT rdv_id FROM rendezvous WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM paiements WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM facture_details WHERE facture_id IN (SELECT facture_id FROM facture WHERE voiture_id = $vehicle_id)");
                mysqli_query($conn, "DELETE FROM facture WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM confirmed_rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM annulation_rendezvous WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM reparation WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM reparation_annulee WHERE voiture_id = $vehicle_id");
                mysqli_query($conn, "DELETE FROM voiture WHERE voiture_id = $vehicle_id");
            }

            // 4. حذف العميل
            mysqli_query($conn, "DELETE FROM client WHERE client_id = $client_id");

            // تأكيد المعاملة
            mysqli_commit($conn);
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Supprimé avec succès',
                'message' => 'Le client et toutes ses données ont été archivés et supprimés avec succès.',
                'icon' => '✓',
                'details' => [
                    'Client ID' => $client_id,
                    'Nom' => htmlspecialchars($client_data['Nome'] . ' ' . $client_data['Prenom']),
                    'Téléphone' => htmlspecialchars($client_data['Telephone']),
                    'Date' => date('d/m/Y H:i')
                ]
            ];

        } catch (Exception $e) {
            // التراجع عن المعاملة في حالة الخطأ
            mysqli_rollback($conn);
            mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");

            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de suppression',
                'message' => 'Échec de la suppression : ' . $e->getMessage(),
                'icon' => '✗'
            ];
        }

        header('Location: Gestion_client.php');
        exit();
    }
    // ========== 1. Requêtes ==========
    $query_last_vehicle     = "SELECT * FROM voiture ORDER BY created_at DESC LIMIT 1";
    $query_last_client      = "SELECT * FROM client ORDER BY created_at DESC LIMIT 1";
    $query_last_facture     = "SELECT * FROM facture ORDER BY date_creation DESC LIMIT 1";
    $query_last_bon         = "SELECT * FROM paiements ORDER BY created_at DESC LIMIT 1";
    $query_last_repair      = "SELECT * FROM reparation WHERE situation = 'réparation_terminée' ORDER BY created_at DESC LIMIT 1";
    $query_last_reservation = "SELECT * FROM confirmed_rendezvous ORDER BY created_at DESC LIMIT 1";
    $query_last_piece       = "SELECT * FROM piece ORDER BY created_at DESC LIMIT 1";

    // ========== 2. Fonction de récupération ==========
    function getLastRow($conn, $query) {
        $result = $conn->query($query);
        return $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    }

    // ========== 3. Récupération ==========
    $last_vehicle     = getLastRow($conn, $query_last_vehicle);
    $last_client      = getLastRow($conn, $query_last_client);
    $last_facture     = getLastRow($conn, $query_last_facture);
    $last_bon         = getLastRow($conn, $query_last_bon);
    $last_repair      = getLastRow($conn, $query_last_repair);
    $last_reservation = getLastRow($conn, $query_last_reservation);
    $last_piece       = getLastRow($conn, $query_last_piece);

    // ========== 4. Construction des notifications ==========
    $recent_activities = [];

    if ($last_vehicle) {
        $recent_activities[] = [
            'title' => 'Nouveau véhicule ajouté',
            'details' => $last_vehicle['marque'].' '.$last_vehicle['modele'].' - '.$last_vehicle['matricule'],
            'time' => $last_vehicle['created_at'],
            'icon' => 'car',
            'color' => 'red'
        ];
    }

    if ($last_client) {
        $recent_activities[] = [
            'title' => 'Nouveau client enregistré',
            'details' => $last_client['Prenom'].' '.$last_client['Nome'],
            'time' => $last_client['created_at'],
            'icon' => 'user',
            'color' => 'blue'
        ];
    }

    if ($last_facture) {
        $recent_activities[] = [
            'title' => 'Nouvelle facture créée',
            'details' => 'Facture #'.$last_facture['numero_facture'].' - '.$last_facture['total_ttc'].' DH',
            'time' => $last_facture['date_creation'],
            'icon' => 'file-invoice',
            'color' => 'green'
        ];
    }

    if ($last_bon) {
        $recent_activities[] = [
            'title' => 'Nouveau bon de paiement',
            'details' => 'Paiement de '.$last_bon['montant'].' DH',
            'time' => $last_bon['created_at'],
            'icon' => 'money-check-alt',
            'color' => 'purple'
        ];
    }

    if ($last_repair) {
        $recent_activities[] = [
            'title' => 'Réparation terminée',
            'details' => 'Réparation #'.$last_repair['reparation_id'].' - '.$last_repair['difo'],
            'time' => $last_repair['created_at'],
            'icon' => 'wrench',
            'color' => 'green'
        ];
    }

    if ($last_reservation) {
        $recent_activities[] = [
            'title' => 'Rendez-vous confirmé',
            'details' => 'Pour le '.date('d/m H:i', strtotime($last_reservation['date_rdv'])),
            'time' => $last_reservation['created_at'],
            'icon' => 'calendar-check',
            'color' => 'blue'
        ];
    }

    if ($last_piece) {
        $quantite = $last_piece['quantite'] ?? null;
        $nom_piece = $last_piece['nom_piece'] ?? 'Pièce inconnue';

        if (!is_null($quantite) && $quantite <= 3) {
            $recent_activities[] = [
                'title' => 'Stock critique: '.$nom_piece,
                'details' => 'Quantité: '.$quantite,
                'time' => $last_piece['created_at'] ?? '',
                'icon' => 'exclamation-triangle',
                'color' => 'yellow'
            ];
        }
    }

    // ========== 5. Fonction temps écoulé ==========
    function time_ago($datetime) {
        if (empty($datetime)) return "Date inconnue";
        try {
            $now = new DateTime();
            $ago = new DateTime($datetime);
            $diff = $now->diff($ago);

            if ($diff->d > 0) return "Il y a ".$diff->d." jour".($diff->d > 1 ? "s" : "");
            if ($diff->h > 0) return "Il y a ".$diff->h." heure".($diff->h > 1 ? "s" : "");
            return "Il y a ".$diff->i." minute".($diff->i > 1 ? "s" : "");
        } catch (Exception $e) {
            return "Date invalide";
        }
    }

    function is_recent($datetime, $hours = 24) {
        if (empty($datetime)) return false;
        try {
            $now = new DateTime();
            $time = new DateTime($datetime);
            $diff = $now->getTimestamp() - $time->getTimestamp();
            return $diff <= ($hours * 3600); // 24 ساعة
        } catch (Exception $e) {
            return false;
        }
    }

    $recent_count = 0;
    foreach ($recent_activities as $activity) {
        if (is_recent($activity['time'])) {
            $recent_count++;
        }
    }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord - Garage Expert</title>
    <!-- <link rel="stylesheet" href="css/table.css"> -->
    <meta name="theme-color" content="hsla(251, 25.60%, 16.90%, 0.20)">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="js/dashbord.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --rouge-principal: #e74c3c;
            --rouge-fonce: #c0392b;
            --noir-elegant: #1a1a1a;
            --gris-professionnel: #6b7280;
            --gris-clair: #f3f4f6;
            --blanc-pur: #ffffff;
            --accent-bleu: #3b82f6;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--gris-clair);
            color: var(--noir-elegant);
        }

        /* Sidebar Styling */
        .sidebar {
            background: linear-gradient(180deg, var(--noir-elegant) 0%, #111827 100%);
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-item {
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .sidebar-item:hover {
            background-color: rgba(255, 255, 255, 0.05);
            border-left-color: var(--rouge-principal);
        }

        .sidebar-item.active {
            background-color: rgba(231, 76, 60, 0.15);
            border-left-color: var(--rouge-principal);
        }

        .sidebar-item.active i {
            color: var(--rouge-principal);
        }

        /* Main Content Styling */
        .header {
            backdrop-filter: blur(10px);
            background-color: rgba(255, 255, 255, 0.85);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        /* Stat Cards */
        .stat-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, var(--blanc-pur) 0%, #f9fafb 100%);
            border-radius: 12px;
            overflow: hidden;
            position: relative;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }

        .stat-card-rouge::before {
            background-color: var(--rouge-principal);
        }

        .stat-card-noir::before {
            background-color: var(--noir-elegant);
        }

        .stat-card-gris::before {
            background-color: var(--gris-professionnel);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
        }

        /* Activity Timeline */
        .activity-timeline {
            position: relative;
        }

        .activity-timeline::before {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            left: 24px;
            width: 2px;
            background-color: #e5e7eb;
        }

        .activity-item {
            position: relative;
            padding-left: 3rem;
            margin-bottom: 1.5rem;
        }

        .activity-dot {
            position: absolute;
            left: 16px;
            top: 4px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            z-index: 1;
        }

        /* Appointment Cards */
        .appointment-card {
            transition: all 0.3s ease;
            border-radius: 10px;
            overflow: hidden;
        }

        .appointment-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .time-badge {
            min-width: 70px;
        }

        /* Notification Badge */
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        ::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        /* Chart Placeholder */
        .chart-placeholder {
            background: linear-gradient(to right, #f9fafb, #f3f4f6);
            border-radius: 12px;
        }

        /* Responsive Adjustments */
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 50;
                height: 100vh;
            }
            
            .sidebar-open {
                transform: translateX(0);
            }
            
            .overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 40;
            }
            
            .overlay-active {
                display: block;
            }
        }
        .profile {
            padding: 8px 14px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        /* Style général */
        .client-table-container {
            font-family: 'Roboto', sans-serif;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            margin: 25px 0;
            border: 1px solid #e0e0e0;
        }

        /* En-tête du tableau */
        .table-header {
            padding: 16px 24px;
            background-color: #f5f7fa;
            border-bottom: 1px solid #e0e0e0;
            /* display: flex; */
            justify-content: space-between;
            align-items: center;
        }

        .table-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        /* Boutons d'action */
        .btn {
            padding: 9px 18px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.25s ease;
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .btn i {
            font-size: 14px;
        }

        .btn-red {
            background-color: #e74c3c;
            color: white;
        }

        .btn-red:hover {
            background-color: #c0392b;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(231, 76, 60, 0.2);
        }

        .btn-gray {
            background-color: #7f8c8d;
            color: white;
        }

        .btn-gray:hover {
            background-color: #95a5a6;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(149, 165, 166, 0.2);
        }

        /* Barre de recherche */
        .search-filter {
            position: relative;
            flex-grow: 1;
            max-width: 350px;
        }

        .search-input {
            padding: 9px 16px;
            padding-right: 40px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
            font-size: 14px;
            width: 100%;
            transition: all 0.3s;
            background-color: #f9fafb;
        }

        .search-input:focus {
            outline: none;
            border-color: #e74c3c;
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
            background-color: white;
        }

        .search-btns {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #7f8c8d;
            cursor: pointer;
            transition: color 0.2s;
        }

        .search-btns:hover {
            color: #e74c3c;
        }

        /* Tableau responsive */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .client-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1100px;
        }

        /* En-têtes de colonnes */
        .client-table th {
            background-color: #2c3e50;
            color: white;
            font-weight: 500;
            padding: 14px 16px;
            text-align: left;
            position: sticky;
            top: 0;
            border-bottom: 2px solid #1a252f;
        }

        .client-table th:first-child {
            border-top-left-radius: 6px;
        }

        .client-table th:last-child {
            border-top-right-radius: 6px;
        }

        /* Cellules du tableau */
        .client-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #f0f0f0;
            color: #333;
            vertical-align: middle;
            transition: background-color 0.2s;
        }

        .client-table tr:last-child td {
            border-bottom: none;
        }

        /* Effet de survol */
        .client-table tr:hover td {
            background-color: #f8f9fa;
        }

        /* Styles spécifiques aux colonnes */
        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        /* Colonnes monétaires */
        .text-right {
            font-family: 'Roboto Mono', monospace;
            font-weight: 500;
        }

        .text-danger {
            color: #e74c3c !important;
            font-weight: 600;
        }

        /* Boutons d'actions */
        .actions {
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .btn-view, .btn-Edit, .btn-delete {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid transparent;
            background-color: transparent;
            color: #555;
        }

        .btn-view {
            color: #3498db;
            border-color: rgba(52, 152, 219, 0.3);
        }

        .btn-view:hover {
            background-color: #3498db;
            color: white;
            transform: scale(1.1);
        }

        .btn-Edit {
            color: #f39c12;
            border-color: rgba(243, 156, 18, 0.3);
        }

        .btn-Edit:hover {
            background-color: #f39c12;
            color: white;
            transform: scale(1.1);
        }

        .btn-delete {
            color: #e74c3c;
            border-color: rgba(231, 76, 60, 0.3);
        }

        .btn-delete:hover {
            background-color: #e74c3c;
            color: white;
            transform: scale(1.1);
        }

        /* Message quand aucun client */
        .text-center {
            text-align: center !important;
            padding: 24px !important;
            color: #7f8c8d;
            font-style: italic;
        }

        /* Pied de tableau */
        .table-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 24px;
            background-color: #f5f7fa;
            border-top: 1px solid #e0e0e0;
        }

        .pagination {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-pagination {
            width: 34px;
            height: 34px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
            background-color: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4b5563;
            transition: all 0.2s;
        }

        .btn-pagination:hover {
            background-color: #e5e7eb;
            border-color: #9ca3af;
        }

        .btn-pagination:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .page-number {
            padding: 6px 12px;
            background-color: #e74c3c;
            color: white;
            border-radius: 6px;
            font-weight: 500;
            min-width: 30px;
            text-align: center;
        }

        .table-info {
            color: #6b7280;
            font-size: 14px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .table-actions {
                flex-direction: column;
                align-items: stretch;
                gap: 12px;
            }
            
            .search-filter {
                max-width: 100%;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
        /* ========= */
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
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
    
    .elegant-form-container {
        background: white;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        width: 400px;
        max-width: 90%;
    }
    
    .elegant-form-title {
        text-align: center;
        color: #e74c3c;
        margin-bottom: 20px;
        font-size: 1.5em;
    }
    
    .confirmation-content {
        text-align: center;
        margin-bottom: 25px;
    }
    
    .confirmation-icon {
        margin-bottom: 15px;
    }
    
    .confirmation-message {
        font-size: 1.1em;
        margin-bottom: 10px;
        color: #333;
    }
    
    .confirmation-warning {
        font-size: 0.9em;
        color: #e74c3c;
        font-weight: bold;
    }
    
    .confirmation-actions {
        display: flex;
        justify-content: space-between;
        gap: 15px;
    }
    
    .elegant-cancel-btn, .elegant-delete-btn {
        flex: 1;
        padding: 12px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
    }
    
    .elegant-cancel-btn {
        background-color: #ecf0f1;
        color: #7f8c8d;
    }
    
    .elegant-cancel-btn:hover {
        background-color: #bdc3c7;
    }
    
    .elegant-delete-btn {
        background-color: #e74c3c;
        color: white;
        text-decoration:none;
    }
    
    .elegant-delete-btn:hover {
        background-color: #c0392b;
        text-decoration:none;
    }
    
    .btn-text {
        margin-right: 8px;
    }
    
    .btn-icon {
        font-size: 1.1em;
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
    /* Modal Styles */
     .modal-content {
        background-color: #f8f9fa;
        margin: 1% auto;
        padding: 0;
        width: 80%;
        max-width: 900px;
        border-radius: 8px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        overflow: hidden;
    } 

        .modal-header {
        padding: 15px 20px;
        background: linear-gradient(135deg, rgb(24 24 24), rgb(24 38 69));
        color: white;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h2 {
        margin: 0;
        font-size: 1.5em;
    }

    .close {
        font-size: 28px;
        font-weight: bold;
        cursor: pointer;
    }

    .close:hover {
        color: #ecf0f1;
    }

    .modal-body {
        padding: 20px;
        max-height: 70vh;
        overflow-y: auto;
    }

    /* Client Info Grid */
    .client-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .info-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .financial-section {
        background: #f1f8e9;
    }

    .info-section h3 {
        margin-top: 0;
        color: #2c3e50;
        font-size: 1.2em;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }

    .info-row {
        display: flex;
        margin: 10px 0;
    }

    .info-label {
        font-weight: 600;
        min-width: 150px;
        color: #7f8c8d;
    }

    .info-value {
        color: #2c3e50;
    }

    .highlight .info-value {
        font-weight: bold;
        color: #e74c3c;
    }

    /* Vehicles Section */
    .vehicles-section {
        background: white;
        padding: 15px;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .vehicles-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        gap: 15px;
        margin-top: 15px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 12px;
        border-radius: 5px;
        border-left: 4px solid #3498db;
    }

    .vehicle-card h4 {
        margin: 0 0 8px 0;
        color: #2c3e50;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
        font-size: 0.9em;
    }

    .vehicle-detail-label {
        font-weight: 600;
        min-width: 80px;
        color: #7f8c8d;
    }

    /* Modal Footer */
    .modal-footer {
        padding: 15px 20px;
        background: #ecf0f1;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .btn-print, .btn-close {
        padding: 8px 15px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        font-weight: 500;
    }

    .btn-print {
        background-color: #3498db;
        color: white;
    }

    .btn-close {
        background-color: #95a5a6;
        color: white;
    }

    /* Animations */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    .loading {
    text-align: center;
    padding: 20px;
    color: #666;
    }

    /* .error {
        text-align: center;
        padding: 20px;
        color: #e74c3c;
    } */

    .error i {
        font-size: 24px;
        margin-bottom: 10px;
    }

    .vehicle-card {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 10px;
        border-left: 4px solid #3498db;
    }

    .vehicle-detail {
        display: flex;
        margin: 5px 0;
    }

    .vehicle-detail-label {
        font-weight: bold;
        min-width: 120px;
        color: #7f8c8d;
    }
    .modal-content h2 {
        color: #f7eded;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }
    /* Edit Modal Styles */
    .form-grid {
        display: grid;
        gap: 20px;
    }

    .form-section {
        background: white;
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-weight: 600;
        color: #2c3e50;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
        width: 100%;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 14px;
    }

    .form-group textarea {
        min-height: 80px;
        resize: vertical;
    }

    .btn-save {
        background-color: #2ecc71;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
    }

    .btn-cancel {
        background-color: #95a5a6;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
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
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <!-- Mobile Overlay -->
        <div class="overlay" id="overlay"></div>
        
        <!-- Sidebar -->
        <div class="sidebar w-72 text-white flex flex-col fixed h-full z-50" id="sidebar">
            <!-- Logo Section -->
            <div class="p-6 flex items-center justify-between bg-black">
                <div class="flex items-center">
                    <i class="fas fa-car-mechanic text-3xl text-red-500 mr-3"></i>
                    <span class="text-2xl font-bold">DIAG DRIVE<span class="text-red-500"> AUTO</span></span>
                </div>
                <button class="lg:hidden text-gray-300" id="closeSidebar">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <!-- User Profile -->
            <div class="px-6 py-4 flex items-center border-b border-gray-700">
                <div class="relative">
                    <?php if(!empty($fetch_admin['image_data'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php else: ?>
                        <img decoding="async" src="images/admin.jpg"  alt="images admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                    <?php endif; ?>
                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 rounded-full border-2 border-gray-800"></span>
                </div>
                <div class="ml-4">
                    <p class="font-medium"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></p>
                    <p class="text-xs text-gray-400"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></p>
                </div>
            </div>
            
            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto py-4 px-2">
                <ul class="space-y-1">
                    <!-- Dashboard -->
                    <li>
                        <a href="Dashbord_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-tachometer-alt w-6 text-red-400"></i>
                            <span class="ml-3">Tableau de Bord</span>
                        </a>
                    </li>
                    
                    <!-- Clients -->
                    <li>
                        <a href="Gestion_client.php" class="sidebar-item active flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-users w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion Clients</span>
                            <!-- <span class="ml-auto bg-gray-700 text-white text-xs px-2 py-1 rounded-full">24</span> -->
                        </a>
                    </li>

                    <li>
                        <a href="Client_fideliet.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-gift"></i>
                            <span class="ml-3">Clients fideliet</span>
                            <!-- <span class="ml-auto bg-gray-700 text-white text-xs px-2 py-1 rounded-full">24</span> -->
                        </a>
                    </li>
                    
                    <!-- Vehicles -->
                    <li>
                        <a href="Gestion_vehicule.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-car-alt w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion véhicule</span>
                        </a>
                    </li>
                    
                    <!-- Repairs -->
                    <li>
                        <a href="Ajout_services_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-plus-circle w-6 text-gray-400"></i>
                            <span class="ml-3">Ajouter les services</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">8</span> -->
                        </a>
                    </li>

                    <li>
                        <a href="Gestion_reparation.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-tools w-6 text-gray-400"></i>
                            <span class="ml-3">Liste des service</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">8</span> -->
                        </a>
                    </li>
                    
                    <!-- Inventory -->
                     <li>
                        <a href="Ajout_pieces_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-plus-circle w-6 text-gray-400"></i>
                            <span class="ml-3">Ajouter une pièce</span>
                        </a>
                    </li>

                    <li>
                        <a href="Gestion_pieces.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-boxes w-6 text-gray-400"></i>
                            <span class="ml-3">Stock Pièces</span>
                        </a>
                    </li>
                    
                    <!-- Appointments -->
                    <li>
                        <a href="Gestion_rendezvous_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-calendar-day w-6 text-gray-400"></i>
                            <span class="ml-3">Planning RDV</span>
                            <!-- <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full">5</span> -->
                        </a>
                    </li>
                    
                    <!-- Invoices -->
                    <li>
                        <a href="Gestion_facture_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-file-invoice w-6 text-gray-400"></i>
                            <span class="ml-3">Facturation</span>
                        </a>
                    </li>

                     <li>
                        <a href="Gestion_bon_reparation_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-receipt w-6 text-gray-400"></i>
                            <span class="ml-3">Gestion Bon de reparation</span>
                        </a>
                    </li>
                    
                    <!-- Statistics -->
                    <li>
                        <a href="analiyse_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-chart-pie w-6 text-gray-400"></i>
                            <span class="ml-3">Analytiques</span>
                        </a>
                    </li>
                    
                    <!-- Settings -->
                    <li>
                        <a href="parameter_patron.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-cogs w-6 text-gray-400"></i>
                            <span class="ml-3">Configuration</span>
                        </a>
                    </li>
                    <li>
                        <a href="Dashbord.php?logout" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
                            <i class="fas fa-sign-out-alt w-6 text-gray-400"></i>
                            <span class="ml-3">Log Out</span>
                        </a>
                    </li>
                </ul>
            </nav>
            
            <!-- Company Announcement Section -->
            <!-- <div class="p-4 m-4 bg-gray-800 rounded-lg border-l-4 border-red-500">
                <h4 class="font-medium text-sm mb-2">Annonce de l'entreprise</h4>
                <p class="text-xs text-gray-300">Espace réservé pour les annonces importantes de votre garage.</p>
            </div> -->
            
            <!-- Footer -->
            <div class="p-4 border-t border-gray-700 text-center text-xs text-gray-400">
                <p>© 2023 AutoExpert</p>
                <p class="mt-1">v3.2.0</p>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden lg:ml-72">
            <!-- Top Bar -->
            <header class="header py-4 px-6 flex items-center justify-between sticky top-0 z-30">
                <!-- Mobile Menu Button -->
                <button class="lg:hidden text-gray-600 focus:outline-none" id="toggleSidebar">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                
                <!-- Page Title -->
                <div class="hidden md:block">
                    <h1 class="text-xl font-bold text-gray-800">Gestion de Client</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Gestion de Client</span>
                    </div>
                </div>
                
                <!-- Right Side -->
                <div class="flex items-center space-x-4">
                    <!-- Notifications -->
                    <div class="relative">
                        <div class="notificationss dropdown relative">
                            <i class="fas fa-bell text-gray-600 hover:text-red-600 text-xl cursor-pointer transition-colors duration-200"></i>
                            
                            <!-- عدد الإشعارات -->
                            <?php if ($recent_count > 0): ?>
                                <span class="notification-count absolute -top-2 -right-2 bg-red-600 text-white text-xs font-bold rounded-full h-5 w-5 flex items-center justify-center animate-pulse">
                                    <?= $recent_count ?>
                                </span>
                            <?php endif; ?>
                            
                            <!-- القائمة المنسدلة -->
                            <div class="dropdown-contentt absolute right-0 mt-2 w-72 bg-white rounded-md shadow-lg overflow-hidden z-50 border border-gray-200 transform origin-top-right scale-0 opacity-0 transition-all duration-200 ease-out">
                                
                                <?php if (!empty($recent_activities)): ?>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <div class="notification-item flex items-start p-3 hover:bg-gray-50 border-b border-gray-100 last:border-b-0 transition-colors duration-150">
                                            <i class="fas fa-<?= htmlspecialchars($activity['icon']) ?> text-<?= htmlspecialchars($activity['color']) ?>-500 mt-1 mr-3 text-lg"></i>
                                            <div class="notification-text">
                                                <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($activity['title']) ?></p>
                                                <p class="text-xs text-gray-600"><?= htmlspecialchars($activity['details']) ?></p>
                                                <span class="notification-time text-xs text-gray-500"><?= time_ago($activity['time']) ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="p-3 text-center text-sm text-gray-500">Aucune notification récente</div>
                                <?php endif; ?>

                                <a href="#" class="view-all-notifications block text-center py-2 text-sm font-medium text-red-600 hover:bg-red-50 transition-colors duration-150">
                                    Voir toutes les notifications
                                </a>
                            </div>
                        </div>
                    </div>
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
                    <!-- User Profile Dropdown -->
                    <div class="relative">
                        <button class="flex items-center focus:outline-none" id="userMenuButton">
                            <div class="profile">
                                <span style="font-weight: 700;" class="hidden md:inline-block mr-2 font-medium"><?php echo isset($fetch_admin['Prenom']) ? $fetch_admin['Prenom'] : 'Guest'; ?> <?php echo isset($fetch_admin['Nome']) ? $fetch_admin['Nome'] : 'Guest'; ?></span>
                                <span style="color:rgba(109, 109, 109, 0.99);font-weight: 500;" class="profile-role"><?php echo isset($fetch_admin['role']) ? $fetch_admin['role'] : 'Guest'; ?></span>
                            </div>
                                <?php if(!empty($fetch_admin['image_data'])): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($fetch_admin['image_data']); ?>" class="w-12 h-12 rounded-full border-2 border-red-500">
                                <?php else: ?>
                                    <img decoding="async" src="images/admin.jpg"  alt="images admin" class="w-12 h-12 rounded-full border-2 border-red-500">
                                <?php endif; ?>
                            <i class="fas fa-chevron-down ml-1 text-gray-500 text-xs"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div class="hidden absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg z-10 border border-gray-100" id="userMenu">
                            <a href="profile_patron.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-2"></i> Mon profil
                            </a>
                            <a href="parameter_patron.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-cog mr-2"></i> Paramètres
                            </a>
                            <div class="border-t border-gray-100"></div>
                            <a href="Dashbord.php?logout" class="block px-4 py-2 text-sm text-red-500 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-2"></i> Déconnexion
                            </a>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto p-6">
                <div class="client-table-container">
                    <div class="table-header">
                        <div class="table-actions">
                            <a href="generate_client_pdf.php" class="btn btn-red"><i class="fas fa-file-pdf"></i> Export PDF</a>
                            <a href="generate_client_excel.php" class="btn btn-gray"><i class="fas fa-file-excel"></i> Export Excel</a>
                            <div class="search-filter">
                                <form action="" method="POST">
                                    <input type="text" placeholder="Rechercher client..." name="serch" class="search-input">
                                    <button class="search-btns" ><i class="fas fa-search"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="client-table">
                        <thead>
                            <tr>
                                <th>Nom Complet</th>
                                <th>Téléphone</th>
                                <th>Email</th>
                                <th>Adresse</th>
                                <th>ICE</th>
                                <th>Date de création</th>
                                <th>Véhicules</th>
                                <th>Factures</th>
                                <th>Total TTC</th>
                                <th>Payé</th>
                                <th>Reste</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php

                            // Initialisation de la requête de base
                            $base_query = "SELECT * FROM `client`";
                            
                            // Vérification si une recherche est effectuée
                            if(isset($_POST['serch']) && !empty($_POST['serch'])){
                                $search = mysqli_real_escape_string($conn, $_POST['serch']);
                                $base_query .= " WHERE Telephone LIKE '%$search%'";
                            }
                            
                            // Exécution de la requête
                            $select_clients = mysqli_query($conn, $base_query) or die('Erreur de requête: ' . mysqli_error($conn));
                            
                            if(mysqli_num_rows($select_clients) > 0){
                                while($fetch_client = mysqli_fetch_assoc($select_clients)){
                                    // Compter les véhicules pour chaque client
                                    $client_id = $fetch_client['client_id'];
                                    $count_vehicles = mysqli_query($conn, "SELECT COUNT(*) as total FROM `voiture` WHERE client_id = '$client_id'");
                                    $vehicles_count = mysqli_fetch_assoc($count_vehicles)['total'];
                                    
                                    // Calculer les factures et montants
                                    $invoices_query = mysqli_query($conn, "SELECT COUNT(*) as invoices_count, 
                                        SUM(total_ttc) as total_amount, 
                                        SUM(Paye) as amount_paid 
                                        FROM `facture` 
                                        WHERE client_id = '$client_id'");
                                    $invoices_data = mysqli_fetch_assoc($invoices_query);
                                    
                                    $invoices_count = $invoices_data['invoices_count'] ?? 0;
                                    $total_amount = $invoices_data['total_amount'] ?? 0;
                                    $amount_paid = $invoices_data['amount_paid'] ?? 0;
                                    $remaining = $total_amount - $amount_paid;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($fetch_client['Nome'] . ' ' . $fetch_client['Prenom']); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['Telephone']); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($fetch_client['addresse'] ?? 'N/A'); ?></td>
                                <?php if (!empty($fetch_client['ice'])): ?>
                                    <td><?php echo htmlspecialchars($fetch_client['ice']); ?></td>
                                <?php else: ?>
                                    <td>N/A</td>
                                <?php endif; ?>
                                <td><?php echo $fetch_client['created_at'] ?? 'N/A'; ?></td>
                                <td class="text-center"><?php echo $vehicles_count; ?></td>
                                <td class="text-center"><?php echo $invoices_count; ?></td>
                                <td class="text-right"><?php echo number_format($total_amount, 2); ?> DH</td>
                                <td style="color:green;" class="text-right"><?php echo number_format($amount_paid, 2); ?> DH</td>
                                <td style="color:red;" class="text-right <?php echo ($remaining > 0) ? 'text-danger' : ''; ?>">
                                    <?php echo number_format($remaining, 2); ?> DH
                                </td>
                                <td class="actions">
                                        <a href="Gestion_client_patron.php?view_details=<?php echo $fetch_client['client_id']; ?>" style="text-decoration:none;" class="btn-view" title="Voir détails">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <button class="btn-Edit" title="Modifier" onclick="openEditClient(<?php echo $fetch_client['client_id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-delete" title="Supprimer" onclick="showDeleteConfirmation(
                                            <?php echo $fetch_client['client_id']; ?>, 
                                            '<?php echo addslashes($fetch_client['Nome'].' '.$fetch_client['Prenom']); ?>')">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                </td>
                            </tr> 
                            <!-- la parter de show modale delete confirmation  -->
                            <div id="deleteConfirmationModal" class="modal">
                                <div class="elegant-form-container">
                                    <h2 class="elegant-form-title">Confirmation de suppression</h2>
                                    
                                    <div class="confirmation-content">
                                        <div class="confirmation-icon">
                                            <i class="fas fa-exclamation-triangle" style="color:#e74c3c;font-size:48px;"></i>
                                        </div>
                                        <p id="confirmationMessage">Êtes-vous sûr de vouloir supprimer ce client ?</p>
                                        <p class="confirmation-warning">Cette action est irréversible.</p>
                                    </div>
                                    
                                    <div class="confirmation-actions">
                                        <button type="button" class="elegant-cancel-btn" id="cancelDelete">
                                            <span class="btn-text">Annuler</span>
                                            <span class="btn-icon">×</span>
                                        </button>
                                        <a href="#" id="confirmDeleteBtn" class="elegant-delete-btn">
                                            <span class="btn-text">Oui, supprimer</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php
                                } 
                            } else {
                                echo '<tr><td colspan="12" class="text-center">Aucun client trouvé</td></tr>';
                            }
                            ?>
                        </tbody>
                        </table>
                    </div>
                    <!-- Pagination -->
                    <div class="table-footer">
                        <div class="pagination">
                            <button class="btn-pagination"><i class="fas fa-chevron-left"></i></button>
                            <span class="page-number">1</span>
                            <button class="btn-pagination"><i class="fas fa-chevron-right"></i></button>
                        </div>
                        <div class="table-info">
                            Affichage de 1 à 10 sur 25 entrées
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
     <!-- Modal Edit Client -->
    <div id="editClientModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Modifier Client</h2>
                <span class="close" onclick="closeEditModal()">&times;</span>
            </div>
            <form id="editClientForm" method="POST" action="update_client.php">
                <input type="hidden" id="editClientId" name="client_id">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-section">
                            <h3><i class="fas fa-user"></i> Informations Personnelles</h3>
                            
                            <div class="form-group">
                                <label for="editNom">Nom:</label>
                                <input type="text" id="editNom" name="nom" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editPrenom">Prénom:</label>
                                <input type="text" id="editPrenom" name="prenom" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editTelephone">Téléphone:</label>
                                <input type="tel" id="editTelephone" name="telephone" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="editEmail">Email:</label>
                                <input type="email" id="editEmail" name="email">
                            </div>
                            
                            <div class="form-group">
                                <label for="editAdresse">Adresse:</label>
                                <input type="text" id="editAdresse" name="adresse" required>
                            </div>

                            <div class="form-group">
                                <label for="editAdresse">Notes:</label>
                                <textarea id="editNote" name="note" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">
                        <i class="fas fa-times"></i> Annuler
                    </button>
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
    <!-- javaScript -->
    <script>
        // إخفاء الإشعار بعد 5 ثواني تلقائياً
            const notification = document.getElementById('notification');
            let timer;

            function hideNotification() {
                notification.style.animation = 'fadeOut 0.5s forwards';
                    setTimeout(() => notification.remove(), 500);
                        clearTimeout(timer);
                    }

                    timer = setTimeout(hideNotification, 5000);

                    // إغلاق عند النقر خارج الإشعار
                    document.addEventListener('click', (e) => {
                    if (!notification.contains(e.target)) {
                            hideNotification();
                }
            });
        // Fonction pour afficher le modal avec l'ID client
        function showDeleteConfirmation(clientId, clientName) {
            // Mettre à jour le lien de suppression
            document.getElementById('confirmDeleteBtn').href = `Gestion_client.php?delet=${clientId}`;
            
            // Mettre à jour le message
            document.getElementById('confirmationMessage').innerText = 
                `Êtes-vous sûr de vouloir supprimer le client ${clientName} ?`;
            
            // Afficher le modal
            document.getElementById('deleteConfirmationModal').style.display = 'flex';
        }

        // Fonction pour cacher le modal
        function hideDeleteConfirmation() {
            document.getElementById('deleteConfirmationModal').style.display = 'none';
        }

        // Écouteurs d'événements au chargement de la page
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('cancelDelete').addEventListener('click', hideDeleteConfirmation);
        });
        
        // Fonction pour ouvrir le modal de modification
        function openEditClient(clientId) {
            fetch(`get_client_details_patron.php?client_id=${clientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        alert(data.error);
                        return;
                    }
                    
                    // Remplir le formulaire
                    document.getElementById('editClientId').value = clientId;
                    document.getElementById('editNom').value = data.client.Nome || '';
                    document.getElementById('editPrenom').value = data.client.Prenom || '';
                    document.getElementById('editTelephone').value = data.client.Telephone || '';
                    document.getElementById('editEmail').value = data.client.email || '';
                    document.getElementById('editNote').value = data.client.notes || '';
                    document.getElementById('editAdresse').value = data.client.addresse || '';
                    
                    // Afficher le modal
                    document.getElementById('editClientModal').style.display = 'block';
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Une erreur est survenue lors du chargement des données');
                });
        }

        // Fonction pour fermer le modal
        function closeEditModal() {
            document.getElementById('editClientModal').style.display = 'none';
        }

        // Gérer la soumission du formulaire
        document.getElementById('editClientForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('update_client_patron.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Client mis à jour avec succès');
                    closeEditModal();
                    location.reload(); // Rafraîchir la page
                } else {
                    alert(data.error || 'Erreur lors de la mise à jour');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Erreur lors de la mise à jour');
            });
        });
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle sidebar on mobile
            const toggleSidebar = document.getElementById('toggleSidebar');
            const closeSidebar = document.getElementById('closeSidebar');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            
            toggleSidebar.addEventListener('click', function() {
                sidebar.classList.add('sidebar-open');
                overlay.classList.add('overlay-active');
            });
            
            closeSidebar.addEventListener('click', function() {
                sidebar.classList.remove('sidebar-open');
                overlay.classList.remove('overlay-active');
            });
            
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('sidebar-open');
                overlay.classList.remove('overlay-active');
            });
            
            // Toggle user dropdown
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            
            userMenuButton.addEventListener('click', function() {
                userMenu.classList.toggle('hidden');
            });
            
            // Close dropdown when clicking outside
            document.addEventListener('click', function(e) {
                if (!userMenuButton.contains(e.target)) {
                    userMenu.classList.add('hidden');
                }
            });
            
            // Add hover effects to stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.boxShadow = '0 15px 30px rgba(0, 0, 0, 0.12)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.boxShadow = '0 4px 6px rgba(0, 0, 0, 0.05)';
                });
            });
        });
         // JavaScript pour gérer l'affichage du dropdown
            document.querySelector('.notificationss').addEventListener('click', function(e) {
                e.stopPropagation();
                const dropdown = this.querySelector('.dropdown-contentt');
                dropdown.classList.toggle('scale-0');
                dropdown.classList.toggle('opacity-0');
                dropdown.classList.toggle('scale-100');
                dropdown.classList.toggle('opacity-100');
            });

            // Fermer le dropdown quand on clique ailleurs
            document.addEventListener('click', function() {
                const dropdown = document.querySelector('.dropdown-contentt');
                dropdown.classList.add('scale-0', 'opacity-0');
                dropdown.classList.remove('scale-100', 'opacity-100');
            });

    </script>
    <script src="js/dashbord.js"></script>
</body>
</html>