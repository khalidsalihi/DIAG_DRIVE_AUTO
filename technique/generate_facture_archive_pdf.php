<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات السيارات مع بيانات العميل
                        $sql = "
                                    SELECT 
                                        f.facture_id,
                                        f.numero_facture,
                                        f.total_ht,
                                        f.total_tva,
                                        f.total_ttc,
                                        f.remise_globale,
                                        f.total_apres_remise,
                                        f.Paye,
                                        (f.total_ttc - f.Paye) AS Reste,
                                        f.date_creation,
                                        f.updated_at,
                                        v.voiture_id,
                                        v.marque,
                                        v.matricule,
                                        v.modele,
                                        c.client_id,
                                        c.Nome,
                                        c.Prenom,
                                        c.email,
                                        c.Telephone
                                    FROM facture_archive f
                                    INNER JOIN voiture_archive v ON f.voiture_id = v.voiture_id
                                    INNER JOIN client_archive c ON v.client_id = c.client_id
                                    WHERE 1=1
                                ";
$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->Ln(15);
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste des Factures Archivees', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client :', 0, 1);

    $pdf->Ln(5);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom :', 0, 0);
    $pdf->Cell(130, 8, $row['Nome'] . ' ' . $row['Prenom'], 0, 1);

    $pdf->Cell(50, 8, 'Telephone :', 0, 0);
    $pdf->Cell(130, 8, $row['Telephone'], 0, 1);

    $pdf->Cell(50, 8, 'Email :', 0, 0);
    $pdf->Cell(130, 8, $row['email'], 0, 1);

    // بيانات السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du vehicule :', 0, 1);

    $pdf->Ln(5);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Marque :', 0, 0);
    $pdf->Cell(130, 8, $row['marque'], 0, 1);

    $pdf->Cell(50, 8, 'Matricule :', 0, 0);
    $pdf->Cell(130, 8, $row['matricule'], 0, 1);

    $pdf->Cell(50, 8, 'Modele :', 0, 0);
    $pdf->Cell(130, 8, $row['modele'], 0, 1);

     // بيانات الفاتورة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du facture :', 0, 1);

    $pdf->Ln(5);

    $pdf->Cell(50, 8, 'Numero facture :', 0, 0);
    $pdf->Cell(130, 8, $row['numero_facture'], 0, 1);

    $pdf->Cell(50, 8, 'Total HT :', 0, 0);
    $pdf->Cell(130, 8, $row['total_ht'], 0, 1);

    $pdf->Cell(50, 8, 'Total TVA :', 0, 0);
    $pdf->Cell(130, 8, $row['total_tva'], 0, 1);

    $pdf->Cell(50, 8, 'Total TTC :', 0, 0);
    $pdf->Cell(130, 8, $row['total_ttc'] . ' km', 0, 1);

    $pdf->Cell(50, 8, 'Remise Globale :', 0, 0);
    $pdf->Cell(130, 8, $row['remise_globale'], 0, 1);

    $pdf->Cell(50, 8, 'Total apres remise :', 0, 0);
    $pdf->Cell(130, 8, $row['total_apres_remise'], 0, 1);

    $pdf->Cell(50, 8, 'Paye :', 0, 0);
    $pdf->Cell(130, 8, $row['Paye'], 0, 1);

     $pdf->Cell(50, 8, 'Reste :', 0, 0);
    $pdf->Cell(130, 8, $row['montant_restant'], 0, 1);

     $pdf->Cell(50, 8, 'Date de Creation :', 0, 0);
    $pdf->Cell(130, 8, $row['date_creation'], 0, 1);

     $pdf->Cell(50, 8, 'Date de mise a jour :', 0, 0);
    $pdf->Cell(130, 8, $row['updated_at'], 0, 1);

    // $pdf->Ln(2);
    // $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    // $pdf->Ln(2);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 1 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Ln(15);
        $pdf->Cell(0, 10, 'Liste des factures archivees', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_Factures_archive.pdf'); // توليد PDF
exit();
?>