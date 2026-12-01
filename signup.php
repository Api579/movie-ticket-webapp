<?php
require 'bootstrap.php';

if (current_member_id() !== null) {
    redirect('home.php');  // already logged in
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $email = strtolower(trim($_POST['email'] ?? ''));   // stored lower-case: one account per email
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['passwordConfirm'] ?? '';

    // Server-side validation: the same rules as formvalidation.js, enforced where they can't be skipped
    $error = null;
    if ($email === '' || $username === '' || $password === '' || $passwordConfirm === '') {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)) {
        $error = "Username must be 3-32 characters: letters, numbers or underscore.";
    } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $error = "Password must be at least 10 characters with both letters and numbers.";
    } elseif ($password !== $passwordConfirm) {
        $error = "Passwords do not match.";
    } else {
        $check = $dbconnect->prepare("SELECT 1 FROM members WHERE username = ? OR email = ?");
        $check->bind_param("ss", $username, $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Username or email already exists.";
        }
        $check->close();
    }

    if ($error === null) {
        $hashedpassword = password_hash($password, PASSWORD_DEFAULT);
        $statement = $dbconnect->prepare("INSERT INTO members (username, email, password) VALUES (?, ?, ?)");
        $statement->bind_param("sss", $username, $email, $hashedpassword);
        try {
            $statement->execute();
            flash('success', 'Sign up successful! Please log in.');
            redirect('login.php');
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1062) {
                throw $e;
            }
            // Someone took the username between our check and the insert
            $error = "Username or email already exists.";
        }
    }

    // Keep what they typed (except passwords) so they don't have to start over
    flash('error', $error);
    $_SESSION['old_signup'] = ['email' => $email, 'username' => $username];
    redirect('signup.php');
}

$old = $_SESSION['old_signup'] ?? ['email' => '', 'username' => ''];
unset($_SESSION['old_signup']);

$page_title = 'Sign Up';
require 'header.php';
?>
  <div class="login-signup">
    <h1>Sign Up</h1>

    <!-- formvalidation.js shows errors here (instead of alert pop-ups) -->
    <div id="formError" class="flash flash-error" role="alert" hidden></div>

    <form id="signupForm" method="post" action="signup.php" novalidate>
      <?= csrf_field() ?>
      <label for="email">E-mail:</label>
      <input type="email" name="email" id="email" autocomplete="email"
             value="<?= e($old['email']) ?>" placeholder="Enter your email">

      <label for="username">Username:</label>
      <input type="text" name="username" id="username" autocomplete="username"
             value="<?= e($old['username']) ?>" placeholder="3-32 letters, numbers or _">

      <label for="password">Password:</label>
      <input type="password" name="password" id="password" autocomplete="new-password"
             placeholder="At least 10 characters">

      <label for="passwordConfirm">Re-enter Password:</label>
      <input type="password" name="passwordConfirm" id="passwordConfirm" autocomplete="new-password"
             placeholder="Confirm your password">

      <input type="submit" value="Sign Up" class="btn">
    </form>

    <div class="bottom">
      <p>Already have an account? <a href="login.php">Log in</a></p>
    </div>
  </div>
  <script src="formvalidation.js"></script>
<?php require 'footer.php'; ?>
