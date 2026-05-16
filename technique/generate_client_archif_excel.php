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
$sheet->setTitle('liste clients archive');

// العناوين
$headers = [
    'Nom Complet', 'Téléphone', 'Email', 'Adresse', 'ICE', 'Date de création',
    'Date mise à jour', 'Nombre de véhicules', 'Nombre de factures',
    'Total TTC (DH)', 'Payé (DH)', 'Reste (DH)'
];
$sheet->fromArray($headers, null, 'A1');

// تنسيق العناوين
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];
$sheet->getStyle('A1:L1')->applyFromArray($headerStyle);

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
            c.updated_at,
            COUNT(f.facture_id) AS factures_count,
            SUM(f.total_ttc) AS total_ttc,
            SUM(f.Paye) AS total_paye,
            SUM(f.montant_restant) AS total_restant
        FROM 
            client_archive c
        LEFT JOIN 
            facture_archive f ON c.client_id = f.client_id
        GROUP BY 
            c.client_id
        ORDER BY 
            c.client_id DESC";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur SQL : ' . mysqli_error($conn));
}

$rowNumber = 2;
while ($row = mysqli_fetch_assoc($result)) {
    $client_id = $row['client_id'];

    // حساب عدد السيارات
    $vehicles_result = mysqli_query($conn, "SELECT COUNT(*) as total FROM voiture_archive WHERE client_id = '$client_id'");
    $vehicles_count = 0;
    if ($vehicles_result) {
        $vehicles_count = mysqli_fetch_assoc($vehicles_result)['total'];
        mysqli_free_result($vehicles_result);
    }

    // تنسيق رقم الهاتف
    $phone = $row['Telephone'];
    if (strpos($phone, '+212') !== 0) {
        $phone = '+212' . ltrim($phone, '0');
    }

    // تعبئة البيانات
    $sheet->setCellValueExplicit("A{$rowNumber}", $row['Nome'] . ' ' . $row['Prenom'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValueExplicit("B{$rowNumber}", $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValue("C{$rowNumber}", $row['email']);
    $sheet->setCellValue("D{$rowNumber}", $row['addresse']);
    $sheet->setCellValue("E{$rowNumber}", $row['ice']);
    $sheet->setCellValue("F{$rowNumber}", $row['created_at']);
    $sheet->setCellValue("G{$rowNumber}", $row['updated_at'] ?? '-');
    $sheet->setCellValue("H{$rowNumber}", $vehicles_count);
    $sheet->setCellValue("I{$rowNumber}", $row['factures_count']);
    $sheet->setCellValue("J{$rowNumber}", (float)$row['total_ttc'] . ' DH');
    $sheet->setCellValue("K{$rowNumber}", (float)$row['total_paye'] . ' DH');
    $sheet->setCellValue("L{$rowNumber}", (float)$row['total_restant'] . ' DH');

    // تنسيق الصف
    $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
    $rowStyle = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
    ];
    $sheet->getStyle("A{$rowNumber}:L{$rowNumber}")->applyFromArray($rowStyle);

    $rowNumber++;
}

mysqli_free_result($result);
mysqli_close($conn);

// ضبط الأعمدة تلقائيًا
foreach (range('A', 'L') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// تنسيق الأعمدة المالية
$moneyFormat = '#,##0.00 DH';
$sheet->getStyle("I2:L{$rowNumber}")->getNumberFormat()->setFormatCode($moneyFormat);

// إعدادات التحميل
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="liste_Clients_archive.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>