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
    $sheet->setTitle('liste des rendez-vous archive');

    // العناوين
    $headers = [
        'Nom Complet', 'Téléphone', 'Email', 'Modèle','Marque','Matricule' ,'Date Rendez-vous',
        'Heure Rendez-vous', 'Nome service', 'Notes', 'Statut',
        'Date de création', 'Date de mise à jour'
    ];
    $sheet->fromArray($headers, null, 'A1');

    // تنسيق العناوين
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];

    $sheet->getStyle('A1:M1')->applyFromArray($headerStyle);

    // استعلام SQL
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
                            c.Telephone,
                            c.email,
                            c.Nome, 
                            c.Prenom,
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
        $sheet->setCellValue('D' . $rowNumber, $row['modele']);
        $sheet->setCellValue('E' . $rowNumber, $row['marque']);
        $sheet->setCellValue('F' . $rowNumber, $row['matricule']);
        $sheet->setCellValue('G' . $rowNumber, $row['date_rdv']);
        $sheet->setCellValue('H' . $rowNumber, $row['heure_rdv']);
        $sheet->setCellValue('I' . $rowNumber, $row['nom_service']);
        $sheet->setCellValue('J' . $rowNumber, $row['notes_rdv']);
        $sheet->setCellValue('K' . $rowNumber, $row['status']);
        $sheet->setCellValue('L' . $rowNumber, $row['created_at']);
        $sheet->setCellValue('M' . $rowNumber, $row['updated_at']);

        // تنسيق كل صف: حدود + تظليل للصفوف الزوجية
        $rowStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF']
            ]
        ];
        $sheet->getStyle("A{$rowNumber}:M{$rowNumber}")->applyFromArray($rowStyle);

        $rowNumber++;
    }

    mysqli_free_result($result);
    mysqli_close($conn);

    // ضبط عرض الأعمدة تلقائيًا
    foreach (range('A', 'M') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // تحميل الملف
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="liste_rendezvous_archive.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
?>