<?php
include('Config.php');
session_start();

if(isset($_POST['submit'])){
   $email = mysqli_real_escape_string($conn, $_POST['email']);
   $pass = mysqli_real_escape_string($conn, $_POST['password']);

   // البحث في جدول Admin أولاً
   $select = mysqli_query($conn, "SELECT * FROM `admin` WHERE Email = '$email' AND Passwords = '$pass'") or die('query failed');

   if(mysqli_num_rows($select) > 0){
      $row = mysqli_fetch_assoc($select);
      
      // إنشاء جلسة مختلفة لكل نوع مستخدم
      if ($row['role'] === 'Admin') {
          $_SESSION['admin_data'] = $row;
          header('location:Dashbord.php');
          exit();
      } elseif ($row['role'] === 'Patron') {
          $_SESSION['patron_data'] = $row;
          header('location:Dashbord_patron.php');
          exit();
      }
   } else {
      $message[] = '<p style="color:red;">Incorrect password or email!</p>';
   }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
   <meta charset="UTF-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <meta name="theme-color" content="hsla(6, 59.40%, 57.50%, 0.20)">
   <title>Connexion - Soremed</title>
   <style>
      :root {
         --primary-red: #e74c3c;
         --dark-red: #c0392b;
         --light-gray: #f5f5f5;
         --medium-gray: #e0e0e0;
         --dark-gray: #333333;
         --white: #ffffff;
         --shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
         --transition: all 0.3s ease;
      }
      
      * {
         margin: 0;
         padding: 0;
         box-sizing: border-box;
         font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      }
      
      body {
         background-color: var(--light-gray);
         display: flex;
         justify-content: center;
         align-items: center;
         min-height: 100vh;
         padding: 20px;
      }
      
      .login-container {
         background-color: var(--white);
         width: 100%;
         max-width: 450px;
         padding: 40px;
         border-radius: 12px;
         box-shadow: var(--shadow);
         text-align: center;
         border: 1px solid var(--medium-gray);
      }
      
      .logo-container {
         margin-bottom: 30px;
      }
      
      .logo {
         width: 100px;
         height: 100px;
         object-fit: contain;
         margin-bottom: 15px;
         border-radius: 50%;
         background-color: var(--light-gray);
         padding: 10px;
         border: 2px solid var(--primary-red);
      }
      
      .login-title {
         color: var(--primary-red);
         font-size: 24px;
         margin-bottom: 5px;
      }
      
      .login-subtitle {
         color: var(--dark-gray);
         font-size: 14px;
         margin-bottom: 30px;
         font-weight: 400;
      }
      
      .login-form {
         display: flex;
         flex-direction: column;
         gap: 20px;
      }
      
      .input-group {
         position: relative;
         text-align: left;
      }
      
      .input-group label {
         display: block;
         margin-bottom: 8px;
         color: var(--dark-gray);
         font-size: 14px;
         font-weight: 500;
      }
      
      .input-group input {
         width: 100%;
         padding: 12px 15px 12px 40px;
         border: 1px solid var(--medium-gray);
         border-radius: 6px;
         font-size: 14px;
         transition: var(--transition);
         background-color: var(--light-gray);
      }
      
      .input-group input:focus {
         outline: none;
         border-color: var(--primary-red);
         box-shadow: 0 0 0 2px rgba(231, 76, 60, 0.1);
      }
      
      .input-icon {
         position: absolute;
         left: 15px;
         top: 38px;
         color: var(--primary-red);
         font-size: 16px;
      }
      
      .btn-group {
         display: flex;
         flex-direction: column;
         gap: 15px;
         margin-top: 10px;
      }
      
      .btn-login {
         background: linear-gradient(135deg, var(--primary-red), var(--dark-red));
         color: var(--white);
         border: none;
         padding: 12px;
         border-radius: 6px;
         cursor: pointer;
         font-size: 16px;
         font-weight: 500;
         transition: var(--transition);
      }
      
      .btn-login:hover {
         transform: translateY(-2px);
         box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
      }
      
      .btn-register {
         background-color: var(--white);
         color: var(--primary-red);
         border: 1px solid var(--primary-red);
         padding: 12px;
         border-radius: 6px;
         cursor: pointer;
         font-size: 16px;
         font-weight: 500;
         transition: var(--transition);
         text-decoration: none;
      }
      
      .btn-register:hover {
         background-color: var(--primary-red);
         color: var(--white);
      }
      
      .message {
         background-color: #ffeeee;
         color: var(--primary-red);
         padding: 10px 15px;
         border-radius: 6px;
         margin-bottom: 20px;
         font-size: 14px;
         border-left: 3px solid var(--primary-red);
      }
      
      @media (max-width: 480px) {
         .login-container {
            padding: 30px 20px;
         }
      }
   </style>
</head>
<body>

<div class="login-container">
   <div class="logo-container">
      <!-- استبدل هذا بمصدر شعار شركتك -->
      <img src="images/logo.png" alt="DIAG DRIVE AUTO Logo" class="logo">
      <h1 class="login-title">DIAG DRIVE AUTO</h1>
      <p class="login-subtitle">Entrez vos identifiants de connexion</p>
   </div>
   
   <?php
   if(isset($message)){
      foreach($message as $msg){
         echo '<div class="message" onclick="this.remove();">'.$msg.'</div>';
      }
   }
   ?>
   
   <form action="" method="post" class="login-form">
      <div class="input-group">
         <label for="email">Email</label>
         <i class="input-icon">✉️</i>
         <input type="email" id="email" name="email" placeholder="Votre adresse email" required>
      </div>
      
      <div class="input-group">
         <label for="password">Mot de passe</label>
         <i class="input-icon">🔒</i>
         <input type="password" id="password" name="password" placeholder="Votre mot de passe" required>
      </div>
      
      <div class="btn-group">
         <button type="submit" name="submit" class="btn-login">Connexion</button>
         <a href="#" class="btn-register">Créer un compte</a>
      </div>
         <!-- <a href="register.php" class="btn-register">Créer un compte</a> -->
   </form>
</div>

</body>
</html>