<?php

    include('Config.php');
    header('Content-Type: application/json');

    // قائمة الأيام بالفرنسية
    $days = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
    $profitLabels = [];
    $profitValues = [];
    $unpaidValues = [];

    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $dayName = $days[date('N', strtotime($date)) - 1];
        $profitLabels[] = $dayName;

        // الأرباح: Payé + paye من partiel
        $stmt = $conn->prepare("SELECT SUM(Paye) AS total FROM facture 
                                WHERE DATE(date_creation) = ? 
                                AND (statut_paiement = 'payé' OR statut_paiement = 'partiel')");
        $stmt->bind_param("s", $date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $profitValues[] = !empty($result['total']) ? round((float)$result['total'], 2) : 0;

        // الفواتير غير المدفوعة
        $stmt2 = $conn->prepare("SELECT 
            SUM(CASE 
                WHEN statut_paiement = 'impayé' THEN total_ttc
                WHEN statut_paiement = 'partiel' THEN montant_restant
                ELSE 0
            END) AS total
            FROM facture 
            WHERE DATE(date_creation) = ?
            AND statut_paiement IN ('partiel', 'impayé')");
        $stmt2->bind_param("s", $date);
        $stmt2->execute();
        $result2 = $stmt2->get_result()->fetch_assoc();
        $unpaidValues[] = !empty($result2['total']) ? round((float)$result2['total'], 2) : 0;
    }

    // المجموع الكلي للديون (احتياطي فقط إذا كنت تحتاجه)
    $startDate = date('Y-m-d', strtotime('-6 days'));
    $endDate = date('Y-m-d');
    $stmtTotal = $conn->prepare("SELECT 
        SUM(CASE WHEN statut_paiement = 'impayé' THEN total_ttc ELSE 0 END) AS total_impaye,
        SUM(CASE WHEN statut_paiement = 'partiel' THEN montant_restant ELSE 0 END) AS total_partiel
        FROM facture 
        WHERE DATE(date_creation) BETWEEN ? AND ?");
    $stmtTotal->bind_param("ss", $startDate, $endDate);
    $stmtTotal->execute();
    $totalRow = $stmtTotal->get_result()->fetch_assoc();

    $totalUnpaidAll = round((float)$totalRow['total_impaye'] + (float)$totalRow['total_partiel'], 2);

    // إخراج البيانات
    echo json_encode([
        'profit' => [
            'labels' => $profitLabels,
            'data' => $profitValues,
            'total' => array_sum($profitValues)
        ],
        'unpaid' => [
            'labels' => $profitLabels,
            'data' => $unpaidValues,
            'total' => $totalUnpaidAll
        ]
    ]);


?>