<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات السيارات مع بيانات العميل
                    $sql = "SELECT * FROM piece";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste des Pieces', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du Pieces :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Reference :', 0, 0);
    $pdf->Cell(130, 8, $row['reference '], 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Designation :', 0, 0);
    $pdf->Cell(130, 8, $row['designation'], 0, 1);

    $pdf->Cell(50, 8, 'Marque Compatible :', 0, 0);
    $pdf->Cell(130, 8, $row['marque_compatible'], 0, 1);

    $pdf->Cell(50, 8, 'Modele Compatible :', 0, 0);
    $pdf->Cell(130, 8, $row['modele_compatible'], 0, 1);

    $pdf->Cell(50, 8, 'Prix de Achat :', 0, 0);
    $pdf->Cell(130, 8, $row['prix_achat'], 0, 1);

    $pdf->Cell(50, 8, 'Prix de Vente :', 0, 0);
    $pdf->Cell(130, 8, $row['prix_vente'], 0, 1);

    $pdf->Cell(50, 8, 'Quantite en Stock :', 0, 0);
    $pdf->Cell(130, 8, $row['quantite_stock'], 0, 1);

    $pdf->Cell(50, 8, 'Fournisseur :', 0, 0);
    $pdf->Cell(130, 8, $row['fournisseur'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Creation :', 0, 0);
    $pdf->Cell(130, 8, $row['created_at'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Mise a Jour :', 0, 0);
    $pdf->Cell(130, 8, $row['updated_at'], 0, 1);

    $pdf->Ln(9);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(9);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 2 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'Liste des Pieces', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_Pieces.pdf'); // توليد PDF
exit();
?>