<?php $todayIso = date('Y-m-d'); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>BandMate | Sign up</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap">

<style>
  :root {
    --bg: #0b0f14;
    --text: #e7eef7;
    --muted: #a7b4c8;
    --line: rgba(255,255,255,.08);
    --accent: #6ee7b7;
    --accent-2: #60a5fa;
    --ring: rgba(110,231,183,.25);
  }
  * { box-sizing: border-box; }
  html, body { height: 100%; }
  body {
    margin: 0;
    font-family: 'Poppins', system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
    color: var(--text);
    background:
      radial-gradient(1200px 800px at -10% -20%, rgba(96,165,250,.14), transparent 60%),
      radial-gradient(1000px 700px at 110% -10%, rgba(110,231,183,.10), transparent 60%),
      var(--bg);
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
    padding: 24px;
    min-height: 100vh;
    background-repeat: no-repeat;
  }
  .nav { position: fixed; top: 0; left: 0; right: 0; z-index: 30; display: flex; justify-content: space-between; align-items: center; padding: 16px 24px; background: rgba(11,15,20,.5); border-bottom: 1px solid var(--line); backdrop-filter: blur(8px); }
  .brand { display: flex; gap: 10px; align-items: center; font-weight: 700; }
  .brand i { color: var(--accent-2); }
  .container { width: 100%; max-width: 520px; margin: 64px auto 32px; background: linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02)); border: 1px solid var(--line); border-radius: 16px; padding: 24px; box-shadow: 0 12px 30px -20px rgba(0,0,0,.8); }
  h2 { text-align: center; margin: 8px 0 6px; }
  p.sub { text-align: center; color: var(--muted); margin: 0 0 14px; }
  hr { border: none; border-top: 1px solid var(--line); margin: 8px 0 16px; }
  input, select { width: 100%; padding: 12px 14px; margin: 6px 0; border: 1px solid var(--line); border-radius: 10px; background: rgba(255,255,255,.04); color: var(--text); outline: none; transition: .2s; }
  select option { color: #0b0f14; background: #ffffff; }
  input:focus, select:focus { border-color: rgba(96,165,250,.45); box-shadow: 0 0 0 3px rgba(96,165,250,.15); }
  label { color: var(--text); font-size: .9rem; margin-top: 6px; display: inline-block; }
  .gender-select { margin: 6px 0 12px; }

  .checkbox-container { display: grid; grid-template-columns: 18px 1fr; width: 100%; align-items: start; font-size: 14px; color: var(--muted); column-gap: 10px; margin-top: 12px; }
  .checkbox-container input[type="checkbox"] { accent-color: var(--accent-2); margin-top: 3px; }
  .checkbox-container .checkbox { line-height: 1.5; margin: 0; }
  .checkbox-container a { color: var(--accent-2); text-decoration: none; }
  .checkbox-container a:hover { text-decoration: underline; }
  .btn { width: 100%; padding: 12px 16px; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; transition: .2s; margin-top: 12px; }
  .btn.primary { background: linear-gradient(135deg, var(--accent-2), var(--accent)); color: #0b0f14; box-shadow: 0 8px 22px -10px var(--ring); }
  .btn.primary:hover { filter: brightness(1.05); transform: translateY(-1px); }
  .login-link { text-align: center; margin-top: 10px; color: var(--muted); }
  .login-link a { color: var(--accent-2); text-decoration: none; }
  .login-link a:hover { text-decoration: underline; }
  .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); display: none; align-items: center; justify-content: center; }
  .modal-content { background: #0f1420; color: var(--text); padding: 20px; border-radius: 12px; width: 320px; text-align: center; border: 1px solid var(--line); }
  .modal .btn { width: auto; }
  .field { position: relative; }
  .field i { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); cursor: pointer; }
  .eye { color: var(--muted); }
