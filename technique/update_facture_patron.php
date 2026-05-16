<?php
    include('Config.php');

    // بدء الجلسة بشكل آمن
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

   // التحقق من جلسة Patron
    if (!isset($_SESSION['patron_data'])) {
        header('location:login.php');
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
    $patron_data = $_SESSION['patron_data'];
    $admin_id = $patron_data['admin_id'];

    $logo_data = null;
    $stmt = $conn->prepare("SELECT logo_data, Nom_brand FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $logo_data = $result->fetch_assoc();
            $Nom_brand = $logo_data['Nom_brand'];
            $logo_image = $logo_data['logo_data'];
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare logo query: " . $conn->error);
    }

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

    // جلب بيانات الشعار باستخدام Prepared Statements
    $logo_data = null;
    $stmt = $conn->prepare("SELECT logo_data FROM test WHERE id = 1");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $logo_data = $result->fetch_assoc();
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare logo query: " . $conn->error);
    }

    // Vérifier et valider l'ID de facture
    if (isset($_GET['update']) && is_numeric($_GET['update'])) {
        $print_id = intval($_GET['update']);

        // Démarrer la transaction
        mysqli_begin_transaction($conn);

        try {
            // Requête pour les informations principales de la facture
            $select_facture = mysqli_query($conn, "SELECT 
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
                                                    v.type_carburant,
                                                    c.client_id,
                                                    CONCAT(c.Prenom, ' ', c.Nome) AS Nom_complet,
                                                    c.addresse,
                                                    c.email,
                                                    c.ice,
                                                    c.Telephone
                                                FROM facture f
                                                INNER JOIN voiture v ON f.voiture_id = v.voiture_id
                                                INNER JOIN client c ON v.client_id = c.client_id
                                                WHERE f.facture_id = $print_id");

            if (!$select_facture) {
                throw new Exception("Erreur dans la requête facture: " . mysqli_error($conn));
            }

            if (mysqli_num_rows($select_facture) > 0) {
                $fetch_facture = mysqli_fetch_assoc($select_facture);
            } else {
                throw new Exception("La facture demandée est introuvable.");
            }

            // Requête pour les articles de la facture
            $select_items = mysqli_query($conn, "SELECT 
                                                fd.*,
                                                CASE 
                                                    WHEN fd.item_type = 'piece' THEN p.designation
                                                    WHEN fd.item_type = 'service' THEN s.nom_service
                                                    ELSE fd.designation
                                                END AS designation_complete,
                                                CASE 
                                                    WHEN fd.item_type = 'piece' THEN p.prix_vente
                                                    WHEN fd.item_type = 'service' THEN s.prix_standard
                                                    ELSE fd.prix_unitaire
                                                END AS prix_unitaire_base
                                            FROM facture_details fd
                                            LEFT JOIN piece p ON (fd.item_type = 'piece' AND fd.item_id = p.piece_id)
                                            LEFT JOIN service s ON (fd.item_type = 'service' AND fd.item_id = s.service_id)
                                            WHERE fd.facture_id = $print_id");

            if (!$select_items) {
                throw new Exception("Erreur dans la requête des articles: " . mysqli_error($conn));
            }

            $items_facture = array();
            while ($item = mysqli_fetch_assoc($select_items)) {
                $items_facture[] = $item;
            }

            // Requête pour le logo
            $select_logo = mysqli_query($conn, "SELECT * FROM `test`");
            $fetch_logo = mysqli_num_rows($select_logo) > 0 ? mysqli_fetch_assoc($select_logo) : null;

            // Valider la transaction
            mysqli_commit($conn);

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Vue réussie de la facture',
                'message' => 'La facture a été vue avec succès pour impression.',
                'icon' => '✓',
                'details' => [
                    'Référence' => $fetch_facture['numero_facture'],
                    'Client' => $fetch_facture['Nom_complet'],
                    'Date' => date('d/m/Y H:i')
                ]
            ];

        } catch (Exception $e) {
            mysqli_rollback($conn);

            $_SESSION['notification'] = [
                'type' => 'error',
                'title' => 'Erreur de vue de facture',
                'message' => 'Une erreur s’est produite lors de la vue de la facture : ' . $e->getMessage(),
                'icon' => '✗',
                'details' => [
                    'Référence' => $print_id,
                    'Code erreur' => mysqli_errno($conn)
                ]
            ];
            header('Location: liste_factures.php');
            exit();
        }
    } else {
        header('Location: liste_factures.php');
        exit();
    }

    // Fonction pour convertir le montant en lettres
    function montantEnLettres($montant) {
        $convertisseur = new MontantEnLettres();
        return $convertisseur->convertir($montant);
    }

    // Classe pour la conversion du montant en lettres
    class MontantEnLettres {
        private $unites = array("", "un", "deux", "trois", "quatre", "cinq", "six", "sept", "huit", "neuf");
        private $dizaines = array("", "dix", "vingt", "trente", "quarante", "cinquante", "soixante", "soixante-dix", "quatre-vingt", "quatre-vingt-dix");
        private $centaines = array("", "cent", "deux cents", "trois cents", "quatre cents", "cinq cents", "six cents", "sept cents", "huit cents", "neuf cents");
        private $exceptions = array(
            11 => "onze", 12 => "douze", 13 => "treize", 14 => "quatorze", 15 => "quinze",
            16 => "seize", 17 => "dix-sept", 18 => "dix-huit", 19 => "dix-neuf"
        );

        public function convertir($nombre) {
            if ($nombre == 0) return "zéro";
            
            $partie_entiere = floor($nombre);
            $partie_decimale = round(($nombre - $partie_entiere) * 100);
            
            $texte = $this->convertirNombre($partie_entiere) . " dirhams";
            
            if ($partie_decimale > 0) {
                $texte .= " et " . $this->convertirNombre($partie_decimale) . " centimes";
            }
            
            return ucfirst($texte);
        }

        private function convertirNombre($nombre) {
            if ($nombre < 10) return $this->unites[$nombre];
            if (isset($this->exceptions[$nombre])) return $this->exceptions[$nombre];
            
            if ($nombre < 100) {
                $dizaine = floor($nombre / 10);
                $unite = $nombre % 10;
                
                $texte = $this->dizaines[$dizaine];
                if ($unite > 0) {
                    if ($dizaine == 7 || $dizaine == 9) {
                        $texte .= "-" . $this->exceptions[10 + $unite];
                    } else {
                        $separateur = ($dizaine == 8 && $unite != 0) ? "-" : " et ";
                        $texte .= $separateur . $this->unites[$unite];
                    }
                }
                return $texte;
            }
            
            if ($nombre < 1000) {
                $centaine = floor($nombre / 100);
                $reste = $nombre % 100;
                
                $texte = $this->centaines[$centaine];
                if ($reste > 0) {
                    $texte .= " " . $this->convertirNombre($reste);
                }
                return $texte;
            }
            
            if ($nombre < 1000000) {
                $millier = floor($nombre / 1000);
                $reste = $nombre % 1000;
                
                $texte = $this->convertirNombre($millier) . " mille";
                if ($reste > 0) {
                    $texte .= " " . $this->convertirNombre($reste);
                }
                return $texte;
            }
            
            if ($nombre < 1000000000) {
                $million = floor($nombre / 1000000);
                $reste = $nombre % 1000000;
                
                $texte = $this->convertirNombre($million) . " million" . ($million > 1 ? "s" : "");
                if ($reste > 0) {
                    $texte .= " " . $this->convertirNombre($reste);
                }
                return $texte;
            }
            
            return "nombre trop grand";
        }
    }
    // Fin de la classe MontantEnLettres
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Facture N° <?= htmlspecialchars($fetch_facture['numero_facture'] ?? '') ?></title>
    <style>
        :root {
            --primary-color: #e74c3c;
            --secondary-color: #2c3e50;
            --light-gray: #f5f5f5;
            --medium-gray: #e0e0e0;
            --dark-gray: #777;
            --white: #ffffff;
            --black: #333333;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            color: var(--black);
            background-color: #f9f9f9;
        }
        
        .invoice {
            max-width: 800px;
            margin: 0 auto;
            border: 1px solid var(--medium-gray);
            padding: 30px;
            background-color: var(--white);
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            position: relative;
        }
        
        .logo-container {
            display: flex;
            justify-content: space-around;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--primary-color);
        }
        
        .logo-placeholder {
            width: 316px;
            height: 153px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .invoice-header {
            text-align: end;
        }
        
        .invoice-title {
            color: var(--primary-color);
            font-size: 28px;
            margin: 0;
            font-weight: 700;
            text-transform: uppercase;
        }
        
        .line {
            border-bottom: 1px solid var(--secondary-color);
        }
        
        .company-name {
            font-size: 18px;
            color: var(--secondary-color);
            margin: 5px 0;
            font-weight: 600;
        }
        
        .invoice-number {
            background-color: var(--primary-color);
            color: white;
            padding: 8px 15px;
            display: inline-block;
            border-radius: 4px;
            font-weight: bold;
            margin-top: 10px;
        }
        .invoice-details{
            Width: 100%;
            display: flex;
            align-items: center;
            justify-content: start;
            gap:50px;
        }
        
        .invoice-info {
            display: flex;
            justify-content: space-between;
            margin: 8px 0;
            gap: 20px;
        }
        
        .client-info, .vehicle-info {
            flex: 1;
            padding: 15px;
            background-color: var(--light-gray);
            border-radius: 5px;
            border-left: 4px solid var(--primary-color);
        }
        
        .section-title {
            font-weight: bold;
            margin-bottom: 10px;
            color: var(--secondary-color);
            font-size: 16px;
            text-transform: uppercase;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 25px 0;
            font-size: 14px;
            border: 1px solid var(--medium-gray);
        }
        
        th {
            background-color: var(--secondary-color);
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            border: 1px solid var(--secondary-color);
        }
        
        td {
            padding: 10px;
            border: 1px solid var(--medium-gray);
        }
        td input {
            width: 80%;
            border: none;
            background-color: transparent;
            color: var(--black);
            font-size: 14px;
            padding: 5px;
        }
        td .designation{
            width: 200px;
            border: none;
            background-color: transparent;
            color: var(--black);
            font-size: 14px;
            padding: 5px;
        }
        
        tr:nth-child(even) {
            background-color: var(--light-gray);
        }
        
        .total-section {
            margin-top: 30px;
            text-align: right;
            padding: 20px;
            background-color: var(--light-gray);
            border-radius: 5px;
            border: 1px solid var(--medium-gray);
            display: flex;
            flex-direction: row;
            align-items: start;
            justify-content: space-between;
        }
        .total-test{
            display: flex;
            flex-direction: column;
            align-items: start;
            justify-content:start;
        }
        .total-amount {
            font-weight: bold;
            font-size: 18px;
            color: var(--primary-color);
            margin: 10px 0;
        }
        
        .totals {
            text-align:start;
        }
        
        .totals p {
            margin: 8px 0;
            font-size: 15px;
        }
        
        .footer {
            margin-top: 40px;
            font-size: 12px;
            text-align: center;
            border-top: 1px solid var(--medium-gray);
            padding-top: 15px;
            color: var(--dark-gray);
            line-height: 1.6;
        }
        
        .stamp-placeholder {
            position: absolute;
            right: 30px;
            bottom: 100px;
            width: 120px;
            height: 80px;
            border: 2px dashed var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-color);
            font-style: italic;
            opacity: 0.7;
        }
        
        .watermark {
            position: absolute;
            opacity: 0.1;
            font-size: 120px;
            color: var(--primary-color);
            transform: rotate(-30deg);
            left: 100px;
            top: 300px;
            z-index: -1;
            font-weight: bold;
        }
        
        .notification {
            position: fixed;
            top: 25px;
            right: 25px;
            width: 380px;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            z-index: 10000;
            display: flex;
            align-items: flex-start;
            animation: slideIn 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55);
            font-family: 'Roboto', sans-serif;
            color: white;
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .notification.success {
            background: rgba(76, 175, 80, 0.9);
            border-left: 4px solid #2E7D32;
        }

        .notification.error {
            background: rgba(244, 67, 54, 0.9);
            border-left: 4px solid #C62828;
        }

        .notification-icon {
            font-size: 28px;
            margin-right: 18px;
            flex-shrink: 0;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 18px;
            display: flex;
            align-items: center;
        }

        .notification-message {
            font-size: 15px;
            line-height: 1.5;
            opacity: 0.9;
        }

        .notification-close {
            cursor: pointer;
            margin-left: 15px;
            font-size: 20px;
            opacity: 0.8;
            transition: all 0.3s;
            padding: 5px;
        }

        .notification-close:hover {
            opacity: 1;
            transform: rotate(90deg);
        }

        .notification-timer {
            height: 3px;
            background: rgba(255,255,255,0.3);
            margin-top: 15px;
            border-radius: 3px;
            overflow: hidden;
        }

        .notification-progress {
            height: 100%;
            background: white;
            animation: progress 5s linear forwards;
        }

        .print-button {
            background-color: var(--primary-color);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            margin: 20px auto;
            display: block;
        }

        .print-button:hover {
            background-color: #c0392b;
        }

        /* Styles spécifiques pour l'impression */
        @media print {
            @page {
                size: auto;   /* auto est la valeur initiale */
                margin: 10mm;  /* cela affecte la marge dans les paramètres d'impression */
            }

            body {
                padding: 0;
                margin: 0;
                width: 100%;
                height: auto;
                background: white;
                font-size: 12pt;
                line-height: 1.3;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .invoice {
                width: 95%;
                /* max-width: 100%; */
                margin: auto;
                padding: 10px;
                border: none;
                box-shadow: none;
                page-break-after: avoid;
                position: relative;
            }
            footer {
                position: fixed !important;
                bottom: 0;
                left: 0;
                width: 100%;
                z-index: 1000;
                background-color: white;
            }


            .print-button, .notification {
                display: none !important;
            }

            /* Assure que les bordures des tableaux s'impriment */
            table {
                border-collapse: collapse;
                width: 100%;
                border: 1px solid #000 !important;
            }

            th, td {
                border: 1px solid #000 !important;
                padding: 8px;
            }

            th {
                background-color: #2c3e50 !important;
                color: white !important;
                -webkit-print-color-adjust: exact;
            }

            tr:nth-child(even) {
                background-color: #f5f5f5 !important;
                -webkit-print-color-adjust: exact;
            }

            /* Évite le découpage des éléments */
            .no-break {
                page-break-inside: avoid;
            }

            /* Gestion des sauts de page */
            .page-break {
                page-break-before: always;
            }

            /* Afficher les numéros de page */
            .page-number:after {
                content: counter(page);
            }

            .page-total:after {
                content: counter(pages);
            }

            /* Pied de page sur chaque page */
            @page {
                @bottom-right {
                    content: "Page " counter(page) " sur " counter(pages);
                    font-size: 10pt;
                }
            }

            /* Masquer les éléments inutiles à l'impression */
            .no-print {
                display: none !important;
            }

            /* Ajustement des marges pour le contenu */
            .content-block {
                margin-bottom: 15mm;
            }

            /* Ajustement de la taille de police pour l'impression */
            .total-amount, .totals p {
                font-size: 14pt !important;
            }

            /* Ajustement du filigrane */
            .watermark {
                font-size: 80pt;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%) rotate(-30deg);
                opacity: 0.05;
            }
        }

        /* Pour les éléments qui ne doivent apparaître qu'à l'écran */
        .screen-only {
            display: block;
        }

        @media print {
            .screen-only {
                display: none !important;
            }
        }

        /* Pour les éléments qui ne doivent apparaître qu'à l'impression */
        .print-only {
            display: none;
        }

        @media print {
            .print-only {
                display: block !important;
            }
        }

        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        @keyframes fadeOut {
            from { opacity: 1; transform: translateX(0); }
            to { opacity: 0; transform: translateX(100%); }
        }

        @keyframes progress {
            from { width: 100%; }
            to { width: 0%; }
        }
    </style>
