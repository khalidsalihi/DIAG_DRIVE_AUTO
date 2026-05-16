<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات العاميل   
                    $sql = "SELECT 
                            r.rdv_id,
                            r.client_id,
                            r.voiture_id,
                            r.date_rdv,
                            r.heure_rdv,
                            r.type_reparation,
                            r.notes_rdv,
                            r.status,
                            r.created_at,
                            r.updated_at,
                            CONCAT(c.Nome, ' ', c.Prenom) AS client_name,
                            v.marque,
                            v.modele,
                            v.matricule,
                            s.nom_service
                        FROM rendezvous_archive r
                        INNER JOIN client_archive c ON r.client_id = c.client_id
                        INNER JOIN voiture_archive v ON r.voiture_id = v.voiture_id
                        INNER JOIN service s ON s.service_id = r.type_reparation";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'liste Rendezvous archive', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client :', 0, 1);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom :', 0, 0);
    $pdf->Cell(130, 8, $row['client_name'], 0, 1);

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

    $pdf->Ln(3);

    // بيانات الحجز
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du Rendezvous :', 0, 1);

       $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Date Rendezvous :', 0, 0);
    $pdf->Cell(130, 8, $row['date_rdv'], 0, 1);

    $pdf->Cell(50, 8, 'Heure Rendezvous :', 0, 0);
    $pdf->Cell(130, 8, $row['heure_rdv'], 0, 1);

    $pdf->Cell(50, 8, 'Nom Service :', 0, 0);
    $pdf->Cell(130, 8, $row['nom_service'] . ' km', 0, 1);

    $pdf->Cell(50, 8, 'Notes :', 0, 0);
    $pdf->Cell(130, 8, $row['notes_rdv'], 0, 1);

    $pdf->Cell(50, 8, 'Cree le :', 0, 0);
    $pdf->Cell(130, 8, $row['created_at'], 0, 1);

    $pdf->Cell(50, 8, 'Mis à jour le :', 0, 0);
    $pdf->Cell(130, 8, $row['updated_at'], 0, 1);


    $pdf->Ln(3);
    $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    $pdf->Ln(3);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 2 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'liste Rendezvous archive', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_Rendezvous_archive.pdf'); // توليد PDF
exit();
?>