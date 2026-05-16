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

    // التحقق من عرض رسالة الترحيب مرة واحدة فقط
    if (!isset($_SESSION['admin_welcome_shown'])) {
        $_SESSION['admin_welcome_shown'] = true;
        $show_admin_welcome = true;
    } else {
        $show_admin_welcome = false;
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

 
    // الحصول على التواريخ
    $current_month = date('m');
    $current_year = date('Y');
    $last_month = date('m', strtotime('first day of last month'));
    $last_month_year = date('Y', strtotime('first day of last month'));

    // دالة محسنة لحساب نسبة التغير مع التحكم في القيم القصوى
    function calculateTrend($current, $last) {
        if ($last == 0) {
            if ($current == 0) return 0;      // لا تغيير إذا كلا القيمتين صفر
            return $current > 0 ? 100 : -100; // +100% أو -100% حسب الحالة
        }
        
        $trend = (($current - $last) / $last) * 100;
        
        // تحديد حد معقول للنسبة المئوية
        return max(-1000, min(1000, round($trend)));
    }

    // استعلامات الشهر الحالي باستخدام Prepared Statements
    function getMonthlyStats($conn, $month, $year) {
        $stats = [];
        
        // إعداد الاستعلامات
        $queries = [
            'vehicles' => "SELECT COUNT(*) AS count FROM voiture WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?",
            'clients' => "SELECT COUNT(*) AS count FROM client WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?",
            'repaired' => "SELECT COUNT(*) AS count FROM reparation WHERE situation = 'réparation_terminée' AND MONTH(created_at) = ? AND YEAR(created_at) = ?",
            'canceled' => "SELECT COUNT(*) AS count FROM reparation_annulee WHERE MONTH(date_annulation) = ? AND YEAR(date_annulation) = ?",
            'invoices' => "SELECT COUNT(*) AS count FROM facture WHERE MONTH(date_creation) = ? AND YEAR(date_creation) = ?",
            'bons' => "SELECT COUNT(*) AS count FROM paiements WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?",
            'rdv' => "SELECT COUNT(*) AS count FROM rendezvous WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?",
            'confirmed' => "SELECT COUNT(*) AS count FROM confirmed_rendezvous WHERE MONTH(created_at) = ? AND YEAR(created_at) = ?"
        ];
        
        // تنفيذ جميع الاستعلامات
        foreach ($queries as $key => $query) {
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ii", $month, $year);
            $stmt->execute();
            $result = $stmt->get_result();
            $stats[$key] = $result->fetch_assoc()['count'];
            $stmt->close();
        }
        
        return $stats;
    }

    // جلب إحصائيات الشهر الحالي والسابق
    $current_stats = getMonthlyStats($conn, $current_month, $current_year);
    $last_stats = getMonthlyStats($conn, $last_month, $last_month_year);

    // حساب النسب المئوية
    $trends = [
        'vehicles' => calculateTrend($current_stats['vehicles'], $last_stats['vehicles']),
        'clients' => calculateTrend($current_stats['clients'], $last_stats['clients']),
        'repaired' => calculateTrend($current_stats['repaired'], $last_stats['repaired']),
        'canceled' => calculateTrend($current_stats['canceled'], $last_stats['canceled']),
        'invoices' => calculateTrend($current_stats['invoices'], $last_stats['invoices']),
        'bons' => calculateTrend($current_stats['bons'], $last_stats['bons']),
        'rdv' => calculateTrend($current_stats['rdv'], $last_stats['rdv']),
        'confirmed' => calculateTrend($current_stats['confirmed'], $last_stats['confirmed'])
    ];

    $current_month = date('m');
    $current_year = date('Y');

    // ✅ استعلام 1: قيد الإصلاح خلال الشهر (جميع السيارات قيد الإصلاح)
    $sql_progress = "SELECT COUNT(*) as count 
                    FROM voiture 
                    WHERE difo = 'difo' 
                    AND MONTH(created_at) = ? AND YEAR(created_at) = ?";
    $stmt = $conn->prepare($sql_progress);
    $stmt->bind_param("ii", $current_month, $current_year);
    $stmt->execute();
    $result = $stmt->get_result();
    $in_progress_count = (int)($result->fetch_assoc()['count'] ?? 0);
    $stmt->close();

    // ✅ استعلام 2: الإصلاحات الملغاة خلال الشهر
    $stmt2 = $conn->prepare("
        SELECT COUNT(*) as canceled
        FROM reparation_annulee
        WHERE MONTH(date_annulation) = ? AND YEAR(date_annulation) = ?
    ");
    $stmt2->bind_param("ii", $current_month, $current_year);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
    $data2 = $result2->fetch_assoc();
    $stmt2->close();

    // ✅ استعلام 3: الإصلاحات المكتملة خلال الشهر
    $stmt3 = $conn->prepare("
        SELECT COUNT(*) as repaired
        FROM reparation
        WHERE situation = 'réparation_terminée' 
        AND MONTH(created_at) = ? AND YEAR(created_at) = ?
    ");
    $stmt3->bind_param("ii", $current_month, $current_year);
    $stmt3->execute();
    $result3 = $stmt3->get_result();
    $data3 = $result3->fetch_assoc();
    $stmt3->close();

    // ✅ تجميع النتائج
    $stats = [
        'in_progress' => $in_progress_count,
        'canceled'    => $data2['canceled'] ?? 0,
        'repaired'    => $data3['repaired'] ?? 0
    ];
    // ================================
    // استعلام لجلب العملاء الأكثر إصلاحًا لسياراتهم
    function getTopRepairClients($conn, $month = null, $year = null) {
        $sql = "SELECT 
                    c.client_id,
                    CONCAT(c.Nome, ' ', c.Prenom) AS full_name,
                    c.Telephone,
                    c.email,
                    c.addresse,
                    c.created_at,
                    COUNT(r.reparation_id) AS repairs_count
                FROM 
                    client c
                JOIN 
                    voiture v ON c.client_id = v.client_id
                JOIN 
                    reparation r ON v.voiture_id = r.voiture_id
                WHERE 
                    r.situation = 'réparation_terminée'";
        
        if ($month && $year) {
            $sql .= " AND MONTH(r.created_at) = ? AND YEAR(r.created_at) = ?";
        }
        
        $sql .= " GROUP BY c.client_id
                ORDER BY repairs_count DESC
                LIMIT 10";
        
        $stmt = $conn->prepare($sql);
        
        if ($month && $year) {
            $stmt->bind_param("ii", $month, $year);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $clients = [];
        while ($row = $result->fetch_assoc()) {
            $clients[] = [
                'client_id' => $row['client_id'],
                'full_name' => $row['full_name'],
                'Telephone' => $row['Telephone'],
                'email' => $row['email'],
                'addresse' => $row['addresse'],
                'created_at' => $row['created_at'],
                'repairs_count' => $row['repairs_count']
            ];
        }
        
        return $clients;
    }

    // جلب بيانات العملاء الأكثر إصلاحًا لهذا الشهر
    $current_month = date('m');
    $current_year = date('Y');
    $topRepairClients = getTopRepairClients($conn, $current_month, $current_year);

    // تحضير البيانات للرسم البياني
    $clientNames = array_column($topRepairClients, 'full_name');
    $repairCounts = array_column($topRepairClients, 'repairs_count');
    // ===============
    // استعلام لجلب إحصائيات تسجيل العملاء لهذا الشهر
    function getMonthlyClientStats($conn, $month = null, $year = null) {
        $current_month = $month ?? date('m');
        $current_year = $year ?? date('Y');
        
        $sql = "SELECT 
                    COUNT(*) as total_clients,
                    DATE_FORMAT(created_at, '%Y-%m-%d') as registration_date,
                    DAY(created_at) as day
                FROM 
                    client
                WHERE 
                    MONTH(created_at) = ? AND YEAR(created_at) = ?
                GROUP BY 
                    registration_date, day
                ORDER BY 
                    day ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $current_month, $current_year);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $stats = [
            'days' => [],
            'counts' => [],
            'total' => 0
        ];
        
        while ($row = $result->fetch_assoc()) {
            $stats['days'][] = $row['day'] . ' ' . date('M');
            $stats['counts'][] = $row['total_clients'];
            $stats['total'] += $row['total_clients'];
        }
        
        return $stats;
    }

    $clientStats = getMonthlyClientStats($conn);
    // ===============
    // استعلام لجلب إحصائيات تسجيل السيارات لهذا الشهر
    function getMonthlyCarStats($conn) {
        $current_month = date('m');
        $current_year = date('Y');
        
        $sql = "SELECT 
                    COUNT(*) as total_cars,
                    DATE_FORMAT(created_at, '%Y-%m-%d') as registration_date,
                    DAY(created_at) as day
                FROM 
                    voiture
                WHERE 
                    MONTH(created_at) = ? AND YEAR(created_at) = ?
                GROUP BY 
                    registration_date, day
                ORDER BY 
                    day ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $current_month, $current_year);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $stats = [
            'days' => [],
            'counts' => [],
            'total' => 0
        ];
        
        while ($row = $result->fetch_assoc()) {
            $stats['days'][] = $row['day'] . ' ' . date('M');
            $stats['counts'][] = $row['total_cars'];
            $stats['total'] += $row['total_cars'];
        }
        
        return $stats;
    }

    $carStats = getMonthlyCarStats($conn);
    // ==============
    // استعلام إحصائيات قطع الغيار
    $sql_pieces = "SELECT 
        SUM(quantite_stock) as total_pieces,
        SUM(CASE WHEN quantite_stock <= 0 THEN 1 ELSE 0 END) as pieces_epuisees,
        SUM(CASE WHEN quantite_stock BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as pieces_faible_stock,
        SUM(CASE WHEN quantite_stock > 5 THEN 1 ELSE 0 END) as pieces_suffisant
    FROM piece";

    $result_pieces = $conn->query($sql_pieces);
    $pieces_stats = $result_pieces->fetch_assoc();
    // ======================
    // استعلام لجلب إحصائيات الحجوزات لكل شهر
    $current_year = date('Y');

    // الحجوزات المؤكدة
    $sql_confirmed = "SELECT 
        MONTH(date_rdv) as month,
        COUNT(*) as count
    FROM confirmed_rendezvous
    WHERE YEAR(date_rdv) = ?
    AND status = 'confirmé'
    GROUP BY MONTH(date_rdv)";

    // الحجوزات الملغاة
    $sql_cancelled = "SELECT 
        MONTH(date_rdv) as month,
        COUNT(*) as count
    FROM annulation_rendezvous
    WHERE YEAR(date_rdv) = ?
    AND status = 'annulé'
    GROUP BY MONTH(date_rdv)";

    // الحجوزات في الانتظار
    $sql_pending = "SELECT 
        MONTH(date_rdv) as month,
        COUNT(*) as count
    FROM rendezvous
    WHERE YEAR(date_rdv) = ?
    AND status = 'pending'
    GROUP BY MONTH(date_rdv)";

    // تهيئة المصفوفات
    $months = range(1, 12);
    $confirmed_data = array_fill(0, 12, 0);
    $cancelled_data = array_fill(0, 12, 0);
    $pending_data = array_fill(0, 12, 0);

    // جلب البيانات المؤكدة
    $stmt = $conn->prepare($sql_confirmed);
    $stmt->bind_param("i", $current_year);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $confirmed_data[$row['month'] - 1] = $row['count'];
    }

    // جلب البيانات الملغاة
    $stmt = $conn->prepare($sql_cancelled);
    $stmt->bind_param("i", $current_year);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $cancelled_data[$row['month'] - 1] = $row['count'];
    }

    // جلب البيانات في الانتظار
    $stmt = $conn->prepare($sql_pending);
    $stmt->bind_param("i", $current_year);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $pending_data[$row['month'] - 1] = $row['count'];
    }

    // أسماء الأشهر بالفرنسية
    $french_months = [
        'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
        'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
    ];
    // ====================================
    // 1. تهيئة المتغيرات الأساسية
    $appointments = []; // تهيئة كمصفوفة فارغة لتجنب الأخطاء
    $current_date = date('Y-m-d');

    // 2. استعلام قاعدة البيانات لجلب المواعيد
    $query = "SELECT 
            r.rdv_id,
            r.date_rdv,
            r.heure_rdv,
            s.nom_service AS type_reparation,
            r.status,
            c.Nome, 
            c.Prenom,
            c.telephone,
            v.marque,
            v.modele,
            v.matricule,
            TIMESTAMPDIFF(HOUR, NOW(), CONCAT(r.date_rdv, ' ', r.heure_rdv)) AS heures_restantes
        FROM rendezvous r
        JOIN client c ON r.client_id = c.client_id 
        JOIN voiture v ON r.voiture_id = v.voiture_id 
        LEFT JOIN service s ON r.type_reparation = s.service_id
        WHERE CONCAT(r.date_rdv, ' ', r.heure_rdv) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 48 HOUR)
        AND r.status = 'pending'
        ORDER BY r.date_rdv ASC, r.heure_rdv ASC
        LIMIT 10";

    $result = $conn->query($query);
    $appointments = [];

    if ($result && $result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $appointments[] = $row;
        }
    }

    // 3. دالة تحديد حالة الموعد
    function get_time_badge($heures) {
        $heures = (int) $heures;
        if ($heures <= 2) return ['border-red-200', 'red', 'Urgent'];
        if ($heures <= 6) return ['border-orange-200', 'orange', 'Bientôt'];
        if ($heures <= 12) return ['border-yellow-200', 'yellow', "Aujourd'hui"];
        if ($heures <= 24) return ['border-blue-200', 'blue', 'Demain'];
        return ['border-green-200', 'green', 'Prochainement'];
    }
    // =======================
    // استعلامات لجلب أحدث الأنشطة
    $activities = [];

    // 1. آخر سيارة تمت إضافتها
    $result = $conn->query("SELECT v.*, c.Nome, c.Prenom FROM voiture v JOIN client c ON v.client_id = c.client_id ORDER BY v.created_at DESC LIMIT 1");
    if ($row = $result->fetch_assoc()) {
        $activities[] = [
            'type' => 'vehicle',
            'icon' => 'car',
            'color' => 'red',
            'text' => 'Nouveau véhicule ajouté - '.$row['marque'].' '.$row['modele'],
            'time' => time_ago($row['created_at']),
            'badge' => 'Nouveau'
        ];
    }

    // 2. آخر إصلاح تم إنهاؤه
    $result = $conn->query("SELECT r.*, v.marque, v.modele FROM reparation r JOIN voiture v ON r.voiture_id = v.voiture_id WHERE r.situation = 'terminée' ORDER BY r.created_at DESC LIMIT 1");
    if ($row = $result->fetch_assoc()) {
        $activities[] = [
            'type' => 'repair',
            'icon' => 'check-circle',
            'color' => 'green',
            'text' => 'Réparation #'.$row['reparation_id'].' terminée',
            'time' => time_ago($row['created_at']),
            'badge' => 'Terminé'
        ];
    }

    // 3. آخر موعد مؤكد
    $result = $conn->query("SELECT r.*, c.Nome, c.Prenom FROM confirmed_rendezvous r JOIN client c ON r.client_id = c.client_id ORDER BY r.created_at DESC LIMIT 1");
    if ($row = $result->fetch_assoc()) {
        $activities[] = [
            'type' => 'rdv',
            'icon' => 'calendar-alt',
            'color' => 'gray',
            'text' => 'Nouveau rendez-vous pris par '.$row['Prenom'].' '.$row['Nome'],
            'time' => time_ago($row['created_at']),
            'badge' => 'Rendez-vous'
        ];
    }

    // 4. آخر فاتورة تم دفعها
    $result = $conn->query("SELECT f.*, c.Nome, c.Prenom FROM facture f JOIN client c ON f.client_id = c.client_id WHERE f.statut_paiement = 'payé' ORDER BY f.date_creation DESC LIMIT 1");
    if ($row = $result->fetch_assoc()) {
        $activities[] = [
            'type' => 'invoice',
            'icon' => 'file-invoice-dollar',
            'color' => 'blue',
            'text' => 'Facture #'.$row['numero_facture'].' payée ('.number_format($row['total_ttc'], 2, ',', ' ').' €)',
            'time' => time_ago($row['date_creation']),
            'badge' => 'Facture'
        ];
    }

    // دالة حساب الوقت المنقضي
    function time_ago($datetime) {
        $now = new DateTime;
        $ago = new DateTime($datetime);
        $diff = $now->diff($ago);
        
        if ($diff->d > 0) return 'Il y a '.$diff->d.' jour'.($diff->d > 1 ? 's' : '');
        if ($diff->h > 0) return 'Il y a '.$diff->h.' heure'.($diff->h > 1 ? 's' : '');
        return 'Il y a '.$diff->i.' minute'.($diff->i > 1 ? 's' : '');
    }
    // ===================
    // احصل على عدد القطع التي المخزون فيها منخفض (مثلاً <= 5)
    $sql_low_stock = "SELECT COUNT(*) AS low_stock_count FROM piece WHERE quantite_stock <= 5";
    $result_low_stock = $conn->query($sql_low_stock);
    $row_low_stock = $result_low_stock->fetch_assoc();
    $pieces_low_stock = $row_low_stock['low_stock_count'];

    // احصل على العدد الإجمالي للقطع
    $sql_total = "SELECT COUNT(*) AS total_pieces FROM piece";
    $result_total = $conn->query($sql_total);
    $row_total = $result_total->fetch_assoc();
    $total_pieces = $row_total['total_pieces'];
    // =========================
    // استعلام إحصائيات قطع الغيار
    $sql_pieces = "SELECT 
        SUM(quantite_stock) as total_pieces,
        SUM(CASE WHEN quantite_stock <= 0 THEN 1 ELSE 0 END) as count_epuisees,
        SUM(CASE WHEN quantite_stock BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as count_faible_stock,
        SUM(CASE WHEN quantite_stock > 5 THEN 1 ELSE 0 END) as count_suffisant,
        SUM(prix_vente * quantite_stock) as valeur_total
    FROM piece";

    // تنفيذ الاستعلام والحصول على النتائج
    // يجب استبدال هذا الجزء بكود الاتصال بقاعدة البيانات الخاص بك
    $result = $conn->query($sql_pieces);
    $stock_data = $result->fetch_assoc();

    // حساب القطع المنخفضة في المخزون
    $pieces_low_stock = $stock_data['count_epuisees'] + $stock_data['count_faible_stock'];
    // =====================
   // Fonction pour envoyer un lien WhatsApp (Click to Chat)
    function envoyerWhatsApp($telephone, $message) {
        // Nettoyer le numéro de téléphone
        $telephone = preg_replace('/[^0-9]/', '', $telephone);
        
        // Créer le lien WhatsApp
        $url = "https://wa.me/$telephone?text=".urlencode($message);
        
        return $url;
    }

    // Fonction pour envoyer un SMS (simulé)
    function envoyerSMS($telephone, $message) {
        // Ici vous devriez intégrer votre API SMS réelle
        // Ceci est une simulation pour l'exemple
        $sms_envoye = true; // Simuler l'envoi réussi
        return $sms_envoye;
    }

    // Vérifier les rendez-vous proches
    foreach($appointments as $rdv) {
        $heures_restantes = $rdv['heures_restantes'];
        $notification_envoyee = false;
        
        // Vérifier les conditions pour afficher la popup
        if ($heures_restantes <= 10 && !isset($_SESSION['notif_10h_'.$rdv['rdv_id']])) {
            $type_alerte = 'urgent';
            $_SESSION['notif_10h_'.$rdv['rdv_id']] = true;
            $notification_envoyee = true;
            $message = "URGENT: Votre rendez-vous pour la réparation est dans moins de 10 heures. Merci de confirmer votre présence.";
        } 
        elseif ($heures_restantes <= 24 && !isset($_SESSION['notif_24h_'.$rdv['rdv_id']])) {
            $type_alerte = 'warning';
            $_SESSION['notif_24h_'.$rdv['rdv_id']] = true;
            $notification_envoyee = true;
            $message = "Rappel: Votre rendez-vous pour la réparation est demain. Préparation: $rdv[type_reparation]";
        } 
        elseif ($heures_restantes <= 48 && !isset($_SESSION['notif_48h_'.$rdv['rdv_id']])) {
            $type_alerte = 'info';
            $_SESSION['notif_48h_'.$rdv['rdv_id']] = true;
            $notification_envoyee = true;
            $message = "Notification: Votre rendez-vous pour la réparation est dans 2 jours. Véhicule: $rdv[marque] $rdv[modele]";
        }
        
        // Envoyer les notifications si nécessaire
        if ($notification_envoyee && !empty($rdv['telephone'])) {
            $lienWhatsApp = envoyerWhatsApp($rdv['telephone'], $message);
            $smsEnvoye = envoyerSMS($rdv['telephone'], $message);
            
            $rdv['lien_whatsapp'] = $lienWhatsApp;
            $rdv['sms_envoye'] = $smsEnvoye;
            $rdv['message_envoye'] = $message;
            $rdv['type_alerte'] = $type_alerte;
            $notifications[] = $rdv;
        }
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
    <script src="js/dashbord.js"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap">
    <link rel="shortcut icon" href="images/logo.ico" type="image/x-icon">
    <!-- <link rel="icon" href="images/logo.png" type="image/png"> -->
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
        .stats-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }
    
    .stats-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
        border-left: 4px solid;
        position: relative;
        overflow: hidden;
    }
    
    .stats-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
    }
    
    .stats-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, var(--card-color), transparent);
    }
    
    .stats-card.card-red {
        --card-color: #EF4444;
        border-left-color: #EF4444;
    }
    
    .stats-card.card-blue {
        --card-color: #3B82F6;
        border-left-color: #3B82F6;
    }
    
    .stats-card.card-green {
        --card-color: #10B981;
        border-left-color: #10B981;
    }
    
    .stats-card.card-purple {
        --card-color: #8B5CF6;
        border-left-color: #8B5CF6;
    }
    
    .card-header {
        display: flex;
        align-items: center;
        margin-bottom: 15px;
    }
    
    .card-icon {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 15px;
        background-color: rgba(var(--card-rgb), 0.1);
        color: var(--card-color);
        font-size: 20px;
    }
    
    .card-title {
        font-size: 14px;
        color: #6B7280;
        font-weight: 500;
        margin-bottom: 5px;
    }
    
    .card-value {
        font-size: 24px;
        font-weight: 700;
        color: #111827;
        margin: 8px 0;
    }
    
    .card-footer {
        display: flex;
        align-items: center;
        font-size: 13px;
    }
    
    .card-trend {
        display: flex;
        align-items: center;
        padding: 4px 8px;
        border-radius: 20px;
        font-weight: 500;
    }
    
    .card-trend.up {
        color: #10B981;
        background-color: #ECFDF5;
    }
    
    .card-trend.down {
        color: #EF4444;
        background-color: #FEF2F2;
    }
    
    .card-trend i {
        margin-right: 4px;
        font-size: 12px;
    }
    
    .card-period {
        color: #9CA3AF;
        margin-left: auto;
    }
    .card-red .card-icon {
        background-color: #fff;
    }
    .chart-container {
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08);
    padding: 24px;
    margin-bottom: 30px;
    border: 1px solid #eaeaea;
    }

    .chart-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .chart-header h3 {
        color: #2c3e50;
        font-size: 1.2rem;
        font-weight: 600;
        margin: 0;
    }

    .chart-actions .btn-chart {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 20px;
        padding: 6px 16px;
        margin-left: 10px;
        font-size: 0.85rem;
        cursor: pointer;
        transition: all 0.3s ease;
        color: #495057;
    }

    .chart-actions .btn-chart.active {
        background: #3498db;
        color: white;
        border-color: #3498db;
        box-shadow: 0 2px 6px rgba(52, 152, 219, 0.3);
    }

    .chart-placeholder {
        position: relative;
        height: 380px;
        width: 100%;
    }

    #appointmentsChart {
        width: 100% !important;
        height: 100% !important;
    }
    .appointment-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .appointment-card:hover {
        transform: translateY(-2px);
    }
    .time-block {
        display: inline-block;
        min-width: 60px;
    }
    .status-badge {
        transition: all 0.2s ease;
    }
    .btn-confirm:hover {
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
    }
    .btn-cancel:hover {
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
    }
    .cart {
        transition: all 0.3s ease;
    }
    .cart:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }
    @keyframes shake {
    0% { transform: translateX(0); }
    25% { transform: translateX(-2px); }
    50% { transform: translateX(2px); }
    75% { transform: translateX(-2px); }
    100% { transform: translateX(0); }
    }

    .shake-animation {
    animation: shake 0.5s infinite;
    }

    @keyframes ping-slow {
    0% {
        transform: scale(1);
        opacity: 1;
    }
    100% {
        transform: scale(1.2);
        opacity: 0;
    }
    }

    .animate-ping-slow {
    animation: ping-slow 2s infinite;
    }
    .alert-pulse {
        animation: alertPulse 2s infinite;
    }
    
    @keyframes alertPulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.03); }
        100% { transform: scale(1); }
    }
    
    .shake-alert {
        animation: shake 0.82s cubic-bezier(.36,.07,.19,.97) both;
    }
    
    @keyframes shake {
        10%, 90% { transform: translateX(-1px); }
        20%, 80% { transform: translateX(2px); }
        30%, 50%, 70% { transform: translateX(-4px); }
        40%, 60% { transform: translateX(4px); }
    }
    @keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateX(20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
    }

    .animate-fade-in-up {
        animation: fadeInUp 0.5s ease-out forwards;
    }

    .notification-card {
        transition: all 0.3s ease;
    }

    .notification-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
    }
    .hidden {
       display: none;
    }
    #notificationPopup {
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 2rem;
    }

    .notification-card {
        transition: all 0.3s ease;
        max-width: 500px;
        width: 100%;
        animation: fadeInUp 0.5s ease-out forwards;
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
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
                    <h1>Tableau de Bord</h1>
                    <div class="breadcrumb">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right"></i>
                        <span class="active">Tableau de Bord</span>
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
                <?php
                // بدء الجلسة
                if(session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                // عرض رسائل النجاح
                if(isset($_SESSION['success_msg'])) {
                    echo $_SESSION['success_msg'];
                    unset($_SESSION['success_msg']);
                }

                // عرض رسائل الخطأ
                if(isset($_SESSION['error_msg'])) {
                    echo $_SESSION['error_msg'];
                    unset($_SESSION['error_msg']);
                }
                ?>
                <!-- Cards Section -->
                <div class="stats-cards">
                    <!-- Véhicules enregistrés ce mois -->
                    <div class="stats-card card-red">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-car"></i>
                            </div>
                            <div>
                                <div class="card-title">Véhicules enregistrés</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['vehicles']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['vehicles'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['vehicles'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['vehicles']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Nouveaux clients ce mois -->
                    <div class="stats-card card-blue">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div>
                                <div class="card-title">Nouveaux clients</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['clients']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['clients'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['clients'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['clients']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Réparations terminées ce mois -->
                    <div class="stats-card card-green">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-tools"></i>
                            </div>
                            <div>
                                <div class="card-title">Réparations terminées</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['repaired']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['repaired'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['repaired'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['repaired']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Réparations annulées ce mois -->
                    <div class="stats-card card-purple">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <div>
                                <div class="card-title">Réparations annulées</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['canceled']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['canceled'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['canceled'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['canceled']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Deuxième ligne de cartes -->
                <div class="stats-cards">
                    <!-- Factures créées ce mois -->
                    <div class="stats-card card-red">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-file-invoice"></i>
                            </div>
                            <div>
                                <div class="card-title">Factures créées</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['invoices']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['invoices'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['invoices'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['invoices']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bons de facturation créés ce mois -->
                    <div class="stats-card card-blue">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-receipt"></i>
                            </div>
                            <div>
                                <div class="card-title">Bons de facturation</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['bons']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['bons'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['bons'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['bons']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Rendez-vous pris ce mois -->
                    <div class="stats-card card-green relative p-5 bg-white rounded-lg shadow-md">
                        <!-- تنبيه واضح وملفت عند نقص المخزون -->
                        <?php if($pieces_low_stock > 0): ?>
                            <div class="absolute -top-3 -right-3 bg-red-600 text-white text-xs font-bold px-3 py-1 rounded-full flex items-center animate-pulse z-10">
                                <i class="fas fa-exclamation-triangle mr-1"></i> 
                                <span class="text-sm">ALERTE STOCK</span>
                            </div>
                            <div class="absolute inset-0 border-2 border-red-500 rounded-lg pointer-events-none animate-ping-slow opacity-30"></div>
                        <?php endif; ?>

                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center">
                                <div class="<?= $pieces_low_stock > 0 ? 'bg-red-100 text-red-600' : 'bg-gray-100 text-gray-600' ?> p-2 rounded-lg mr-3">
                                    <i class="fas fa-box text-lg"></i>
                                </div>
                                <h4 class="font-medium text-gray-800">Pièces en stock</h4>
                            </div>
                            <span class="text-xs <?= $pieces_low_stock > 0 ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-800' ?> px-2 py-1 rounded-full">
                                Quantité
                            </span>
                        </div>

                        <!-- عرض كمية المخزون مع تأثيرات تحذيرية -->
                        <div class="flex items-end justify-between mb-2">
                            <p class="text-3xl font-bold <?= $pieces_low_stock > 0 ? 'text-red-600 animate-bounce' : 'text-gray-800' ?>">
                                <?= number_format($total_pieces) ?>
                                <span class="text-sm font-normal ml-1">pièces</span>
                            </p>

                            <?php if($pieces_low_stock > 0): ?>
                                <div class="bg-red-600 text-white text-xs font-bold px-3 py-1 rounded-full flex items-center">
                                    <i class="fas fa-exclamation-circle mr-1"></i>
                                    <?= $pieces_low_stock ?> en alerte!
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <!-- Rendez-vous confirmés ce mois -->
                    <div class="stats-card card-purple">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div>
                                <div class="card-title">Rendez-vous confirmés</div>
                                <div class="card-value"><?= htmlspecialchars($current_stats['confirmed']) ?></div>
                                <div class="card-footer">
                                    <span class="card-trend <?= $trends['confirmed'] >= 0 ? 'up' : 'down' ?>">
                                        <i class="fas fa-arrow-<?= $trends['confirmed'] >= 0 ? 'up' : 'down' ?>"></i> 
                                        <?= abs($trends['confirmed']) ?>%
                                    </span>
                                    <span class="card-period">Ce mois</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Charts Row -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="chart-container" style="background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); padding: 20px;">
                            <div class="chart-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                                <h3 style="color: #2c3e50; font-size: 1.2rem; font-weight: 600;">Top 10 Clients (Réparations ce mois)</h3>
                                <div class="chart-actions">
                                    <button class="btn-chart active" style="background: #e74c3c; color: white; border: none; padding: 5px 15px; border-radius: 20px; font-size: 0.8rem; cursor: pointer;">
                                        <?= date('F Y') ?>
                                    </button>
                                </div>
                            </div>
                            <div class="chart-placeholder">
                                <canvas id="topClientsChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="status-container" style="background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); padding: 20px;">
                            <div class="status-header">
                                <h3 style="color: #2c3e50; font-size: 1.2rem; font-weight: 600; margin-bottom: 20px;">Statut des Réparations</h3>
                            </div>
                            <div class="status-chart">
                                <canvas id="repairStatusChart" height="200"></canvas>
                            </div>
                            <div class="status-legend" style="margin-top: 20px;">
                                <div class="legend-item" style="display: flex; align-items: center; margin-bottom: 8px;">
                                    <span class="legend-color" style="display: inline-block; width: 12px; height: 12px; background-color:#2ecc71; border-radius: 3px; margin-right: 8px;"></span>
                                    <span class="legend-label" style="font-size: 0.9rem;">Terminé (<?= $stats['repaired'] ?? 0 ?>)</span>
                                </div>
                                <div class="legend-item" style="display: flex; align-items: center; margin-bottom: 8px;">
                                    <span class="legend-color" style="display: inline-block; width: 12px; height: 12px; background-color:#e74c3c; border-radius: 3px; margin-right: 8px;"></span>
                                    <span class="legend-label" style="font-size: 0.9rem;">Annulé (<?= $stats['canceled'] ?? 0 ?>)</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ===================== -->
                 <!-- Charts Row -->
                <div class="row">
                    <div class="col-lg-6">
                        <div class="chart-container" style="background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); padding: 20px;">
                            <div class="chart-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                                <h3 style="color: #2c3e50; font-size: 1.2rem; font-weight: 600;">Inscriptions des clients (<?= date('F Y') ?>)</h3>
                                <div class="chart-actions">
                                    <button class="btn-chart active" style="background: #e74c3c; color: white; border: none; padding: 5px 15px; border-radius: 20px; font-size: 0.8rem; cursor: pointer;">
                                        Ce mois
                                    </button>
                                </div>
                            </div>
                            <div class="chart-placeholder">
                                <canvas id="clientRegistrationChart" height="250"></canvas>
                            </div>
                            <div style="margin-top: 15px; text-align: center; font-size: 0.9rem; color: #7f8c8d;">
                                Total: <strong><?= $clientStats['total'] ?></strong> nouveaux clients ce mois
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="chart-container" style="background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); padding: 20px; height: 100%;">
                            <div class="chart-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                                <h3 style="color: #2c3e50; font-size: 1.2rem; font-weight: 600;">Immatriculations des véhicules (<?= date('F Y') ?>)</h3>
                                <div class="chart-actions">
                                    <button class="btn-chart active" style="background: #e74c3c; color: white; border: none; padding: 5px 15px; border-radius: 20px; font-size: 0.8rem; cursor: pointer;">
                                        Ce mois
                                    </button>
                                </div>
                            </div>
                            <div class="chart-placeholder" style="position: relative; height: 250px;">
                                <canvas id="carRegistrationChart"></canvas>
                            </div>
                            <div style="margin-top: 15px; text-align: center;">
                                <div style="display: inline-block; background: #f8f9fa; padding: 8px 15px; border-radius: 20px;">
                                    <span style="font-size: 0.9rem; color: #7f8c8d;">Total: </span>
                                    <strong style="color: #e74c3c; font-size: 1.1rem;"><?= $carStats['total'] ?></strong>
                                    <span style="font-size: 0.9rem; color: #7f8c8d;"> véhicules enregistrés</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ===================== -->
                 <!-- ===================== -->
                 <!-- Charts Row -->
                <div class="row">
                    <div class="col-lg-6">
                        <div class="chart-container" style="background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); padding: 20px;">
                            <div class="chart-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                                <h3 style="color: #2c3e50; font-size: 1.2rem; font-weight: 600;">Statut du stock des pièces</h3>
                                <div class="chart-actions">
                                    <button class="btn-chart active" style="background: #e74c3c; color: white; border: none; padding: 5px 15px; border-radius: 20px; font-size: 0.8rem; cursor: pointer;">
                                        Vue globale
                                    </button>
                                </div>
                            </div>
                            <div class="chart-placeholder" style="position: relative; height: 250px;">
                                <canvas id="piecesChart"></canvas>
                            </div>
                            <div style="margin-top: 15px; text-align: center;">
                                <div style="display: inline-block; background: #f8f9fa; padding: 8px 15px; border-radius: 20px;">
                                    <span style="font-size: 0.9rem; color: #7f8c8d;">Total pièces en stock: </span>
                                    <strong style="color: #2c3e50; font-size: 1.1rem;"><?= number_format($pieces_stats['total_pieces'] ?? 0, 0, ',', ' ') ?></strong>
                                </div>
                            </div>
                            <div class="cart">

                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="chart-container">
                            <div class="chart-header">
                                <h3>Statistiques des Rendez-vous Mensuels</h3>
                                <div class="chart-actions">
                                    <button class="btn-chart active" data-period="year">Année <?= date('Y') ?></button>
                                </div>
                            </div>
                            <div class="chart-placeholder">
                                <canvas id="appointmentsChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ===================== -->

                <!-- Recent Activities & Appointments -->
                <div class="row">
                    <div class="col-lg-6">
                        <div class="recent-activities bg-white rounded-lg shadow-sm">
                            <div class="section-header border-b border-gray-200 p-4 flex justify-between items-center">
                                <h3 class="font-semibold text-lg text-gray-800">Activités récentes</h3>
                                <a href="liste_vehicule.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center">
                                    Voir tout <i class="fas fa-arrow-right ml-1 text-xs"></i>
                                </a>
                            </div>
                            <div class="activities-list p-4 space-y-4">
                                <?php if(!empty($activities)): ?>
                                    <?php foreach($activities as $activity): ?>
                                        <div class="activity flex items-start p-3 hover:bg-gray-50 rounded-lg transition-colors">
                                            <div class="activity-icon bg-<?= $activity['color'] ?>-100 text-<?= $activity['color'] ?>-600 p-3 rounded-full mr-4">
                                                <i class="fas fa-<?= $activity['icon'] ?>"></i>
                                            </div>
                                            <div class="flex-1">
                                                <p class="text-gray-800 font-medium"><?= htmlspecialchars($activity['text']) ?></p>
                                                <div class="activity-meta flex items-center mt-1">
                                                    <span class="text-xs text-gray-500">
                                                        <i class="far fa-clock mr-1"></i> <?= $activity['time'] ?>
                                                    </span>
                                                    <span class="badge bg-<?= $activity['color'] ?>-100 text-<?= $activity['color'] ?>-800 text-xs ml-2 px-2 py-1 rounded-full">
                                                        <?= $activity['badge'] ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4 text-gray-500">
                                        <i class="fas fa-info-circle text-xl mb-2"></i>
                                        <p>Aucune activité récente</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="upcoming-appointments bg-white rounded-xl shadow-md overflow-hidden">
                            <div class="section-header bg-gradient-to-r from-blue-500 to-blue-600 p-4 flex justify-between items-center">
                                <h3 class="text-white font-semibold text-lg">Rendez-vous à venir (48h)</h3>
                                <a href="Gestion_rendezvous_patron.php" class="text-white text-sm hover:text-blue-100 transition flex items-center">
                                    Voir tout <i class="fas fa-arrow-right ml-2 text-xs"></i>
                                </a>
                            </div>
                            
                            <div class="appointments-list p-4 space-y-4">
                                <?php if(count($appointments) > 0): ?>
                                    <?php foreach($appointments as $rdv): 
                                        $time_badge = get_time_badge($rdv['heures_restantes']);
                                        $is_today = ($current_date == $rdv['date_rdv']);
                                    ?>
                                        <div class="appointment-card bg-white rounded-lg border border-gray-100 shadow-sm overflow-hidden transition-all hover:shadow-md">
                                            <div class="flex items-start p-4">
                                                <div class="appointment-time mr-4 text-center min-w-[70px]">
                                                    <span class="time-block bg-<?= $time_badge[1] ?>-50 text-<?= $time_badge[1] ?>-700 font-bold text-lg px-3 py-2 rounded-lg">
                                                        <?= date('H:i', strtotime($rdv['heure_rdv'])) ?>
                                                    </span>
                                                    <span class="date-block mt-1 text-xs font-medium text-gray-500">
                                                        <?= $is_today ? 'Aujourd\'hui' : date('d/m', strtotime($rdv['date_rdv'])) ?>
                                                    </span>
                                                </div>
                                                
                                                <div class="flex-1">
                                                    <div class="flex justify-between items-start">
                                                        <div>
                                                            <h4 class="font-semibold text-gray-800"><?= htmlspecialchars($rdv['Prenom']) ?> <?= htmlspecialchars($rdv['Nome']) ?></h4>
                                                            <p class="text-sm text-gray-600"><?= htmlspecialchars($rdv['marque']) ?> <?= htmlspecialchars($rdv['modele']) ?></p>
                                                        </div>
                                                        <span class="status-badge bg-<?= $time_badge[1] ?>-100 text-<?= $time_badge[1] ?>-800 text-xs font-medium px-2 py-1 rounded-full">
                                                            <?= $time_badge[2] ?>
                                                        </span>
                                                    </div>
                                                    
                                                    <?php if(!empty($rdv['type_reparation'])): ?>
                                                        <p class="text-sm text-gray-700 mt-2">
                                                            <i class="fas fa-tools text-blue-500 mr-1"></i>
                                                            <?= htmlspecialchars($rdv['type_reparation']) ?>
                                                        </p>
                                                    <?php endif; ?>
                                                    
                                                    <div class="flex flex-wrap gap-2 mt-3">
                                                        <span class="badge bg-gray-100 text-gray-700 text-xs px-3 py-1 rounded-full">
                                                            <i class="far fa-clock text-gray-500 mr-1"></i> <?= date('H:i', strtotime($rdv['heure_rdv'])) ?>
                                                        </span>
                                                        <?php if(!empty($rdv['duree_estimee'])): ?>
                                                        <span class="badge bg-gray-100 text-gray-700 text-xs px-3 py-1 rounded-full">
                                                            <i class="fas fa-hourglass-half text-gray-500 mr-1"></i> <?= htmlspecialchars($rdv['duree_estimee']) ?>
                                                        </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="appointment-actions bg-gray-50 px-4 py-3 border-t border-gray-100 flex justify-end space-x-2">
                                                <a href="liste_rendezvous.php?confirmer=<?php echo $rdv['rdv_id']; ?>" class="btn-confirm bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium transition flex items-center">
                                                    <i class="fas fa-check mr-2"></i> Confirmer
                                                </a>
                                                <a href="liste_rendezvous.php?annuler=<?php echo $rdv['rdv_id']; ?>" class="btn-cancel bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg text-sm font-medium transition flex items-center">
                                                    <i class="fas fa-times mr-2"></i> Annuler
                                                </a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state text-center py-8">
                                        <div class="icon bg-blue-100 text-blue-500 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4">
                                            <i class="fas fa-calendar-times text-2xl"></i>
                                        </div>
                                        <h4 class="text-gray-600 font-medium mb-1">Aucun rendez-vous</h4>
                                        <p class="text-gray-500 text-sm">Pas de rendez-vous dans les 48 prochaines heures</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <!-- ===============  -->
                    <?php if($show_admin_welcome && isset($_SESSION['admin_data'])): ?>
                    <div id="adminWelcomePopup" class="fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center z-50 transition-opacity duration-500">
                        <div id="adminPopupContent" class="bg-gradient-to-br from-red-900 to-red-700 text-white rounded-xl shadow-2xl w-full max-w-md transform scale-90 opacity-0 transition-all duration-500">
                            <!-- Header -->
                            <div class="p-6 border-b border-red-600">
                                <div class="flex items-center space-x-4">
                                    <div class="bg-white bg-opacity-20 p-3 rounded-full backdrop-blur-sm">
                                        <i class="fas fa-user-shield text-3xl text-yellow-300"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-2xl font-bold">Bienvenue, <?= htmlspecialchars($fetch_admin['Nome'] ?? 'Administrateur') ?> <?= htmlspecialchars($fetch_admin['Prenom']) ?></span></h2>
                                        <p class="text-blue-200"><?= date('l j F Y \à H:i') ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Content -->
                            <div class="p-6 space-y-4">
                                <div class="flex items-center space-x-3">
                                    <i class="fas fa-key text-yellow-300 w-6 text-center"></i>
                                    <span>Niveau d'accès: <span class="font-bold">Super Administrateur</span></span>
                                </div>
                                
                                <div class="flex items-center space-x-3">
                                    <i class="fas fa-shield-alt text-yellow-300 w-6 text-center"></i>
                                    <span>Dernière connexion: <span class="font-mono"><?= date('d/m H:i', strtotime('-1 hour')) ?></span></span>
                                </div>
                                
                                <div class="flex items-center space-x-3">
                                    <i class="fas fa-clock text-yellow-300 w-6 text-center"></i>
                                    <span>Session expire dans: <span class="font-bold">59 minutes</span></span>
                                </div>
                                
                                <div class="pt-4 mt-4 border-t border-blue-600">
                                    <p class="flex items-center text-sm text-blue-200">
                                        <i class="fas fa-lightbulb mr-2 text-yellow-300"></i>
                                        <span>Astuce: Utilisez le tableau de bord pour surveiller l'activité du système.</span>
                                    </p>
                                </div>
                            </div>
                            
                            <!-- Footer -->
                            <div class="bg-blue-800 bg-opacity-50 px-6 py-3 rounded-b-xl flex justify-between items-center backdrop-blur-sm">
                                <div class="flex items-center space-x-2">
                                    <i class="fas fa-lock-open text-green-400"></i>
                                    <span class="text-xs text-blue-200">Connexion sécurisée (SSL/TLS)</span>
                                </div>
                                <button id="closeAdminWelcome" class="bg-yellow-400 hover:bg-yellow-300 text-blue-900 font-bold px-4 py-2 rounded-lg transition-all transform hover:scale-105">
                                    <i class="fas fa-check-circle mr-1"></i> Compris
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <!-- ================ -->
                 <!-- رابط Font Awesome للأيقونات -->
                    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

                    <!-- نافذة التنبيه الرئيسية -->
                    <div id="stockAlertModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm">
                        <div class="absolute inset-0 bg-black/50"></div>
                        
                        <div id="alertContainer" class="relative w-full max-w-md rounded-xl shadow-2xl overflow-hidden transform transition-all duration-300">
                            <!-- زر الإغلاق -->
                            <button id="closeAlertBtn" class="absolute top-4 right-4 text-white hover:text-gray-200 z-10 transition-colors">
                                <i class="fas fa-times-circle text-2xl"></i>
                            </button>
                            
                            <!-- محتوى التنبيه -->
                            <div class="p-6 text-white relative overflow-hidden">
                                <div id="alertContent" class="relative z-10">
                                    <!-- المحتوى الديناميكي -->
                                </div>
                                <div class="absolute -bottom-20 -right-20 opacity-20">
                                    <i id="alertIcon" class="fas text-[10rem]"></i>
                                </div>
                            </div>
                            
                            <!-- شريط حالة الخطورة -->
                            <div id="dangerLevelBar" class="h-2 w-full"></div>
                        </div>
                    </div>
                <!-- ================ -->
                <!-- Fenêtre popup pour les notifications -->
                    <?php if(!empty($notifications)): ?>
                    <!-- Audio pour la notification -->
                    <audio id="notificationSound" src="notification.mp3" preload="auto"></audio>

                    <div id="notificationPopup" class="fixed inset-0 bg-black bg-opacity-50 z-50 flex justify-end items-start p-4">
                        <?php foreach($notifications as $notif): ?>
                        <div class="notification-card bg-white rounded-xl shadow-2xl w-96 max-w-full mb-4 transform transition-all duration-500 animate-fade-in-up" data-rdv-id="<?= $notif['rdv_id'] ?>">
                            <!-- En-tête -->
                            <div class="bg-gradient-to-r from-<?= 
                                $notif['type_alerte'] == 'urgent' ? 'red' : 
                                ($notif['type_alerte'] == 'warning' ? 'orange' : 'blue')
                            ?>-600 to-<?= 
                                $notif['type_alerte'] == 'urgent' ? 'red' : 
                                ($notif['type_alerte'] == 'warning' ? 'orange' : 'blue')
                            ?>-800 text-white p-4 rounded-t-xl flex justify-between items-center">
                                <div class="flex items-center">
                                    <i class="fas fa-<?= 
                                        $notif['type_alerte'] == 'urgent' ? 'exclamation-triangle' : 
                                        ($notif['type_alerte'] == 'warning' ? 'exclamation-circle' : 'info-circle')
                                    ?> mr-2"></i>
                                    <h3 class="font-bold">
                                        <?= 
                                            $notif['type_alerte'] == 'urgent' ? 'URGENT' : 
                                            ($notif['type_alerte'] == 'warning' ? 'Rappel Important' : 'Notification')
                                        ?>
                                    </h3>
                                </div>
                                <button class="close-notification text-white hover:text-gray-200">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            
                            <!-- Corps -->
                            <div class="p-4">
                                <div class="flex items-start mb-3">
                                    <div class="bg-blue-100 text-blue-600 p-3 rounded-full mr-3">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-semibold"><?= htmlspecialchars($notif['Prenom']).' '.htmlspecialchars($notif['Nome']) ?></h4>
                                        <p class="text-sm text-gray-600"><?= htmlspecialchars($notif['telephone']) ?></p>
                                    </div>
                                </div>
                                
                                <div class="space-y-2">
                                    <div class="flex items-center">
                                        <i class="fas fa-car text-gray-500 mr-3 w-5"></i>
                                        <span><?= htmlspecialchars($notif['marque']).' '.htmlspecialchars($notif['modele']) ?></span>
                                    </div>
                                    
                                    <div class="flex items-center">
                                        <i class="fas fa-tools text-gray-500 mr-3 w-5"></i>
                                        <span><?= htmlspecialchars($notif['type_reparation']) ?></span>
                                    </div>
                                    
                                    <div class="flex items-center">
                                        <i class="fas fa-calendar-day text-gray-500 mr-3 w-5"></i>
                                        <span>
                                            <?= date('d/m/Y', strtotime($notif['date_rdv'])) ?> 
                                            à <?= date('H:i', strtotime($notif['heure_rdv'])) ?>
                                        </span>
                                    </div>
                                    
                                    <div class="flex items-center mt-3">
                                        <i class="fas fa-clock <?= 
                                            $notif['type_alerte'] == 'urgent' ? 'text-red-500' : 
                                            ($notif['type_alerte'] == 'warning' ? 'text-orange-500' : 'text-blue-500')
                                        ?> mr-3 w-5"></i>
                                        <span class="font-medium <?= 
                                            $notif['type_alerte'] == 'urgent' ? 'text-red-600' : 
                                            ($notif['type_alerte'] == 'warning' ? 'text-orange-600' : 'text-blue-600')
                                        ?>">
                                            <?= 
                                                $notif['heures_restantes'] <= 10 ? 'Dans moins de 10 heures' : 
                                                ($notif['heures_restantes'] <= 24 ? 'Dans moins de 24 heures' : 'Dans moins de 48 heures')
                                            ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="mt-4 space-y-2">
                                    <div class="p-3 bg-green-50 rounded-lg">
                                        <p class="text-sm text-green-800">
                                            <i class="fas fa-check-circle mr-1"></i> 
                                            SMS envoyé au client
                                        </p>
                                    </div>
                                    
                                    <a href="<?= $notif['lien_whatsapp'] ?>" target="_blank" class="block p-3 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                                        <p class="text-sm text-blue-800">
                                            <i class="fab fa-whatsapp mr-1"></i> 
                                            Cliquez ici pour envoyer un message WhatsApp
                                        </p>
                                    </a>
                                </div>
                            </div>
                            
                            <!-- Pied de carte -->
                            <div class="bg-gray-50 px-4 py-3 rounded-b-xl flex justify-between items-center">
                                <span class="text-xs text-gray-500">
                                    <i class="fas fa-history mr-1"></i> <?= date('H:i') ?>
                                </span>
                                <a href="liste_rendezvous.php?confirmer=<?php echo $rdv['rdv_id']; ?>" class="confirmer-rdv text-xs bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded transition-colors" data-rdv-id="<?= $notif['rdv_id'] ?>">
                                    <i class="fas fa-check mr-1"></i> Confirmer
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <!-- ================ -->
    
    <?php endif; ?>

    <!-- javaScript -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const popup = document.getElementById('adminWelcomePopup');
            const content = document.getElementById('adminPopupContent');
            const closeBtn = document.getElementById('closeAdminWelcome');
            
            if(popup && content && closeBtn) {
                // Animation d'entrée
                setTimeout(() => {
                    content.classList.remove('scale-90', 'opacity-0');
                    content.classList.add('scale-100', 'opacity-100');
                }, 100);
                
                // Gestion de la fermeture
                closeBtn.addEventListener('click', () => {
                    content.classList.add('scale-90', 'opacity-0');
                    setTimeout(() => {
                        popup.classList.add('opacity-0');
                        setTimeout(() => popup.remove(), 500);
                    }, 300);
                });
                
                // Fermeture automatique après 8 secondes
                setTimeout(() => {
                    if(popup.parentNode) {
                        closeBtn.click();
                    }
                }, 8000);
            }
        });
          // إخفاء الإشعار بعد 5 ثواني تلقائياً
    const notification = document.getElementById('notification');
    let timer;

    if (notification) {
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
    }
    // =================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('repairStatusChart').getContext('2d');
        
        // يجب عليك إضافة هذا الاستعلام في PHP الخاص بك للحصول على السيارات التي لم يتم إصلاحها
        // $stats['not_repaired'] = عدد السيارات التي لم يتم إصلاحها
        
        new Chart(ctx, {
            type: 'pie',
            data: {
                labels: ['En cours', 'Terminé', 'Annulé', 'Non réparé'],
                datasets: [{
                    data: [
                        <?= $stats['in_progress'] ?? 0 ?>,
                        <?= $stats['repaired'] ?? 0 ?>,
                        <?= $stats['canceled'] ?? 0 ?>,
                        <?= $stats['not_repaired'] ?? 0 ?>
                    ],
                    backgroundColor: [
                        'rgba(52, 152, 219, 0.7)',   // Bleu pour En cours
                        'rgba(46, 204, 113, 0.7)',   // Vert pour Terminé
                        'rgba(231, 76, 60, 0.7)',    // Rouge pour Annulé
                        'rgba(243, 156, 18, 0.7)'    // Orange pour Non réparé
                    ],
                    borderColor: [
                        'rgba(52, 152, 219, 1)',
                        'rgba(46, 204, 113, 1)',
                        'rgba(231, 76, 60, 1)',
                        'rgba(243, 156, 18, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ': ' + context.raw + ' véhicules';
                            }
                        }
                    }
                },
                animation: {
                    duration: 1500,
                    easing: 'easeInOutQuart'
                }
            }
        });
    });
    // ====================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('topClientsChart').getContext('2d');
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($clientNames) ?>,
                datasets: [{
                    label: 'Nombre de réparations terminées',
                    data: <?= json_encode($repairCounts) ?>,
                    backgroundColor: [
                        'rgba(52, 152, 219, 0.7)',
                        'rgba(155, 89, 182, 0.7)',
                        'rgba(26, 188, 156, 0.7)',
                        'rgba(241, 196, 15, 0.7)',
                        'rgba(230, 126, 34, 0.7)',
                        'rgba(231, 76, 60, 0.7)',
                        'rgba(46, 204, 113, 0.7)',
                        'rgba(41, 128, 185, 0.7)',
                        'rgba(142, 68, 173, 0.7)',
                        'rgba(39, 174, 96, 0.7)'
                    ],
                    borderColor: [
                        'rgba(52, 152, 219, 1)',
                        'rgba(155, 89, 182, 1)',
                        'rgba(26, 188, 156, 1)',
                        'rgba(241, 196, 15, 1)',
                        'rgba(230, 126, 34, 1)',
                        'rgba(231, 76, 60, 1)',
                        'rgba(46, 204, 113, 1)',
                        'rgba(41, 128, 185, 1)',
                        'rgba(142, 68, 173, 1)',
                        'rgba(39, 174, 96, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y + ' réparations';
                            },
                            afterLabel: function(context) {
                                const client = <?= json_encode($topRepairClients) ?>[context.dataIndex];
                                return `Tél: ${client.Telephone}\nEmail: ${client.email}`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nombre de réparations terminées'
                        },
                        ticks: {
                            stepSize: 1,
                            precision: 0
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Clients'
                        },
                        ticks: {
                            autoSkip: false,
                            maxRotation: 45,
                            minRotation: 45
                        }
                    }
                },
                animation: {
                    duration: 1500,
                    easing: 'easeInOutQuart'
                }
            }
        });
    });
    // =====================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('clientRegistrationChart').getContext('2d');
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($clientStats['days']) ?>,
                datasets: [{
                    label: 'Nouveaux clients',
                    data: <?= json_encode($clientStats['counts']) ?>,
                    backgroundColor: [
                        'rgba(52, 152, 219, 0.7)',
                        'rgba(155, 89, 182, 0.7)',
                        'rgba(46, 204, 113, 0.7)',
                        'rgba(241, 196, 15, 0.7)',
                        'rgba(230, 126, 34, 0.7)',
                        'rgba(231, 76, 60, 0.7)',
                        'rgba(26, 188, 156, 0.7)',
                        'rgba(41, 128, 185, 0.7)',
                        'rgba(142, 68, 173, 0.7)',
                        'rgba(39, 174, 96, 0.7)',
                        'rgba(243, 156, 18, 0.7)',
                        'rgba(211, 84, 0, 0.7)'
                    ],
                    borderColor: [
                        'rgba(52, 152, 219, 1)',
                        'rgba(155, 89, 182, 1)',
                        'rgba(46, 204, 113, 1)',
                        'rgba(241, 196, 15, 1)',
                        'rgba(230, 126, 34, 1)',
                        'rgba(231, 76, 60, 1)',
                        'rgba(26, 188, 156, 1)',
                        'rgba(41, 128, 185, 1)',
                        'rgba(142, 68, 173, 1)',
                        'rgba(39, 174, 96, 1)',
                        'rgba(243, 156, 18, 1)',
                        'rgba(211, 84, 0, 1)'
                    ],
                    borderWidth: 1,
                    borderRadius: 4, // Arrondir les coins des barres
                    borderSkipped: false // Appliquer le border-radius sur tous les côtés
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y + ' nouveaux clients';
                            },
                            title: function(context) {
                                return 'Jour ' + context[0].label;
                            }
                        },
                        backgroundColor: 'rgba(0, 0, 0, 0.7)',
                        titleFont: {
                            size: 14,
                            weight: 'bold'
                        },
                        bodyFont: {
                            size: 12
                        },
                        padding: 12,
                        cornerRadius: 8
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nombre de clients',
                            font: {
                                weight: 'bold'
                            }
                        },
                        ticks: {
                            stepSize: 1,
                            font: {
                                size: 12
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Jours du mois',
                            font: {
                                weight: 'bold'
                            }
                        },
                        ticks: {
                            font: {
                                size: 12
                            }
                        },
                        grid: {
                            display: false
                        }
                    }
                },
                animation: {
                    duration: 1500,
                    easing: 'easeInOutQuart',
                    onComplete: function() {
                        const chart = this;
                        const ctx = chart.ctx;
                        ctx.font = '12px Arial';
                        ctx.fillStyle = '#2c3e50';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';
                        
                        chart.data.datasets.forEach(function(dataset, i) {
                            const meta = chart.getDatasetMeta(i);
                            meta.data.forEach(function(bar, index) {
                                const data = dataset.data[index];
                                if (data > 0) {
                                    ctx.fillText(data, bar.x, bar.y - 5);
                                }
                            });
                        });
                    }
                }
            }
        });
    });
    // ==================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('carRegistrationChart').getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 250);
        gradient.addColorStop(0, 'rgba(231, 76, 60, 0.3)');
        gradient.addColorStop(1, 'rgba(231, 76, 60, 0.05)');
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($carStats['days']) ?>,
                datasets: [{
                    label: 'Véhicules enregistrés',
                    data: <?= json_encode($carStats['counts']) ?>,
                    backgroundColor: gradient,
                    borderColor: '#e74c3c',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#e74c3c',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    pointHitRadius: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        backgroundColor: 'rgba(0,0,0,0.8)',
                        titleFont: {
                            size: 14,
                            weight: 'bold'
                        },
                        bodyFont: {
                            size: 12
                        },
                        padding: 12,
                        cornerRadius: 8,
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y + ' véhicule(s)';
                            },
                            title: function(context) {
                                return 'Jour ' + context[0].label;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nombre de véhicules',
                            font: {
                                weight: 'bold'
                            }
                        },
                        ticks: {
                            stepSize: 1
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Jours du mois',
                            font: {
                                weight: 'bold'
                            }
                        },
                        grid: {
                            display: false
                        }
                    }
                },
                interaction: {
                    mode: 'nearest',
                    axis: 'x',
                    intersect: false
                },
                animation: {
                    duration: 1500,
                    easing: 'easeInOutQuart'
                }
            }
        });
    });
    // ====================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('piecesChart').getContext('2d');
        
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: [
                    'Stock suffisant (>5)',
                    'Stock faible (1-5)',
                    'Stock épuisé (0)'
                ],
                datasets: [{
                    data: [
                        <?= $pieces_stats['pieces_suffisant'] ?? 0 ?>,
                        <?= $pieces_stats['pieces_faible_stock'] ?? 0 ?>,
                        <?= $pieces_stats['pieces_epuisees'] ?? 0 ?>
                    ],
                    backgroundColor: [
                        'rgba(16, 185, 129, 0.8)',   // Vert
                        'rgba(245, 158, 11, 0.8)',   // Orange
                        'rgba(239, 68, 68, 0.8)'     // Rouge
                    ],
                    borderColor: [
                        'rgba(16, 185, 129, 1)',
                        'rgba(245, 158, 11, 1)',
                        'rgba(239, 68, 68, 1)'
                    ],
                    borderWidth: 1,
                    hoverOffset: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            font: {
                                size: 12
                            },
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = <?= ($pieces_stats['pieces_suffisant'] + $pieces_stats['pieces_faible_stock'] + $pieces_stats['pieces_epuisees']) ?? 1 ?>;
                                const value = context.raw;
                                const percentage = Math.round((value / total) * 100);
                                return `${context.label}: ${value} pièces (${percentage}%)`;
                            }
                        },
                        displayColors: true,
                        backgroundColor: 'rgba(0,0,0,0.8)',
                        bodyFont: {
                            size: 12
                        },
                        padding: 12
                    }
                },
                animation: {
                    animateScale: true,
                    animateRotate: true
                }
            }
        });
    });
    // ====================
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('appointmentsChart').getContext('2d');
        
        // بيانات المخطط من PHP
        const chartData = {
            labels: <?php echo json_encode(array_map(function($m) use ($french_months) { 
                return $french_months[$m-1]; 
            }, range(1, 12))); ?>,
            datasets: [
                {
                    label: 'Confirmés',
                    data: <?php echo json_encode($confirmed_data); ?>,
                    borderColor: '#27ae60',
                    backgroundColor: 'rgba(39, 174, 96, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#27ae60',
                    pointRadius: 5,
                    pointHoverRadius: 7
                },
                {
                    label: 'Annulés',
                    data: <?php echo json_encode($cancelled_data); ?>,
                    borderColor: '#e74c3c',
                    backgroundColor: 'rgba(231, 76, 60, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#e74c3c',
                    pointRadius: 5,
                    pointHoverRadius: 7
                },
                {
                    label: 'En Attente',
                    data: <?php echo json_encode($pending_data); ?>,
                    borderColor: '#f39c12',
                    backgroundColor: 'rgba(243, 156, 18, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#f39c12',
                    pointRadius: 5,
                    pointHoverRadius: 7
                }
            ]
        };

        const chartOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        font: {
                            family: "'Roboto', sans-serif",
                            size: 13,
                            weight: '500'
                        },
                        padding: 20,
                        usePointStyle: true,
                        pointStyle: 'circle'
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.85)',
                    titleFont: { 
                        family: "'Roboto', sans-serif",
                        size: 14,
                        weight: '600' 
                    },
                    bodyFont: { 
                        family: "'Roboto', sans-serif",
                        size: 13 
                    },
                    padding: 12,
                    usePointStyle: true,
                    cornerRadius: 6,
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + context.parsed.y + ' rendez-vous';
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                        drawBorder: false
                    },
                    ticks: {
                        font: {
                            family: "'Roboto', sans-serif",
                            size: 12
                        },
                        color: '#7f8c8d'
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        drawBorder: false,
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        precision: 0,
                        font: {
                            family: "'Roboto', sans-serif",
                            size: 12
                        },
                        color: '#7f8c8d',
                        callback: function(value) {
                            return value + (value === 1 ? ' RDV' : ' RDV');
                        }
                    }
                }
            },
            interaction: {
                intersect: false,
                mode: 'index'
            },
            animation: {
                duration: 1500,
                easing: 'easeOutQuart'
            }
        };

        const appointmentsChart = new Chart(ctx, {
            type: 'line',
            data: chartData,
            options: chartOptions
        });

        // يمكنك إضافة AJAX هنا لتحديث البيانات عند تغيير السنة
        document.querySelectorAll('.btn-chart').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.btn-chart').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                // هنا يمكنك جلب بيانات سنة مختلفة
                // updateChartData(this.dataset.period);
            });
        });
    });
    // =====================
    // 4. إضافة التفاعلية للأزرار
    document.querySelectorAll('.btn-confirm').forEach(btn => {
        btn.addEventListener('click', function() {
            const card = this.closest('.appointment-card');
            const rdvId = card.dataset.id; // تحتاج لإضافة data-id للبطاقة
            
            // هنا يمكنك إضافة كود AJAX لتأكيد الحجز
            fetch('confirm_rdv.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ id: rdvId })
            })
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    card.classList.add('bg-green-50', 'border-green-200');
                    this.innerHTML = '<i class="fas fa-check-circle mr-2"></i> Confirmé';
                    this.classList.remove('bg-green-500', 'hover:bg-green-600');
                    this.classList.add('bg-green-300', 'cursor-default');
                    this.disabled = true;
                }
            });
        });
    });

    document.querySelectorAll('.btn-cancel').forEach(btn => {
        btn.addEventListener('click', function() {
            if(confirm('Êtes-vous sûr de vouloir annuler ce rendez-vous?')) {
                const card = this.closest('.appointment-card');
                const rdvId = card.dataset.id; // تحتاج لإضافة data-id للبطاقة
                
                // هنا يمكنك إضافة كود AJAX لإلغاء الحجز
                fetch('cancel_rdv.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ id: rdvId })
                })
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        card.classList.add('bg-red-50', 'border-red-200');
                        this.innerHTML = '<i class="fas fa-times-circle mr-2"></i> Annulé';
                        this.classList.remove('bg-red-500', 'hover:bg-red-600');
                        this.classList.add('bg-red-300', 'cursor-default');
                        this.disabled = true;
                    }
                });
            }
        });
    });
    // =======================
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('stockAlertModal');
        const closeBtn = document.getElementById('closeAlertBtn');
        const alertContent = document.getElementById('alertContent');
        const alertContainer = document.getElementById('alertContainer');
        const alertIcon = document.getElementById('alertIcon');
        const dangerLevelBar = document.getElementById('dangerLevelBar');
        
        // إغلاق النافذة
        closeBtn.addEventListener('click', function() {
            modal.classList.add('hidden');
        });
        
        // بيانات المخزون من PHP
        const stockData = {
            count_epuisees: <?= $stock_data['count_epuisees'] ?? 0 ?>,
            count_faible_stock: <?= $stock_data['count_faible_stock'] ?? 0 ?>,
            pieces_low_stock: <?= $pieces_low_stock ?? 0 ?>
        };
        
        // عرض التنبيه
        function showStockAlert() {
            const outOfStockItems = stockData.count_epuisees;
            const criticalItems = stockData.count_faible_stock;
            
            // حالة الطوارئ (قطع منعدمة)
            if(outOfStockItems > 0) {
                showEmergencyAlert(outOfStockItems);
            } 
            // حالة التحذير الحرج (أقل من 5 قطع)
            else if(criticalItems > 0) {
                showCriticalAlert(criticalItems);
            }
            // لا داعي لحالة الإنذار المبكر هنا لأننا نتعامل فقط مع أقل من 5 قطع أو منعدمة
        }
        
        // حالة التحذير الحرج (برتقالي) - أقل من 5 قطع
        function showCriticalAlert(count) {
            alertContainer.className = 'relative w-full max-w-md rounded-xl shadow-2xl overflow-hidden transform transition-all duration-300 bg-orange-600 alert-pulse shake-alert';
            dangerLevelBar.className = 'h-2 w-full bg-orange-400';
            alertIcon.className = 'fas fa-box-open text-[10rem] text-orange-400';
            
            alertContent.innerHTML = `
                <div class="flex items-start">
                    <i class="fas fa-box-open text-3xl mr-4 mt-1"></i>
                    <div>
                        <h3 class="text-xl font-bold mb-2">Alerte Critique de Stock</h3>
                        <p class="mb-4">${count} pièces ont un stock très faible (moins de 5 unités)!</p>
                        <div class="flex items-center text-sm">
                            <span class="inline-block w-3 h-3 rounded-full bg-orange-300 mr-2"></span>
                            <span>Niveau de danger: Élevé</span>
                        </div>
                    </div>
                </div>
            `;
            
            modal.classList.remove('hidden');
        }
        
        // حالة الطوارئ (أحمر) - قطع منعدمة
        function showEmergencyAlert(count) {
            alertContainer.className = 'relative w-full max-w-md rounded-xl shadow-2xl overflow-hidden transform transition-all duration-300 bg-red-600 alert-pulse shake-alert';
            dangerLevelBar.className = 'h-2 w-full bg-red-400';
            alertIcon.className = 'fas fa-skull-crossbones text-[10rem] text-red-400';
            
            alertContent.innerHTML = `
                <div class="flex items-start">
                    <i class="fas fa-skull-crossbones text-3xl mr-4 mt-1"></i>
                    <div>
                        <h3 class="text-xl font-bold mb-2">URGENCE STOCK!</h3>
                        <p class="mb-4">${count} pièces sont en rupture de stock!</p>
                        <div class="flex items-center text-sm">
                            <span class="inline-block w-3 h-3 rounded-full bg-red-300 mr-2"></span>
                            <span>Niveau de danger: Critique</span>
                        </div>
                    </div>
                </div>
            `;
            
            // تشغيل صوت التنبيه
            playAlertSound();
            modal.classList.remove('hidden');
        }
        
        // تشغيل صوت التنبيه
        function playAlertSound() {
            const audio = new Audio('https://assets.mixkit.co/sfx/preview/mixkit-alarm-digital-clock-beep-989.mp3');
            audio.play().catch(e => console.log('Cannot play sound:', e));
        }
        
        // التحقق من المخزون عند تحميل الصفحة
        if(stockData.pieces_low_stock > 0) {
            showStockAlert();
        }
        
        // يمكنك أيضًا تعيين فحص دوري
        setInterval(function() {
            // هنا يمكنك إضافة استعلام AJAX للتحقق من المخزون بشكل دوري
            // ثم استدعاء showStockAlert() إذا كانت هناك تغييرات
        }, 300000); // كل 5 دقائق
    });
    // =======================
    document.addEventListener('DOMContentLoaded', function() {
        const notifications = document.querySelectorAll('.notification-card');
        const popupContainer = document.getElementById('notificationPopup');
        const sound = document.getElementById('notificationSound');
        let index = 0;

        // إخفاء جميع النوافذ بالبداية
        notifications.forEach(card => card.style.display = 'none');

        function showNextNotification() {
            if (index >= notifications.length) {
                popupContainer?.remove();
                return;
            }

            const currentCard = notifications[index];
            currentCard.style.display = 'block';
            sound?.play().catch(e => console.log("Le son ne peut pas être joué automatiquement:", e));

            // زر الإغلاق
            currentCard.querySelector('.close-notification')?.addEventListener('click', () => {
                closeNotification(currentCard);
            });

            // زر التأكيد
            currentCard.querySelector('.confirmer-rdv')?.addEventListener('click', function () {
                const rdvId = this.dataset.rdvId;
                fetch(`confirmer_rdv.php?id=${rdvId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            closeNotification(currentCard);
                        }
                    });
            });

            // إغلاق تلقائي بعد 10 ثواني
            // setTimeout(() => closeNotification(currentCard), 10000);
        }

        function closeNotification(card) {
            card.classList.add('opacity-0', 'translate-x-full');
            setTimeout(() => {
                card.remove();
                index++;
                showNextNotification();
            }, 300);
        }

        showNextNotification(); // ابدأ بعرض أول نافذة
    });
    </script>
    <script src="js/script.js"></script>
    <script src="js/dashbord.js"></script>
</body>
</html>