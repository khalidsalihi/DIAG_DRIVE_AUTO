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
    $sheet->setTitle('Clients Fidelite');

    // العناوين
    $headers = [
        'Nom Complet', 'Téléphone', 'Email', 'Adresse', 'ICE', 'Date de création',
        'Nombre de factures', 'Total TTC (DH)', 'Payé (DH)', 'Reste (DH)'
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
        die('Erreur SQL : ' . mysqli_error($conn));
    }

    // تعبئة البيانات
    $rowNumber = 2;
    while ($row = mysqli_fetch_assoc($result)) {
        // معالجة رقم الهاتف: تأكد أنه يبدأ بـ +212 ويُكتب كنص
        $phone = $row['Telephone'];
        if (strpos($phone, '+212') !== 0) {
            $phone = '+212' . ltrim($phone, '0');
        }

        $sheet->setCellValueExplicit('A' . $rowNumber, $row['Nome'] . ' ' . $row['Prenom'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B' . $rowNumber, $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowNumber, $row['email']);
        $sheet->setCellValue('D' . $rowNumber, $row['addresse']);
        $sheet->setCellValue('E' . $rowNumber, $row['ice']);
        $sheet->setCellValue('F' . $rowNumber, $row['created_at']);
        $sheet->setCellValue('G' . $rowNumber, (int)$row['factures_count']);
        $sheet->setCellValue('H' . $rowNumber, number_format((float)$row['total_ttc'], 2, '.', '') . ' DH');
        $sheet->setCellValue('I' . $rowNumber, number_format((float)$row['total_paye'], 2, '.', '') . ' DH');
        $sheet->setCellValue('J' . $rowNumber, number_format((float)$row['total_restant'], 2, '.', '') . ' DH');

        // تنسيق كل صف: حدود + تظليل للصفوف الزوجية
        $rowStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF']
            ]
        ];
        $sheet->getStyle("A{$rowNumber}:J{$rowNumber}")->applyFromArray($rowStyle);

        $rowNumber++;
    }

    mysqli_free_result($result);
    mysqli_close($conn);

    // ضبط عرض الأعمدة تلقائيًا
    foreach (range('A', 'J') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // تحميل الملف
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="fidelite_clients.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
?>