<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate — Find Your Band or Bandmates</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css"/>
  <style>
    :root {
      --bg: #0b0f14;
      --card: #121823;
      --text: #e7eef7;
      --muted: #a7b4c8;
      --accent: #6ee7b7;
      --accent-2: #60a5fa;
      --accent-3: #f59e0b;
      --ring: rgba(110,231,183,.25);
    }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body {
      margin: 0;
      font-family: 'Poppins', system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color: var(--text);
      background:
        radial-gradient(1200px 800px at -10% -20%, rgba(96,165,250,.15), transparent 60%),
        radial-gradient(1000px 700px at 110% -10%, rgba(110,231,183,.12), transparent 60%),
        radial-gradient(900px 700px at 50% 120%, rgba(245,158,11,.10), transparent 60%),
        var(--bg);
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }

    a { color: inherit; text-decoration: none; }
    img { max-width: 100%; display: block; }

    /* Header */
    .nav {
      position: sticky; top: 0; z-index: 30;
      display: flex; align-items: center; justify-content: space-between;
      padding: 16px 24px; backdrop-filter: blur(8px);
      background: rgba(11,15,20,.5); border-bottom: 1px solid rgba(255,255,255,.06);
    }
    .brand { display: flex; gap: 10px; align-items: center; font-weight: 700; letter-spacing: .3px; }
    .brand i { color: var(--accent-2); }
    .nav .actions a { margin-left: 12px; font-weight: 600; font-size: 14px; }
    .btn { padding: 10px 16px; border-radius: 10px; border: 1px solid rgba(255,255,255,.08); background: rgba(255,255,255,.04); color: var(--text); display: inline-flex; align-items: center; gap: 8px; }
    .btn.primary { background: linear-gradient(135deg, var(--accent-2), var(--accent)); color: #0b0f14; border: none; box-shadow: 0 8px 22px -10px var(--ring); }

    /* Hero */
    .hero { padding: 80px 24px; max-width: 1100px; margin: 0 auto; display: grid; grid-template-columns: 1.2fr 1fr; gap: 36px; align-items: center; min-height: 96vh; align-content: center; }
    .hero h1 { font-size: clamp(32px, 5vw, 54px); line-height: 1.1; margin: 0 0 14px; }
    .hero p { color: var(--muted); font-size: clamp(15px, 2.2vw, 18px); margin: 0 0 24px; }
    .hero .cta { display: flex; gap: 12px; flex-wrap: wrap; }
    .pill { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; padding: 6px 10px; border-radius: 999px; background: rgba(96,165,250,.12); color: var(--text); border: 1px solid rgba(96,165,250,.25); width: fit-content; }
    .hero-card { background: linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02)); border: 1px solid rgba(255,255,255,.08); border-radius: 18px; padding: 18px; box-shadow: 0 12px 30px -20px rgba(0,0,0,.8); }
    .hero-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
    .mini-card { background: rgba(0,0,0,.25); border: 1px solid rgba(255,255,255,.06); border-radius: 14px; padding: 14px; display: flex; gap: 12px; align-items: center; }
    .mini-card i { color: var(--accent); }

    /* Sections */
    .section { padding: 60px 24px; max-width: 1100px; margin: 0 auto; }
    .hero + .section { padding-top: 8px; }
    .section h2 { font-size: 28px; margin: 0 0 10px; }
    .muted { color: var(--muted); }
    .grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
    .card { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.08); border-radius: 16px; padding: 18px; }
    .card h3 { margin: 10px 0 8px; font-size: 18px; }
    .icon { width: 44px; height: 44px; border-radius: 10px; display: grid; place-items: center; }
    .i-blue { background: rgba(96,165,250,.15); color: var(--accent-2); }
    .i-green { background: rgba(110,231,183,.18); color: var(--accent); }
    .i-amber { background: rgba(245,158,11,.18); color: var(--accent-3); }

    /* CTA */
    .cta-wrap { display: grid; gap: 14px; grid-template-columns: 1fr; }
    .cta-banner { background: linear-gradient(135deg, rgba(96,165,250,.18), rgba(110,231,183,.18)); border: 1px solid rgba(255,255,255,.12); border-radius: 16px; padding: 22px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }

    /* Footer */
    footer { padding: 40px 24px; color: var(--muted); text-align: center; border-top: 1px solid rgba(255,255,255,.08); }

    /* Responsive */
    @media (max-width: 900px) {
      .hero { grid-template-columns: 1fr; padding-top: 48px; padding-bottom: 56px; min-height: 80vh; }
    }
    @media (max-width: 720px) {
      .grid-3 { grid-template-columns: 1fr; }
      .nav .actions { display: none; }
    }
  </style>
