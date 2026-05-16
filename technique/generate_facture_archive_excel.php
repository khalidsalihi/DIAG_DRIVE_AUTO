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
$sheet->setTitle('Liste des factures archivées');

// العناوين
$headers = [
    'Numero facture', 'Nom Complet', 'Téléphone', 'Marque', 'Matricule', 'Modèle',
    'Total HT (DH)', 'Total TVA (DH)', 'Total TTC (DH)', 'Remise Globale (DH)',
    'Total Après Remise (DH)', 'Total Payé (DH)', 'Montant Restant (DH)', 
    'Date de Création', 'Date de Mise à Jour'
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

// استعلام SQL
$sql = "
    SELECT 
        f.facture_id,
        f.numero_facture,
        f.total_ht,
        f.total_tva,
        f.total_ttc,
        f.remise_globale,
        f.total_apres_remise,
        f.Paye,
        (f.total_ttc - f.Paye) AS Reste,
        f.date_creation,
        f.updated_at,
        v.voiture_id,
        v.marque,
        v.matricule,
        v.modele,
        c.client_id,
        c.Nome,
        c.Prenom,
        c.Telephone
    FROM facture_archive f
    INNER JOIN voiture_archive v ON f.voiture_id = v.voiture_id
    INNER JOIN client_archive c ON v.client_id = c.client_id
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

    // تعبئة البيانات في الصف الحالي
    $sheet->setCellValue("A{$rowNumber}", $row['numero_facture']);
    $sheet->setCellValue("B{$rowNumber}", $row['Nome'] . ' ' . $row['Prenom']);
    $sheet->setCellValueExplicit("C{$rowNumber}", $phone, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->setCellValue("D{$rowNumber}", $row['marque']);
    $sheet->setCellValue("E{$rowNumber}", $row['matricule']);
    $sheet->setCellValue("F{$rowNumber}", $row['modele']);
    $sheet->setCellValue("G{$rowNumber}", number_format((float)$row['total_ht'], 2, '.', '') . ' DH');
    $sheet->setCellValue("H{$rowNumber}", number_format((float)$row['total_tva'], 2, '.', '') . ' DH');
    $sheet->setCellValue("I{$rowNumber}", number_format((float)$row['total_ttc'], 2, '.', '') . ' DH');
    $sheet->setCellValue("J{$rowNumber}", number_format((float)$row['remise_globale'], 2, '.', '') . ' DH');
    $sheet->setCellValue("K{$rowNumber}", number_format((float)$row['total_apres_remise'], 2, '.', '') . ' DH');
    $sheet->setCellValue("L{$rowNumber}", number_format((float)$row['Paye'], 2, '.', '') . ' DH');
    $sheet->setCellValue("M{$rowNumber}", number_format((float)$row['Reste'], 2, '.', '') . ' DH');
    $sheet->setCellValue("N{$rowNumber}", $row['date_creation']);
    $sheet->setCellValue("O{$rowNumber}", $row['updated_at']);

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

// ضبط عرض الأعمدة تلقائيًا
foreach (range('A', 'O') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// إعدادات التحميل
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="liste_des_factures_archive.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>