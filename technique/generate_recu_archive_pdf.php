<?php
ob_start(); // منع أي إخراج قبل توليد PDF

require('fpdf/fpdf.php');
include('Config.php');

// جلب بيانات السيارات مع بيانات  العملاء والفواتير
// من قاعدة البيانات
                        $sql = "
                                    SELECT p.*, f.*, 
                                    c.Nome, c.Prenom, c.Telephone, c.email,
                                    a.Nome AS admin_nom, a.Prenom AS admin_prenom, v.marque, v.modele,
                                    v.matricule
                                    FROM paiement_archive p
                                    JOIN facture_archive f ON p.facture_id = f.facture_id
                                    JOIN voiture_archive v ON f.voiture_id = v.voiture_id
                                    JOIN client_archive c ON f.client_id = c.client_id
                                    JOIN admin a ON p.admin_id = a.admin_id
                                    WHERE 1=1
                                ";
$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur lors de la récupération des données : ' . mysqli_error($conn));
}

$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Liste Recu de Paiement Archive', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);

$carCount = 0;

while ($row = mysqli_fetch_assoc($result)) {
    // بيانات صاحب السيارة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du client :', 0, 1);

    $pdf->Ln(2);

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

    $pdf->Ln(2);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Marque :', 0, 0);
    $pdf->Cell(130, 8, $row['marque'], 0, 1);

    $pdf->Cell(50, 8, 'Matricule :', 0, 0);
    $pdf->Cell(130, 8, $row['matricule'], 0, 1);

    $pdf->Cell(50, 8, 'Modele :', 0, 0);
    $pdf->Cell(130, 8, $row['modele'], 0, 1);

    // بيانات القسائم
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du Recu de Paiement :', 0, 1);

    $pdf->Ln(2);

    $pdf->Cell(50, 8, 'Numero Recu de Paiement :', 0, 0);
    $pdf->Cell(130, 8, $row['paiement_id'], 0, 1);

    $pdf->Cell(50, 8, 'Total de la Facture :', 0, 0);
    $pdf->Cell(130, 8, $row['total_ttc'], 0, 1);

    $pdf->Cell(50, 8, 'Paye :', 0, 0);
    $pdf->Cell(130, 8, $row['montant'], 0, 1);

    $pdf->Cell(50, 8, 'Reste :', 0, 0);
    $pdf->Cell(130, 8, $row['resete'], 0, 1);

    $pdf->Cell(50, 8, 'Mode paiement :', 0, 0);
    $pdf->Cell(130, 8, $row['mode_paiement'], 0, 1);

    $pdf->Cell(50, 8, 'Numero de chick :', 0, 0);
    $pdf->Cell(130, 8, $row['details'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Paiement :', 0, 0);
    $pdf->Cell(130, 8, $row['created_at'], 0, 1);

    $pdf->Cell(50, 8, 'Date de Mes a jour :', 0, 0);
    $pdf->Cell(130, 8, $row['updated_at'], 0, 1);



     // بيانات الفاتورة
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, 'Informations du facture :', 0, 1);

    $pdf->Ln(2);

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
        $pdf->Cell(0, 10, 'Liste Recu de Paiement Archive', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
    }
}

mysqli_free_result($result);
mysqli_close($conn);

ob_end_clean(); // تنظيف أي إخراج سابق
$pdf->Output('D', 'liste_Reçu_de_Paiement_archive.pdf'); // توليد PDF
exit();
?>