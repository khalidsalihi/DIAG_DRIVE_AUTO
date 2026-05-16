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
$sheet->setTitle('Liste des Reçus Archive');

// العناوين
$headers = [
    'Numero Reçu', 'Numero facture', 'Nom Complet', 'Téléphone', 'Marque', 'Matricule', 'Modèle',
    'Total de la Facture (DH)', 'Total Payé (DH)', 'Montant Restant (DH)', 'Moyen de Paiement',
    'N° chèque', 'Date de Paiement', 'Date de Mise à Jour'
];
$sheet->fromArray($headers, null, 'A1');

// تنسيق العناوين
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e74c3c']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];
$sheet->getStyle('A1:N1')->applyFromArray($headerStyle);

// تجميد الصف الأول
$sheet->freezePane('A2');

// استعلام SQL
$sql = "
    SELECT p.*, f.numero_facture, f.total_ttc, f.Paye,
           c.Nome, c.Prenom, c.Telephone,
           v.marque, v.modele, v.matricule
    FROM paiement_archive p
    JOIN facture_archive f ON p.facture_id = f.facture_id
    JOIN voiture_archive v ON f.voiture_id = v.voiture_id
    JOIN client_archive c ON f.client_id = c.client_id
";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die('Erreur SQL : ' . mysqli_error($conn));
}

$rowNumber = 2;

while ($row = mysqli_fetch_assoc($result)) {
    // تنسيق رقم الهاتف
    $phone = $row['Telephone'];
    if (strpos($phone, '+212') !== 0) {
        $phone = '+212' . ltrim($phone, '0');
    }

    // حساب المبلغ المتبقي
    $reste = $row['total_ttc'] - $row['Paye'];

    // تعبئة البيانات
    $sheet->setCellValue("A{$rowNumber}", $row['paiement_id']);
    $sheet->setCellValue("B{$rowNumber}", $row['numero_facture']);
    $sheet->setCellValue("C{$rowNumber}", $row['Nome'] . ' ' . $row['Prenom']);
    $sheet->setCellValueExplicit("D{$rowNumber}", $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValue("E{$rowNumber}", $row['marque']);
    $sheet->setCellValue("F{$rowNumber}", $row['matricule']);
    $sheet->setCellValue("G{$rowNumber}", $row['modele']);
    $sheet->setCellValue("H{$rowNumber}", number_format((float)$row['total_ttc'], 2, '.', '') . ' DH');
    $sheet->setCellValue("I{$rowNumber}", number_format((float)$row['Paye'], 2, '.', '') . ' DH');
    $sheet->setCellValue("J{$rowNumber}", number_format((float)$reste, 2, '.', '') . ' DH');
    $sheet->setCellValue("K{$rowNumber}", $row['mode_paiement']);
    $sheet->setCellValue("L{$rowNumber}", $row['details'] ?? '___'); 
    $sheet->setCellValue("M{$rowNumber}", $row['created_at']);
    $sheet->setCellValue("N{$rowNumber}", $row['updated_at']);

    // تنسيق الصف
    $fillColor = ($rowNumber % 2 == 0) ? 'F9F9F9' : 'FFFFFF';
    $rowStyle = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillColor]]
    ];
    $sheet->getStyle("A{$rowNumber}:N{$rowNumber}")->applyFromArray($rowStyle);

    $rowNumber++;
}

mysqli_free_result($result);
mysqli_close($conn);

// ضبط عرض الأعمدة تلقائيًا
foreach (range('A', 'N') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// إعدادات التحميل
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="liste_des_reçus_archive.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
// نهاية الملف
?>