<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات العاميل   
$sql = "SELECT * FROM `client_archive`";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste des clients archives', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom :', 0, 0);
    $pdf->Cell(130, 8, $row['Nome'] . ' ' . $row['Prenom'], 0, 1);

    $pdf->Cell(50, 8, 'Telephone :', 0, 0);
    $pdf->Cell(130, 8, $row['Telephone'], 0, 1);

    $pdf->Cell(50, 8, 'Email :', 0, 0);
    $pdf->Cell(130, 8, $row['email'], 0, 1);

    $pdf->Cell(50, 8, 'Addresse :', 0, 0);
    $pdf->Cell(130, 8, $row['addresse'], 0, 1);

    $pdf->Cell(50, 8, 'ICE :', 0, 0);
    $pdf->Cell(130, 8, $row['ice'], 0, 1);

    $pdf->Cell(50, 8, 'Date De Creation:', 0, 0);
    $pdf->Cell(130, 8, $row['created_at'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Mise à Jour:', 0, 0);
    $pdf->Cell(130, 8, $row['updated_at'], 0, 1);

    $pdf->Ln(2);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(2);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 4 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'Liste des clients archives', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_client_archives.pdf'); // توليد PDF
exit();
?>