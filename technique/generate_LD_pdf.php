<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات العاميل   
                    $sql = "
                                SELECT
                                    v.voiture_id,
                                    v.marque,
                                    v.matricule,
                                    v.modele,
                                    v.annee,
                                    v.couleur,
                                    v.type_carburant,
                                    v.kilometrage,
                                    v.date_entre_lise_dattente AS date_reparation,
                                    c.client_id,
                                    c.Nome,
                                    c.Prenom,
                                    c.Telephone
                                FROM voiture v
                                INNER JOIN client c ON v.client_id = c.client_id
                                WHERE v.difo = 'difo'
                            ";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'liste d\'attente', 0, 1, 'C');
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

    $pdf->Ln(3);

    // بيانات السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du vehicule :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Marque :', 0, 0);
    $pdf->Cell(130, 8, $row['marque'], 0, 1);

    $pdf->Cell(50, 8, 'Matricule :', 0, 0);
    $pdf->Cell(130, 8, $row['matricule'], 0, 1);

    $pdf->Cell(50, 8, 'Modele :', 0, 0);
    $pdf->Cell(130, 8, $row['modele'], 0, 1);

    $pdf->Cell(50, 8, 'Annee :', 0, 0);
    $pdf->Cell(130, 8, $row['annee'], 0, 1);

    $pdf->Cell(50, 8, 'Couleur :', 0, 0);
    $pdf->Cell(130, 8, $row['couleur'], 0, 1);

    $pdf->Cell(50, 8, 'Carburant :', 0, 0);
    $pdf->Cell(130, 8, $row['type_carburant'], 0, 1);

    $pdf->Cell(50, 8, 'Kilometrage :', 0, 0);
    $pdf->Cell(130, 8, $row['kilometrage'] . ' km', 0, 1);

    $pdf->Cell(50, 8, 'Date entre liste d\'attente :', 0, 0);
    $pdf->Cell(130, 8, $row['date_reparation'], 0, 1);

    $pdf->Ln(11);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(11);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 2 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'liste d\'attente', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_d\'attente.pdf'); // توليد PDF
exit();
?>