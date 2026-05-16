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
    
        // Vérifier et valider l'ID de facture
    if (isset($_GET['update_pai']) && is_numeric($_GET['update_pai'])) {
        $paiement_id = intval($_GET['update_pai']);

        // Démarrer la transaction
        mysqli_begin_transaction($conn);

        // جلب بيانات الدفع
        $stmt = $conn->prepare("
        SELECT p.*, f.numero_facture, f.total_ttc, f.montant_restant, 
            c.Nome AS client_nom, c.Prenom AS client_prenom, c.Telephone,
            a.Nome AS admin_nom, a.Prenom AS admin_prenom
        FROM paiements p
        JOIN facture f ON p.facture_id = f.facture_id
        JOIN client c ON f.client_id = c.client_id
        JOIN admin a ON p.admin_id = a.admin_id
        WHERE p.paiement_id = ?
        ");
        $stmt->bind_param("i", $paiement_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if($result->num_rows == 0) {
            header('location:Gestion_bon_reparation_patron.php');
            exit();
        }
        $paiement = $result->fetch_assoc();

        $stmt->close();

            $_SESSION['notification'] = [
                'type' => 'success',
                'title' => 'Voir reçu de Paiement réussie',
                'message' => 'Voir de Reçu de Paiement avec succès',
                'icon' => '✓',
                'details' => [
                    'Référence Reçu de Paiement' => $paiement_id,
                    'Date' => date('d/m/Y H:i')
                ]
            ];

    } else {
            header('location:Gestion_bon_reparation_patron.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="js/dashbord.js"></script>
    <title>Bon de Reparation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-red: #e74c3c;
            --dark-gray: #333333;
            --medium-gray: #666666;
            --light-gray: #f5f5f5;
            --white: #ffffff;
            --black: #000000;
        }

        body {
            font-family: 'Arial', sans-serif;
            background-color: #f9f9f9;
            margin: 0;
            padding: 20px;
            color: var(--dark-gray);
        }

        .bon-container {
            max-width: 800px;
            margin: 0 auto;
            background-color: var(--white);
            border: 1px solid #ddd;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            padding: 30px;
            position: relative;
        }

        .bon-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-direction:row;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--primary-red);
        }

        .logo-container {
            width: 150px;
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logo-container img {
            max-width: 100%;
            max-height: 100%;
        }

        .bon-title {
            text-align: center;
            flex-grow: 1;
        }

        .bon-title h1 {
            color: var(--primary-red);
            margin: 0;
            font-size: 24px;
        }

        .bon-title p {
            margin: 5px 0 0;
            color: var(--medium-gray);
            font-size: 14px;
        }

        .bon-number {
            background-color: var(--primary-red);
            color: white;
            padding: 5px 15px;
            border-radius: 4px;
            font-weight: bold;
        }

        .bon-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-section {
            background-color: var(--light-gray);
            padding: 15px;
            border-radius: 5px;
        }

        .info-section h3 {
            margin-top: 0;
            color: var(--primary-red);
            font-size: 16px;
            border-bottom: 1px solid #ddd;
            padding-bottom: 8px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .info-label {
            font-weight: bold;
            color: var(--medium-gray);
        }

        .info-value {
            text-align: right;
        }

        .payment-details {
            margin: 30px 0;
            border: 1px solid #eee;
            border-radius: 5px;
            overflow: hidden;
        }

        .payment-table {
            width: 100%;
            border-collapse: collapse;
        }

        .payment-table th {
            background-color: var(--primary-red);
            color: white;
            padding: 12px;
            text-align: left;
        }

        .payment-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
        }

        .payment-table tr:nth-child(even) {
            background-color: var(--light-gray);
        }

        .total-row {
            font-weight: bold;
            background-color: #f0f0f0 !important;
        }

        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px dashed #ccc;
        }

        .signature-box {
            width: 250px;
            text-align: center;
        }

        .signature-line {
            border-top: 1px solid var(--dark-gray);
            margin-top: 60px;
            padding-top: 5px;
        }

        .footer-note {
            margin-top: 30px;
            font-size: 12px;
            color: var(--medium-gray);
            text-align: center;
            border-top: 1px solid #eee;
            padding-top: 15px;
        }

        .print-btn {
            display: block;
            margin: 20px auto;
            background-color: var(--primary-red);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
        }

        @media print {
            body {
                background-color: white;
                padding: 0;
            }
            
            .print-btn {
                display: none;
            }
            
            .bon-container {
                box-shadow: none;
                border: none;
                padding: 0;
            }
        }

        @media (max-width: 768px) {
            .bon-info {
                grid-template-columns: 1fr;
            }
            
            .bon-header {
                flex-direction: column;
                text-align: center;
            }
            
            .logo-container {
                margin-bottom: 15px;
            }
            
            .signature-section {
                flex-direction: column;
                align-items: center;
            }
            
            .signature-box {
                margin-bottom: 30px;
            }
        }
         /* أنماط الإشعارات */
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
        .annuler{
            background-color:red;
            color:#fff;
            padding:10px 30px;
            border-radius:10px;
            border:1px solid red;
            text-decoration:none;
            margin: 0 20px 0 0;
            transition: 0.3s;
        }
        .annuler:hover{
            border:1px solid red;
            background-color:#f5f5f5;
            color:red;
        }
        .submit{
            background-color:green;
            color:#fff;
            padding:12px 30px;
            border-radius:10px;
            border:1px solid green;
            transition: 0.3s;
        }
        .submit:hover{
            border:1px solid green;
            background-color:#f5f5f5;
            color:green;
        }
    </style>
</head>
<body>
    <div class="bon-container">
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
        <!-- En-tête du reçu -->
    <form action="mes_a_jour_bon_patron.php" method="POST">
        <input type="hidden" name="facture_id" value="<?= htmlspecialchars($paiement['facture_id']) ?>">
        <input type="hidden" name="paiement_id" value="<?= htmlspecialchars($paiement['paiement_id']) ?>">
        <div class="bon-header">
            <div class="logo-container">
                <?php if($logo_image): ?>
                    <img src="data:image/jpeg;base64,<?= base64_encode($logo_image) ?>" alt="logo">
                <?php else: ?>
                    <h3>Atelier Automobile</h3>
                <?php endif; ?>
            </div>
            
            <div class="bon-title">
                <h1>Reçu de Paiement</h1>
                <p>Receipt for Payment</p>
            </div>
            
            <div class="bon-number">
                N°: <?= $paiement_id ?>
            </div>
        </div>
        <!-- Informations sur la facture et le client -->
        <div class="bon-info">
            <div class="info-section">
                <h3><i class="fas fa-user"></i> Informations Client</h3>
                <div class="info-row">
                    <span class="info-label">Nom complet :</span>
                    <span class="info-value"><input type="text" name="client_nom" value="<?= htmlspecialchars($paiement['client_nom']  ?? '')?>"> <input type="text" name="client_prenom" value="<?= htmlspecialchars($paiement['client_prenom']  ?? '') ?>"></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Téléphone :</span>
                    <span class="info-value"><input type="text" name="Telephone" value="<?= htmlspecialchars($paiement['Telephone']  ?? '') ?>"></span>
                </div>
            </div>
            
            <div class="info-section">
                <h3><i class="fas fa-file-invoice"></i> Informations Facture</h3>
                <div class="info-row">
                    <span class="info-label">Numéro de Facture :</span>
                    <span class="info-value"><?= htmlspecialchars($paiement['numero_facture']  ?? '') ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Date de Paiement :</span>
                    <span class="info-value"><input type="datetime-local" name="created_at" value="<?= date('Y-m-d\TH:i', strtotime($paiement['created_at'])) ?>"></span>
                </div>
            </div>
        </div>
        
        <!-- Détails du paiement -->
        <div class="payment-details">
            <table class="payment-table">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Montant (DH)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Paiement pour la facture N° <?= $paiement['numero_facture']  ?? '' ?></td>
                        <td><?= number_format($paiement['montant'], 2, ',', ' ') ?></td>
                    </tr>
                    <tr class="total-row">
                        <td>Montant Payé</td>
                        <td><input type="number" step="0.01" name="montant" value="<?= htmlspecialchars($paiement['montant']) ?>"></td>
                    </tr>
                    <tr>
                        <td>Moyen de Paiement</td>
                        <td>
                            <select name="mode_paiement" id="mode_paiement" style="width:155px;" required>
                                <option value="espèces" <?= ($paiement['mode_paiement'] ?? '') === 'espèces' ? 'selected' : '' ?>>Espèces</option>
                                <option value="carte" <?= ($paiement['mode_paiement'] ?? '') === 'carte' ? 'selected' : '' ?>>Carte Bancaire</option>
                                <option value="virement" <?= ($paiement['mode_paiement'] ?? '') === 'virement' ? 'selected' : '' ?>>Virement Bancaire</option>
                                <option value="chèque" <?= ($paiement['mode_paiement'] ?? '') === 'chèque' ? 'selected' : '' ?>>Chèque</option>
                                <option value="autre" <?= ($paiement['mode_paiement'] ?? '') === 'autre' ? 'selected' : '' ?>>Autre moyen</option>
                            </select>

                            <!-- input لرقم الشيك يظهر عند اختيار chèque -->
                            <div id="cheque_number_container" style="margin-top:10px; display:none;">
                                <label for="cheque_number">Numéro du chèque :</label>
                                <input 
                                    type="text" 
                                    name="details" 
                                    id="cheque_number" 
                                    style="width:200px;height:30px;" 
                                    placeholder="Entrez le numéro"
                                    value="<?= htmlspecialchars($paiement['mode_paiement'] ?? '') === 'chèque' ? htmlspecialchars($paiement['details'] ?? '') : '' ?>"
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- État du solde -->
        <div class="info-section">
            <h3><i class="fas fa-info-circle"></i> État du Solde</h3>
            <div class="info-row">
                <span class="info-label">Montant Restant :</span>
                <span class="info-value"><input type="text" name="resete" value="<?= number_format($paiement['resete'], 2, ',', ' ') ?>"> DH</span>
            </div>
            <div class="info-row">
                <span class="info-label">Montant Total de la Facture :</span>
                <span class="info-value"><input type="text" name="total_ttc" value="<?= number_format($paiement['total_ttc'], 2, ',', ' ') ?>"> DH</span>
            </div>
        </div>
        
        <!-- Signatures -->
        <div class="signature-section">
            <div class="signature-box">
                <p>Signature de l'Administrateur : <?= htmlspecialchars($paiement['admin_nom'] . ' ' . $paiement['admin_prenom']  ?? '') ?></p>
                <div class="signature-line"></div>
            </div>
            
            <div class="signature-box">
                <p>Signature du Client</p>
                <div class="signature-line"></div>
            </div>
        </div>
        
        <!-- Notes -->
        <div class="footer-note">
            <p><strong>Siège social :</strong> C/O N°130 BLOC 25 AVENUE MINOUSA HAY EL FARAH AGADIR | <strong>ICE :</strong> 003664343000023</p>
            <p><strong>RC :</strong> 62425/AGADIR | <strong>TP :</strong> 55005511 | <strong>IF :</strong> 66219509 | <strong>Tel :</strong> 06 72 42 26 76</p>
            <p style="margin-top: 15px;">Merci pour votre confiance !</p>
        </div>
      </div>
      <div style="width:100%;height:30px;position:relative;display:flex;align-items:center;justify-content:center;margin-top:20px;">
        <a class="annuler" href="Gestion_bon_reparation_patron.php" >Annuler</a>
        <button type="submit" name="submit_update" class="submit">Mies à jour</button>
    </div>
    </form>

    <script>
        // إخفاء الإشعار بعد 5 ثواني تلقائياً
        const notification = document.getElementById('notification');
        let timer;

        if (notification) {
            function hideNotification() {
                notification.style.animation = 'fadeOut 0.5s forwards';
                setTimeout(() => notification.remove(), 500);
                clearTimeout(timer);
            }

            timer = setTimeout(hideNotification, 5000);

            document.addEventListener('click', (e) => {
                if (!notification.contains(e.target)) {
                    hideNotification();
                }
            });
        }
        // la parter add entre le numero de cheque
            document.addEventListener("DOMContentLoaded", function () {
                var modeSelect = document.getElementById("mode_paiement");
                var chequeContainer = document.getElementById("cheque_number_container");
                var chequeInput = document.getElementById("cheque_number");

                function toggleChequeField() {
                    if (modeSelect.value === "chèque") {
                        chequeContainer.style.display = "block";
                    } else {
                        chequeContainer.style.display = "none";
                        chequeInput.value = ""; 
                    }
                }

                modeSelect.addEventListener("change", toggleChequeField);
                toggleChequeField();
            });
    </script>
</body>
</html>