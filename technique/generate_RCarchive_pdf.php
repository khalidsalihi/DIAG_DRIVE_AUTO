<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات العاميل   
                        $sql = "
                                    SELECT
                                        a.confirmed_id,
                                        a.voiture_id,
                                        a.date_rdv,
                                        a.heure_rdv,
                                        a.created_at,
                                        a.type_reparation,
                                        a.notes_rdv,
                                        a.status,
                                        v.marque,
                                        v.matricule,
                                        v.modele,
                                        v.annee,
                                        v.couleur,
                                        v.type_carburant,
                                        v.kilometrage,
                                        c.client_id,
                                        c.Nome,
                                        c.Prenom,
                                        c.Telephone,
                                        s.nom_service
                                    FROM rendezvous_confirmed_archive a
                                    INNER JOIN client_archive c ON a.client_id = c.client_id
                                    INNER JOIN voiture_archive v ON a.voiture_id = v.voiture_id
                                    LEFT JOIN service s ON a.type_reparation = s.service_id
                                    WHERE a.status = 'confirmé'
                                ";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Ln(14);
$pdf->Cell(0, 10, 'liste Rendezvous confirmes archive', 0, 1, 'C');
$pdf->Ln(8);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Nom :', 0, 0);
    $pdf->Cell(130, 8, $row['Nome'] . ' ' . $row['Prenom'], 0, 1);

    $pdf->Cell(50, 8, 'Telephone :', 0, 0);
    $pdf->Cell(130, 8, $row['Telephone'], 0, 1);

    $pdf->Ln(9);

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
    $pdf->Ln(9);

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

    $pdf->Cell(50, 8, 'Date annule :', 0, 0);
    $pdf->Cell(130, 8, $row['created_at'], 0, 1);

    $pdf->Cell(50, 8, 'Statut :', 0, 0);
    $pdf->Cell(130, 8, $row['status'], 0, 1);


    // $pdf->Ln(15);
    // $pdf->Cell(0, 0, '', 'T'); // خط فاصل
    // $pdf->Ln(9);

    $carCount++;

    // كل صفحتين → صفحة جديدة
    if ($carCount % 1 == 0 && $carCount < mysqli_num_rows($result)) {
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Ln(14);
        $pdf->Cell(0, 10, 'liste Rendezvous confirmes', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'Archive_des_rendezvous_confirmes.pdf'); // توليد PDF
exit();
?>