<?php
    require 'vendor/autoload.php';
    include('Config.php');

    use PhpOffice\PhpSpreadsheet\Spreadsheet;
    use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
    use PhpOffice\PhpSpreadsheet\Style\Fill;
    use PhpOffice\PhpSpreadsheet\Style\Border;
    use PhpOffice\PhpSpreadsheet\Style\Alignment;

    // إنشاء ملف Excel
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Archive_repar_annule');

    // العناوين
    $headers = [
        'Nom Complet', 'Téléphone', 'Marque', 'Matricule', 'Modèle',
        'Année', 'Couleur', 'Type Carburant', 'Kilométrage','Situation',
        'Nombre de Factures', 'Total TTC (DH)', 'Total Payé (DH)',
        'Montant Restant (DH)','Date Annulation'
    ];
    $sheet->fromArray($headers, null, 'A1');

    // تنسيق العناوين
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:O1')->applyFromArray($headerStyle);

    // تجميد الصف الأول
    $sheet->freezePane('A2');

    // استعلام لجلب السيارات مع معلومات العملاء
                    $sql =  "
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
                                c.Telephone
                            FROM reparation_annule_archive r
                            INNER JOIN client_archive c ON r.client_id = c.client_id
                            INNER JOIN voiture_archive v ON r.voiture_id = v.voiture_id
                            WHERE 1=1
                        ";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        die('Erreur SQL : ' . mysqli_error($conn));
    }

    $rowNumber = 2;

    while ($row = mysqli_fetch_assoc($result)) {
        $client_id = $row['client_id'];
        $voiture_id = $row['voiture_id'];

        // تنسيق رقم الهاتف
        $phone = $row['Telephone'];
        if (strpos($phone, '+212') !== 0) {
            $phone = '+212' . ltrim($phone, '0');
        }

        // استعلام لحساب الفواتير الخاصة بهذه السيارة
        $facture_query = mysqli_query($conn, "
            SELECT 
                COUNT(*) AS factures_count,
                SUM(total_ttc) AS total_ttc,
                SUM(Paye) AS total_paye,
                SUM(montant_restant) AS total_restant
            FROM facture_archive
            WHERE voiture_id = '$voiture_id'
        ");
        $facture_data = mysqli_fetch_assoc($facture_query);

        // تعبئة البيانات
        $sheet->setCellValueExplicit("A{$rowNumber}", $row['Nome'] . ' ' . $row['Prenom'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$rowNumber}", $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue("C{$rowNumber}", $row['marque']);
        $sheet->setCellValue("D{$rowNumber}", $row['matricule']);
        $sheet->setCellValue("E{$rowNumber}", $row['modele']);
        $sheet->setCellValue("F{$rowNumber}", $row['annee']);
        $sheet->setCellValue("G{$rowNumber}", $row['couleur']);
        $sheet->setCellValue("H{$rowNumber}", $row['type_carburant']);
        $sheet->setCellValue("I{$rowNumber}", $row['kilometrage']);
        $sheet->setCellValue("J{$rowNumber}", 'Réparation annulée');
        $sheet->setCellValue("K{$rowNumber}", (int)$facture_data['factures_count']);
        $sheet->setCellValue("L{$rowNumber}", number_format((float)$facture_data['total_ttc'], 2, '.', '') . ' DH');
        $sheet->setCellValue("M{$rowNumber}", number_format((float)$facture_data['total_paye'], 2, '.', '') . ' DH');
        $sheet->setCellValue("N{$rowNumber}", number_format((float)$facture_data['total_restant'], 2, '.', '') . ' DH');
        $sheet->setCellValue("O{$rowNumber}", $row['date_annulation']);


        // تنسيق الصف
        $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
        $rowStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
        ];
        $sheet->getStyle("A{$rowNumber}:O{$rowNumber}")->applyFromArray($rowStyle);

        $rowNumber++;
    }

    mysqli_free_result($result);
    mysqli_close($conn);

    // ضبط عرض الأعمدة
    foreach (range('A', 'O') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // إعدادات التحميل
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Archive_repar_annule.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
?>