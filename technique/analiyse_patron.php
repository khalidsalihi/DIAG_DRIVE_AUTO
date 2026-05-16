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

    // 1. حساب الأرباح خلال 7 أيام
    $profit_data = [];
    $profit_labels = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $day_name = date('D', strtotime($date));
        $french_days = [
            'Mon' => 'Lun', 
            'Tue' => 'Mar', 
            'Wed' => 'Mer', 
            'Thu' => 'Jeu', 
            'Fri' => 'Ven', 
            'Sat' => 'Sam', 
            'Sun' => 'Dim'
        ];
        $profit_labels[] = $french_days[$day_name] . ' ' . date('d/m', strtotime($date));
        
        $sql = "SELECT SUM(p.montant) as total 
                FROM paiements p
                JOIN facture f ON p.facture_id = f.facture_id 
                WHERE DATE(p.created_at) = '$date' 
                AND f.statut_paiement = 'payé'";
        $result = $conn->query($sql);
        $profit_data[] = (float)($result->fetch_assoc()['total'] ?? 0);
    }

    // 2. إحصائيات الفواتير خلال 7 أيام
    $invoices_stats = [
        'labels' => [],
        'paid' => [],
        'unpaid' => [],
        'partial' => []
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $invoices_stats['labels'][] = date('d/m', strtotime($date));
        
        // الفواتير المدفوعة
        $sql_paid = "SELECT COUNT(*) as count, SUM(total_ttc) as total 
                    FROM facture 
                    WHERE DATE(date_creation) = '$date' 
                    AND statut_paiement = 'payé'";
        $result_paid = $conn->query($sql_paid);
        $row_paid = $result_paid->fetch_assoc();
        $invoices_stats['paid'][] = (float)($row_paid['total'] ?? 0);
        
        // الفواتير غير المدفوعة
        $sql_unpaid = "SELECT COUNT(*) as count, SUM(total_ttc) as total 
                    FROM facture 
                    WHERE DATE(date_creation) = '$date' 
                    AND statut_paiement = 'impayé'";
        $result_unpaid = $conn->query($sql_unpaid);
        $row_unpaid = $result_unpaid->fetch_assoc();
        $invoices_stats['unpaid'][] = (float)($row_unpaid['total'] ?? 0);
        
        // الفواتير المدفوعة جزئيا
        $sql_partial = "SELECT COUNT(*) as count, SUM(total_ttc) as total 
                        FROM facture 
                        WHERE DATE(date_creation) = '$date' 
                        AND statut_paiement = 'partiel'";
        $result_partial = $conn->query($sql_partial);
        $row_partial = $result_partial->fetch_assoc();
        $invoices_stats['partial'][] = (float)($row_partial['total'] ?? 0);
    }

    // 3. إحصائيات الإصلاحات اليومية (للمخططات)
    $repairs_stats = [
        'completed' => [],
        'in_progress' => [],
        'cancelled' => []
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        
        // الإصلاحات المكتملة
        $sql_completed = "SELECT COUNT(*) as count 
                        FROM reparation 
                        WHERE situation = 'terminée' 
                        AND DATE(created_at) = '$date'";
        $result_completed = $conn->query($sql_completed);
        $repairs_stats['completed'][] = (int)($result_completed->fetch_assoc()['count'] ?? 0);
        
        // الإصلاحات قيد التنفيذ
        $sql_progress = "SELECT COUNT(*) as count 
                        FROM voiture 
                        WHERE difo = 'difo' 
                        AND DATE(created_at) = '$date'";
        $result_progress = $conn->query($sql_progress);
        $repairs_stats['in_progress'][] = (int)($result_progress->fetch_assoc()['count'] ?? 0);
        
        // الإصلاحات الملغاة
        $sql_cancelled = "SELECT COUNT(*) as count 
                        FROM reparation_annulee 
                        WHERE DATE(date_annulation) = '$date'";
        $result_cancelled = $conn->query($sql_cancelled);
        $repairs_stats['cancelled'][] = (int)($result_cancelled->fetch_assoc()['count'] ?? 0);
    }

    // 4. إحصائيات الإصلاحات الإجمالية (للإحصائيات التفصيلية)
    $sql_reparations = "SELECT 
                        COUNT(*) as total_reparations,
                        SUM(CASE WHEN situation = 'terminée' THEN 1 ELSE 0 END) as reparations_terminees,
                        SUM(CASE WHEN situation = 'annulée' THEN 1 ELSE 0 END) as reparations_annulees
                    FROM reparation
                    WHERE DATE(created_at) BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()";
    $result_reparations = $conn->query($sql_reparations);
    $reparations_stats = $result_reparations->fetch_assoc();

    // 5. إحصائيات العملاء
    $clients_stats = [
        'new_clients' => [],
        'returning_clients' => [],
        'total_new' => 0,
        'total_returning' => 0
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        
        // العملاء الجدد
        $sql_new = "SELECT COUNT(*) as count 
                    FROM client 
                    WHERE DATE(created_at) = '$date'";
        $result_new = $conn->query($sql_new);
        $count = (int)($result_new->fetch_assoc()['count'] ?? 0);
        $clients_stats['new_clients'][] = $count;
        $clients_stats['total_new'] += $count;
        
        // العملاء العائدين (أكثر من إصلاح)
        $sql_returning = "SELECT COUNT(DISTINCT r.client_id) as count
                        FROM reparation r
                        WHERE r.client_id IN (
                            SELECT client_id 
                            FROM reparation 
                            GROUP BY client_id 
                            HAVING COUNT(*) > 1
                        )
                        AND DATE(r.created_at) = '$date'";
        $result_returning = $conn->query($sql_returning);
        $count = (int)($result_returning->fetch_assoc()['count'] ?? 0);
        $clients_stats['returning_clients'][] = $count;
        $clients_stats['total_returning'] += $count;
    }

   // استعلامات قاعدة البيانات المعدلة
    $query_pieces_low_stock = "SELECT COUNT(*) AS count FROM piece WHERE quantite_stock < 6";
    $query_total_pieces = "SELECT SUM(quantite_stock) AS total FROM piece";
    $query_total_value = "SELECT SUM(prix_vente * quantite_stock) AS valeur_total FROM piece"; // تم التصحيح هنا

    $total_pieces = $conn->query($query_total_pieces)->fetch_assoc()['total'] ?? 0;
    $pieces_low_stock = $conn->query($query_pieces_low_stock)->fetch_assoc()['count'] ?? 0;
    $total_value = $conn->query($query_total_value)->fetch_assoc()['valeur_total'] ?? 0;

    // استعلام لآخر قطعة مضافة
    $query_last_piece = "SELECT * FROM piece ORDER BY created_at DESC LIMIT 1";
    $result = $conn->query($query_last_piece);
    $last_piece = $result ? $result->fetch_assoc() : null;

   
    // 7. إحصائيات المواعيد
    $query_stats = "
        SELECT 
            (SELECT COUNT(*) FROM rendezvous) +
            (SELECT COUNT(*) FROM confirmed_rendezvous) +
            (SELECT COUNT(*) FROM annulation_rendezvous) AS total_rendezvous,
            (SELECT COUNT(*) FROM confirmed_rendezvous) AS rendezvous_confirmees,
            (SELECT COUNT(*) FROM annulation_rendezvous) AS rendezvous_annulees
    ";

    $result_stats = $conn->query($query_stats);
    $rendezvous_stats = $result_stats->fetch_assoc();

    // حساب النسب
    $total = (int) ($rendezvous_stats['total_rendezvous'] ?? 0);
    $confirmed = (int) ($rendezvous_stats['rendezvous_confirmees'] ?? 0);
    $cancelled = (int) ($rendezvous_stats['rendezvous_annulees'] ?? 0);

    $taux_confirmation = $total > 0 ? round(($confirmed / $total) * 100, 1) : 0;
    $taux_annulation = $total > 0 ? round(($cancelled / $total) * 100, 1) : 0;

    // 8. إحصائيات المركبات
    $sql_voitures = "SELECT 
                    COUNT(*) as nouvelles_voitures
                FROM voiture
                WHERE DATE(created_at) BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()";
    $result_voitures = $conn->query($sql_voitures);
    $voitures_stats = $result_voitures->fetch_assoc();

    // إحصائيات المركبات الإضافية
    $query_vehicles_waiting = "SELECT COUNT(*) AS count FROM voiture WHERE difo = 'difo'";
    $result_waiting = $conn->query($query_vehicles_waiting);
    $waiting = $result_waiting->fetch_assoc()['count'];

    // 2. جلب بيانات الإصلاحات لآخر 7 أيام
    $repairs_stats = [
        'completed' => [],
        'in_progress' => [],
        'cancelled' => [],
        'labels' => []
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $repairs_stats['labels'][] = date('d/m', strtotime($date));
        
        // الإصلاحات المكتملة
        $sql_completed = "SELECT COUNT(*) as count 
                        FROM reparation 
                        WHERE situation = 'réparation_terminée' 
                        AND DATE(created_at) = '$date'";
        $result_completed = $conn->query($sql_completed);
        $repairs_stats['completed'][] = (int)($result_completed->fetch_assoc()['count'] ?? 0);
        
        // الإصلاحات قيد التنفيذ
        $sql_progress = "SELECT COUNT(*) as count 
                        FROM voiture 
                        WHERE difo = 'difo' 
                        AND DATE(created_at) = '$date'";
        $result_progress = $conn->query($sql_progress);
        $repairs_stats['in_progress'][] = (int)($result_progress->fetch_assoc()['count'] ?? 0);
        
        // الإصلاحات الملغاة
        $sql_cancelled = "SELECT COUNT(*) as count 
                        FROM reparation_annulee 
                        WHERE situation = 'annulée'
                        AND DATE(date_annulation) = '$date'";
        $result_cancelled = $conn->query($sql_cancelled);
        $repairs_stats['cancelled'][] = (int)($result_cancelled->fetch_assoc()['count'] ?? 0);
    }

    $sql_annulees = "SELECT 
                    COUNT(*) as total_annulees,
                    (SELECT COUNT(*) FROM reparation) as total_reparations
                FROM reparation_annulee
                WHERE DATE(date_annulation) BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()";

    $result = $conn->query($sql_annulees);
    $stats = $result->fetch_assoc();

    // 2. حساب النسبة المئوية
    $pourcentage = 0;
    if ($stats['total_reparations'] > 0) {
        $pourcentage = round(($stats['total_annulees'] / $stats['total_reparations']) * 100, 1);
    }

    // - إجمالي عدد القطع في المخزون (SUM(quantite_stock))
    // - عدد القطع التي كمية المخزون فيها أقل من 5
    // - القيمة الإجمالية للمخزون

    $sql = "SELECT 
        SUM(quantite_stock) as total_pieces,
        SUM(CASE WHEN quantite_stock < 5 THEN 1 ELSE 0 END) as pieces_faible_stock,
        SUM(prix_vente * quantite_stock) as valeur_total
    FROM piece";

    $result = $conn->query($sql);
    $pieces_stats = $result->fetch_assoc();

    // دالة تنسيق العملة
    function formatMontant($montant) {
        return number_format($montant, 2, ',', ' ') . ' DH';
    }
    //=========================== 
    // استعلام إحصائيات قطع الغيار
    $sql_pieces = "SELECT 
        SUM(quantite_stock) as total_pieces,
        SUM(CASE WHEN quantite_stock <= 0 THEN quantite_stock ELSE 0 END) as pieces_epuisees,
        SUM(CASE WHEN quantite_stock BETWEEN 1 AND 5 THEN quantite_stock ELSE 0 END) as pieces_faible_stock,
        SUM(CASE WHEN quantite_stock > 5 THEN quantite_stock ELSE 0 END) as pieces_suffisant,
        SUM(prix_vente * quantite_stock) as valeur_total,
        SUM(CASE WHEN quantite_stock <= 0 THEN 1 ELSE 0 END) as count_epuisees,
        SUM(CASE WHEN quantite_stock BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as count_faible_stock,
        SUM(CASE WHEN quantite_stock > 5 THEN 1 ELSE 0 END) as count_suffisant
    FROM piece";

    $result_pieces = $conn->query($sql_pieces);
    $pieces_stats = $result_pieces->fetch_assoc();

    // 2. بيانات الأرباح الأسبوعية (حسب المبالغ المدفوعة فقط)
    $profit_data = [];
    $profit_labels = [];

    // أسماء الأيام بالفرنسية
    $french_days = [
        'Mon' => 'Lun', 'Tue' => 'Mar', 'Wed' => 'Mer',
        'Thu' => 'Jeu', 'Fri' => 'Ven', 'Sat' => 'Sam', 'Sun' => 'Dim'
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $day_name = date('D', strtotime($date));
        $profit_labels[] = $french_days[$day_name] . ' ' . date('d/m', strtotime($date));

        // استعلام لحساب أرباح قطع الغيار لهذا اليوم
        $sql = "SELECT SUM((fd.prix_unitaire - p.prix_achat) * fd.quantite) as benefice
                FROM facture_details fd
                JOIN piece p ON fd.item_id = p.piece_id
                JOIN facture f ON fd.facture_id = f.facture_id
                WHERE fd.item_type = 'piece'
                AND DATE(f.date_creation) = '$date'
                AND f.statut_paiement = 'payé'";
        
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();
        $profit_data[] = (float)($row['benefice'] ?? 0);
    }
    // ===========
    $week_labels = [];
    $rdv_total = [];
    $rdv_confirmed = [];
    $rdv_cancelled = [];
    $paiements = [];

    $french_days = [
        'Mon' => 'Lun', 'Tue' => 'Mar', 'Wed' => 'Mer',
        'Thu' => 'Jeu', 'Fri' => 'Ven', 'Sat' => 'Sam', 'Sun' => 'Dim'
    ];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $label = $french_days[date('D', strtotime($date))] . ' ' . date('d/m', strtotime($date));
        $week_labels[] = $label;

        try {
            // Total RDV
            $q1 = $conn->query("SELECT COUNT(*) as c FROM rendezvous WHERE DATE(created_at) = '$date'");
            $rdv_total[] = $q1 ? (int)($q1->fetch_assoc()['c'] ?? 0) : 0;
            
            // Confirmed RDV
            $q2 = $conn->query("SELECT COUNT(*) as c FROM confirmed_rendezvous WHERE DATE(created_at) = '$date'");
            $rdv_confirmed[] = $q2 ? (int)($q2->fetch_assoc()['c'] ?? 0) : 0;
            
            // Cancelled RDV
            $q3 = $conn->query("SELECT COUNT(*) as c FROM annulation_rendezvous WHERE DATE(created_at) = '$date'");
            $rdv_cancelled[] = $q3 ? (int)($q3->fetch_assoc()['c'] ?? 0) : 0;
            
            // Paiements
            $q4 = $conn->query("SELECT SUM(montant) as total FROM paiements WHERE DATE(created_at) = '$date'");
            $result = $q4 ? $q4->fetch_assoc() : ['total' => 0];
            $paiements[] = (float)$result['total'];
            
        } catch (Exception $e) {
            // تعيين قيم افتراضية في حالة الخطأ
            $rdv_total[] = 0;
            $rdv_confirmed[] = 0;
            $rdv_cancelled[] = 0;
            $paiements[] = 0;
            error_log("Error in stats query: " . $e->getMessage());
        }
    }

    // تحقق من وجود بيانات
    if(empty($rdv_total)) {
        $rdv_total = array_fill(0, 7, 0);
        $rdv_confirmed = array_fill(0, 7, 0);
        $rdv_cancelled = array_fill(0, 7, 0);
        $paiements = array_fill(0, 7, 0);
    }
    // =================
    // Initialisation des variables
    $days_labels = [];
    $profits_data = [];
    $pieces_data = [];
    $total_profit = 0;
    $total_pieces_sold = 0;
    $pending_profit = 0;

    // Noms des jours en français
    $french_days = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    // Récupération des données pour les 7 derniers jours
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $day_name = $french_days[date('N', strtotime($date)) - 1];
        $days_labels[] = $day_name . ' ' . date('d/m', strtotime($date));
        
        // Requête pour les bénéfices payés
        $sql_paid = "SELECT SUM((fd.prix_unitaire - p.prix_achat) * fd.quantite) as profit, 
                            SUM(fd.quantite) as quantity
                    FROM facture_details fd
                    JOIN piece p ON fd.item_id = p.piece_id
                    JOIN facture f ON fd.facture_id = f.facture_id
                    WHERE fd.item_type = 'piece'
                    AND DATE(f.date_creation) = '$date'
                    AND f.statut_paiement = 'payé'";
        
        $result = $conn->query($sql_paid);
        $row = $result->fetch_assoc();
        
        $daily_profit = (float)($row['profit'] ?? 0);
        $daily_quantity = (int)($row['quantity'] ?? 0);
        
        $profits_data[] = $daily_profit;
        $pieces_data[] = $daily_quantity;
        $total_profit += $daily_profit;
        $total_pieces_sold += $daily_quantity;
        
        // Requête pour les bénéfices en attente
        $sql_pending = "SELECT SUM((fd.prix_unitaire - p.prix_achat) * fd.quantite) as profit
                        FROM facture_details fd
                        JOIN piece p ON fd.item_id = p.piece_id
                        JOIN facture f ON fd.facture_id = f.facture_id
                        WHERE fd.item_type = 'piece'
                        AND DATE(f.date_creation) = '$date'
                        AND f.statut_paiement != 'payé'";
        
        $result = $conn->query($sql_pending);
        $row = $result->fetch_assoc();
        $pending_profit += (float)($row['profit'] ?? 0);
    }
    // =========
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
    <meta name="theme-color" content="hsla(251, 25.60%, 16.90%, 0.20)">
    <link rel="stylesheet" href="css/style_dashbord_patron.css">
    <!-- <link rel="stylesheet" href="css/dashbord.css"> -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="js/dashbord.js"></script>
     <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- style css -->
     <style>
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        .active-period {
            background-color: #ef4444 !important;
            color: white !important;
        }
        .dropdown:hover .dropdown-menu {
            display: block;
        }
        .shake-animation {
        animation: shake 0.5s ease-in-out infinite alternate;
        }
        .animate-ping-slow {
            animation: ping 2s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        @keyframes shake {
            0% { transform: translateX(0); }
            25% { transform: translateX(-2px); }
            75% { transform: translateX(2px); }
            100% { transform: translateX(0); }
        }
        @keyframes ping {
            75%, 100% { transform: scale(1.05); opacity: 0; }
        }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
             box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
         box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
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
                        <a href="Gestion_client.php" class="sidebar-item flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
                        <a href="analiyse_patron.php" class="sidebar-item active flex items-center px-4 py-3 text-sm font-medium rounded-r-lg">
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
                <p>© 2025 AutoExpert</p>
                <p class="mt-1">v0.1.0</p>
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
                    <h1 class="text-xl font-bold text-gray-800">Tableau de Analyse</h1>
                    <div class="flex items-center text-sm text-gray-500 mt-1">
                        <span>Accueil</span>
                        <i class="fas fa-chevron-right mx-2 text-xs"></i>
                        <span class="text-red-500 font-medium">Vue d'ensemble</span>
                    </div>
                </div>
                
                <!-- Right Side -->
                <div class="flex items-center space-x-4">
                   <!-- Notifications -->
                    <div class="relative">
                        <div class="notifications dropdown relative">
                            <i class="fas fa-bell text-gray-600 hover:text-red-600 text-xl cursor-pointer transition-colors duration-200"></i>
                            
                            <!-- عدد الإشعارات -->
                            <?php if ($recent_count > 0): ?>
                                <span class="notification-count absolute -top-2 -right-2 bg-red-600 text-white text-xs font-bold rounded-full h-5 w-5 flex items-center justify-center animate-pulse">
                                    <?= $recent_count ?>
                                </span>
                            <?php endif; ?>
                            
                            <!-- القائمة المنسدلة -->
                            <div class="dropdown-content absolute right-0 mt-2 w-72 bg-white rounded-md shadow-lg overflow-hidden z-50 border border-gray-200 transform origin-top-right scale-0 opacity-0 transition-all duration-200 ease-out">
                                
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
            <!-- parter de anlyes -->
            <main class="flex-1 overflow-y-auto p-6">
                <div class="analiyse">
                     <div class="bg-white p-4 rounded-lg shadow mb-6">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-gray-800">Période</h3>
                        <div class="flex space-x-2">
                            <a href="analiyse_patron.php" class="period-btn px-4 py-2 rounded-lg bg-gray-100 hover:bg-red-600 hover:text-white active-period" data-period="week">Cette semaine</a>
                            <a href="analiyse_patron_mois.php" class="period-btn px-4 py-2 rounded-lg bg-gray-100 hover:bg-red-600 hover:text-white" data-period="month">Ce mois</a>
                            <a href="analiyse_patron_6mois.php" class="period-btn px-4 py-2 rounded-lg bg-gray-100 hover:bg-red-600 hover:text-white" data-period="6months">6 mois</a>
                            <a href="analiyse_patron_anne.php" class="period-btn px-4 py-2 rounded-lg bg-gray-100 hover:bg-red-600 hover:text-white" data-period="year">Cette année</a>
                        </div>
                    </div>
                </div>

                <!-- عرض البطاقات الإحصائية -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <!-- Bénéfices totaux -->
                    <div class="stat-card bg-white p-6 rounded-lg shadow transition duration-300 hover:shadow-lg">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-gray-500 text-sm">Bénéfices (7 jours)</p>
                                <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= array_sum($invoices_stats['paid']) ?> DH</h3>
                            </div>
                            <div class="bg-green-100 p-3 rounded-lg">
                                <i class="fas fa-coins text-green-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Factures impayées -->
                    <div class="stat-card bg-white p-6 rounded-lg shadow transition duration-300 hover:shadow-lg">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-gray-500 text-sm">Factures impayées (7 jours)</p>
                                <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= formatMontant(array_sum($invoices_stats['unpaid'])) ?></h3>
                                <p class="text-gray-500 text-sm mt-2">
                                    <?= array_sum($invoices_stats['partial']) ?> DH factures partielles
                                </p>
                            </div>
                            <div class="bg-red-100 p-3 rounded-lg">
                                <i class="fas fa-file-invoice-dollar text-red-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                    <!-- HTML لبطاقة الإحصائيات -->
                    <div class="stat-card bg-white p-6 rounded-lg shadow transition duration-300 hover:shadow-lg">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-gray-500 text-sm">Réparations (7 jours)</p>
                                <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= array_sum($repairs_stats['completed']) ?></h3>
                                <p class="text-gray-500 text-sm mt-2">
                                    <?= array_sum($repairs_stats['in_progress']) ?> en cours
                                </p>
                            </div>
                            <div class="bg-blue-100 p-3 rounded-lg">
                                <i class="fas fa-car text-blue-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                   <!-- بطاقة العملاء الأوفياء -->
                    <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-md transition duration-300">
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-purple-100 p-2 rounded-lg mr-3">
                                         <i class="fas fa-user-check text-purple-600 text-lg"></i>
                                    </div>
                                    <h4 class="font-medium text-gray-800">Clients fidèles</h4>
                                </div>
                                <span class="text-xs bg-gray-100 text-gray-800 px-2 py-1 rounded-full">7 jours</span>
                            </div>
                            <p class="text-2xl font-bold text-gray-800 mb-2"><?= $clients_stats['total_new'] ?? 0 ?></p>
                            <div class="flex justify-between items-center text-sm">
                                <span class="text-gray-500">Nouveaux</span>
                                <span class="text-blue-600">
                                    <i class="fas fa-star mr-1"></i>
                                    <?= $clients_stats['total_returning'] ?? 0 ?> fidèles
                                </span>
                            </div>
                    </div>
                </div>

                <!-- المخططات الإحصائية -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- مخطط الأرباح -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Évolution des bénéfices</h3>
                            <div class="text-sm text-gray-500">7 derniers jours</div>
                        </div>
                        <canvas id="profitChart" height="250"></canvas>
                    </div>

                    <!-- مخطط الفواتير -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Statut des factures</h3>
                            <div class="text-sm text-gray-500">7 derniers jours</div>
                        </div>
                        <canvas id="invoicesChart" height="250"></canvas>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- مخطط الإصلاحات -->
                    <div class="bg-white p-6 rounded-lg shadow mt-4">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Statistiques des réparations</h3>
                        <canvas id="repairsChart" height="250"></canvas>
                    </div>
                    <!-- مخطط العملاء -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Nouveaux vs clients fidèles</h3>
                            <div class="text-sm text-gray-500">7 derniers jours</div>
                        </div>
                        <canvas id="clientsChart" height="250"></canvas>
                    </div>
                </div>

                <!-- بطاقة الإحصائيات التفصيلية -->              
                <div class="bg-white p-6 rounded-lg shadow mb-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-800">Statistiques détaillées (7 jours)</h3>
                        <button class="text-red-600 hover:text-red-800 text-sm font-medium">Voir tout</button>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-md transition duration-300 relative">
                            <!-- تنبيه واضح وملفت عند نقص المخزون -->
                            <?php if($pieces_low_stock > 0): ?>
                                <div class="absolute -top-3 -right-3 bg-red-600 text-white text-xs font-bold px-3 py-1 rounded-full flex items-center animate-pulse">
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
                                <span class="text-xs <?= $pieces_low_stock > 0 ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-800' ?> px-2 py-1 rounded-full">Quantité</span>
                            </div>
                            
                            <!-- عرض كمية المخزون مع تأثيرات تحذيرية -->
                            <div class="flex items-end justify-between mb-2">
                                <p class="text-3xl font-bold <?= $pieces_low_stock > 0 ? 'text-red-600 shake-animation' : 'text-gray-800' ?>">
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
                            
                            <!-- تفاصيل إضافية -->
                            <div class="flex justify-between items-center text-sm border-t border-gray-100 pt-3 mt-2">
                                <span class="<?= $pieces_low_stock > 0 ? 'text-red-700' : 'text-gray-500' ?>">
                                    <i class="fas fa-tag mr-1"></i>
                                    <?= number_format($total_value, 2) ?> DH
                                </span>
                                <span class="<?= $pieces_low_stock > 0 ? 'text-red-700 font-bold' : 'text-gray-500' ?>">
                                    <i class="fas fa-<?= $pieces_low_stock > 0 ? 'exclamation-triangle' : 'check-circle' ?> mr-1"></i>
                                    <?= $pieces_low_stock > 0 ? 'Réapprovisionnement urgent' : 'Stock sécurisé' ?>
                                </span>
                            </div>
                        </div>

                       <!-- بطاقة الفواتير الموحدة -->
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <!-- شريط لوني علوي -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-amber-600"></div>
                            
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-red-100 to-amber-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-file-invoice text-red-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Total des Factures</h4>
                                        <p class="text-xs text-gray-500">7 derniers jours</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-amber-100 text-amber-800 px-2 py-1 rounded-full shadow-sm">Total</span>
                            </div>
                            
                            <?php 
                            $total_factures = array_sum($invoices_stats['paid']) + 
                                            array_sum($invoices_stats['unpaid']) + 
                                            array_sum($invoices_stats['partial']);
                            ?>
                            
                            <div class="text-center my-6">
                                <p class="text-2xl font-extrabold text-red-600 mb-2"><?= number_format($total_factures, 2) ?> DH</p>
                                <p class="text-sm text-gray-500">Montant total des factures</p>
                            </div>
                            
                            <!-- مؤشر النسبة المئوية (اختياري) -->
                            <div class="mt-4">
                                <div class="flex justify-center text-xs text-gray-500 mb-1">
                                    <span>Période: <?= date('d/m/Y', strtotime('-7 days')) ?> - <?= date('d/m/Y') ?></span>
                                </div>
                            </div>
                            
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-4">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-day mr-1 text-red-500"></i>
                                    <?= date('d M Y') ?>
                                </span>
                                <span class="text-gray-600">
                                    <i class="fas fa-file-alt mr-1"></i>
                                    Total général
                                </span>
                            </div>
                        </div>

                        <!-- بطاقة السيارات الجديدة الموحدة -->
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <!-- شريط لوني علوي -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-orange-600"></div>
                            
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-red-100 to-orange-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-car text-red-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Véhicules</h4>
                                        <p class="text-xs text-gray-500">Nouveaux enregistrements</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded-full shadow-sm">Nouveaux</span>
                            </div>
                            
                            <div class="flex items-center justify-around my-4">
                                <div class="text-center">
                                    <p class="text-4xl font-extrabold text-red-600"><?= $voitures_stats['nouvelles_voitures'] ?? 0 ?></p>
                                    <p class="text-xs text-gray-500 mt-1">Enregistrés</p>
                                </div>
                                <div class="h-12 w-px bg-gray-200 mx-2"></div>
                                <div class="text-center">
                                    <p class="text-3xl font-bold text-orange-400"><?= $waiting ?? 0 ?></p>
                                    <p class="text-xs text-gray-500 mt-1">En attente</p>
                                </div>
                            </div>
                            
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-2">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-alt mr-1 text-red-500"></i>
                                    <?= date('d/m/Y') ?>
                                </span>
                                <span class="text-gray-600">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Dernier véhicule
                                </span>
                            </div>
                        </div>

                        <!-- بطاقة الإصلاحات الملغاة الموحدة -->
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <!-- شريط لوني علوي -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-pink-600"></div>
                            
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-red-100 to-pink-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-times-circle text-red-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Réparations annulées</h4>
                                        <p class="text-xs text-gray-500">Statistiques des annulations</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded-full shadow-sm"><?= $pourcentage ?>%</span>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4 my-4">
                                <div class="text-center">
                                    <p class="text-4xl font-extrabold text-red-600"><?= $stats['total_annulees'] ?? 0 ?></p>
                                    <p class="text-xs text-gray-500 mt-1">Annulées</p>
                                </div>
                                <div class="text-center">
                                    <p class="text-3xl font-bold text-pink-400"><?= $stats['total_reparations'] ?? 0 ?></p>
                                    <p class="text-xs text-gray-500 mt-1">Total réparations</p>
                                </div>
                            </div>
                            
                            <div class="mt-2">
                                <div class="flex justify-between text-xs text-gray-500 mb-1">
                                    <span>Taux d'annulation</span>
                                    <span><?= $pourcentage ?>%</span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-gradient-to-r from-red-400 to-pink-500" style="width: <?= min($pourcentage, 100) ?>%"></div>
                                </div>
                            </div>
                            
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-3">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-alt mr-1 text-red-500"></i>
                                    <?= date('M Y') ?>
                                </span>
                                <span class="text-gray-600">
                                    <i class="fas fa-chart-line mr-1"></i>
                                    Analyse mensuelle
                                </span>
                            </div>
                        </div>

                        <style>
                            .stat-card {
                                transition: all 0.3s ease;
                                position: relative;
                            }
                            .stat-card:hover {
                                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
                            }
                        </style>

                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <!-- شريط لوني علوي -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-indigo-600"></div>
                            
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-purple-100 to-indigo-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-file-invoice text-purple-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Bons de Facturation</h4>
                                        <p class="text-xs text-gray-500">Nombre de factures émises</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-indigo-100 text-indigo-800 px-2 py-1 rounded-full shadow-sm">7 jours</span>
                            </div>
                            
                            <?php
                            // استعلام قاعدة البيانات للحصول على عدد قسائم الفواتير خلال الأسبوع
                            $query_weekly_bons = "SELECT COUNT(*) as total_bons 
                                                FROM paiements 
                                                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                            
                            $query_total_bons = "SELECT COUNT(*) as total_bons FROM paiements";
                            
                            $query_last_bon = "SELECT * FROM paiements ORDER BY created_at DESC LIMIT 1";
                            
                            $weekly_bons = $conn->query($query_weekly_bons)->fetch_assoc()['total_bons'] ?? 0;
                            $total_bons = $conn->query($query_total_bons)->fetch_assoc()['total_bons'] ?? 0;
                            $last_bon = $conn->query($query_last_bon)->fetch_assoc();
                            ?>
                            
                            <div class="flex items-center justify-around my-6">
                                <!-- عدد الفواتير الأسبوعية -->
                                <div class="text-center">
                                    <p class="text-4xl font-extrabold text-purple-600 mb-1"><?= $weekly_bons ?></p>
                                    <p class="text-sm text-gray-600">Cette semaine</p>
                                </div>
                                
                                <!-- الفاصل -->
                                <div class="h-16 w-px bg-gray-200 mx-4"></div>
                                
                                <!-- المجموع الكلي -->
                                <div class="text-center">
                                    <p class="text-3xl font-bold text-indigo-400 mb-1"><?= $total_bons ?></p>
                                    <p class="text-sm text-gray-600">Total</p>
                                </div>
                            </div>
                            
                            <!-- مؤشر النسبة المئوية -->
                            <div class="mt-2">
                                <div class="flex justify-between text-xs text-gray-500 mb-1">
                                    <span>Pourcentage hebdomadaire</span>
                                    <span><?= $total_bons > 0 ? round(($weekly_bons/$total_bons)*100, 1) : 0 ?>%</span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-gradient-to-r from-purple-400 to-indigo-500" 
                                        style="width: <?= $total_bons > 0 ? ($weekly_bons/$total_bons)*100 : 0 ?>%"></div>
                                </div>
                            </div>
                            
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-3">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-day mr-1 text-indigo-500"></i>
                                    <?= date('d/m/Y', strtotime('-7 days')) ?> - <?= date('d/m/Y') ?>
                                </span>
                                <span class="bg-indigo-50 text-indigo-700 px-2 py-1 rounded-full">
                                    <i class="fas fa-history mr-1"></i>
                                    Dernier: <?= $last_bon ? '#' . $last_bon['paiement_id'] : 'N/A' ?>
                                </span>
                            </div>
                        </div>

                        <!-- بطاقة تأكيد الحجوزات -->
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-green-500 to-teal-600"></div>
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-green-100 to-teal-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-calendar-check text-green-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Réservations</h4>
                                        <p class="text-xs text-gray-500">Confirmées</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded-full shadow-sm">7 jours</span>
                            </div>
                            <div class="text-center my-4">
                                <p class="text-4xl font-extrabold text-green-600"><?= $confirmed ?></p>
                                <p class="text-xs text-gray-500 mt-1">Nombre confirmé</p>
                            </div>
                            <div class="mt-2">
                                <div class="flex justify-between text-xs text-gray-500 mb-1">
                                    <span>Taux de confirmation</span>
                                    <span><?= $taux_confirmation ?>%</span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-gradient-to-r from-green-400 to-teal-500" style="width: <?= $taux_confirmation ?>%"></div>
                                </div>
                            </div>
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-3">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-day mr-1 text-green-500"></i>
                                    <?= date('d/m/Y') ?>
                                </span>
                                <span class="bg-green-50 text-green-700 px-2 py-1 rounded-full">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    Confirmées
                                </span>
                            </div>
                        </div>

                        <!-- بطاقة الإلغاء -->
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-pink-600"></div>
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-red-100 to-pink-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-calendar-times text-red-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Annulations</h4>
                                        <p class="text-xs text-gray-500">Réservations</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded-full shadow-sm">7 jours</span>
                            </div>
                            <div class="text-center my-4">
                                <p class="text-4xl font-extrabold text-red-600"><?= $cancelled ?></p>
                                <p class="text-xs text-gray-500 mt-1">Nombre annulé</p>
                            </div>
                            <div class="mt-2">
                                <div class="flex justify-between text-xs text-gray-500 mb-1">
                                    <span>Taux d'annulation</span>
                                    <span><?= $taux_annulation ?>%</span>
                                </div>
                                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-gradient-to-r from-red-400 to-pink-500" style="width: <?= $taux_annulation ?>%"></div>
                                </div>
                            </div>
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-3">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-day mr-1 text-red-500"></i>
                                    <?= date('d/m/Y') ?>
                                </span>
                                <span class="bg-red-50 text-red-700 px-2 py-1 rounded-full">
                                    <i class="fas fa-times-circle mr-1"></i>
                                    Annulées
                                </span>
                            </div>
                        </div>
                        <div class="stat-card bg-white border border-gray-200 rounded-lg p-4 hover:shadow-lg transition duration-300 transform hover:-translate-y-1 relative overflow-hidden">
                            <!-- شريط لوني علوي -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-cyan-600"></div>
                            
                            <div class="flex items-center justify-between mb-3">
                                <div class="flex items-center">
                                    <div class="bg-gradient-to-br from-blue-100 to-cyan-100 p-3 rounded-lg mr-3 shadow-inner">
                                        <i class="fas fa-user-plus text-blue-600 text-xl"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Clients</h4>
                                        <p class="text-xs text-gray-500">Nouveaux</p>
                                    </div>
                                </div>
                                <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full shadow-sm">7 jours</span>
                            </div>
                            
                            <?php
                            // استعلام SQL للحصول على عدد العملاء المسجلين خلال 7 أيام
                            $sql_new_clients = "SELECT COUNT(*) as new_clients 
                                                FROM client 
                                                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                            $result_new = $conn->query($sql_new_clients);
                            $new_clients = $result_new ? $result_new->fetch_assoc()['new_clients'] : 0;
                            ?>
                            
                            <div class="text-center my-6">
                                <p class="text-4xl font-extrabold text-blue-600"><?= htmlspecialchars($new_clients) ?></p>
                                <p class="text-xs text-gray-500 mt-1">Nouveaux clients</p>
                            </div>
                            
                            <div class="flex justify-between items-center text-xs border-t border-gray-100 pt-3 mt-4">
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-week mr-1 text-blue-500"></i>
                                    <?= date('d/m/Y', strtotime('-7 days')) ?> - <?= date('d/m/Y') ?>
                                </span>
                                <span class="bg-blue-50 text-blue-700 px-2 py-1 rounded-full">
                                    <i class="fas fa-users mr-1"></i>
                                    Total
                                </span>
                            </div>
                        </div>
                </div>
                 <!-- Charts Row 1 -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- مخطط قطع الغيار في المخزون -->
                <div class="bg-white p-6 rounded-lg shadow">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-800">Statut des pièces en stock</h3>
                        <button class="text-red-600 hover:text-red-800 text-sm font-medium">Voir détails</button>
                    </div>
                    <div class="flex">
                        <div class="w-2/3">
                            <canvas id="piecesChart" height="250"></canvas>
                        </div>
                        <div class="w-1/3 pl-4 flex flex-col justify-center">
                            <div class="mb-4 p-3 bg-green-50 rounded-lg">
                                <div class="text-sm text-gray-600">Pièces suffisantes (>5)</div>
                                <div class="text-lg font-bold"><?= $pieces_stats['count_suffisant'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600"><?= number_format($pieces_stats['pieces_suffisant'] ?? 0, 0, ',', ' ') ?> unités</div>
                            </div>
                            <div class="mb-4 p-3 bg-yellow-50 rounded-lg">
                                <div class="text-sm text-gray-600">Stock faible (1-5)</div>
                                <div class="text-lg font-bold"><?= $pieces_stats['count_faible_stock'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600"><?= number_format($pieces_stats['pieces_faible_stock'] ?? 0, 0, ',', ' ') ?> unités</div>
                            </div>
                            <div class="p-3 bg-red-50 rounded-lg">
                                <div class="text-sm text-gray-600">Stock épuisé (0)</div>
                                <div class="text-lg font-bold"><?= $pieces_stats['count_epuisees'] ?? 0 ?></div>
                                <div class="text-sm text-gray-600"><?= number_format($pieces_stats['pieces_epuisees'] ?? 0, 0, ',', ' ') ?> unités</div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 p-3 bg-blue-50 rounded-lg text-center">
                        <span class="text-sm text-gray-600">Valeur totale du stock: </span>
                        <strong class="text-lg"><?= number_format($pieces_stats['valeur_total'] ?? 0, 2, ',', ' ') ?> DH</strong>
                    </div>
                </div>

                    <!-- مخطط الأرباح الأسبوعية -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Bénéfices des pièces (7 jours)</h3>
                            <button class="text-red-600 hover:text-red-800 text-sm font-medium">Voir détails</button>
                        </div>
                        <canvas id="profitsChart" height="250"></canvas>
                    </div>
                </div>
                <!-- ============== -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- مخطط الحجوزات -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Statistiques des rendez-vous (7 derniers jours)</h3>
                        <canvas id="rdvChart" height="250"></canvas>
                    </div>

                    <!-- مخطط المدفوعات -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Montant des paiements (7 derniers jours)</h3>
                        <canvas id="paiementChart" height="250"></canvas>
                    </div>
                </div>
                <!-- Recent Activity -->
                 <!-- ============ -->
                  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- عرض النشاطات الحديثة -->
                    <div class="bg-white p-6 rounded-lg shadow">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Activité récente</h3>
                            <button class="text-red-600 hover:text-red-800 text-sm font-medium">Voir tout</button>
                        </div>
                        
                        <div class="space-y-4">
                            <?php foreach ($recent_activities as $activity): ?>
                            <div class="flex items-start">
                                <div class="bg-<?= $activity['color'] ?>-100 p-2 rounded-lg mr-3">
                                    <i class="fas fa-<?= $activity['icon'] ?> text-<?= $activity['color'] ?>-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800"><?= $activity['title'] ?></p>
                                    <p class="text-sm text-gray-500"><?= $activity['details'] ?></p>
                                    <?php if (isset($activity['client'])): ?>
                                    <p class="text-sm text-gray-500">Client: <?= $activity['client'] ?></p>
                                    <?php endif; ?>
                                    <p class="text-xs text-gray-400 mt-1"><?= time_ago($activity['time']) ?></p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- مخطط المدفوعات -->
                    <div class="bg-white rounded-lg shadow-lg overflow-hidden border border-gray-100">
                        <!-- En-tête avec bouton de détails -->
                        <div class="flex justify-between items-center p-6 border-b border-gray-100">
                            <h3 class="text-xl font-bold text-gray-800">Statistiques des Pièces Détachées</h3>
                            <button class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center">
                                Voir détails <i class="fas fa-chevron-right ml-1 text-xs"></i>
                            </button>
                        </div>
                        
                        <!-- Corps de la carte -->
                        <div class="p-6">
                            <!-- Graphique des bénéfices -->
                            <div class="mb-8">
                                <h4 class="text-md font-semibold text-gray-700 mb-3">Bénéfices Hebdomadaires (DH)</h4>
                                <canvas id="profitsChartss" height="200"></canvas>
                            </div>
                            
                            <!-- Statistiques clés -->
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <!-- Bénéfices totaux -->
                                <div class="bg-blue-50 p-4 rounded-lg border border-blue-100">
                                    <div class="flex items-center">
                                        <div class="bg-blue-100 p-2 rounded-full mr-3">
                                            <i class="fas fa-coins text-blue-600"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm text-gray-500">Bénéfices Totaux</p>
                                            <p class="text-xl font-bold text-gray-800"><?= number_format($total_profit, 2) ?> DH</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Pièces vendues -->
                                <div class="bg-green-50 p-4 rounded-lg border border-green-100">
                                    <div class="flex items-center">
                                        <div class="bg-green-100 p-2 rounded-full mr-3">
                                            <i class="fas fa-cubes text-green-600"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm text-gray-500">Pièces Vendues</p>
                                            <p class="text-xl font-bold text-gray-800"><?= $total_pieces_sold ?></p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- En attente de paiement -->
                                <div class="bg-orange-50 p-4 rounded-lg border border-orange-100">
                                    <div class="flex items-center">
                                        <div class="bg-orange-100 p-2 rounded-full mr-3">
                                            <i class="fas fa-clock text-orange-600"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm text-gray-500">En Attente</p>
                                            <p class="text-xl font-bold text-gray-800"><?= number_format($pending_profit, 2) ?> DH</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Pied de carte -->
                        <div class="bg-gray-50 px-6 py-3 border-t border-gray-100">
                            <div class="flex justify-between items-center text-sm text-gray-500">
                                <span><i class="far fa-calendar-alt mr-1"></i> Semaine du <?= date('d/m/Y', strtotime('-6 days')) ?> au <?= date('d/m/Y') ?></span>
                                <span class="text-blue-600"><i class="fas fa-sync-alt mr-1"></i> Mis à jour à <?= date('H:i') ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                  <!-- ============= -->
                </div>
            </main>
            
        </div>
    </div>

    <!-- javaScript -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        // ==========
         // Period selector
        document.querySelectorAll('.period-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.period-btn').forEach(b => b.classList.remove('active-period'));
                this.classList.add('active-period');
                
                // Here you would typically fetch data for the selected period
                const period = this.dataset.period;
                console.log('Selected period:', period);
                updateCharts(period);
            });
        });
       // 1. مخطط الأرباح (خطي)
        new Chart(document.getElementById('profitChart'), {
            type: 'line',
            data: {
                labels: <?= json_encode($profit_labels) ?>,
                datasets: [{
                    label: 'Bénéfices (DH)',
                    data: <?= json_encode($profit_data) ?>,
                    borderColor: '#10B981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + context.raw.toLocaleString('fr-FR') + ' DH';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString('fr-FR') + ' DH';
                            }
                        }
                    }
                }
            }
        });

        // 2. مخطط الفواتير (شريطي مكدس)
        new Chart(document.getElementById('invoicesChart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($invoices_stats['labels']) ?>,
                datasets: [
                    {
                        label: 'Payées',
                        data: <?= json_encode($invoices_stats['paid']) ?>,
                        backgroundColor: '#10B981',
                        stack: 'Stack 0'
                    },
                    {
                        label: 'Impayées',
                        data: <?= json_encode($invoices_stats['unpaid']) ?>,
                        backgroundColor: '#EF4444',
                        stack: 'Stack 0'
                    },
                    {
                        label: 'Partielles',
                        data: <?= json_encode($invoices_stats['partial']) ?>,
                        backgroundColor: '#F59E0B',
                        stack: 'Stack 0'
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + context.raw.toLocaleString('fr-FR') + ' DH';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        stacked: true,
                    },
                    y: {
                        stacked: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString('fr-FR') + ' DH';
                            }
                        }
                    }
                }
            }
        });

        // 3. مخطط الإصلاحات (شريطي مجموعة)
        document.addEventListener('DOMContentLoaded', function() {
            new Chart(document.getElementById('repairsChart'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode($repairs_stats['labels']) ?>,
                    datasets: [
                        {
                            label: 'Terminées',
                            data: <?= json_encode($repairs_stats['completed']) ?>,
                            backgroundColor: '#3B82F6', // أزرق
                            borderColor: '#2563EB',
                            borderWidth: 1
                        },
                        {
                            label: 'En cours',
                            data: <?= json_encode($repairs_stats['in_progress']) ?>,
                            backgroundColor: '#F59E0B', // برتقالي
                            borderColor: '#D97706',
                            borderWidth: 1
                        },
                        {
                            label: 'Annulées',
                            data: <?= json_encode($repairs_stats['cancelled']) ?>,
                            backgroundColor: '#EF4444', // أحمر
                            borderColor: '#DC2626',
                            borderWidth: 1
                        }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                font: {
                                    size: 14
                                }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': ' + context.raw;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        });

        // 4. مخطط العملاء (خط مزدوج)
        new Chart(document.getElementById('clientsChart'), {
            type: 'line',
            data: {
                labels: <?= json_encode($invoices_stats['labels']) ?>,
                datasets: [
                    {
                        label: 'Nouveaux clients',
                        data: <?= json_encode($clients_stats['new_clients']) ?>,
                        borderColor: '#8B5CF6',
                        backgroundColor: 'rgba(139, 92, 246, 0.1)',
                        borderWidth: 2,
                        tension: 0.3,
                        fill: true
                    },
                    {
                        label: 'Clients fidèles',
                        data: <?= json_encode($clients_stats['returning_clients']) ?>,
                        borderColor: '#EC4899',
                        backgroundColor: 'rgba(236, 72, 153, 0.1)',
                        borderWidth: 2,
                        tension: 0.3,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
        //=============
        document.addEventListener('DOMContentLoaded', function() {
            const piecesCtx = document.getElementById('piecesChart').getContext('2d');
            const piecesChart = new Chart(piecesCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Stock suffisant (>5)', 'Stock faible (1-5)', 'Stock épuisé (0)'],
                    datasets: [{
                        data: [
                            <?= $pieces_stats['count_suffisant'] ?? 0 ?>,
                            <?= $pieces_stats['count_faible_stock'] ?? 0 ?>,
                            <?= $pieces_stats['count_epuisees'] ?? 0 ?>
                        ],
                        backgroundColor: [
                            '#10B981', // vert
                            '#F59E0B', // orange
                            '#EF4444'  // rouge
                        ],
                        borderWidth: 1,
                        hoverOffset: 10
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                padding: 20,
                                usePointStyle: true,
                                pointStyle: 'circle'
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + context.raw + ' pièces';
                                }
                            }
                        }
                    },
                    animation: {
                        animateScale: true,
                        animateRotate: true
                    }
                }
            });
        });
        document.addEventListener('DOMContentLoaded', function() {
        // 2. مخطط الأرباح الأسبوعية
        const profitsCtx = document.getElementById('profitsChart').getContext('2d');
        const profitsChart = new Chart(profitsCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($profit_labels) ?>,
                datasets: [{
                    label: 'Bénéfices (DH)',
                    data: <?= json_encode($profit_data) ?>,
                    backgroundColor: '#EF4444',
                    borderColor: '#EF4444',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            callback: function(value) {
                                return value + ' DH';
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Bénéfice: ' + context.raw + ' DH';
                            }
                        }
                    }
                }
            }
        });
    });
    // =============
    document.addEventListener('DOMContentLoaded', function() {
        // مخطط الحجوزات
        const rdvCtx = document.getElementById('rdvChart');
        if(rdvCtx) {
            new Chart(rdvCtx, {
                type: 'bar',
                data: {
                    labels: <?= json_encode($week_labels) ?>,
                    datasets: [
                        {
                            label: 'Totaux',
                            data: <?= json_encode($rdv_total) ?>,
                            backgroundColor: '#3B82F6'
                        },
                        {
                            label: 'Confirmés',
                            data: <?= json_encode($rdv_confirmed) ?>,
                            backgroundColor: '#10B981'
                        },
                        {
                            label: 'Annulés',
                            data: <?= json_encode($rdv_cancelled) ?>,
                            backgroundColor: '#EF4444'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        }

        // مخطط المدفوعات
        const paiementCtx = document.getElementById('paiementChart');
        if(paiementCtx) {
            new Chart(paiementCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode($week_labels) ?>,
                    datasets: [{
                        label: 'Paiements (DH)',
                        data: <?= json_encode($paiements) ?>,
                        borderColor: '#F59E0B',
                        backgroundColor: 'rgba(245, 158, 11, 0.1)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value + ' DH';
                                }
                            }
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': ' + context.raw + ' DH';
                                }
                            }
                        }
                    }
                }
            });
        }
    });
    // ================
    document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('profitsChartss').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($days_labels) ?>,
            datasets: [
                {
                    label: 'Bénéfices (DH)',
                    data: <?= json_encode($profits_data) ?>,
                    backgroundColor: '#3B82F6',
                    borderColor: '#2563EB',
                    borderWidth: 1
                },
                {
                    label: 'Pièces Vendues',
                    data: <?= json_encode($pieces_data) ?>,
                    backgroundColor: '#10B981',
                    borderColor: '#059669',
                    borderWidth: 1,
                    type: 'line',
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Bénéfices (DH)'
                    },
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    }
                },
                y1: {
                    beginAtZero: true,
                    position: 'right',
                    title: {
                        display: true,
                        text: 'Quantité'
                    },
                    grid: {
                        drawOnChartArea: false
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label.includes('Bénéfices')) {
                                return label + ': ' + context.raw.toFixed(2) + ' DH';
                            } else {
                                return label + ': ' + context.raw + ' pièce(s)';
                            }
                        }
                    }
                },
                legend: {
                    position: 'top',
                    align: 'end'
                }
            }
        }
    });
});
    </script>
    <script src="js/noti.js"></script>
    <script src="js/sidebar.js"></script>
    <script src="js/overlay.js"></script>
    <script src="js/user-dropdown.js"></script>
    <script src="js/stat-cards.js"></script>
    <script src="js/period-selector.js"></script>
    <script src="js/charts.js"></script>
    <script src="js/notification.js"></script>
    <script src="js/close-notification.js"></script>
    <script src="js/close-sidebar.js"></script>
    <script src="js/toggle-sidebar.js"></script>
    <script src="js/user-menu-toggle.js"></script>
    <script src="js/dashbord.js"></script>

</body>
</html>