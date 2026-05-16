<?php
    include 'Config.php';

    $response = ['success' => false];

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        // التحقق من البيانات
        if (
            isset($_POST['voiture_id'], $_POST['matricule'], $_POST['marque'], $_POST['modele'],
                $_POST['annee'], $_POST['couleur'], $_POST['type_carburant'], $_POST['kilometrage'])
        ) {
            // تنظيف وتحويل البيانات
            $voiture_id = intval($_POST['voiture_id']);
            $matricule = trim($_POST['matricule']);
            $marque = trim($_POST['marque']);
            $modele = trim($_POST['modele']);
            $annee = intval($_POST['annee']);
            $couleur = trim($_POST['couleur']);
            $type_carburant = trim($_POST['type_carburant']);
            $kilometrage = intval($_POST['kilometrage']);

            // تنفيذ الاستعلام
            $query = "UPDATE voiture SET 
                        matricule = ?,
                        marque = ?,
                        modele = ?,
                        annee = ?,
                        couleur = ?,
                        type_carburant = ?,
                        kilometrage = ?
                    WHERE voiture_id = ?";

            $stmt = $conn->prepare($query);

            if ($stmt) {
                $stmt->bind_param("sssissii", $matricule, $marque, $modele, $annee, $couleur, $type_carburant, $kilometrage, $voiture_id);

                if ($stmt->execute()) {
                    $response['success'] = true;
                } else {
                    $response['error'] = "فشل التنفيذ: " . $stmt->error;
                }

                $stmt->close();
            } else {
                $response['error'] = "فشل التحضير: " . $conn->error;
            }
        } else {
            $response['error'] = "جميع الحقول مطلوبة.";
        }
    } else {
        $response['error'] = "طلب غير صالح.";
    }

    header('Content-Type: application/json');
    echo json_encode($response);
?>