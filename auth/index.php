<?php

include_once '../server/connection.php';
include_once '../server/model.php';

$flashMessage = '';
$flashType    = 'success'; // success | error
$activeTab    = (isset($_GET['tab']) && $_GET['tab'] === 'signup') ? 'signup' : 'login';

if (isset($_GET['registered'])) {
    $flashMessage = "Account created successfully! You can now sign in.";
    $flashType    = 'success';
    $activeTab    = 'login';
}

// ===================== LOGIN =====================
if (isset($_POST['login'])) {
    $email     = trim($_POST['email'] ?? '');
    $password  = trim($_POST['password'] ?? '');
    $activeTab = 'login';

    if (empty($email) || empty($password)) {
        $flashMessage = "Please fill in all fields.";
        $flashType = 'error';
    } else {
        $stmt = $connection->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {
                // Check if account is suspended
                if (($user['status'] ?? '') === 'suspended') {
                    $reason = !empty($user['status_message']) ? " Reason: " . htmlspecialchars($user['status_message']) : "";
                    $flashMessage = "Your account has been suspended." . $reason;
                    $flashType = 'error';
                } else {
                    session_regenerate_id(true);   // new session id on login (prevents session fixation)
                    $_SESSION['user_id'] = $user['id'];
                    echo "<script>window.location.href = '../user/dashboard/';</script>";
                    exit;
                }
            } else {
                $flashMessage = "Incorrect password.";
                $flashType = 'error';
            }
        } else {
            $flashMessage = "Email not registered.";
            $flashType = 'error';
        }
    }
}

