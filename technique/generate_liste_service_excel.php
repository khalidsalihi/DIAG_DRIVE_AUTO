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
    $sheet->setTitle('liste des services');

    // العناوين
    $headers = [
        'Code service', 'Nom service', 'Description', 'Prix standard', 'Date recered',
        'Date mise à jour'
    ];
    $sheet->fromArray($headers, null, 'A1');

    // تنسيق العناوين
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:F1')->applyFromArray($headerStyle);

    // استعلام SQL
    $sql = "SELECT * FROM service";

    $result = mysqli_query($conn, $sql);
    if (!$result) {
        die('Erreur SQL : ' . mysqli_error($conn));
    }

    $rowNumber = 2;
    while ($row = mysqli_fetch_assoc($result)) {
       
        // تعبئة البيانات
        $sheet->setCellValueExplicit("A{$rowNumber}", $row['code_service'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$rowNumber}", $row['nom_service'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue("C{$rowNumber}", $row['description']);
        $sheet->setCellValue("D{$rowNumber}", $row['prix_standard'] .' DH');
        $sheet->setCellValue("E{$rowNumber}", $row['date_recered']);
        $sheet->setCellValue("F{$rowNumber}", $row['date_uppdate'] ?? '-');

        // تنسيق الصف
        $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
        $rowStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
        ];
        $sheet->getStyle("A{$rowNumber}:F{$rowNumber}")->applyFromArray($rowStyle);

        $rowNumber++;
    }

    mysqli_free_result($result);
    mysqli_close($conn);

    // ضبط عرض الأعمدة
    foreach (range('A', 'F') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // إعدادات التحميل
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="liste_services.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
?>