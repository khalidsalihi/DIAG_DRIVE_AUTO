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
$sheet->setTitle('Archive Rendezvous CF');

// العناوين
$headers = [
    'Nom Complet', 'Téléphone', 'Email', 'Modèle','Marque','Matricule' ,'Date Rendez-vous',
    'Heure Rendez-vous', 'Nom service', 'Notes', 'Statut','Factures','Montant TTC', 'Montant payé',
    'Reste à payer', 'Date confirmation'
];
$sheet->fromArray($headers, null, 'A1');

// تنسيق العناوين
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];
$sheet->getStyle('A1:P1')->applyFromArray($headerStyle);

// استعلام SQL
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
        c.Nome,
        c.Prenom,
        c.Telephone,
        c.email,
        s.nom_service
    FROM rendezvous_confirmed_archive a
    INNER JOIN client_archive c ON a.client_id = c.client_id
    INNER JOIN voiture_archive v ON a.voiture_id = v.voiture_id
    LEFT JOIN service s ON a.type_reparation = s.service_id
    WHERE a.status = 'confirmé'
";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur SQL : ' . mysqli_error($conn));
}

// تعبئة البيانات
$rowNumber = 2;
while ($row = mysqli_fetch_assoc($result)) {
    $voiture_id = $row['voiture_id'];

    // تنسيق رقم الهاتف
    $phone = $row['Telephone'];
    if (strpos($phone, '+212') !== 0) {
        $phone = '+212' . ltrim($phone, '0');
    }

    // نوع الإصلاح
    $type_reparation = !empty($row['nom_service']) ? $row['nom_service'] : $row['type_reparation'];

    // جلب بيانات الفواتير الخاصة بالسيارة
    $invoice_query = "
        SELECT
            COUNT(*) AS invoices_count,
            SUM(total_ttc) AS total_amount,
            SUM(Paye) AS amount_paid
        FROM facture_archive
        WHERE voiture_id = $voiture_id
    ";
    $invoice_result = mysqli_query($conn, $invoice_query);

    if ($invoice_result && mysqli_num_rows($invoice_result) > 0) {
        $inv = mysqli_fetch_assoc($invoice_result);
        $count_inv = $inv['invoices_count'] ?? 0;
        $sum_ttc = $inv['total_amount'] ?? 0;
        $sum_paid = $inv['amount_paid'] ?? 0;
        $remaining = $sum_ttc - $sum_paid;
    } else {
        $count_inv = 0;
        $sum_ttc = 0;
        $sum_paid = 0;
        $remaining = 0;
    }

    // تعبئة الصف
    $sheet->setCellValueExplicit("A{$rowNumber}", $row['Nome'] . ' ' . $row['Prenom'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValueExplicit("B{$rowNumber}", $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValue("C{$rowNumber}", $row['email']);
    $sheet->setCellValue("D{$rowNumber}", $row['modele']);
    $sheet->setCellValue("E{$rowNumber}", $row['marque']);
    $sheet->setCellValue("F{$rowNumber}", $row['matricule']);
    $sheet->setCellValue("G{$rowNumber}", $row['date_rdv']);
    $sheet->setCellValue("H{$rowNumber}", $row['heure_rdv']);
    $sheet->setCellValue("I{$rowNumber}", $type_reparation);
    $sheet->setCellValue("J{$rowNumber}", $row['notes_rdv']);
    $sheet->setCellValue("K{$rowNumber}", $row['status']);
    $sheet->setCellValue("L{$rowNumber}", $count_inv);
    $sheet->setCellValue("M{$rowNumber}", number_format($sum_ttc, 2) . ' DH');
    $sheet->setCellValue("N{$rowNumber}", number_format($sum_paid, 2) . ' DH');
    $sheet->setCellValue("O{$rowNumber}", number_format($remaining, 2) . ' DH');
    $sheet->setCellValue("P{$rowNumber}", $row['created_at']);

    // تنسيق الصف
    $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
    $rowStyle = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => $fillColor]
        ]
    ];
    $sheet->getStyle("A{$rowNumber}:P{$rowNumber}")->applyFromArray($rowStyle);

    $rowNumber++;
}

mysqli_free_result($result);
mysqli_close($conn);

// ضبط عرض الأعمدة تلقائيًا
foreach (range('A', 'P') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// تحميل الملف
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="Archive_des_rendezvous_confirme.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>