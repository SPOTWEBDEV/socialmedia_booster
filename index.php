<?php
include('server/connection.php');

$flashMessage = '';
$flashType    = 'success'; // success | error

if (isset($_POST['send_contact'])) {
    $fullname   = trim($_POST['fullname'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $social_url = trim($_POST['social_url'] ?? '');
    $message    = trim($_POST['message'] ?? '');

    if (empty($fullname) || empty($message)) {
        $flashMessage = "Please fill in your name and message before sending.";
        $flashType = 'error';
    } else {

        // This reuses the same `support_messages` table that powers the logged-in
        // user's support ticket system (id, user, message, reply, created_at, status).
        // There are no dedicated columns for name/phone/social link, so we fold the
        // contact details into the message body itself, and leave `user` NULL to
        // mark this as a guest submission from the public landing page (as opposed
        // to a ticket tied to a real user id).
        $composedMessage = "From: " . $fullname;
        if (!empty($phone)) {
            $composedMessage .= "\nPhone: " . $phone;
        }
        if (!empty($social_url)) {
            $composedMessage .= "\nSocial link: " . $social_url;
        }
        $composedMessage .= "\n\n" . $message;

        $stmt = $connection->prepare("
            INSERT INTO support_messages (user, message, status)
            VALUES (NULL, ?, 'pending')
        ");
        $stmt->bind_param("s", $composedMessage);

        if ($stmt->execute()) {
            $flashMessage = "Thanks, ".htmlspecialchars($fullname)."! We've received your message and will get back to you soon.";
            $flashType = 'success';
        } else {
            $flashMessage = "Something went wrong sending your message. Please try again.";
            $flashType = 'error';
        }
    }
}

// Landing-page data pulled from .env so the page never advertises numbers you have not configured.
$numPrice     = (isset($_ENV['NUMBER_PRICE_USD']) && is_numeric($_ENV['NUMBER_PRICE_USD'])) ? number_format((float) $_ENV['NUMBER_PRICE_USD'], 2) : null;
$numHours     = max(1, (int) ($_ENV['NUMBER_RENTAL_HOURS'] ?? 24));
$numCountries = array_values(array_filter(array_map('trim', explode(',', strtoupper($_ENV['NUMBER_COUNTRIES'] ?? 'US,CA,GB')))));
$countryNames = ['US' => 'United States', 'CA' => 'Canada', 'GB' => 'United Kingdom', 'NG' => 'Nigeria', 'DE' => 'Germany', 'FR' => 'France', 'AU' => 'Australia'];
$siteName     = htmlspecialchars($sitename ?? 'Boost Yard');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme-mode="light" class="scroll-smooth">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $siteName; ?> - Social growth, ready-made accounts &amp; virtual numbers</title>
<meta name="description" content="Boost your social reach, buy ready-made social media accounts, and rent virtual numbers to receive SMS codes. One wallet, one dashboard.">

<link rel="icon" href="<?php echo $domain; ?>assets/images/logo.png">

<!-- Open Graph (WhatsApp, Facebook, LinkedIn) -->
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo $siteName; ?> - Social growth, accounts &amp; virtual numbers">
<meta property="og:description" content="Boost your reach, buy ready-made social accounts and rent virtual numbers for SMS codes. One wallet, one dashboard.">
<meta property="og:url" content="<?php echo $domain; ?>">
<meta property="og:image" content="<?php echo $domain; ?>assets/images/logo.png">

<!-- Twitter -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?php echo $siteName; ?> - Social growth, accounts &amp; virtual numbers">
<meta name="twitter:description" content="Boost your reach, buy ready-made social accounts and rent virtual numbers for SMS codes. One wallet, one dashboard.">
<meta name="twitter:image" content="<?php echo $domain; ?>assets/images/logo.png">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
<link href="<?php echo $domain ?>assets/css/icons.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<script>document.documentElement.classList.add('js');</script>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  // The landing page previously loaded Tailwind with no theme, so the u-* colours and font-display did nothing.
  tailwind.config = {
    theme: { extend: {
      fontFamily: { display: ['"Space Grotesk"', 'sans-serif'], body: ['Inter', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
      colors: { 'u-bg': '#F8FAFC', 'u-card': '#FFFFFF', 'u-line': '#E2E8F0', 'u-muted': '#64748B', 'u-text': '#0F172A', 'u-surface': '#F1F5F9' }
    } }
  }
</script>
<style>
  body { font-family: 'Inter', sans-serif; }
  section[id] { scroll-margin-top: 80px; }
  .hero-grid { background-image: linear-gradient(rgba(255,255,255,.07) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.07) 1px, transparent 1px); background-size: 44px 44px; -webkit-mask-image: radial-gradient(ellipse at 50% 40%, #000 30%, transparent 75%); mask-image: radial-gradient(ellipse at 50% 40%, #000 30%, transparent 75%); }
  .js .reveal { opacity: 0; transform: translateY(18px); transition: opacity .6s ease, transform .6s ease; }
  .js .reveal.in { opacity: 1; transform: none; }
  @keyframes floaty { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }
  .floaty { animation: floaty 6s ease-in-out infinite; }
  .floaty-2 { animation: floaty 7s ease-in-out -2s infinite; }
  @keyframes ping-dot { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.5); } 100% { box-shadow: 0 0 0 10px rgba(16,185,129,0); } }
  .live-dot { animation: ping-dot 1.6s ease-out infinite; }
  @media (prefers-reduced-motion: reduce) { .floaty, .floaty-2, .live-dot { animation: none; } .js .reveal { opacity: 1; transform: none; transition: none; } html { scroll-behavior: auto; } }
  ::selection { background: #3B82F6; color: #fff; }
</style>
</head>

<body class="bg-u-bg text-u-text antialiased">

  <!-- ===== Nav ===== -->
  <header id="siteHeader" class="sticky top-0 z-40 bg-white/85 backdrop-blur border-b border-u-line transition-shadow">
    <div class="max-w-6xl mx-auto px-6 h-16 flex items-center justify-between">
      <a href="#home" class="flex items-center gap-2 shrink-0">
        <img src="<?php echo $domain ?>assets/images/logo.png" alt="<?php echo $siteName; ?>" class="h-12 w-auto">
      </a>

      <nav class="hidden lg:flex items-center gap-7 text-sm font-medium text-u-muted" aria-label="Main">
        <a href="#products" class="hover:text-u-text transition">What we offer</a>
        <a href="#services" class="hover:text-u-text transition">Boosting</a>
        <a href="#accounts" class="hover:text-u-text transition">Accounts</a>
        <a href="#numbers" class="hover:text-u-text transition">Numbers</a>
        <a href="#workflow" class="hover:text-u-text transition">How it works</a>
        <a href="#faqs" class="hover:text-u-text transition">FAQ</a>
        <a href="#contact" class="hover:text-u-text transition">Contact</a>
      </nav>

      <div class="hidden lg:flex items-center gap-3">
        <a href="<?php echo $domain . 'auth/'; ?>" class="text-sm font-semibold px-4 py-2 rounded-xl text-u-text hover:bg-u-surface transition">Log in</a>
        <a href="<?php echo $domain . 'auth/'; ?>" class="inline-flex items-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-2.5 rounded-xl transition shadow-sm">
          Get started <i class="bi bi-arrow-right"></i>
        </a>
      </div>

      <button id="mobileMenuBtn" class="lg:hidden text-u-text text-2xl" aria-label="Open menu" aria-expanded="false"><i class="bi bi-list"></i></button>
    </div>

    <div id="mobileMenu" class="hidden lg:hidden border-t border-u-line px-6 py-4 space-y-3 bg-white">
      <a href="#products" class="block text-sm text-u-muted hover:text-u-text">What we offer</a>
      <a href="#services" class="block text-sm text-u-muted hover:text-u-text">Boosting</a>
      <a href="#accounts" class="block text-sm text-u-muted hover:text-u-text">Accounts</a>
      <a href="#numbers" class="block text-sm text-u-muted hover:text-u-text">Numbers</a>
      <a href="#workflow" class="block text-sm text-u-muted hover:text-u-text">How it works</a>
      <a href="#faqs" class="block text-sm text-u-muted hover:text-u-text">FAQ</a>
      <a href="#contact" class="block text-sm text-u-muted hover:text-u-text">Contact</a>
      <div class="flex gap-3 pt-2">
        <a href="<?php echo $domain . 'auth/'; ?>" class="flex-1 text-center text-sm font-semibold px-4 py-2.5 rounded-xl border border-u-line">Log in</a>
        <a href="<?php echo $domain . 'auth/'; ?>" class="flex-1 text-center text-sm font-semibold px-4 py-2.5 rounded-xl bg-blue-600 text-white">Get started</a>
      </div>
    </div>
  </header>

  <!-- ===== Hero ===== -->
  <section id="home" class="relative overflow-hidden bg-gradient-to-br from-blue-700 via-indigo-700 to-violet-800 text-white">
    <div class="hero-grid absolute inset-0 pointer-events-none"></div>
    <div class="absolute -top-24 -left-24 w-96 h-96 rounded-full bg-blue-400/30 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-32 -right-16 w-[28rem] h-[28rem] rounded-full bg-violet-400/30 blur-3xl pointer-events-none"></div>

    <div class="relative max-w-6xl mx-auto px-6 pt-16 pb-24 md:pt-24 md:pb-28 grid lg:grid-cols-2 gap-14 items-center">
      <div>
        <a href="#products" class="inline-flex items-center gap-2 text-xs font-semibold bg-white/10 border border-white/20 rounded-full pl-1.5 pr-3 py-1 mb-6 hover:bg-white/15 transition">
          <span class="bg-white text-indigo-700 rounded-full px-2 py-0.5">New</span>
          Buy accounts and rent virtual numbers
          <i class="bi bi-arrow-right"></i>
        </a>
        <h1 class="font-display text-4xl sm:text-5xl lg:text-[3.4rem] font-bold leading-[1.08] mb-5">
          Everything you need to grow on social media, in one wallet.
        </h1>
        <p class="text-blue-100 text-base sm:text-lg leading-relaxed mb-8 max-w-xl">
          Boost your reach, buy ready-made social accounts, and receive SMS codes on temporary virtual numbers.
          Fund your wallet once, then order whatever you need from a single dashboard.
        </p>
        <div class="flex flex-wrap gap-3 mb-8">
          <a href="<?php echo $domain; ?>auth/" class="inline-flex items-center gap-2 bg-white text-indigo-700 text-sm font-semibold px-6 py-3.5 rounded-xl hover:bg-blue-50 transition shadow-lg shadow-indigo-900/20">
            Create free account <i class="bi bi-arrow-right"></i>
          </a>
          <a href="#products" class="inline-flex items-center gap-2 border border-white/40 text-white text-sm font-semibold px-6 py-3.5 rounded-xl hover:bg-white/10 transition">
            See what we offer
          </a>
        </div>
        <ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-blue-100">
          <li class="flex items-center gap-2"><i class="bi bi-wallet2"></i> One wallet for everything</li>
          <li class="flex items-center gap-2"><i class="bi bi-receipt"></i> Every order tracked</li>
          <li class="flex items-center gap-2"><i class="bi bi-headset"></i> Support tickets in-app</li>
        </ul>
      </div>

      <!-- Product preview (decorative) -->
      <div class="relative hidden md:block h-[440px]" aria-hidden="true">
        <div class="floaty absolute top-0 left-0 w-[88%] bg-white text-u-text rounded-2xl shadow-2xl shadow-indigo-950/30 p-5">
          <div class="flex items-center justify-between mb-4">
            <div><p class="text-xs text-u-muted">Wallet balance</p><p class="font-display text-2xl font-bold">$48.20</p></div>
            <span class="text-xs font-semibold bg-blue-50 text-blue-600 rounded-lg px-3 py-1.5">+ Add funds</span>
          </div>
          <div class="grid grid-cols-3 gap-2 text-center text-xs">
            <div class="rounded-xl bg-u-surface py-3"><i class="bi bi-rocket-takeoff text-blue-600 text-lg block mb-1"></i>Boost</div>
            <div class="rounded-xl bg-u-surface py-3"><i class="bi bi-person-badge text-violet-600 text-lg block mb-1"></i>Accounts</div>
            <div class="rounded-xl bg-u-surface py-3"><i class="bi bi-phone text-teal-600 text-lg block mb-1"></i>Numbers</div>
          </div>
        </div>

        <div class="floaty-2 absolute top-[150px] right-0 w-[78%] bg-white text-u-text rounded-2xl shadow-2xl shadow-indigo-950/30 p-5">
          <div class="flex items-center justify-between mb-3">
            <p class="text-sm font-semibold">Inbox <span class="font-mono text-xs text-u-muted ml-1">+1 415 ••• ••12</span></p>
            <span class="flex items-center gap-1.5 text-xs text-emerald-600"><span class="live-dot w-2 h-2 rounded-full bg-emerald-500"></span>Live</span>
          </div>
          <div class="rounded-xl border border-u-line p-3">
            <p class="text-xs text-u-muted mb-1">Just now</p>
            <p class="text-sm">Your verification code is <span class="font-mono font-semibold bg-blue-50 text-blue-600 rounded px-1.5 py-0.5">482913</span></p>
          </div>
        </div>

        <div class="floaty absolute bottom-0 left-6 w-[80%] bg-white text-u-text rounded-2xl shadow-2xl shadow-indigo-950/30 p-5">
          <p class="text-sm font-semibold mb-3">Accounts in stock</p>
          <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center text-xl" style="background:#1877F21A;color:#1877F2"><i class="bi bi-facebook"></i></span>
            <span class="w-10 h-10 rounded-xl flex items-center justify-center text-xl" style="background:#E4405F1A;color:#E4405F"><i class="bi bi-instagram"></i></span>
            <span class="w-10 h-10 rounded-xl flex items-center justify-center text-xl" style="background:#0F172A1A;color:#0F172A"><i class="bi bi-twitter-x"></i></span>
            <span class="w-10 h-10 rounded-xl flex items-center justify-center text-xl" style="background:#27A7E71A;color:#27A7E7"><i class="bi bi-telegram"></i></span>
            <span class="ml-auto text-xs font-semibold bg-emerald-50 text-emerald-600 rounded-full px-3 py-1">Preview before you buy</span>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ===== Stats ===== -->
  <section class="border-b border-u-line bg-white">
    <div class="max-w-6xl mx-auto px-6 py-10 grid grid-cols-2 md:grid-cols-4 gap-6 text-center">
      <div><p class="font-display text-2xl sm:text-3xl font-bold">50k+</p><p class="text-xs text-u-muted mt-1">Orders delivered</p></div>
      <div><p class="font-display text-2xl sm:text-3xl font-bold">15k+</p><p class="text-xs text-u-muted mt-1">Happy clients</p></div>
      <div><p class="font-display text-2xl sm:text-3xl font-bold">24/7</p><p class="text-xs text-u-muted mt-1">Support availability</p></div>
      <div><p class="font-display text-2xl sm:text-3xl font-bold">99.9%</p><p class="text-xs text-u-muted mt-1">Delivery reliability</p></div>
    </div>
  </section>

  <!-- ===== What we offer ===== -->
  <section id="products" class="max-w-6xl mx-auto px-6 py-20">
    <div class="text-center max-w-2xl mx-auto mb-12 reveal">
      <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">What we offer</p>
      <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">Three tools, one dashboard</h2>
      <p class="text-u-muted text-sm sm:text-base">Grow your audience, get accounts ready to use, and handle SMS verification without leaving your wallet.</p>
    </div>

    <div class="grid md:grid-cols-3 gap-6">
      <?php
      $products = [
        ['bi-rocket-takeoff', 'blue',   'Social boosting',   'Followers, likes, views and engagement for the major platforms.', ['Instagram, TikTok, YouTube, Facebook and X', 'Place an order with just your link', 'Track every order from your dashboard'], 'Start boosting', false],
        ['bi-person-badge',   'violet', 'Ready-made accounts', 'Browse accounts in stock and see the location and year before you buy.', ['Pick specific accounts or buy by quantity', 'Login details delivered to your dashboard', 'Find your platform fast by its logo'], 'Browse accounts', true],
        ['bi-phone',          'teal',   'Virtual numbers', 'Rent a temporary number and watch SMS codes arrive in real time.', ['Choose your country and number type', 'Codes highlighted with one-tap copy', 'Active for ' . $numHours . ' hours' . ($numPrice ? ', from $' . $numPrice : '')], 'Rent a number', true],
      ];
      foreach ($products as $i => $p): ?>
        <div class="reveal group relative bg-white border border-u-line rounded-3xl p-7 shadow-sm hover:shadow-xl hover:-translate-y-1 transition duration-300 flex flex-col" style="transition-delay: <?php echo $i * 80; ?>ms">
          <?php if ($p[6]): ?><span class="absolute top-5 right-5 text-[11px] font-semibold bg-emerald-50 text-emerald-600 border border-emerald-200 rounded-full px-2.5 py-1">New</span><?php endif; ?>
          <div class="w-14 h-14 rounded-2xl bg-<?php echo $p[1]; ?>-50 text-<?php echo $p[1]; ?>-600 flex items-center justify-center text-2xl mb-5"><i class="bi <?php echo $p[0]; ?>"></i></div>
          <h3 class="font-display text-xl font-bold mb-2"><?php echo $p[2]; ?></h3>
          <p class="text-sm text-u-muted mb-5 leading-relaxed"><?php echo $p[3]; ?></p>
          <ul class="space-y-2.5 mb-7 flex-1">
            <?php foreach ($p[4] as $b): ?>
              <li class="flex items-start gap-2.5 text-sm"><i class="bi bi-check2-circle text-<?php echo $p[1]; ?>-600 mt-0.5 shrink-0"></i><span><?php echo htmlspecialchars($b); ?></span></li>
            <?php endforeach; ?>
          </ul>
          <a href="<?php echo $domain; ?>auth/" class="inline-flex items-center justify-center gap-2 text-sm font-semibold px-5 py-3 rounded-xl border border-u-line group-hover:bg-blue-600 group-hover:text-white group-hover:border-blue-600 transition"><?php echo $p[5]; ?> <i class="bi bi-arrow-right"></i></a>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===== Boosting services ===== -->
  <section id="services" class="bg-u-surface/60 py-20">
    <div class="max-w-6xl mx-auto px-6">
      <div class="text-center max-w-2xl mx-auto mb-12 reveal">
        <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">Boosting</p>
        <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">Boosting services we provide</h2>
        <p class="text-u-muted text-sm sm:text-base">Tools to grow your followers, views, engagement and overall reach.</p>
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <?php
        $services = [
          ['bi-instagram', '#E4405F', 'Instagram growth', 'Followers, likes, comments and reach with fast delivery.'],
          ['bi-tiktok', '#0F172A', 'TikTok boosting', 'More views, likes and followers to widen your visibility.'],
          ['bi-youtube', '#FF0000', 'YouTube engagement', 'Views, subscribers and watch time to speed up channel growth.'],
          ['bi-facebook', '#1877F2', 'Facebook promotion', 'Page likes and post engagement to build credibility.'],
          ['bi-twitter-x', '#0F172A', 'X (Twitter) influence', 'Followers, reposts and impressions to grow your presence.'],
          ['bi-envelope-at', '#6366F1', 'Email promotion', 'Promote your brand or pages through targeted outreach.'],
          ['bi-person-check', '#0EA5E9', 'Personal branding', 'Build your online identity with steady engagement.'],
          ['bi-calendar-check', '#F59E0B', 'Campaign planning', 'Plan multi-platform campaigns that perform.'],
        ];
        foreach ($services as $i => $s): ?>
          <div class="reveal bg-white border border-u-line rounded-2xl p-6 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition" style="transition-delay: <?php echo ($i % 4) * 60; ?>ms">
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-xl mb-4" style="background: <?php echo $s[1]; ?>1A; color: <?php echo $s[1]; ?>"><i class="bi <?php echo $s[0]; ?>"></i></div>
            <h3 class="font-semibold mb-1.5"><?php echo $s[2]; ?></h3>
            <p class="text-xs text-u-muted leading-relaxed"><?php echo $s[3]; ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ===== Accounts ===== -->
  <section id="accounts" class="max-w-6xl mx-auto px-6 py-20 grid lg:grid-cols-2 gap-14 items-center">
    <div class="reveal">
      <p class="text-xs font-semibold uppercase tracking-wider text-violet-600 mb-2">Ready-made accounts</p>
      <h2 class="font-display text-2xl sm:text-4xl font-bold mb-4">Find the account you need, see it before you buy it</h2>
      <p class="text-u-muted text-sm sm:text-base leading-relaxed mb-6">
        Our catalog lists accounts currently in stock for each platform. Open a product to preview details such as location and year,
        then choose the exact accounts you want or let us allocate by quantity.
      </p>
      <ul class="space-y-3 mb-8">
        <?php foreach ([
          'Preview details before you pay',
          'Buy specific accounts or by quantity',
          'Login details appear in your dashboard once the order completes',
          'Full order history, so you can find your purchases any time',
        ] as $pt): ?>
          <li class="flex items-start gap-3 text-sm"><i class="bi bi-check-circle-fill text-violet-600 mt-0.5 shrink-0"></i><span><?php echo $pt; ?></span></li>
        <?php endforeach; ?>
      </ul>
      <a href="<?php echo $domain; ?>auth/" class="inline-flex items-center gap-2 bg-violet-600 hover:bg-violet-500 text-white text-sm font-semibold px-6 py-3 rounded-xl transition shadow-sm">Browse the catalog <i class="bi bi-arrow-right"></i></a>
      <p class="text-xs text-u-muted mt-4">Stock changes as accounts sell. Create an account to see what is available today.</p>
    </div>

    <div class="reveal grid grid-cols-3 sm:grid-cols-4 gap-3" aria-label="Supported platforms">
      <?php
      $logos = [['bi-facebook','#1877F2','Facebook'],['bi-instagram','#E4405F','Instagram'],['bi-twitter-x','#0F172A','X'],['bi-tiktok','#0F172A','TikTok'],
                ['bi-telegram','#27A7E7','Telegram'],['bi-whatsapp','#25D366','WhatsApp'],['bi-snapchat','#F5C400','Snapchat'],['bi-youtube','#FF0000','YouTube'],
                ['bi-linkedin','#0A66C2','LinkedIn'],['bi-google','#EA4335','Google'],['bi-discord','#5865F2','Discord'],['bi-reddit','#FF4500','Reddit']];
      foreach ($logos as $l): ?>
        <div class="bg-white border border-u-line rounded-2xl py-5 flex flex-col items-center gap-2 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition">
          <span class="w-12 h-12 rounded-xl flex items-center justify-center text-2xl" style="background: <?php echo $l[1]; ?>1A; color: <?php echo $l[1]; ?>"><i class="bi <?php echo $l[0]; ?>"></i></span>
          <span class="text-xs font-medium text-u-muted"><?php echo $l[2]; ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===== Virtual numbers ===== -->
  <section id="numbers" class="bg-gradient-to-b from-teal-50/70 to-white py-20">
    <div class="max-w-6xl mx-auto px-6 grid lg:grid-cols-2 gap-14 items-center">
      <div class="reveal order-2 lg:order-1">
        <div class="bg-white border border-u-line rounded-3xl shadow-xl p-6 max-w-md mx-auto lg:mx-0">
          <div class="flex items-center justify-between mb-5">
            <div><p class="text-xs text-u-muted">Your number</p><p class="font-mono font-semibold text-lg">+1 415 555 0142</p></div>
            <span class="flex items-center gap-1.5 text-xs font-medium text-emerald-600 bg-emerald-50 border border-emerald-200 rounded-full px-3 py-1"><span class="live-dot w-2 h-2 rounded-full bg-emerald-500"></span>Waiting for SMS</span>
          </div>
          <div class="space-y-3">
            <div class="border border-u-line rounded-xl p-3.5">
              <div class="flex items-center justify-between text-xs text-u-muted mb-1.5"><span>WhatsApp</span><span>12 sec ago</span></div>
              <div class="flex items-center justify-between gap-3"><p class="text-sm">Your code is <strong>482913</strong></p><span class="text-xs font-mono font-semibold bg-blue-50 text-blue-600 rounded-lg px-2.5 py-1.5">Copy</span></div>
            </div>
            <div class="border border-u-line rounded-xl p-3.5 opacity-70">
              <div class="flex items-center justify-between text-xs text-u-muted mb-1.5"><span>Telegram</span><span>2 min ago</span></div>
              <div class="flex items-center justify-between gap-3"><p class="text-sm">Login code: <strong>71604</strong></p><span class="text-xs font-mono font-semibold bg-blue-50 text-blue-600 rounded-lg px-2.5 py-1.5">Copy</span></div>
            </div>
          </div>
          <p class="text-[11px] text-u-muted mt-4">Illustration only. Sample numbers and codes.</p>
        </div>
      </div>

      <div class="reveal order-1 lg:order-2">
        <p class="text-xs font-semibold uppercase tracking-wider text-teal-600 mb-2">Virtual numbers</p>
        <h2 class="font-display text-2xl sm:text-4xl font-bold mb-4">Receive SMS codes without using your own SIM</h2>
        <p class="text-u-muted text-sm sm:text-base leading-relaxed mb-6">
          Rent a temporary number, use it where a text code is needed, and read the message right in your dashboard. The code is picked out for you, so you can copy it in one tap.
        </p>

        <div class="flex flex-wrap gap-2 mb-6">
          <?php foreach ($numCountries as $cc): ?>
            <span class="inline-flex items-center gap-2 text-xs font-medium bg-white border border-u-line rounded-full px-3 py-1.5"><i class="bi bi-geo-alt text-teal-600"></i><?php echo htmlspecialchars($countryNames[$cc] ?? $cc); ?></span>
          <?php endforeach; ?>
          <span class="inline-flex items-center gap-2 text-xs font-medium bg-white border border-u-line rounded-full px-3 py-1.5"><i class="bi bi-clock text-teal-600"></i>Active <?php echo $numHours; ?> hours</span>
          <?php if ($numPrice): ?><span class="inline-flex items-center gap-2 text-xs font-semibold bg-teal-600 text-white rounded-full px-3 py-1.5">From $<?php echo $numPrice; ?></span><?php endif; ?>
        </div>

        <ul class="space-y-3 mb-8">
          <?php foreach ([
            'Search by country, number type and area code',
            'Messages appear live, no refreshing needed',
            'Release a number early whenever you are done',
          ] as $pt): ?>
            <li class="flex items-start gap-3 text-sm"><i class="bi bi-check-circle-fill text-teal-600 mt-0.5 shrink-0"></i><span><?php echo $pt; ?></span></li>
          <?php endforeach; ?>
        </ul>
        <a href="<?php echo $domain; ?>auth/" class="inline-flex items-center gap-2 bg-teal-600 hover:bg-teal-500 text-white text-sm font-semibold px-6 py-3 rounded-xl transition shadow-sm">Rent a number <i class="bi bi-arrow-right"></i></a>
        <p class="text-xs text-u-muted mt-4">Some websites and apps do not accept virtual numbers, so results depend on the service you are verifying with.</p>
      </div>
    </div>
  </section>

  <!-- ===== How it works ===== -->
  <section id="workflow" class="max-w-6xl mx-auto px-6 py-20">
    <div class="text-center max-w-2xl mx-auto mb-14 reveal">
      <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">How it works</p>
      <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">From sign-up to done in four steps</h2>
      <p class="text-u-muted text-sm sm:text-base">The same simple flow for boosts, accounts and numbers.</p>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6 relative">
      <div class="hidden lg:block absolute top-7 left-[12%] right-[12%] border-t-2 border-dashed border-u-line"></div>
      <?php
      $steps = [
        ['bi-person-plus', 'Create your account', 'Sign up free in under a minute.'],
        ['bi-wallet2', 'Fund your wallet', 'Add funds with the payment methods we support.'],
        ['bi-grid', 'Choose what you need', 'Boost a profile, buy accounts, or rent a number.'],
        ['bi-box-seam', 'Get it in your dashboard', 'Track boosts, open your accounts, read your SMS codes.'],
      ];
      foreach ($steps as $i => $s): ?>
        <div class="reveal relative text-center" style="transition-delay: <?php echo $i * 90; ?>ms">
          <div class="relative z-10 w-14 h-14 mx-auto rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center text-xl shadow-lg shadow-indigo-500/25 mb-4"><i class="bi <?php echo $s[0]; ?>"></i></div>
          <span class="inline-block text-xs font-semibold text-blue-600 mb-1">Step <?php echo $i + 1; ?></span>
          <h3 class="font-semibold mb-1.5"><?php echo $s[1]; ?></h3>
          <p class="text-sm text-u-muted"><?php echo $s[2]; ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===== Why choose us ===== -->
  <section id="expectations" class="bg-u-surface/60 py-20">
    <div class="max-w-6xl mx-auto px-6 grid md:grid-cols-2 gap-12 items-center">
      <div class="reveal"><img src="<?php echo $domain ?>assets/images/media/landing/2.png" alt="" class="rounded-3xl w-full shadow-lg" loading="lazy"></div>
      <div class="reveal">
        <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">Why <?php echo $siteName; ?></p>
        <h2 class="font-display text-2xl sm:text-4xl font-bold mb-4">Built to make ordering simple</h2>
        <p class="text-u-muted text-sm sm:text-base mb-6 leading-relaxed">
          Whether you are growing a brand, managing several profiles or setting up new ones, you get one place to order, pay and keep track.
        </p>
        <ul class="space-y-3">
          <?php foreach ([
            'One wallet and one dashboard for boosts, accounts and numbers.',
            'A clear order history with status for everything you buy.',
            'Previews and live inbox, so you know what you are getting.',
            'Support tickets built into your account, with replies in one place.',
            'Straightforward ordering: pick, pay, done.',
          ] as $point): ?>
            <li class="flex items-start gap-3 text-sm"><i class="bi bi-check-circle-fill text-blue-600 mt-0.5 shrink-0"></i><span><?php echo $point; ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </section>

  <!-- ===== Testimonials ===== -->
  <section id="testimonials" class="max-w-6xl mx-auto px-6 py-20">
    <div class="text-center max-w-2xl mx-auto mb-12 reveal">
      <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">Reviews</p>
      <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">What our clients say</h2>
      <p class="text-u-muted text-sm sm:text-base">A few words from people who use <?php echo $siteName; ?>.</p>
    </div>

    <div class="grid md:grid-cols-3 gap-6">
      <?php
      $testimonials = [
        ["Amara O.", "Content creator", "My engagement picked up within a couple of days of my first order. The dashboard makes it easy to track everything."],
        ["Daniel K.", "Small business owner", "Support responded quickly whenever I had a question about an order. Straightforward process from deposit to delivery."],
        ["Grace T.", "Influencer", "I like being able to see order status and history in one place. Made it easy to plan around a launch."],
      ];
      foreach ($testimonials as $i => $t): ?>
        <div class="reveal bg-white border border-u-line rounded-2xl p-6 shadow-sm" style="transition-delay: <?php echo $i * 80; ?>ms">
          <div class="flex text-amber-400 text-sm mb-3 gap-0.5"><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i></div>
          <p class="text-sm mb-5 leading-relaxed">"<?php echo htmlspecialchars($t[2]); ?>"</p>
          <div class="flex items-center gap-3">
            <span class="w-9 h-9 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 text-white text-sm font-semibold flex items-center justify-center"><?php echo htmlspecialchars(substr($t[0], 0, 1)); ?></span>
            <div><p class="text-sm font-semibold"><?php echo htmlspecialchars($t[0]); ?></p><p class="text-xs text-u-muted"><?php echo htmlspecialchars($t[1]); ?></p></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===== FAQ ===== -->
  <section id="faqs" class="bg-u-surface/60 py-20">
    <div class="max-w-5xl mx-auto px-6">
      <div class="text-center max-w-2xl mx-auto mb-12 reveal">
        <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">F.A.Q</p>
        <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">Frequently asked questions</h2>
        <p class="text-u-muted text-sm sm:text-base">Quick answers about boosting, accounts, virtual numbers and your wallet.</p>
      </div>

      <div class="grid md:grid-cols-2 gap-4 items-start" id="faqAccordion">
        <?php
        $faqs = [
          ["What can I do with " . $sitename . "?", "You can boost social media profiles, buy ready-made social accounts, and rent virtual numbers to receive SMS codes. All three use the same wallet and dashboard."],
          ["How do I buy an account?", "Open Buy Accounts in your dashboard, pick a platform, and preview what is in stock. Choose the exact accounts you want or buy by quantity. Login details appear in My Orders once the order completes."],
          ["What can I see before buying an account?", "Where the supplier provides it, you can preview details such as location and year. You pay only after you have looked at what is available."],
          ["How do virtual numbers work?", "Search for a number by country and type, rent it, and use it wherever you need an SMS code. Messages show up live in your dashboard, with the code highlighted for easy copying."],
          ["Will a virtual number work with every website or app?", "Not always. Some services refuse virtual numbers, so a code is not guaranteed for every site. If you are unsure, check the service's rules before renting."],
          ["How long does a rented number last?", "A number stays active for " . $numHours . " hours after you rent it. You can release it earlier from your dashboard. When it expires, it is removed from your account."],
          ["How do I pay?", "Fund your wallet with the payment methods shown in your dashboard, then spend your balance on boosts, accounts and numbers. Your balance is deducted when you place an order."],
          ["What if an order does not arrive or something is wrong?", "Open a support ticket from your dashboard with your order number. Orders that are still being confirmed show their status in My Orders, and our team will review any problem."],
          ["Which platforms are supported for boosting?", "Instagram, TikTok, YouTube, Facebook and X (Twitter), with more being added. Delivery times depend on the service and package."],
          ["Can I track my orders?", "Yes. My Orders shows your boosts, account purchases and number rentals in one place, each with its status."],
          ["Do I need an account to order?", "Yes. Registration is quick and free, and it lets you manage your wallet, orders and support tickets."],
          ["Is customer support available?", "Yes. You can send support tickets from inside your account at any time and follow the replies there."],
        ];
        foreach ($faqs as $i => $faq): ?>
          <div class="bg-white border border-u-line rounded-2xl overflow-hidden shadow-sm">
            <button type="button" class="faq-toggle w-full text-left px-5 py-4 flex items-center justify-between gap-3" aria-expanded="false">
              <span class="text-sm font-semibold"><?php echo htmlspecialchars($faq[0]); ?></span>
              <i class="bi bi-chevron-down text-u-muted text-xs shrink-0 transition-transform"></i>
            </button>
            <div class="faq-panel hidden px-5 pb-4"><p class="text-sm text-u-muted leading-relaxed"><?php echo htmlspecialchars($faq[1]); ?></p></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ===== CTA ===== -->
  <section class="max-w-6xl mx-auto px-6 py-16">
    <div class="relative overflow-hidden bg-gradient-to-r from-blue-600 via-indigo-600 to-violet-700 rounded-3xl px-8 py-14 text-center text-white">
      <div class="hero-grid absolute inset-0 pointer-events-none opacity-60"></div>
      <div class="relative">
        <h2 class="font-display text-2xl sm:text-4xl font-bold mb-3">One wallet. Boosts, accounts and numbers.</h2>
        <p class="text-blue-100 text-sm sm:text-base mb-8 max-w-xl mx-auto">Create a free account, fund your wallet and place your first order in minutes.</p>
        <a href="<?php echo $domain; ?>auth/" class="inline-flex items-center gap-2 bg-white text-indigo-700 text-sm font-semibold px-7 py-3.5 rounded-xl hover:bg-blue-50 transition shadow-lg shadow-indigo-900/20">Get started <i class="bi bi-arrow-right"></i></a>
      </div>
    </div>
  </section>

  <!-- Contact -->
  <section id="contact" class="max-w-6xl mx-auto px-6 py-20">
    <div class="text-center max-w-2xl mx-auto mb-12">
      <p class="text-xs font-semibold uppercase tracking-wider text-blue-600 mb-2">Contact us</p>
      <h2 class="font-display text-2xl sm:text-3xl font-bold text-u-text mb-3">
        Have any questions about Boost Yard?
      </h2>
      <p class="text-u-muted text-sm">
        Questions about boosts, accounts, virtual numbers or your wallet? Reach out any time and we will help.
      </p>
    </div>

    <?php if (!empty($flashMessage)): ?>
      <div class="max-w-3xl mx-auto mb-6">
        <?php if ($flashType === 'error'): ?>
          <div class="flex items-center gap-3 bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl px-4 py-3 text-sm">
            <i class="bi bi-exclamation-circle-fill text-rose-500 shrink-0"></i>
            <span><?php echo $flashMessage; ?></span>
          </div>
        <?php else: ?>
          <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-2xl px-4 py-3 text-sm">
            <i class="bi bi-check-circle-fill text-emerald-500 shrink-0"></i>
            <span><?php echo $flashMessage; ?></span>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="grid md:grid-cols-2 gap-6">
      <div class="bg-u-card border border-u-line rounded-2xl overflow-hidden shadow-sm">
        <iframe
          src="https://www.google.com/maps/embed?pb=!1m26!1m12!1m3!1d30444.274596168965!2d78.54114692513858!3d17.48198883339408!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!4m11!3e6!4m3!3m2!1d17.4886524!2d78.5495041!4m5!1s0x3bcb9c7ec139a15d%3A0x326d1c90786b2ab6!2sspruko%20technologies!3m2!1d17.474805099999998!2d78.570258!5e0!3m2!1sen!2sin!4v1670225507254!5m2!1sen!2sin"
          class="w-full h-full min-h-[320px] border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
      </div>

      <form method="POST" class="bg-u-card border border-u-line rounded-2xl p-6 shadow-sm space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Full name</label>
            <input type="text" name="fullname" required placeholder="Enter your name"
              class="w-full border border-u-line rounded-xl px-4 py-3 text-sm text-u-text placeholder-u-muted/60 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 transition bg-u-bg">
          </div>
          <div>
            <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Phone number</label>
            <input type="text" name="phone" placeholder="Enter phone number"
              class="w-full border border-u-line rounded-xl px-4 py-3 text-sm text-u-text placeholder-u-muted/60 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 transition bg-u-bg">
          </div>
        </div>
        <div>
          <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Social media profile link</label>
          <input type="text" name="social_url" placeholder="Paste your profile link"
            class="w-full border border-u-line rounded-xl px-4 py-3 text-sm text-u-text placeholder-u-muted/60 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 transition bg-u-bg">
        </div>
        <div>
          <label class="text-xs font-semibold text-u-muted uppercase tracking-wider mb-2 block">Message</label>
          <textarea name="message" required rows="4" placeholder="Write your message or inquiry"
            class="w-full border border-u-line rounded-xl px-4 py-3 text-sm text-u-text placeholder-u-muted/60 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 transition resize-none bg-u-bg"></textarea>
        </div>
        <button type="submit" name="send_contact"
          class="w-full inline-flex items-center justify-center gap-2 bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-400 hover:to-indigo-500 text-white text-sm font-semibold px-5 py-3 rounded-xl transition shadow-sm">
          <i class="bi bi-send"></i> Send message
        </button>
      </form>
    </div>
  </section>

  <!-- ===== Footer ===== -->
  <footer class="bg-gray-900 text-gray-300">
    <div class="max-w-6xl mx-auto px-6 py-16 grid sm:grid-cols-2 md:grid-cols-4 gap-10">
      <div>
        <img src="<?php echo $domain ?>assets/images/logo.png" alt="<?php echo $siteName; ?>" class="h-14 w-auto mb-4">
        <p class="text-sm text-gray-400 leading-relaxed"><?php echo $siteName; ?> brings social boosting, ready-made accounts and virtual numbers together in one wallet and one dashboard.</p>
      </div>
      <div>
        <h4 class="text-white text-sm font-semibold uppercase tracking-wider mb-4">Services</h4>
        <ul class="space-y-2 text-sm text-gray-400">
          <li><a href="#services" class="hover:text-white transition">Social boosting</a></li>
          <li><a href="#accounts" class="hover:text-white transition">Ready-made accounts</a></li>
          <li><a href="#numbers" class="hover:text-white transition">Virtual numbers</a></li>
          <li><a href="#workflow" class="hover:text-white transition">How it works</a></li>
          <li><a href="#faqs" class="hover:text-white transition">FAQ</a></li>
        </ul>
      </div>
      <div>
        <h4 class="text-white text-sm font-semibold uppercase tracking-wider mb-4">Info</h4>
        <ul class="space-y-2 text-sm text-gray-400">
          <li><a href="#products" class="hover:text-white transition">About <?php echo $siteName; ?></a></li>
          <li><a href="#contact" class="hover:text-white transition">Contact us</a></li>
          <li><a href="#" class="hover:text-white transition">Privacy policy</a></li>
          <li><a href="#" class="hover:text-white transition">Terms &amp; conditions</a></li>
        </ul>
      </div>
      <div>
        <h4 class="text-white text-sm font-semibold uppercase tracking-wider mb-4">Contact</h4>
        <ul class="space-y-3 text-sm text-gray-400">
          <li class="flex items-start gap-2"><i class="bi bi-geo-alt mt-0.5"></i> 123 Boost Yard Lane, Social City, US</li>
          <li class="flex items-start gap-2"><i class="bi bi-envelope mt-0.5"></i> support@boostyard.com</li>
          <li class="flex items-start gap-2"><i class="bi bi-telephone mt-0.5"></i> +234 9164687839</li>
        </ul>
      </div>
    </div>
    <div class="border-t border-gray-800 py-5 text-center text-xs text-gray-500">
      Copyright © <span id="year">2025</span> <?php echo $siteName; ?>. All rights reserved.
    </div>
  </footer>

<script>
document.getElementById("year").textContent = new Date().getFullYear();

// Mobile nav
const mobileMenuBtn = document.getElementById("mobileMenuBtn");
const mobileMenu = document.getElementById("mobileMenu");
mobileMenuBtn.addEventListener("click", () => {
  const open = mobileMenu.classList.toggle("hidden") === false;
  mobileMenuBtn.setAttribute("aria-expanded", open);
});
mobileMenu.querySelectorAll("a").forEach(a => a.addEventListener("click", () => { mobileMenu.classList.add("hidden"); mobileMenuBtn.setAttribute("aria-expanded", "false"); }));

// Header shadow on scroll
const siteHeader = document.getElementById("siteHeader");
const onScroll = () => siteHeader.classList.toggle("shadow-md", window.scrollY > 8);
onScroll(); window.addEventListener("scroll", onScroll, { passive: true });

// FAQ accordion
document.querySelectorAll(".faq-toggle").forEach(function (btn) {
  btn.addEventListener("click", function () {
    const panel = btn.nextElementSibling, icon = btn.querySelector("i");
    const isOpen = !panel.classList.contains("hidden");
    document.querySelectorAll(".faq-panel").forEach(p => p.classList.add("hidden"));
    document.querySelectorAll(".faq-toggle").forEach(b => { b.setAttribute("aria-expanded", "false"); b.querySelector("i").style.transform = "rotate(0deg)"; });
    if (!isOpen) { panel.classList.remove("hidden"); btn.setAttribute("aria-expanded", "true"); icon.style.transform = "rotate(180deg)"; }
  });
});

// Reveal on scroll
const revealEls = document.querySelectorAll(".reveal");
if ("IntersectionObserver" in window) {
  const io = new IntersectionObserver((entries) => entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }), { threshold: 0.12 });
  revealEls.forEach(el => io.observe(el));
} else { revealEls.forEach(el => el.classList.add("in")); }
</script>

</body>
</html>
