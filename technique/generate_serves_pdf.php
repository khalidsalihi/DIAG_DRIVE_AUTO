<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات السيارات مع بيانات العميل
                    $sql = "SELECT * FROM service";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste des Service', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du Service :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Code Reparation :', 0, 0);
    $pdf->Cell(130, 8, $row['code_service'], 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom Reparation :', 0, 0);
    $pdf->Cell(130, 8, $row['nom_service'], 0, 1);

    $pdf->Cell(50, 8, 'Description :', 0, 0);
    $pdf->Cell(130, 8, $row['description'], 0, 1);

    $pdf->Cell(50, 8, 'Prix Standard :', 0, 0);
    $pdf->Cell(130, 8, $row['prix_standard'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Creation :', 0, 0);
    $pdf->Cell(130, 8, $row['date_recered'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Mise à Jour :', 0, 0);
    $pdf->Cell(130, 8, $row['date_uppdate'], 0, 1);

    $pdf->Ln(2);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(2);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 4 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'Liste des Service', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_serves.pdf'); // توليد PDF
exit();
?>