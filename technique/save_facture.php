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

        // جلب بيانات المسؤول من قاعدة البيانات باستخدام Prepared Statements
    $fetch_admin = null;
    $select_admin = $conn->prepare("SELECT * FROM `admin` WHERE admin_id = ?");
    if ($select_admin) {
        $select_admin->bind_param("i", $admin_id);
        $select_admin->execute();
        $result = $select_admin->get_result();
        
        if ($result->num_rows > 0) {
            $fetch_admin = $result->fetch_assoc();
        }
        $select_admin->close();
    } else {
        // يمكنك تسجيل الخطأ بدلاً من عرضه للمستخدم
        error_log("Failed to prepare admin query: " . $conn->error);
    }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $conn->begin_transaction();
                $maintenant = date('Y-m-d H:i:s');

        // 1) Génération du numéro de facture unique basé sur le plus grand numéro existant
        $year = date('Y');
        $resultat = $conn->query("SELECT numero_facture FROM facture WHERE numero_facture LIKE 'FACT-$year-%' ORDER BY numero_facture DESC LIMIT 1");

        if ($row = $resultat->fetch_assoc()) {
            // Extraire le dernier numéro (XXXX)
            preg_match('/FACT-' . $year . '-(\d{4})/', $row['numero_facture'], $matches);
            $dernier_numero = isset($matches[1]) ? (int)$matches[1] : 0;
            $nouveau_numero = $dernier_numero + 1;
        } else {
            $nouveau_numero = 1; // première facture de l'année
        }

        $numero_facture = 'FACT-' . $year . '-' . str_pad($nouveau_numero, 4, '0', STR_PAD_LEFT);

        // 2) Récupération du client associé au véhicule
        $requete = $conn->prepare("SELECT client_id FROM voiture WHERE voiture_id = ?");
        $requete->bind_param("i", $_POST['voiture_id']);
        $requete->execute();
        $resultat = $requete->get_result();
        $ligne = $resultat->fetch_assoc();
        
        if (!$ligne) {
            throw new Exception("Véhicule non trouvé.");
        }
        $client_id = $ligne['client_id'];
        $requete->close();
        $ice = isset($_POST['ice']) ? $_POST['ice'] : null;
        // 3) Calcul des articles
        $total_ht = 0;
        $articles = [];
        
        foreach ($_POST['description'] as $i => $description) {
            $quantite = floatval($_POST['quantity'][$i]);
            $prix = floatval($_POST['price'][$i]);
            $remise = floatval($_POST['discount'][$i]);
            $montant_ht = ($quantite * $prix) * (1 - $remise / 100);
            $total_ht += $montant_ht;

            $articles[] = [
                'type' => $_POST['item_type'][$i],
                'id' => $_POST['item_id'][$i] ?? null,
                'description' => htmlspecialchars(trim($description)),
                'quantite' => $quantite,
                'prix' => $prix,
                'remise' => $remise,
                'ht' => $montant_ht
            ];
        }

        // 4) Calcul de la TVA
        $taux_tva = 15.0; // Valeur par défaut 15%
        
        $requete_tva = $conn->query("SELECT taux_tva FROM test LIMIT 1");
        if ($requete_tva && $ligne_tva = $requete_tva->fetch_assoc()) {
            $tva_base_de_donnees = floatval($ligne_tva['taux_tva']);
            if ($tva_base_de_donnees >= 0 && $tva_base_de_donnees <= 100) {
                $taux_tva = $tva_base_de_donnees;
            }
        }

        $remise_globale = floatval($_POST['global_discount']);
        $total_apres_remise = $total_ht * (1 - $remise_globale / 100);
        $montant_tva = $total_apres_remise * ($taux_tva / 100);
        $total_ttc = $total_apres_remise + $montant_tva;
        $montant_paye = floatval($_POST['amount_paid']);
        $reste_a_payer = $total_ttc - $montant_paye;
        $statut_paiement = ($reste_a_payer <= 0) ? 'payé' : 'partiel';

        // 5) Enregistrement de la facture
        $requete = $conn->prepare("
            INSERT INTO facture (
                numero_facture, voiture_id, client_id, admin_id, date_creation,
                total_ht, remise_globale, total_apres_remise, total_tva, total_ttc,
                Paye, montant_restant, statut_paiement, mode_paiement,
                numero_cheque, banque_cheque, updated_at, ice
            ) VALUES (
                ?, ?, ?, ?, NOW(),
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, NOW(), ?
            )
        ");

        // Gestion du paiement par chèque
        $numero_cheque = ($_POST['payment_method'] === 'Chèque') ? htmlspecialchars(trim($_POST['cheque_number'])) : null;
        $banque = ($_POST['payment_method'] === 'Chèque') ? htmlspecialchars(trim($_POST['bank_name'])) : null;
        $payment_method = isset($_POST['payment_method']) ? htmlspecialchars(trim($_POST['payment_method'])) : null;

        $requete->bind_param(
            "siiidddddddsssss",
            $numero_facture,
            $_POST['voiture_id'],
            $client_id,
            $fetch_admin,
            $total_ht,
            $remise_globale,
            $total_apres_remise,
            $montant_tva,
            $total_ttc,
            $montant_paye,
            $reste_a_payer,
            $statut_paiement,
            $payment_method,
            $numero_cheque,
            $banque,
            $ice
        );
        if (!$requete) {
            throw new Exception("Erreur préparation requête facture: " . $conn->error);
        }

        if (!$requete->execute()) {
            throw new Exception("Erreur exécution requête facture: " . $requete->error);
        }

        $facture_id = $conn->insert_id;
        $requete->close();

        // 6) Enregistrement des détails de la facture
         $requete_details = $conn->prepare("
            INSERT INTO facture_details (
                facture_id, item_type, item_id, type_ligne, designation,
                quantite, prix_unitaire, taux_remise, montant_remise,
                montant_ht, taux_tva, montant_tva, montant_ttc,
                description, date_creation, date_modification, ice
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, NOW(), NOW(), ?
            )
        ");
         if (!$requete_details) {
            throw new Exception("Erreur préparation requête détails: " . $conn->error);
        }

        foreach ($articles as $article) {
            $article_id = !empty($article['id']) ? $article['id'] : null;
            $montant_remise = ($article['quantite'] * $article['prix']) * ($article['remise'] / 100);
            $tva_article = $article['ht'] * ($taux_tva / 100);
            $ttc_article = $article['ht'] + $tva_article;

             $type_ligne = "réparation"; // Exemple, à adapter si besoin

            $requete_details->bind_param(
                "issssddddddddss",
                $facture_id,
                $article['type'],
                $article_id,
                $type_ligne,
                $article['description'],
                $article['quantite'],
                $article['prix'],
                $article['remise'],
                $montant_remise,
                $article['ht'],
                $taux_tva,
                $tva_article,
                $ttc_article,
                $article['description'],
                $ice
            );

            if (!$requete_details->execute()) {
                throw new Exception("Erreur requête détails: " . $requete_details->error);
            }
        }
        if ($requete_details->affected_rows === 0) {
            throw new Exception("Aucun détail de facture enregistré.");
        }
        $requete_details->close();

        // 7) Mise à jour du statut du véhicule
        $requete_vehicule = $conn->prepare("UPDATE voiture SET situation = 'reparation_terminee', difo = 'test' WHERE voiture_id = ?");
        $requete_vehicule->bind_param("i", $_POST['voiture_id']);
        $requete_vehicule->execute();
        $requete_vehicule->close();

       // 8) Mise à jour des quantités en stock pour les pièces utilisées
        foreach ($articles as $article) {
            if ($article['type'] === 'piece') {
                // Vérifier d'abord que la pièce existe et qu'elle est en quantité suffisante
                $check_piece = $conn->prepare("SELECT quantite_stock FROM piece WHERE piece_id = ? FOR UPDATE");
                $check_piece->bind_param("i", $article['id']);
                $check_piece->execute();
                $result = $check_piece->get_result();
                
                if ($result->num_rows > 0) {
                    $piece = $result->fetch_assoc();
                    $new_quantity = $piece['quantite_stock'] - $article['quantite'];
                    
                    if ($new_quantity >= 0) {
                        $update_piece = $conn->prepare("UPDATE piece SET quantite_stock = ? WHERE piece_id = ?");
                        $update_piece->bind_param("di", $new_quantity, $article['id']);
                        $update_piece->execute();
                        $update_piece->close();
                    } else {
                        $_SESSION['notification'] = [
                            'type' => 'error',
                            'title' => 'Erreur de stock',
                            'message' => 'Quantité insuffisante en stock',
                            'icon' => '✗',
                            'details' => [
                                'Pièce' => $article['description'],
                                'Quantité demandée' => $article['quantite'],
                                'Quantité disponible' => $piece['quantite_stock'],
                                'Date de tentative' => date('d/m/Y H:i')
                            ]
                        ];
                        $conn->rollback();
                        header('Location: facture.php?reparation=' . $_POST['voiture_id']);
                        exit();
                    }
                } else {
                    $_SESSION['notification'] = [
                        'type' => 'error',
                        'title' => 'Pièce introuvable',
                        'message' => 'La pièce n\'est pas enregistrée dans le stock',
                        'icon' => '✗',
                        'details' => [
                            'Pièce' => $article['description'],
                            'ID de la pièce' => $article['id'],
                            'Date de tentative' => date('d/m/Y H:i')
                        ]
                    ];
                    $conn->rollback();
                    header('Location: facture.php?reparation=' . $_POST['voiture_id']);
                    exit();
                }
                $check_piece->close();
            }
        }

        // Validation de la transaction
        $conn->commit();

        header("Location: Dashbord.php");

       $_SESSION['notification'] = [
            'type' => 'success',
            'title' => 'Création de facture avec succès',
            'message' => 'La facture a été créée avec succès.',
            'icon' => '✓',
            'details' => [
                'Facture ID' => $facture_id,
                'Montant total' => number_format($total_ttc, 2) . ' DH', // تم التصحيح هنا
                'Date de création' => date('d/m/Y H:i')
            ]
        ];
        exit();

    } catch (Exception $e) {
        if ($conn) {
            $conn->rollback();
        }
        $_SESSION['notification'] = [
            'type' => 'error',
            'title' => 'Erreur lors de la création de la facture',
            'message' => 'Une erreur est survenue lors de la création de la facture.',
            'icon' => '✗',
            'details' => [
                'Erreur' => $e->getMessage(),
                'Date de tentative' => date('d/m/Y H:i')
            ]
        ];
        header('Location: facture.php?reparation=' . $_POST['voiture_id']);
        exit();
    }
}
?>