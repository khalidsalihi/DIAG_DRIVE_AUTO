<?php
    // ملف Config.php المعدل
    $conn = new mysqli('localhost', 'root', '', 'diag_drive');
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // تعريف الثوابت من اتصال قاعدة البيانات الحالي
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'diag_drive');

    // Dossier de sauvegarde
    define('BACKUP_DIR', __DIR__ . '/backups/');

    // Vérifier si le dossier de sauvegarde existe, sinon le créer
    if (!file_exists(BACKUP_DIR)) {
        if (!mkdir(BACKUP_DIR, 0755, true)) {
            die("Failed to create backup directory");
        }
    }

    // Traitement des actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'backup':
                $result = backupDatabase();
                break;
                
            case 'export':
                $result = exportData();
                break;
                
            case 'restore':
                $result = restoreDefaults();
                break;
                
            default:
                $result = "Action non reconnue";
        }
        
        // Redirection avec le message de résultat
        header("Location: parameter_patron.php?message=" . urlencode($result));
        exit;
    }

    /**
     * Sauvegarde de la base de données (version محسنة)
     */
    function backupDatabase() {
        global $conn; // استخدام اتصال قاعدة البيانات الموجود
        
        $backupFile = BACKUP_DIR . 'backup-' . date('Y-m-d-H-i-s') . '.sql';
        
        try {
            // الحصول على جميع الجداول
            $tables = array();
            $result = $conn->query("SHOW TABLES");
            while($row = $result->fetch_row()) {
                $tables[] = $row[0];
            }
            
            $output = "";
            foreach($tables as $table) {
                // بنية الجدول
                $output .= "--\n-- Structure de la table `$table`\n--\n";
                $output .= "DROP TABLE IF EXISTS `$table`;\n";
                $create = $conn->query("SHOW CREATE TABLE `$table`")->fetch_row();
                $output .= $create[1] . ";\n\n";
                
                // بيانات الجدول
                $output .= "--\n-- Données de la table `$table`\n--\n";
                $result = $conn->query("SELECT * FROM `$table`");
                
                while($row = $result->fetch_assoc()) {
                    $output .= "INSERT INTO `$table` VALUES(";
                    $values = array();
                    foreach($row as $value) {
                        $values[] = is_null($value) ? 'NULL' : "'" . $conn->real_escape_string($value) . "'";
                    }
                    $output .= implode(', ', $values) . ");\n";
                }
                $output .= "\n";
            }
            
            if (file_put_contents($backupFile, $output)) {
                return "Sauvegarde de la base de données réussie. Fichier: " . basename($backupFile);
            } else {
                return "Échec de l'écriture du fichier de sauvegarde";
            }
        } catch (Exception $e) {
            return "Erreur lors de la sauvegarde: " . $e->getMessage();
        }
    }

    /**
     * Exportation des données en JSON
     */
    function exportData() {
        global $conn;
        
        try {
            $exportData = array();
            $tables = $conn->query("SHOW TABLES")->fetch_all(MYSQLI_NUM);
            
            foreach ($tables as $table) {
                $tableName = $table[0];
                $result = $conn->query("SELECT * FROM `$tableName`");
                if ($result) {
                    $exportData[$tableName] = $result->fetch_all(MYSQLI_ASSOC);
                } else {
                    error_log("Error exporting table $tableName: " . $conn->error);
                }
            }
            
            $exportFile = BACKUP_DIR . 'export-' . date('Y-m-d-H-i-s') . '.json';
            $json = json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            
            if ($json === false) {
                error_log("JSON encode error: " . json_last_error_msg());
                return "Erreur d'encodage JSON";
            }
            
            if (file_put_contents($exportFile, $json)) {
                return "Exportation réussie. Fichier: " . basename($exportFile);
            } else {
                error_log("Failed to write export file");
                return "Échec de l'écriture du fichier";
            }
        } catch (Exception $e) {
            error_log("Export error: " . $e->getMessage());
            return "Erreur: " . $e->getMessage();
        }
    }

    /**
     * Restauration des paramètres par défaut
     */
    function restoreDefaults() {
        global $conn;
        
        try {
            // 1. التحقق من وجود الجدول أولاً
            $result = $conn->query("SHOW TABLES LIKE 'parametres'");
            if ($result->num_rows == 0) {
                return "Table 'parametres' n'existe pas";
            }
            
            // 2. التحقق من وجود الحقل
            $result = $conn->query("SHOW COLUMNS FROM parametres LIKE 'valeur_par_defaut'");
            if ($result->num_rows == 0) {
                return "Champ 'valeur_par_defaut' n'existe pas";
            }
            
            // 3. التنفيذ مع التعامل مع الأخطاء
            if ($conn->query("UPDATE parametres SET valeur = valeur_par_defaut")) {
                return "Restauration réussie";
            } else {
                return "Échec de la mise à jour: " . $conn->error;
            }
        } catch (Exception $e) {
            return "Erreur: " . $e->getMessage();
        }
    }
?>