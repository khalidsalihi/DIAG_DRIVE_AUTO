<?php
include('Config.php');

if(isset($_POST['submit'])){
   $nome = mysqli_real_escape_string($conn, $_POST['Nome']);
   $prenom = mysqli_real_escape_string($conn, $_POST['Prenom']);
   $telephone = mysqli_real_escape_string($conn, $_POST['Telephone']);
   $email = mysqli_real_escape_string($conn, $_POST['Email']);
   $pass = mysqli_real_escape_string($conn, $_POST['passwords']);

   $select = mysqli_query($conn, "SELECT * FROM `admin` WHERE Email = '$email'") or die('query failed');

   if(mysqli_num_rows($select) > 0){
      $message[] = '<div class="error-message">Cet utilisateur existe déjà!</div>';
   }else{
      mysqli_query($conn, "INSERT INTO `admin`(Nome, Prenom, Telephone, Email, Passwords) VALUES('$nome', '$prenom', '$telephone', '$email', '$pass')") or die('query failed');
      $message[] = '<div class="success-message">Inscription réussie!</div>';
      header('location:login.php');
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
   <title>Inscription - DIAG DRIVE AUTO</title>
   <style>
      :root {
         --primary-color: #e74c3c;
         --primary-dark: #c0392b;
         --primary-light: #ffebee;
         --secondary-color: #3498db;
         --light-gray: #f8f9fa;
         --medium-gray: #e0e0e0;
         --dark-gray: #343a40;
         --white: #ffffff;
         --success-color: #28a745;
         --shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
         --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
      }
      
      * {
         margin: 0;
         padding: 0;
         box-sizing: border-box;
         font-family: 'Poppins', 'Segoe UI', sans-serif;
      }
      
      body {
         background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
         display: flex;
         justify-content: center;
         align-items: center;
         min-height: 100vh;
         padding: 2rem;
      }
      
      .register-container {
         background-color: var(--white);
         width: 100%;
         max-width: 650px;
         padding: 2.5rem;
         border-radius: 16px;
         box-shadow: var(--shadow);
         text-align: center;
         overflow: hidden;
         position: relative;
      }
      
      .register-container::before {
         content: '';
         position: absolute;
         top: 0;
         left: 0;
         width: 100%;
         height: 5px;
         background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
      }
      
      .logo-container {
         margin-bottom: 1.5rem;
         position: relative;
      }
      
      .logo {
         width: 90px;
         height: 90px;
         object-fit: contain;
         margin-bottom: 1rem;
         border-radius: 50%;
         background-color: var(--white);
         padding: 5px;
         border: 3px solid var(--primary-color);
         box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
      }
      
      .register-title {
         color: var(--primary-color);
         font-size: 1.8rem;
         margin-bottom: 0.5rem;
         font-weight: 700;
         letter-spacing: 0.5px;
      }
      
      .register-subtitle {
         color: var(--dark-gray);
         font-size: 0.95rem;
         margin-bottom: 2rem;
         font-weight: 400;
         opacity: 0.8;
      }
      
      .register-form {
         display: grid;
         grid-template-columns: repeat(2, 1fr);
         gap: 1.2rem;
      }
      
      .input-group {
         position: relative;
         text-align: left;
      }
      
      .input-group.full-width {
         grid-column: span 2;
      }
      
      .input-group label {
         display: block;
         margin-bottom: 0.6rem;
         color: var(--dark-gray);
         font-size: 0.9rem;
         font-weight: 500;
      }
      
      .input-group input {
         width: 100%;
         padding: 0.9rem 1.2rem;
         border: 1px solid var(--medium-gray);
         border-radius: 8px;
         font-size: 0.95rem;
         transition: var(--transition);
         background-color: var(--light-gray);
      }
      
      .input-group input:focus {
         outline: none;
         border-color: var(--primary-color);
         box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.2);
         background-color: var(--white);
      }
      
      .btn-submit {
         background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
         color: var(--white);
         border: none;
         padding: 1rem;
         border-radius: 8px;
         cursor: pointer;
         font-size: 1rem;
         font-weight: 600;
         transition: var(--transition);
         grid-column: span 2;
         margin-top: 0.5rem;
         letter-spacing: 0.5px;
         text-transform: uppercase;
         box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
      }
      
      .btn-submit:hover {
         transform: translateY(-3px);
         box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
      }
      
      .login-link {
         grid-column: span 2;
         margin-top: 1.5rem;
         font-size: 0.9rem;
         color: var(--dark-gray);
      }
      
      .login-link a {
         color: var(--primary-color);
         text-decoration: none;
         font-weight: 600;
         transition: var(--transition);
      }
      
      .login-link a:hover {
         color: var(--primary-dark);
         text-decoration: underline;
      }
      
      .error-message {
         background-color: var(--primary-light);
         color: var(--primary-color);
         padding: 0.8rem 1.2rem;
         border-radius: 8px;
         margin-bottom: 1.5rem;
         font-size: 0.9rem;
         border-left: 4px solid var(--primary-color);
         grid-column: span 2;
         text-align: left;
      }
      
      .success-message {
         background-color: rgba(40, 167, 69, 0.1);
         color: var(--success-color);
         padding: 0.8rem 1.2rem;
         border-radius: 8px;
         margin-bottom: 1.5rem;
         font-size: 0.9rem;
         border-left: 4px solid var(--success-color);
         grid-column: span 2;
         text-align: left;
      }
      
      @media (max-width: 768px) {
         .register-form {
            grid-template-columns: 1fr;
         }
         
         .input-group.full-width,
         .btn-submit,
         .login-link {
            grid-column: span 1;
         }
         
         .register-container {
            padding: 1.8rem;
         }
      }
      
      /* Animation */
      @keyframes fadeIn {
         from { opacity: 0; transform: translateY(10px); }
         to { opacity: 1; transform: translateY(0); }
      }
      
      .register-container {
         animation: fadeIn 0.6s ease-out;
      }
   </style>
   <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>

<div class="register-container">
   <div class="logo-container">
      <img src="images/logo.png" alt="DIAG DRIVE AUTO Logo" class="logo">
      <h1 class="register-title">DIAG DRIVE AUTO</h1>
      <p class="register-subtitle">Créez votre compte en quelques étapes simples</p>
   </div>
   
   <?php
   if(isset($message)){
      foreach($message as $msg){
         echo $msg;
      }
   }
   ?>
   
   <form action="" method="post" class="register-form">
      <div class="input-group">
         <label for="Nome">Nom</label>
         <input type="text" id="Nome" name="Nome" placeholder="Votre nom" required>
      </div>
      
      <div class="input-group">
         <label for="Prenom">Prénom</label>
         <input type="text" id="Prenom" name="Prenom" placeholder="Votre prénom" required>
      </div>
      
      <div class="input-group">
         <label for="Telephone">Téléphone</label>
         <input type="tel" id="Telephone" name="Telephone" placeholder="Votre numéro" required>
      </div>
      
      <div class="input-group">
         <label for="Email">Email</label>
         <input type="email" id="Email" name="Email" placeholder="exemple@email.com" required>
      </div>
      
      <div class="input-group full-width">
         <label for="passwords">Mot de passe</label>
         <input type="password" id="passwords" name="passwords" placeholder="Créez un mot de passe sécurisé" required>
      </div>
      
      <button type="submit" name="submit" class="btn-submit">S'inscrire maintenant</button>
      
      <p class="login-link">Vous avez déjà un compte? <a href="login.php">Connectez-vous ici</a></p>
   </form>
</div>

</body>
</html>