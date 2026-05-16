<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Ln(20);
$pdf->Cell(0, 10, 'Liste des Vehicules annules archives', 0, 1, 'C');
$pdf->Ln(5);
$pdf->SetFont('Arial', '', 12);

// الاستعلام لجلب السيارات مع العملاء
                     $sql = "
                                    SELECT
                                    r.reparation_id,
                                    r.voiture_id,
                                    r.raison_annulation,
                                    r.date_annulation,
                                    v.date_entree_repare,
                                    v.marque,
                                    v.matricule,
                                    v.modele,
                                    v.annee,
                                    v.couleur,
                                    v.type_carburant,
                                    v.kilometrage,
                                    v.situation,
                                    c.client_id,
                                    c.Nome,
                                    c.Prenom,
                                    c.email,
                                    c.Telephone
                                FROM reparation_annule_archive r
                                INNER JOIN client_archive c ON r.client_id = c.client_id
                                INNER JOIN voiture_archive v ON r.voiture_id = v.voiture_id
                                WHERE 1=1
                            ";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$carCount = 0;

while ($veh = mysqli_fetch_assoc($result)) {
    $voiture_id = (int)$veh['voiture_id'];

    // جلب بيانات الفواتير الخاصة بالسيارة
    $stmt_inv = mysqli_prepare($conn, "
        SELECT
            COUNT(*) AS invoices_count,
            SUM(total_ttc) AS total_amount,
            SUM(Paye) AS amount_paid
        FROM facture_archive
        WHERE voiture_id = ?
    ");
    mysqli_stmt_bind_param($stmt_inv, "i", $voiture_id);
    mysqli_stmt_execute($stmt_inv);
    $inv_result = mysqli_stmt_get_result($stmt_inv);
    $inv = mysqli_fetch_assoc($inv_result);
    mysqli_stmt_close($stmt_inv);

    $count_inv = $inv['invoices_count'] ?? 0;
    $sum_ttc = $inv['total_amount'] ?? 0;
    $sum_paid = $inv['amount_paid'] ?? 0;
    $remaining = $sum_ttc - $sum_paid;

    // بيانات العميل
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom :', 0, 0);
    $pdf->Cell(130, 8, $veh['Nome'] . ' ' . $veh['Prenom'], 0, 1);

    $pdf->Cell(50, 8, 'Telephone :', 0, 0);
    $pdf->Cell(130, 8, $veh['Telephone'], 0, 1);

    $pdf->Cell(50, 8, 'Email :', 0, 0);
    $pdf->Cell(130, 8, $veh['email'], 0, 1);

    $pdf->Ln(9);

    // بيانات السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du vehicule :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Marque :', 0, 0);
    $pdf->Cell(130, 8, $veh['marque'], 0, 1);

    $pdf->Cell(50, 8, 'Matricule :', 0, 0);
    $pdf->Cell(130, 8, $veh['matricule'], 0, 1);

    $pdf->Cell(50, 8, 'Modele :', 0, 0);
    $pdf->Cell(130, 8, $veh['modele'], 0, 1);

    $pdf->Cell(50, 8, 'Annee :', 0, 0);
    $pdf->Cell(130, 8, $veh['annee'], 0, 1);

    $pdf->Cell(50, 8, 'Couleur :', 0, 0);
    $pdf->Cell(130, 8, $veh['couleur'], 0, 1);

    $pdf->Cell(50, 8, 'Carburant :', 0, 0);
    $pdf->Cell(130, 8, $veh['type_carburant'], 0, 1);

    $pdf->Cell(50, 8, 'Kilometrage :', 0, 0);
    $pdf->Cell(130, 8, $veh['kilometrage'] . ' km', 0, 1);

    $pdf->Cell(50, 8, 'Date annulee :', 0, 0);
    $pdf->Cell(130, 8, $veh['created_at'], 0, 1);

    // معلومات الفواتير
    $pdf->Ln(9);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Facturation :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nombre de factures :', 0, 0);
    $pdf->Cell(130, 8, $count_inv, 0, 1);

    $pdf->Cell(50, 8, 'Total TTC :', 0, 0);
    $pdf->Cell(130, 8, number_format($sum_ttc, 2) . ' DH', 0, 1);

    $pdf->Cell(50, 8, 'Total Paye :', 0, 0);
    $pdf->Cell(130, 8, number_format($sum_paid, 2) . ' DH', 0, 1);

    $pdf->Cell(50, 8, 'Reste :', 0, 0);
    $pdf->Cell(130, 8, number_format($remaining, 2) . ' DH', 0, 1);

    // $pdf->Ln(5);
    // $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    // $pdf->Ln(10);

    $carCount++;

    // صفحة جديدة بعد كل 2 سيارات
    if ($carCount % 1 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Ln(20);
        $pdf->Cell(0, 10, 'Liste des Vehicules annules archives', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_vehicules_annules_archives.pdf'); // توليد وتحميل PDF
exit;
?>