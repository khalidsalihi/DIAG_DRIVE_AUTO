<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات العاميل   
$sql = "SELECT 
        c.client_id,
        c.Nome,
        c.Prenom,
        c.Telephone,
        c.email,
        c.addresse,
        c.ice,
        c.created_at,
        COUNT(f.facture_id) AS factures_count,
        SUM(f.total_ttc) AS total_ttc,
        SUM(f.Paye) AS total_paye,
        SUM(f.montant_restant) AS total_restant
    FROM 
        client c
    JOIN 
        facture f ON c.client_id = f.client_id
    GROUP BY 
        c.client_id
    ORDER BY 
        factures_count DESC, total_ttc DESC
    LIMIT 10";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste des client Fidelite', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client Fidelite :', 0, 1);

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

    $pdf->Cell(50, 8, 'Factures:', 0, 0);
    $pdf->Cell(130, 8, $row['factures_count'], 0, 1);
    
    $pdf->Cell(50, 8, 'Total TTC:', 0, 0);
    $pdf->Cell(130, 8, $row['total_ttc'], 0, 1);

    $pdf->Cell(50, 8, 'Paye:', 0, 0);
    $pdf->Cell(130, 8, $row['total_paye'], 0, 1);

    $pdf->Cell(50, 8, 'Reste:', 0, 0);
    $pdf->Cell(130, 8, $row['total_restant'], 0, 1);

    $pdf->Ln(1);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(1);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 3 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'Liste des client Fidelite', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'fideliet.pdf'); // توليد PDF
exit();
?>