</head>
<body>
    <?php if(isset($_SESSION['notification'])): ?>
        <div class="notification <?= $_SESSION['notification']['type'] ?>" id="notification">
            <span class="notification-icon"><?= $_SESSION['notification']['icon'] ?></span>
            <div class="notification-content">
                <div class="notification-title">
                    <?= $_SESSION['notification']['title'] ?>
                    <span class="notification-close" onclick="hideNotification()">×</span>
                </div>
                <div class="notification-message"><?= $_SESSION['notification']['message'] ?></div>
                <div class="notification-timer">
                    <div class="notification-progress"></div>
                </div>
            </div>
        </div>
    <?php unset($_SESSION['notification']); endif; ?>
<!-- في بداية النموذج -->
<form action="mes_a_jour_patron.php" method="POST">
        <input type="hidden" name="facture_id" value="<?= $fetch_facture['facture_id'] ?>">
        <input type="hidden" name="client_id" value="<?= $fetch_facture['client_id'] ?>">
        <input type="hidden" name="voiture_id" value="<?= $fetch_facture['voiture_id'] ?>">
    <div class="invoice no-break">
        <div class="watermark">FACTURE</div>
        
        <div class="logo-container">
            <div class="logo-placeholder">
                <?php if(!empty($logo_image)): ?>
                    <img src="data:image/jpeg;base64,<?= base64_encode($logo_image) ?>" alt="Logo" style="max-width: 100%; max-height: 100%;">
                <?php else: ?>
                    <img src="images/logo.ico" alt="Logo par défaut" style="max-width: 100%; max-height: 100%;">
                <?php endif; ?>
            </div>
            <div class="invoice-header">
                <h1 class="invoice-title">Facture</h1>
                <div class="company-name">Diagnostique Auto Service Rapide</div>
                <div class="invoice-number">N° <input type="text" name="numero_facture" value="<?= htmlspecialchars($fetch_facture['numero_facture'] ?? '') ?>"></div>
            </div>
        </div>
        <div class="invoice-details no-break">
            <p><strong>Date: </strong><input type="text" name="date_creation" value="<?= date('d/m/Y', strtotime($fetch_facture['date_creation'])) ?>"></p>
            <?php if (!empty($fetch_facture['ice'])): ?>
                <p><strong>ICE: </strong><input type="text" name="ice" value="<?= htmlspecialchars($fetch_facture['ice']) ?>"></p>
            <?php endif; ?>
        </div>
        
        <div class="invoice-info no-break">
            <div class="client-info">
                <div class="section-title line">Client</div>
                <p><strong>Nom complet:</strong> <input type="text" name="nom_complet" value="<?= htmlspecialchars($fetch_facture['Nom_complet'] ?? '') ?>"></p>
                <p><strong>Téléphone:</strong> <input type="text" name="telephone" value="<?= htmlspecialchars($fetch_facture['Telephone'] ?? '') ?>"></p>
            </div>
            
            <div class="vehicle-info">
                <div class="section-title line">Véhicule</div>
                <p><strong>Marque:</strong> <input type="text" name="marque" value="<?= htmlspecialchars($fetch_facture['marque'] ?? '') ?>"></p>
                <p><strong>Immatriculation:</strong> <input type="text" name="matricule" value="<?= htmlspecialchars($fetch_facture['matricule'] ?? '') ?>"></p>
            </div>
        </div>
        
        <div class="section-title no-break">Détails des prestations</div>
        
        <table class="no-break">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Qté</th>
                    <th>P.U. HT</th>
                    <th>TVA</th>
                    <th>Remise</th>
                    <th>Montant HT</th>
                    <th>Montant TTC</th>
                </tr>
            </thead>
            <tbody>
                <?php if(!empty($items_facture)): ?>
                    <?php foreach($items_facture as $item): ?>
                        <?php
                            $montantHT = $item['quantite'] * $item['prix_unitaire'];
                            $montantTVA = $montantHT * ($item['taux_tva'] / 100);
                            $montantTTC = $montantHT + $montantTVA - $item['montant_remise'];
                        ?>
                        <tr>
                            <td><input class="designation" type="text" name="designation" value="<?= htmlspecialchars($item['designation_complete'] ?? $item['designation']) ?>"></td>
                            <td><input type="text" name="quantite" value="<?= number_format($item['quantite'], 2, ',', ' ') ?>"></td>
                            <td><input type="text" name="prix_unitaire" value="<?= number_format($item['prix_unitaire'], 2, ',', ' ') ?>"></td>
                            <td><input type="text" name="taux_tva" value="<?= number_format($item['taux_tva'], 2, ',', ' ') ?>%"></td>
                            <td><input type="text" name="montant_remise" value="<?= number_format($item['montant_remise'], 2, ',', ' ') ?>"></td>
                            <td><input type="text" name="montant_ht" value="<?= number_format($montantHT, 2, ',', ' ') ?>"></td>
                            <td><input type="text" name="montant_ttc" value="<?= number_format($montantTTC, 2, ',', ' ') ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align: center;">Aucun article trouvé pour cette facture</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="total-section no-break">
            <div class="total-test">
                <div class="total-amount">ARRÊTÉ LA PRÉSENTE FACTURE À LA SOMME DE :</div>
                <p style="font-style: italic;"><?= montantEnLettres($fetch_facture['total_ttc']) ?></p>
            </div>
            
            <div class="totals">
                <p><strong>TOTAL H.T : <?= number_format($fetch_facture['total_ht'], 2, ',', ' ') ?> DH</strong></p>
                <p><strong>TOTAL TVA : <?= number_format($fetch_facture['total_tva'], 2, ',', ' ') ?> DH</strong></p>
                
                <?php if($fetch_facture['remise_globale'] > 0): ?>
                    <p><strong>Remise globale : <?= number_format($fetch_facture['remise_globale'], 2, ',', ' ') ?>%</strong></p>
                    <p><strong>Total après remise : <?= number_format($fetch_facture['total_apres_remise'], 2, ',', ' ') ?> DH</strong></p>
                <?php endif; ?>
                
                <p style="font-size: 18px; color: var(--primary-color);">
                    <strong>TOTAL TTC : <?= number_format($fetch_facture['total_ttc'], 2, ',', ' ') ?> DH</strong>
                </p>
            </div>
        </div>
                
        <div class="footer no-break">
            <div class="footer-content">
                <p><strong>Siège social :</strong> C/O N°130 BLOC 25 AVENUE MINOUSA HAY EL FARAH AGADIR | <strong>ICE :</strong> 003664343000023</p>
                <p><strong>RC :</strong> 62425/AGADIR | <strong>TP :</strong> 55005511 | <strong>IF :</strong> 66219509 | <strong>Tel :</strong> 06 72 42 26 76</p>
                <p style="margin-top: 15px;">Merci pour votre confiance !</p>
            </div>
        </div>
    </div>

    <div style="width:100%;height:30px;position:relative;display:flex;align-items:center;justify-content:center;margin-top:20px;">
        <a style="text-decoration:none;display:inline-block;margin:51px;" class="print-button screen-only" href="Gestion_facture_patron.php" >Annuler</a>
        <button style="background-color:green;color: white;margin:0;" type="submit" name="submit_update" class="print-button screen-only">Enregistrer</button>
    </div>
</form>
    <!-- javaScript -->
     <script src="js/print.js"></script>
</body>
</html>