</head>
<body>
  <header class="nav">
    <div class="brand">
      <i class="fa-solid fa-music"></i>
      <span>BandMate</span>
    </div>
    <div class="actions">
      <a class="btn" href="login.php"><i class="fa-regular fa-user"></i> Login</a>
      <a class="btn primary" href="signup.php"><i class="fa-solid fa-user-plus"></i> Sign up</a>
    </div>
  </header>

  <main>
    <!-- Hero -->
    <section class="hero">
      <div>
        <span class="pill"><i class="fa-solid fa-bolt"></i> Match with musicians fast</span>
        <h1>Find your band. Join a crew. Make music together.</h1>
        <p class="muted">BandMate helps you discover musicians by instrument, genre, and location. Create a band or join one, chat, and start jamming.</p>
        <div class="cta">
          <a class="btn primary" href="login.php"><i class="fa-solid fa-rocket"></i> Get Started</a>
        </div>
      </div>
      <div class="hero-card">
        <div class="hero-grid">
          <div class="mini-card"><i class="fa-solid fa-drum"></i> Drummers nearby</div>
          <div class="mini-card"><i class="fa-solid fa-guitar"></i> Guitarists into Rock</div>
          <div class="mini-card"><i class="fa-solid fa-microphone"></i> Vocalists seeking band</div>
          <div class="mini-card"><i class="fa-solid fa-keyboard"></i> Keyboardists for Pop</div>
        </div>
      </div>
    </section>

    <!-- Features -->
    <section class="section">
      <h2>Why BandMate?</h2>
      <p class="muted">Everything you need to form a band or find new members.</p>
      <div class="grid-3" style="margin-top:16px;">
        <div class="card">
          <div class="icon i-blue"><i class="fa-solid fa-filter"></i></div>
          <h3>Smart Matching</h3>
          <p class="muted">Filter by instrument, genre, skill level, and availability to quickly find the right people.</p>
        </div>
        <div class="card">
          <div class="icon i-green"><i class="fa-solid fa-users"></i></div>
          <h3>Groups & Bands</h3>
          <p class="muted">Create a band or join existing groups. Manage roles and collaborate from day one.</p>
        </div>
        <div class="card">
          <div class="icon i-amber"><i class="fa-solid fa-comments"></i></div>
          <h3>Built-in Chat</h3>
          <p class="muted">Message prospects instantly and keep all your conversations in one place.</p>
        </div>
      </div>
    </section>

    <!-- How it works -->
    <section class="section">
      <h2>How it works</h2>
      <div class="grid-3" style="margin-top:16px;">
        <div class="card">
          <div class="icon i-blue"><i class="fa-solid fa-user-plus"></i></div>
          <h3>1. Create your profile</h3>
          <p class="muted">Tell us your instruments, genres, and experience. Add a photo and a short bio.</p>
        </div>
        <div class="card">
          <div class="icon i-green"><i class="fa-solid fa-magnifying-glass"></i></div>
          <h3>2. Discover musicians</h3>
          <p class="muted">Browse and search the community. Use filters to narrow results.</p>
        </div>
        <div class="card">
          <div class="icon i-amber"><i class="fa-solid fa-handshake-angle"></i></div>
          <h3>3. Connect & form a band</h3>
          <p class="muted">Send messages, create a group, and start jamming. It’s that simple.</p>
        </div>
      </div>
    </section>

    <!-- CTA Banner -->
    <section class="section">
      <div class="cta-wrap">
        <div class="cta-banner">
          <div>
            <h3>Ready to build your band?</h3>
            <p class="muted">Join free and find your next bandmate today.</p>
          </div>
          <div>
            <a class="btn primary" href="signup.php"><i class="fa-solid fa-user-plus"></i> Create Account</a>
            <a class="btn" href="login.php"><i class="fa-regular fa-user"></i> I already have an account</a>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer>
    <div>© <?php echo date('Y'); ?> BandMate. All rights reserved.</div>
  </footer>
</body>
</html>