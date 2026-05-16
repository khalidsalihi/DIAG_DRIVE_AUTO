<?php
    include('Config.php');

    // بدء الجلسة بشكل آمن
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // التحقق من جلسة المدير بشكل آمن
    if (!isset($_SESSION['admin_data'])) {
        header('Location: login.php');
        exit();
    }

    // معالجة طلب تسجيل الخروج
    if (isset($_GET['logout'])) {
        // تنظيف الجلسة بشكل كامل
        $_SESSION = array();
        
        // إذا كنت تريد حذف كوكي الجلسة
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
        header('Location: login.php');
        exit();
    }

    // الحصول على بيانات المدير من الجلسة
    $admin_data = $_SESSION['admin_data'];
    $admin_id = $admin_data['admin_id'];


    // تحقق من الطلب POST والمعرفات
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['facture_id'], $_POST['client_id'], $_POST['voiture_id'])) {
        header('Location: error.php?error=invalid_request');
        exit();
    }

    $facture_id = intval($_POST['facture_id']);
    $client_id = intval($_POST['client_id']);
    $voiture_id = intval($_POST['voiture_id']);

    $numero_facture = $_POST['numero_facture'];
    $date_creation = date('Y-m-d H:i:s', strtotime(str_replace('/', '-', $_POST['date_creation'])));
    $nom_complet = $_POST['nom_complet'];
    $telephone = $_POST['telephone'];
    $marque = $_POST['marque'];
    $matricule = $_POST['matricule'];
    $ice = $_POST['ice'];

    $prenom = explode(' ', trim($nom_complet))[0];
    $nom = trim(substr($nom_complet, strlen($prenom)));

    mysqli_begin_transaction($conn);

    try {
        // تحديث الفاتورة
        $stmt = $conn->prepare("UPDATE facture SET numero_facture = ?, date_creation = ?, updated_at = NOW() WHERE facture_id = ?");
        $stmt->bind_param("ssi", $numero_facture, $date_creation, $facture_id);
        if (!$stmt->execute()) {
            throw new Exception("Erreur lors de la mise à jour de la facture: " . $stmt->error);
        }

        // تحديث العميل
        $stmt = $conn->prepare("UPDATE client SET Prenom = ?, Nome = ?, Telephone = ?, ice = ? WHERE client_id = ?");
        $stmt->bind_param("ssssi", $prenom, $nom, $telephone, $ice, $client_id);
        if (!$stmt->execute()) {
            throw new Exception("Erreur lors de la mise à jour du client: " . $stmt->error);
        }

        // تحديث السيارة
        $stmt = $conn->prepare("UPDATE voiture SET marque = ?, matricule = ? WHERE voiture_id = ?");
        $stmt->bind_param("ssi", $marque, $matricule, $voiture_id);
        if (!$stmt->execute()) {
            throw new Exception("Erreur lors de la mise à jour du véhicule: " . $stmt->error);
        }

        // تحديث تفاصيل الفاتورة
        if (isset($_POST['details']) && is_array($_POST['details'])) {
            foreach ($_POST['details'] as $detail) {
                $detail_id = intval($detail['detail_id']);
                $item_type = $detail['item_type'];
                $item_id = isset($detail['item_id']) ? intval($detail['item_id']) : null;
                $type_ligne = $detail['type_ligne'];
                $designation = $detail['designation'];
                $quantite = floatval($detail['quantite']);
                $prix_unitaire = floatval($detail['prix_unitaire']);
                $taux_remise = floatval($detail['taux_remise']);
                $taux_tva = floatval($detail['taux_tva']);
                $description = $detail['description'];

                $query = "UPDATE facture_details SET 
                            item_type = ?, item_id = ?, type_ligne = ?, 
                            designation = ?, quantite = ?, prix_unitaire = ?, 
                            taux_remise = ?, taux_tva = ?, description = ?, 
                            date_modification = NOW(), ice = ? 
                        WHERE detail_id = ? AND facture_id = ?";
                $stmt = $conn->prepare($query);
                if (!$stmt) {
                    throw new Exception("Erreur de préparation: " . $conn->error);
                }

                $stmt->bind_param(
                    "sissddddsiis",
                    $item_type,
                    $item_id,
                    $type_ligne,
                    $designation,
                    $quantite,
                    $prix_unitaire,
                    $taux_remise,
                    $taux_tva,
                    $description,
                    $detail_id,
                    $facture_id,
                    $ice
                );

                if (!$stmt->execute()) {
                    throw new Exception("Erreur lors de la mise à jour du détail ID $detail_id: " . $stmt->error);
                }
            }
        }

        // تأكيد المعاملة
        mysqli_commit($conn);
        $_SESSION['notification'] = [
            'type' => 'success',
            'title' => 'Facture mise à jour',
            'message' => 'La facture a été mise à jour avec succès.',
            'icon' => '✓'
        ];
        header('Location: update_facture_patron.php?update=' . $facture_id);
        exit();

    } catch (Exception $e) {
        mysqli_rollback($conn);
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur de mise à jour',
            'message' => $e->getMessage(),
            'icon' => '✗'
        ];
        header('Location: update_facture_patron.php?update=' . $facture_id);
        exit();
    }
?>