</style>
</head>
<body>

  <header class="nav">
    <div class="brand"><i class="fa-solid fa-music"></i> <span>BandMate</span></div>
    <div><a href="landingpage.php" style="color: var(--muted); text-decoration: none;">Back to Site</a></div>
  </header>

  <div class="container" style="margin-bottom: 32px;">
    <h2 class="heading">Create your account</h2>
      <p class="sub">Sign up and register to unlock the best experience.</p>
      <hr>

      <form id="signupForm" class="form" action="verify_signup.php" method="POST">
        <input type="text" name="fName" placeholder="First Name" required>
        <input type="text" name="lName" placeholder="Last Name" required>
        <input type="email" name="email" placeholder="Email" required>
        <input type="tel" name="phonenumber" placeholder="Contact Number" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" title="Enter exactly 11 digits" required>
        
        <label>Birthday</label>
        <input type="date" name="birthday" placeholder="Birthday" required max="<?php echo $todayIso; ?>">
          
        <label for="gender">Gender</label>
        <select name="gender" id="gender" class="gender-select" required>
          <option value="" disabled selected>Select gender</option>
          <option value="Female">Female</option>
          <option value="Male">Male</option>
          <option value="Other">Other</option>
          <option value="Prefer not to say">Prefer not to say</option>
        </select>

          <div class="field input">
            <input type="text" name="username" placeholder="Username" required>
          </div>
          <div class="field">
            <input type="password" name="password" placeholder="Password" required>
            <i class="fa-solid fa-eye eye"></i>
          </div>
          <div class="field">
            <input type="password" name="confirm_password" placeholder="Confirm Password" required>
            <i class="fa-solid fa-eye eye"></i>
          </div>

          <label class="checkbox-container">
            <input type="checkbox" name="terms" required>
            <span class="checkbox">By signing up you agree to our <a href="#" title="Read Terms and Conditions">Terms and Conditions</a> and <a href="#" title="Read Privacy Policy">Privacy Policy</a>.</span>
          </label>

          <button type="submit" name="signUp" class="btn primary">Sign Up</button>

          <p class="login-link">Already have an account? <a href="login.php">Login</a></p>
      </form>
  </div>

  <div id="successModal" class="modal">
    <div class="modal-content">
      <h3>Successfully registered</h3>
      <p>Welcome to BandMate. You can now log in.</p>
      <button class="btn primary" onclick="redirectToLogin()">OK</button>
    </div>
  </div>

  <script>
  const signupForm = document.getElementById("signupForm");
  const passwordField = signupForm.querySelector("input[name='password']");
  const confirmPasswordField = signupForm.querySelector("input[name='confirm_password']");
  const phoneField = signupForm.querySelector("input[name='phonenumber']");

  // Allow only digits and up to 11 chars on input
  phoneField.addEventListener('input', () => {
    phoneField.value = phoneField.value.replace(/\D/g, '').slice(0, 11);
  });

  function strongPassword(p){
    // Relaxed: at least 8 chars, must include letters and numbers (special/uppercase not required)
    return /^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d]{8,}$/.test(p);
  }

  signupForm.addEventListener("submit", function (event) {
    // Phone validation
    const phone = (phoneField.value||'').trim();
    if (!/^\d{11}$/.test(phone)) {
      event.preventDefault();
      alert("Contact Number must be exactly 11 digits (numbers only).");
      phoneField.focus();
      return;
    }
    // Passwords match
    if (passwordField.value !== confirmPasswordField.value) {
      event.preventDefault();
      alert("Passwords do not match. Please confirm your password.");
      return;
    }
    // Strength
    if (!strongPassword(passwordField.value)) {
      event.preventDefault();
      alert("Password must be at least 8 characters and include both letters and numbers.");
      passwordField.focus();
    }
  });

  const togglePasswordVisibility = (toggleIcon, passwordInput) => {
    if (!toggleIcon || !passwordInput) return;
    toggleIcon.addEventListener("click", () => {
      if (passwordInput.type === "password") {
        passwordInput.type = "text";
        toggleIcon.classList.remove("fa-eye");
        toggleIcon.classList.add("fa-eye-slash");
      } else {
        passwordInput.type = "password";
        toggleIcon.classList.remove("fa-eye-slash");
        toggleIcon.classList.add("fa-eye");
      }
    });
  };

  const passwordToggleIcon = signupForm.querySelector("input[name='password'] ~ .eye");
  const confirmPasswordToggleIcon = signupForm.querySelector("input[name='confirm_password'] ~ .eye");

  togglePasswordVisibility(passwordToggleIcon, passwordField);
  togglePasswordVisibility(confirmPasswordToggleIcon, confirmPasswordField);

  function redirectToLogin() { window.location.href = 'login.php'; }
  </script>

</body>
<script>
  (function enforceBirthdayMax() {
    const birthdayInput = document.querySelector('input[name="birthday"]');
    if (!birthdayInput) return;

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const todayIso = today.toISOString().split('T')[0];
    if (!birthdayInput.max) {
      birthdayInput.max = todayIso;
    }

    birthdayInput.addEventListener('input', () => {
      if (birthdayInput.value && birthdayInput.value > todayIso) {
        birthdayInput.value = todayIso;
      }
    });
  })();
</script>
</html>