// ===================== REGISTER =====================
if (isset($_POST['create_account'])) {
    $fullname         = trim($_POST['fullname'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $password         = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $activeTab = 'signup';

    if (empty($fullname) || empty($email) || empty($password)) {
        $flashMessage = "Please fill in all required fields.";
        $flashType = 'error';
    } elseif ($password !== $confirm_password) {
        $flashMessage = "Passwords do not match.";
        $flashType = 'error';
    } else {
        $stmt = $connection->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $flashMessage = "This email is already registered.";
            $flashType = 'error';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $insert = $connection->prepare("INSERT INTO users (fullname, email, password) VALUES (?, ?, ?)");
            $insert->bind_param("sss", $fullname, $email, $hashed_password);

            if ($insert->execute()) {
                echo "<script>window.location.href = './?registered=1';</script>";
                exit;
            } else {
                $flashMessage = "Something went wrong creating your account. Please try again.";
                $flashType = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme-mode="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($sitename) . ' - Sign In / Sign Up'; ?></title>
  <link rel="icon" href="<?php echo $domain ?>assets/images/logo.png">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link href="<?php echo $domain ?>assets/css/icons.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    // Same theme as the landing page. Before, the u-* colours used below were never defined on this page.
    tailwind.config = {
      theme: { extend: {
        fontFamily: { display: ['"Space Grotesk"', 'sans-serif'], body: ['Inter', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
        colors: { 'u-bg': '#F8FAFC', 'u-card': '#FFFFFF', 'u-line': '#E2E8F0', 'u-muted': '#64748B', 'u-text': '#0F172A', 'u-surface': '#F1F5F9' }
      } }
    }
  </script>
  <style>
    body { font-family: 'Inter', sans-serif; }
    .hero-grid { background-image: linear-gradient(rgba(255,255,255,.07) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.07) 1px, transparent 1px); background-size: 44px 44px; -webkit-mask-image: radial-gradient(ellipse at 50% 40%, #000 30%, transparent 75%); mask-image: radial-gradient(ellipse at 50% 40%, #000 30%, transparent 75%); }
    .tab-btn { color: #64748B; border-radius: 10px; transition: all .15s ease; }
    .tab-btn.active { background: #fff; color: #0F172A; box-shadow: 0 1px 3px rgba(15,23,42,.12); }
    .field { width: 100%; border: 1px solid #E2E8F0; border-radius: 12px; padding: 12px 16px 12px 42px; font-size: 14px; color: #0F172A; background: #fff; transition: box-shadow .15s, border-color .15s; }
    .field:focus { outline: none; border-color: #60A5FA; box-shadow: 0 0 0 3px rgba(59,130,246,.18); }
    @keyframes floaty { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-7px); } }
    .floaty { animation: floaty 6s ease-in-out infinite; }
    @keyframes ping-dot { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.5); } 100% { box-shadow: 0 0 0 9px rgba(16,185,129,0); } }
    .live-dot { animation: ping-dot 1.6s ease-out infinite; }
    @media (prefers-reduced-motion: reduce) { .floaty, .live-dot { animation: none; } }
    ::selection { background: #3B82F6; color: #fff; }
  </style>
</head>

<body class="bg-u-bg text-u-text antialiased min-h-screen">
<div class="min-h-screen grid lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">

  <!-- ===== Brand panel (desktop) ===== -->
  <aside class="relative hidden lg:flex flex-col justify-between overflow-hidden bg-gradient-to-br from-blue-700 via-indigo-700 to-violet-800 text-white p-12 xl:p-16">
    <div class="hero-grid absolute inset-0 pointer-events-none"></div>
    <div class="absolute -top-24 -left-24 w-96 h-96 rounded-full bg-blue-400/30 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-32 -right-16 w-[26rem] h-[26rem] rounded-full bg-violet-400/30 blur-3xl pointer-events-none"></div>

    <a href="<?php echo $domain; ?>" class="relative inline-flex items-center gap-2 text-sm text-blue-100 hover:text-white transition w-fit">
      <i class="bi bi-arrow-left"></i> Back to website
    </a>

    <div class="relative max-w-md">
      <span class="inline-flex items-center gap-2 text-xs font-semibold bg-white/10 border border-white/20 rounded-full pl-1.5 pr-3 py-1 mb-6">
        <span class="bg-white text-indigo-700 rounded-full px-2 py-0.5">New</span> Accounts and virtual numbers
      </span>
      <h2 class="font-display text-4xl xl:text-[2.6rem] font-bold leading-[1.1] mb-4">One wallet for boosting, accounts and numbers.</h2>
      <p class="text-blue-100 leading-relaxed mb-8">Fund once, then order whatever you need and track everything from a single dashboard.</p>

      <ul class="space-y-4">
        <li class="flex items-start gap-4">
          <span class="w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center text-lg shrink-0"><i class="bi bi-rocket-takeoff"></i></span>
          <div><p class="font-semibold">Boost your reach</p><p class="text-sm text-blue-100">Followers, likes, views and engagement.</p></div>
        </li>
        <li class="flex items-start gap-4">
          <span class="w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center text-lg shrink-0"><i class="bi bi-person-badge"></i></span>
          <div><p class="font-semibold">Buy ready-made accounts</p><p class="text-sm text-blue-100">Preview what is in stock before you pay.</p></div>
        </li>
        <li class="flex items-start gap-4">
          <span class="w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center text-lg shrink-0"><i class="bi bi-phone"></i></span>
          <div><p class="font-semibold">Rent virtual numbers</p><p class="text-sm text-blue-100">Receive SMS codes live in your dashboard.</p></div>
        </li>
      </ul>
    </div>

    <!-- decorative inbox card -->
    <div class="relative floaty max-w-xs bg-white text-u-text rounded-2xl shadow-2xl shadow-indigo-950/30 p-4" aria-hidden="true">
      <div class="flex items-center justify-between mb-2.5">
        <p class="text-xs font-semibold">Inbox <span class="font-mono text-[11px] text-u-muted ml-1">+1 415 ••• ••12</span></p>
        <span class="flex items-center gap-1.5 text-[11px] text-emerald-600"><span class="live-dot w-2 h-2 rounded-full bg-emerald-500"></span>Live</span>
      </div>
      <div class="rounded-xl border border-u-line p-3 text-sm">Your verification code is <span class="font-mono font-semibold bg-blue-50 text-blue-600 rounded px-1.5 py-0.5">482913</span></div>
    </div>
  </aside>

  <!-- ===== Form panel ===== -->
  <main class="flex flex-col items-center justify-center px-5 py-10 sm:px-10">
    <div class="w-full max-w-md">

      <div class="flex items-center justify-between mb-8">
        <a href="<?php echo $domain; ?>"><img src="<?php echo $domain ?>assets/images/logo.png" alt="<?php echo htmlspecialchars($sitename ?? ''); ?>" class="h-14 w-auto"></a>
        <a href="<?php echo $domain; ?>" class="lg:hidden text-sm text-u-muted hover:text-u-text transition inline-flex items-center gap-1.5"><i class="bi bi-arrow-left"></i> Website</a>
      </div>

      <!-- Tabs -->
      <div class="flex gap-1 bg-u-surface p-1 rounded-xl mb-6">
        <button type="button" id="tabLoginBtn" class="tab-btn flex-1 text-sm font-semibold py-2.5">Sign in</button>
        <button type="button" id="tabSignupBtn" class="tab-btn flex-1 text-sm font-semibold py-2.5">Sign up</button>
      </div>

      <?php if (!empty($flashMessage)): ?>
        <?php if ($flashType === 'error'): ?>
          <div class="mb-5 flex items-start gap-3 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl px-4 py-3 text-sm" role="alert">
            <i class="bi bi-exclamation-circle-fill text-rose-500 shrink-0 mt-0.5"></i>
            <span><?php echo htmlspecialchars($flashMessage); ?></span>
          </div>
        <?php else: ?>
          <div class="mb-5 flex items-start gap-3 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl px-4 py-3 text-sm" role="status">
            <i class="bi bi-check-circle-fill text-emerald-500 shrink-0 mt-0.5"></i>
            <span><?php echo htmlspecialchars($flashMessage); ?></span>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <!-- Sign in panel -->
      <div id="loginPanel">
        <h1 class="font-display text-2xl sm:text-3xl font-bold mb-1">Welcome back</h1>
        <p class="text-sm text-u-muted mb-6">Log in to manage your wallet and orders.</p>

        <form method="POST" class="space-y-4">
          <div>
            <label for="loginEmail" class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Email</label>
            <div class="relative">
              <i class="bi bi-envelope absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
              <input type="email" name="email" id="loginEmail" required autocomplete="email" placeholder="you@example.com" class="field">
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-2">
              <label for="loginPassword" class="text-xs font-semibold text-u-muted uppercase tracking-wider">Password</label>
              <a href="./verification/" class="text-xs text-blue-600 hover:underline font-medium">Forgot password?</a>
            </div>
            <div class="relative">
              <i class="bi bi-lock absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
              <input type="password" name="password" id="loginPassword" required autocomplete="current-password" placeholder="Your password" class="field pr-11">
              <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-u-muted hover:text-u-text" data-target="loginPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
            </div>
          </div>

          <button type="submit" name="login"
            class="w-full inline-flex items-center justify-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-3.5 rounded-xl transition shadow-sm">
            <i class="bi bi-box-arrow-in-right"></i> Sign in
          </button>
        </form>

        <p class="text-sm text-u-muted text-center mt-6">New here? <button type="button" class="switch-tab text-blue-600 font-semibold hover:underline" data-tab="signup">Create a free account</button></p>
      </div>

      <!-- Sign up panel -->
      <div id="signupPanel" class="hidden">
        <h1 class="font-display text-2xl sm:text-3xl font-bold mb-1">Create your account</h1>
        <p class="text-sm text-u-muted mb-6">Free to join. Boost, buy accounts and rent numbers from one wallet.</p>

        <form method="POST" class="space-y-4">
          <div>
            <label for="signupName" class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Full name</label>
            <div class="relative">
              <i class="bi bi-person absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
              <input type="text" name="fullname" id="signupName" required autocomplete="name" placeholder="Your full name" class="field">
            </div>
          </div>

          <div>
            <label for="signupEmail" class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Email</label>
            <div class="relative">
              <i class="bi bi-envelope absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
              <input type="email" name="email" id="signupEmail" required autocomplete="email" placeholder="you@example.com" class="field">
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label for="signupPassword" class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Password</label>
              <div class="relative">
                <i class="bi bi-lock absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
                <input type="password" name="password" id="signupPassword" required autocomplete="new-password" placeholder="Password" class="field pr-11">
                <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-u-muted hover:text-u-text" data-target="signupPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
              </div>
            </div>
            <div>
              <label for="signupConfirmPassword" class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Confirm</label>
              <div class="relative">
                <i class="bi bi-shield-lock absolute left-4 top-1/2 -translate-y-1/2 text-u-muted"></i>
                <input type="password" name="confirm_password" id="signupConfirmPassword" required autocomplete="new-password" placeholder="Repeat it" class="field pr-11">
                <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-u-muted hover:text-u-text" data-target="signupConfirmPassword" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
              </div>
            </div>
          </div>

          <label class="flex items-start gap-2.5 text-xs text-u-muted leading-relaxed">
            <input type="checkbox" required class="mt-0.5 w-4 h-4 accent-blue-600">
            <span>
              By creating an account you agree to our
              <a href="terms_conditions.html" class="text-blue-600 hover:underline">Terms &amp; Conditions</a>
              and Privacy Policy.
            </span>
          </label>

          <button type="submit" name="create_account"
            class="w-full inline-flex items-center justify-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-3.5 rounded-xl transition shadow-sm">
            <i class="bi bi-person-plus"></i> Create account
          </button>
        </form>

        <p class="text-sm text-u-muted text-center mt-6">Already have an account? <button type="button" class="switch-tab text-blue-600 font-semibold hover:underline" data-tab="login">Sign in</button></p>
      </div>

      <p class="text-[11px] text-u-muted text-center mt-10">&copy; <span id="year">2025</span> <?php echo htmlspecialchars($sitename); ?>. All rights reserved.</p>
    </div>
  </main>
</div>

<script>
const tabLoginBtn = document.getElementById("tabLoginBtn");
const tabSignupBtn = document.getElementById("tabSignupBtn");
const loginPanel = document.getElementById("loginPanel");
const signupPanel = document.getElementById("signupPanel");

function showTab(tab) {
  const isLogin = tab === "login";
  loginPanel.classList.toggle("hidden", !isLogin);
  signupPanel.classList.toggle("hidden", isLogin);
  tabLoginBtn.classList.toggle("active", isLogin);
  tabSignupBtn.classList.toggle("active", !isLogin);
}

tabLoginBtn.addEventListener("click", () => showTab("login"));
tabSignupBtn.addEventListener("click", () => showTab("signup"));
document.querySelectorAll(".switch-tab").forEach(b => b.addEventListener("click", () => showTab(b.dataset.tab)));

// Initial tab from server-side state
showTab("<?php echo $activeTab; ?>");
document.getElementById("year").textContent = new Date().getFullYear();

// Show/hide password toggles
document.querySelectorAll(".toggle-password").forEach(function (btn) {
  btn.addEventListener("click", function () {
    const input = document.getElementById(btn.dataset.target);
    const icon = btn.querySelector("i");
    if (input.type === "password") {
      input.type = "text";
      icon.className = "bi bi-eye-slash";
    } else {
      input.type = "password";
      icon.className = "bi bi-eye";
    }
  });
});
</script>

</body>
</html>
