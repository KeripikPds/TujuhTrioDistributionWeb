<?php require_once __DIR__ . "/loginRegis.php"; ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - TujuhTrio</title>
  <link rel="stylesheet" href="assets/css/login.css">
</head>
<body>
  <main class="wrapper">
    <div class="brand-box">
      <div class="brand-icon">TT</div>
      <div>
        <h1>TujuhTrio</h1>
        <p>Sistem Distribusi</p>
      </div>
    </div>

    <div class="title-text">
      <h2>Login</h2>
      <p>Masuk menggunakan akun yang sudah terdaftar di database.</p>
    </div>

    <?php if ($error !== '') : ?>
      <div class="alert alert-error" id="serverMessage">
        <?= authEsc($error); ?>
      </div>
    <?php endif; ?>

    <?php if ($success !== '') : ?>
      <div class="alert alert-success" id="serverMessage">
        <?= authEsc($success); ?>
      </div>
    <?php endif; ?>

    <div class="alert alert-error d-none" id="clientMessage"></div>

    <form action="" method="post" class="login" id="loginForm" autocomplete="off" novalidate>
      <div class="field">
        <label for="email">Email</label>
        <input
          type="email"
          id="email"
          name="email"
          placeholder="Masukkan email"
          value="<?= authEsc($emailValue); ?>"
          required>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="password-wrap">
          <input
            type="password"
            id="password"
            name="pass"
            placeholder="Masukkan password"
            required>
          <button type="button" class="toggle-password" id="togglePassword">Lihat</button>
        </div>
      </div>

      <button type="submit" name="Login" class="btn-login">Login</button>
    </form>

   
  </main>

  <script src="js_login.js"></script>
</body>
</html>
