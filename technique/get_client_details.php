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

    // التحقق من وجود معرف العميل
    if(!isset($_GET['client_id']) || !is_numeric($_GET['client_id'])){
        echo json_encode(['error' => 'ID client invalide']);
        exit();
    }

    $client_id = (int)$_GET['client_id'];

    // جلب بيانات العميل
    $client_query = mysqli_query($conn, "SELECT * FROM client WHERE client_id = $client_id");
    if(mysqli_num_rows($client_query) == 0){
        echo json_encode(['error' => 'Client non trouvé']);
        exit();
    }

    $client = mysqli_fetch_assoc($client_query);

    // جلب البيانات المالية (الفواتير)
    $financial_query = mysqli_query($conn, 
        "SELECT 
            COUNT(*) as invoice_count,
            SUM(total_ttc) as total_ttc,
            SUM(Paye) as amount_paid,
            SUM(total_ttc) - SUM(Paye) as remaining
        FROM facture 
        WHERE client_id = $client_id");

    $financial = mysqli_fetch_assoc($financial_query);

    // إذا لم يكن هناك فواتير
    if($financial['invoice_count'] === null){
        $financial = [
            'invoice_count' => 0,
            'total_ttc' => 0,
            'amount_paid' => 0,
            'remaining' => 0
        ];
    }

    // جلب السيارات
    $vehicles = [];
    $vehicles_query = mysqli_query($conn, "SELECT * FROM voiture WHERE client_id = $client_id");
    while($vehicle = mysqli_fetch_assoc($vehicles_query)){
        $vehicles[] = $vehicle;
    }

    // إرجاع البيانات كـ JSON
    echo json_encode([
        'client' => $client,
        'financial' => $financial,
        'vehicles' => $vehicles
    ]);
?>