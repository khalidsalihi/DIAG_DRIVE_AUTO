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
    $sheet->setTitle('liste des pièces');

    // العناوين
    $headers = [
        'Référence', 'Désignation', 'Marque Compatible', 'Modele Compatible', 'Prix Achat',
        'Prix Vente', 'Quantite Stock','Fournisseur', 'Date d\'ajout', 'Date de mise à jour'
    ];
    $sheet->fromArray($headers, null, 'A1');

    // تنسيق العناوين
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:J1')->applyFromArray($headerStyle);

    // استعلام SQL
    $sql = "SELECT * FROM piece";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        die('Erreur SQL : ' . mysqli_error($conn));
    }

    $rowNumber = 2;
    while ($row = mysqli_fetch_assoc($result)) {
       
        // تعبئة البيانات
        $sheet->setCellValueExplicit("A{$rowNumber}", $row['reference'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$rowNumber}", $row['designation'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue("C{$rowNumber}", $row['marque_compatible']);
        $sheet->setCellValue("D{$rowNumber}", $row['modele_compatible']);
        $sheet->setCellValue("E{$rowNumber}", $row['prix_achat'] .' DH');
        $sheet->setCellValue("F{$rowNumber}", $row['prix_vente'] .' DH');
        $sheet->setCellValue("G{$rowNumber}", $row['quantite_stock']);
        $sheet->setCellValue("H{$rowNumber}", $row['fournisseur']);
        $sheet->setCellValue("I{$rowNumber}", $row['created_at']);
        $sheet->setCellValue("J{$rowNumber}", $row['updated_at'] ?? '-');

        // تنسيق الصف
        $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
        $rowStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
        ];
        $sheet->getStyle("A{$rowNumber}:J{$rowNumber}")->applyFromArray($rowStyle);

        $rowNumber++;
    }

    mysqli_free_result($result);
    mysqli_close($conn);

    // ضبط عرض الأعمدة
    foreach (range('A', 'J') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // إعدادات التحميل
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="liste_pieces.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
?>