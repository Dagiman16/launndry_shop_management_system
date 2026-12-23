<?php
require 'config.php';

// ---- Security headers ----
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Redirect already-logged-in users
if (!empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';
$lang  = current_lang();
$isAm  = ($lang === 'am');

// ---- Process login ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        if (isset($user['is_active']) && !(int) $user['is_active']) {
            $error = __('error_inactive');
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']       = (int) $user['id'];
            $_SESSION['full_name']     = $user['full_name'];
            $role = $user['role'];
            if (!in_array($role, ['admin', 'staff'], true)) { $role = 'staff'; }
            $_SESSION['role']          = $role;
            $_SESSION['profile_image'] = $user['profile_image'] ?? null;
            redirect('index.php');
        }
    } else {
        $error = __('error_credentials');
    }
}

// ---- Language texts ----
$t = [
    'brand'          => $isAm ? 'ክሊን ላውንደሪ'                      : 'Clean Laundry',
    'tagline'        => $isAm ? 'ንጹህ ልብስ፣ ደስተኛ ደንበኞች!'           : 'Fresh Clothes, Happy You!',
    'feat1_t'        => $isAm ? 'ታማኝ አገልግሎት'                      : 'Trusted Service',
    'feat2_t'        => $isAm ? 'ፈጣን & አስተማማኝ'                    : 'Fast & Reliable',
    'feat3_t'        => $isAm ? 'ተመጣጣኝ ዋጋ'                        : 'Affordable Price',
    'login_to'       => $isAm ? 'ወደ መለያዎ ይግቡ'                     : 'Login to Your Account',
    'username_ph'    => $isAm ? 'የተጠቃሚ ስም (ስልክ ወይም ኢሜይል)'          : 'Username (Phone or Email)',
    'password_ph'    => $isAm ? 'የይለፍ ቃል'                          : 'Password',
    'remember'       => $isAm ? 'አስታውሰኝ'                           : 'Remember Me',
    'forgot'         => $isAm ? 'የይለፍ ቃል ረሳኽ?'                     : 'Forgot Password?',
    'login_btn'      => $isAm ? 'ግባ'                                : 'Login',
    'or'             => $isAm ? 'ወይም'                               : 'or',
    'create_acct'    => $isAm ? 'አዲስ መለያ ፍጠር'                     : 'Create New Account',
    'wave_msg'       => $isAm ? 'ንጹህ ልብስ ማድረቅ ቀላል ነው!'             : 'ንጽህና የሚጀምረው ከዚህ ነው!',
    'location'       => 'Addis Ababa, Ethiopia',
    'currency'       => 'ETB',
    'copyright'      => $isAm
        ? '© ' . date('Y') . ' ክሊን ላውንደሪ. መብቱ በህግ የተጠበቀ ነው.'
        : '© ' . date('Y') . ' Clean Laundry. All rights reserved.',
    'lang_en'        => 'English',
    'lang_am'        => 'አማርኛ',
    'show_pw'        => $isAm ? 'አሳይ' : 'Show',
    'hide_pw'        => $isAm ? 'ደብቅ'  : 'Hide',
];

$fontFamily = $isAm
    ? "'Noto Sans Ethiopic','Inter','Segoe UI',system-ui,sans-serif"
    : "'Inter','Segoe UI',system-ui,sans-serif";
?>
<!DOCTYPE html>
<html lang="<?= $isAm ? 'am' : 'en' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['login_to']) ?> — <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Noto+Sans+Ethiopic:wght@400;500;600;700;800&display=swap">
<style>
/* ================================================================
   CLEAN LAUNDRY – Login Page 2026
   ================================================================ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  --blue-dark:  #0B1F45;
  --blue-main:  #1769F5;
  --blue-mid:   #1A56DB;
  --blue-light: #E8F0FE;
  --blue-bg:    #EEF4FF;
  --white:      #FFFFFF;
  --text:       #1A202C;
  --muted:      #64748B;
  --border:     #E2E8F0;
  --danger:     #EF4444;
  --danger-bg:  #FEF2F2;
  --shadow-sm:  0 1px 3px rgba(0,0,0,.08);
  --shadow-md:  0 4px 20px rgba(0,0,0,.12);
  --shadow-lg:  0 16px 48px rgba(0,0,0,.18);
  --radius:     14px;
  --transition: .22s ease;
  --font: <?= $fontFamily ?>;
}

html,body{height:100%;min-height:100vh}
body{
  font-family: var(--font);
  font-size: 14px;
  line-height: 1.6;
  color: var(--text);
  background: var(--blue-dark);
  display: flex;
  flex-direction: column;
  overflow-x: hidden;
}

a{color:var(--blue-main);text-decoration:none;transition:opacity var(--transition)}
a:hover{opacity:.8}
input,button,select{font-family:var(--font)}

/* ================================================================
   MAIN LAYOUT
   ================================================================ */
.login-wrapper{
  flex:1;
  display:grid;
  grid-template-columns:1fr 480px;
  min-height:calc(100vh - 56px);
  position:relative;
}

/* ================================================================
   LEFT PANEL – background image FITS the panel (no cropping)
   ================================================================ */
.lp-left{
  position:relative;
  overflow:hidden;
  /* ── Pure CSS recreation of the diagonal blue/white abstract design ── */
  /* Base: white-to-light-blue on the right; the blue shape is painted via pseudo-elements */
  background: linear-gradient(135deg, #EBF4FF 0%, #DDEEFF 50%, #C8E0FF 100%);
  display:flex;
  flex-direction:column;
  justify-content:space-between;
  padding:40px 48px 48px;
}

/* ── Large blue diagonal shape (left ⅔ of panel) ── */
.lp-left .lp-bg-img {
  position: absolute;
  inset: 0;
  z-index: 0;
  pointer-events: none;
}
/* Diagonal blue fill */
.lp-left .lp-bg-img::before {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(155deg, #1769F5 0%, #1251C5 45%, #0d3fa8 70%, #0B2D82 100%);
  clip-path: polygon(0 0, 62% 0, 42% 100%, 0 100%);
}
/* Large white/light circle bottom-left */
.lp-left .lp-bg-img::after {
  content: '';
  position: absolute;
  bottom: -140px; left: -100px;
  width: 400px; height: 400px;
  border-radius: 50%;
  background: rgba(255,255,255,.18);
  border: none;
}
/* Medium circle top-left */
.lp-bg-circ1 {
  position: absolute;
  top: -80px; left: -60px;
  width: 280px; height: 280px;
  border-radius: 50%;
  background: rgba(255,255,255,.13);
  pointer-events: none;
  z-index: 0;
}
/* Light circle bottom-right (white side) */
.lp-bg-circ2 {
  position: absolute;
  bottom: -80px; right: -50px;
  width: 240px; height: 240px;
  border-radius: 50%;
  background: rgba(23,105,245,.08);
  pointer-events: none;
  z-index: 0;
}
/* Subtle asterisk / snowflake mark (right side of panel, light blue) */
.lp-bg-asterisk {
  position: absolute;
  right: 14%; top: 42%;
  transform: translateY(-50%);
  width: 80px; height: 80px;
  pointer-events: none;
  z-index: 0;
  opacity: .22;
}
.lp-bg-asterisk svg { width: 80px; height: 80px; color: #2563EB; }

/* Dark overlay — keeps text readable over the blue shape */
.lp-left::before{
  content:'';
  position:absolute;
  inset:0;
  background: linear-gradient(
    160deg,
    rgba(5,20,65,.55) 0%,
    rgba(5,20,65,.22) 40%,
    rgba(0,0,0,0)     70%
  );
  z-index:1;
  pointer-events:none;
  /* only covers the blue left side */
  clip-path: polygon(0 0, 62% 0, 42% 100%, 0 100%);
}
/* Decorative circle top-right — removed (replaced by lp-bg-circ2) */
.lp-left::after{ content:''; display:none; }
.lp-left .deco-circle-2{ display:none; }

/* Wave SVG at bottom of left */
.lp-wave{
  position:absolute;
  bottom:0; left:0; right:0;
  z-index:2;
  line-height:0;
}

.lp-content{position:relative;z-index:3;display:flex;flex-direction:column;height:100%}

/* Logo */
.lp-logo-wrap{
  display:flex;
  align-items:center;
  gap:14px;
  margin-bottom:auto;
}
.lp-logo-icon{
  width:72px; height:72px;
  background:rgba(255,255,255,.12);
  backdrop-filter:blur(10px);
  border:2px solid rgba(255,255,255,.25);
  border-radius:18px;
  display:flex;
  align-items:center;
  justify-content:center;
  flex-shrink:0;
}
.lp-logo-icon svg{width:40px;height:40px;color:#fff;filter:drop-shadow(0 2px 6px rgba(0,0,0,.3))}

/* Brand name */
.lp-brand{
  display:flex;
  flex-direction:column;
}
.lp-brand-name{
  font-size:38px;
  font-weight:900;
  color:#fff;
  line-height:1.1;
  letter-spacing:-.5px;
  text-shadow:0 2px 12px rgba(0,0,0,.3);
}
.lp-brand-name span{color:#60A5FA}
.lp-tagline{
  font-size:16px;
  color:rgba(255,255,255,.8);
  font-style:italic;
  margin-top:4px;
  font-weight:400;
}

/* Feature pills row */
.lp-features{
  display:flex;
  gap:20px;
  margin-top:36px;
  flex-wrap:wrap;
}
.lp-feat{
  display:flex;
  flex-direction:column;
  align-items:center;
  gap:8px;
  color:#fff;
  text-align:center;
}
.lp-feat-icon{
  width:52px; height:52px;
  background:rgba(255,255,255,.12);
  backdrop-filter:blur(6px);
  border:1.5px solid rgba(255,255,255,.2);
  border-radius:14px;
  display:flex;
  align-items:center;
  justify-content:center;
}
.lp-feat-icon svg{width:24px;height:24px;color:#fff}
.lp-feat-label{font-size:12.5px;font-weight:600;line-height:1.3;opacity:.9}
.lp-feat-sep{
  width:1px;
  height:60px;
  background:rgba(255,255,255,.18);
  align-self:center;
  flex-shrink:0;
}

/* ================================================================
   RIGHT PANEL – login card
   ================================================================ */
.lp-right{
  display:flex;
  flex-direction:column;
  align-items:center;
  justify-content:center;
  padding:32px 40px;
  background:var(--white);
  position:relative;
  box-shadow:-8px 0 40px rgba(0,0,0,.08);
}

/* Language picker – top-right of right panel */
.lp-lang-bar{
  position:absolute;
  top:20px; right:20px;
  z-index:10;
}

/* Card wrapper */
.lp-card{
  width:100%;
  max-width:360px;
  animation:lp-fade-up .4s ease both;
}
@keyframes lp-fade-up{
  from{opacity:0;transform:translateY(16px)}
  to{opacity:1;transform:translateY(0)}
}

/* Card logo */
.lp-card-logo{
  display:flex;
  flex-direction:column;
  align-items:center;
  margin-bottom:20px;
}
.lp-card-icon{
  width:68px; height:68px;
  background:linear-gradient(135deg,var(--blue-main),#60A5FA);
  border-radius:18px;
  display:flex;
  align-items:center;
  justify-content:center;
  box-shadow:0 8px 24px rgba(23,105,245,.35);
  margin-bottom:10px;
}
.lp-card-icon svg{width:36px;height:36px;color:#fff}
.lp-card-brand{
  font-size:22px;
  font-weight:800;
  color:var(--blue-dark);
  line-height:1.1;
}
.lp-card-brand span{color:var(--blue-main)}
.lp-card-sub{
  font-size:13px;
  color:var(--muted);
  margin-top:3px;
  text-align:center;
}

/* Error alert */
.lp-alert{
  background:var(--danger-bg);
  border:1px solid #FECACA;
  color:var(--danger);
  border-radius:10px;
  padding:10px 14px;
  font-size:13.5px;
  font-weight:500;
  margin-bottom:16px;
  display:flex;
  align-items:center;
  gap:8px;
  animation:lp-shake .35s ease;
}
.lp-alert svg{width:16px;height:16px;flex-shrink:0}
@keyframes lp-shake{
  0%,100%{transform:translateX(0)}
  20%,60%{transform:translateX(-5px)}
  40%,80%{transform:translateX(5px)}
}

/* Input fields */
.lp-field{
  position:relative;
  margin-bottom:14px;
}
.lp-field input{
  width:100%;
  padding:12px 44px 12px 44px;
  border:1.5px solid var(--border);
  border-radius:10px;
  font-size:14px;
  color:var(--text);
  background:var(--white);
  transition:border-color var(--transition),box-shadow var(--transition);
  outline:none;
}
.lp-field input:focus{
  border-color:var(--blue-main);
  box-shadow:0 0 0 3px rgba(23,105,245,.12);
}
.lp-field input::placeholder{color:#A0AEC0}
.lp-field .fi-icon{
  position:absolute;
  left:13px; top:50%;
  transform:translateY(-50%);
  color:#94A3B8;
  pointer-events:none;
  display:flex;
}
.lp-field .fi-icon svg{width:17px;height:17px}
.lp-field .fi-eye{
  position:absolute;
  right:12px; top:50%;
  transform:translateY(-50%);
  background:none;
  border:none;
  cursor:pointer;
  color:#94A3B8;
  padding:3px;
  display:flex;
  transition:color var(--transition);
}
.lp-field .fi-eye:hover{color:var(--blue-main)}
.lp-field .fi-eye svg{width:17px;height:17px}

/* Remember + Forgot row */
.lp-row{
  display:flex;
  align-items:center;
  justify-content:space-between;
  margin-bottom:18px;
  flex-wrap:wrap;
  gap:8px;
}
.lp-remember{
  display:flex;
  align-items:center;
  gap:7px;
  font-size:13.5px;
  color:var(--muted);
  cursor:pointer;
  user-select:none;
}
.lp-remember input[type="checkbox"]{
  width:16px; height:16px;
  accent-color:var(--blue-main);
  cursor:pointer;
}
.lp-forgot{
  font-size:13px;
  font-weight:600;
  color:var(--blue-main);
}

/* Login button */
.lp-btn-login{
  width:100%;
  padding:13px;
  background:linear-gradient(135deg,var(--blue-mid),var(--blue-main));
  color:#fff;
  border:none;
  border-radius:10px;
  font-size:15px;
  font-weight:700;
  font-family:var(--font);
  cursor:pointer;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  box-shadow:0 6px 20px rgba(23,105,245,.35);
  transition:transform var(--transition),box-shadow var(--transition),background var(--transition);
  letter-spacing:.01em;
}
.lp-btn-login:hover{
  transform:translateY(-2px);
  box-shadow:0 10px 28px rgba(23,105,245,.45);
  background:linear-gradient(135deg,#1446b8,var(--blue-mid));
}
.lp-btn-login:active{transform:translateY(0)}
.lp-btn-login svg{width:18px;height:18px}

/* OR divider */
.lp-or{
  display:flex;
  align-items:center;
  gap:12px;
  margin:16px 0;
  color:var(--muted);
  font-size:13px;
}
.lp-or::before,.lp-or::after{content:'';flex:1;height:1px;background:var(--border)}

/* Create account button */
.lp-btn-create{
  width:100%;
  padding:12px;
  background:var(--blue-light);
  color:var(--blue-main);
  border:1.5px solid #BFDBFE;
  border-radius:10px;
  font-size:14px;
  font-weight:600;
  font-family:var(--font);
  cursor:pointer;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  transition:all var(--transition);
}
.lp-btn-create:hover{
  background:var(--blue-main);
  color:#fff;
  border-color:var(--blue-main);
  transform:translateY(-1px);
  box-shadow:0 4px 14px rgba(23,105,245,.25);
}
.lp-btn-create svg{width:17px;height:17px}

/* Amharic wave text */
.lp-wave-text{
  text-align:center;
  font-size:13px;
  color:var(--muted);
  margin-top:14px;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:8px;
}
.lp-wave-text::before,.lp-wave-text::after{
  content:'——';
  opacity:.35;
}

/* ================================================================
   LANGUAGE DROPDOWN (login-specific, compact)
   ================================================================ */
.ll-drop{position:relative;display:inline-block}
.ll-trigger{
  display:inline-flex;
  align-items:center;
  gap:5px;
  padding:6px 12px;
  background:#fff;
  border:1.5px solid var(--border);
  border-radius:20px;
  cursor:pointer;
  font-size:12.5px;
  font-weight:600;
  color:var(--muted);
  font-family:var(--font);
  transition:all var(--transition);
}
.ll-trigger:hover{border-color:var(--blue-main);color:var(--blue-main)}
.ll-trigger svg{width:13px;height:13px;transition:transform var(--transition)}
.ll-trigger.open svg.ll-chev{transform:rotate(180deg)}
.ll-panel{
  display:none;
  position:absolute;
  top:calc(100% + 6px);
  right:0;
  background:#fff;
  border:1px solid var(--border);
  border-radius:12px;
  box-shadow:0 8px 24px rgba(0,0,0,.12);
  min-width:150px;
  overflow:hidden;
  z-index:999;
  animation:lp-fade-up .15s ease both;
}
.ll-panel.open{display:block}
.ll-panel a{
  display:flex;
  align-items:center;
  gap:9px;
  padding:10px 14px;
  font-size:13.5px;
  font-weight:500;
  color:var(--text);
  text-decoration:none;
  transition:background var(--transition);
}
.ll-panel a:hover{background:#F0F5FF}
.ll-panel a.active{font-weight:700;color:var(--blue-main);background:#EBF2FF}
.ll-panel a .ll-check{width:14px;height:14px;margin-left:auto;color:var(--blue-main)}
.ll-divider-label{
  padding:8px 14px 4px;
  font-size:10.5px;
  font-weight:700;
  letter-spacing:.06em;
  text-transform:uppercase;
  color:#94A3B8;
}

/* ================================================================
   FOOTER
   ================================================================ */
.lp-footer{
  height:56px;
  background:var(--blue-dark);
  display:flex;
  align-items:center;
  justify-content:space-between;
  padding:0 32px;
  flex-shrink:0;
}
.lp-footer-copy{
  font-size:12.5px;
  color:rgba(255,255,255,.65);
}
.lp-footer-copy strong{color:#fff;font-weight:600}
.lp-footer-right{
  display:flex;
  align-items:center;
  gap:10px;
  font-size:12.5px;
  color:rgba(255,255,255,.65);
}
.lp-footer-flag{font-size:16px}

/* ================================================================
   RESPONSIVE
   ================================================================ */
@media(max-width:900px){
  .login-wrapper{grid-template-columns:1fr}
  .lp-left{display:none}
  .lp-right{min-height:calc(100vh - 56px);box-shadow:none;padding:28px 24px}
  .lp-footer{padding:0 20px}
}
@media(max-width:480px){
  .lp-right{padding:20px 16px}
  .lp-card{max-width:100%}
  .lp-footer{padding:0 14px;gap:6px}
  .lp-footer-right{display:none}
}
</style>
</head>
<body>

<!-- ================================================================
     MAIN CONTENT
     ================================================================ -->
<div class="login-wrapper">

  <!-- ===== LEFT PANEL ===== -->
  <div class="lp-left">
    <span class="deco-circle-2"></span>

    <!-- Abstract CSS background decorations (no image file needed) -->
    <div class="lp-bg-img" aria-hidden="true"></div>
    <span class="lp-bg-circ1" aria-hidden="true"></span>
    <span class="lp-bg-circ2" aria-hidden="true"></span>
    <!-- Asterisk / snowflake mark on the right (white) side -->
    <span class="lp-bg-asterisk" aria-hidden="true">
      <svg viewBox="0 0 80 80" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round">
        <line x1="40" y1="8"  x2="40" y2="72"/>
        <line x1="8"  y1="40" x2="72" y2="40"/>
        <line x1="16" y1="16" x2="64" y2="64"/>
        <line x1="64" y1="16" x2="16" y2="64"/>
      </svg>
    </span>

    <div class="lp-content">

      <!-- Brand -->
      <div>
        <div class="lp-logo-wrap">
          <div class="lp-logo-icon">
            <!-- Shirt + sparkles icon -->
            <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M38.7 6.9L30 4a8 8 0 0 1-12 0L9.3 6.9a4 4 0 0 0-2.68 4.46l1.16 7.14A2 2 0 0 0 9.76 20H13v20a4 4 0 0 0 4 4h14a4 4 0 0 0 4-4V20h3.24a2 2 0 0 0 1.98-1.68l1.16-7.14A4 4 0 0 0 38.7 6.9z" fill="rgba(255,255,255,.9)" stroke="rgba(255,255,255,.3)" stroke-width="1"/>
              <!-- Sparkle left -->
              <path d="M6 8l1 2.5L9.5 11 7 12l-1 2.5L5 12l-2.5-1L5 10z" fill="#60A5FA"/>
              <!-- Sparkle right -->
              <path d="M42 6l.8 2L45 9l-2.2.8L42 12l-.8-2.2L39 9l2.2-.8z" fill="#60A5FA"/>
              <!-- Wave lines -->
              <path d="M18 32 Q21 29 24 32 Q27 35 30 32" stroke="#1769F5" stroke-width="2" stroke-linecap="round" fill="none"/>
              <path d="M17 36 Q20.5 33 24 36 Q27.5 39 31 36" stroke="#1769F5" stroke-width="1.5" stroke-linecap="round" fill="none" opacity=".6"/>
            </svg>
          </div>
        </div>

        <div style="margin-top:28px">
          <div class="lp-brand-name">
            <?php if ($isAm): ?>
              ክሊን <span>ላውንደሪ</span>
            <?php else: ?>
              <span style="color:#fff">Clean</span> <span>Laundry</span>
            <?php endif; ?>
          </div>
          <div class="lp-tagline"><?= e($t['tagline']) ?></div>
        </div>

        <!-- Features -->
        <div class="lp-features">
          <div class="lp-feat">
            <div class="lp-feat-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
              </svg>
            </div>
            <div class="lp-feat-label"><?= e($t['feat1_t']) ?></div>
          </div>
          <div class="lp-feat-sep"></div>
          <div class="lp-feat">
            <div class="lp-feat-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
              </svg>
            </div>
            <div class="lp-feat-label"><?= e($t['feat2_t']) ?></div>
          </div>
          <div class="lp-feat-sep"></div>
          <div class="lp-feat">
            <div class="lp-feat-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
              </svg>
            </div>
            <div class="lp-feat-label"><?= e($t['feat3_t']) ?></div>
          </div>
        </div>
      </div><!-- end top block -->

    </div><!-- .lp-content -->

    <!-- Wave bottom -->
    <div class="lp-wave">
      <svg viewBox="0 0 1440 80" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" style="display:block;width:100%;height:60px">
        <path d="M0,40 C240,80 480,0 720,40 C960,80 1200,0 1440,40 L1440,80 L0,80 Z" fill="rgba(255,255,255,.08)"/>
        <path d="M0,55 C200,20 400,70 600,45 C800,20 1000,65 1200,45 C1300,36 1380,50 1440,55 L1440,80 L0,80 Z" fill="rgba(255,255,255,.05)"/>
      </svg>
    </div>
  </div><!-- .lp-left -->

  <!-- ===== RIGHT PANEL ===== -->
  <div class="lp-right">

    <!-- Language dropdown top-right -->
    <div class="lp-lang-bar">
      <div class="ll-drop" id="llDrop">
        <button type="button" class="ll-trigger" id="llBtn" onclick="toggleLL()" aria-haspopup="true" aria-expanded="false">
          <!-- Globe -->
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <line x1="2" y1="12" x2="22" y2="12"/>
            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
          </svg>
          <span><?= $isAm ? '🇪🇹 አማ' : '🇬🇧 EN' ?></span>
          <!-- Chevron -->
          <svg class="ll-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="6 9 12 15 18 9"/>
          </svg>
        </button>
        <div class="ll-panel" id="llPanel" role="menu">
          <div class="ll-divider-label"><?= $isAm ? 'ቋንቋ / Language' : 'Language / ቋንቋ' ?></div>
          <a href="login.php?lang=en" role="menuitem" class="<?= $lang === 'en' ? 'active' : '' ?>">
            <span style="font-size:17px">🇬🇧</span>
            <span>English</span>
            <?php if ($lang === 'en'): ?>
              <svg class="ll-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            <?php endif; ?>
          </a>
          <a href="login.php?lang=am" role="menuitem" class="<?= $lang === 'am' ? 'active' : '' ?>">
            <span style="font-size:17px">🇪🇹</span>
            <span>አማርኛ</span>
            <?php if ($lang === 'am'): ?>
              <svg class="ll-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            <?php endif; ?>
          </a>
        </div>
      </div>
    </div>

    <div class="lp-card">

      <!-- Card logo -->
      <div class="lp-card-logo">
        <div class="lp-card-icon">
          <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M38.7 6.9L30 4a8 8 0 0 1-12 0L9.3 6.9a4 4 0 0 0-2.68 4.46l1.16 7.14A2 2 0 0 0 9.76 20H13v20a4 4 0 0 0 4 4h14a4 4 0 0 0 4-4V20h3.24a2 2 0 0 0 1.98-1.68l1.16-7.14A4 4 0 0 0 38.7 6.9z" fill="rgba(255,255,255,.95)"/>
            <path d="M6 10l.7 1.8L8.5 12 6.7 12.7 6 14.5l-.7-1.8L3.5 12l1.8-.8z" fill="#fff" opacity=".9"/>
            <path d="M44 7l.6 1.4 1.4.6-1.4.6L44 11l-.6-1.4L42 9l1.4-.6z" fill="#fff" opacity=".9"/>
            <path d="M17 32 Q20.5 29 24 32 Q27.5 35 31 32" stroke="rgba(255,255,255,.8)" stroke-width="2.5" stroke-linecap="round" fill="none"/>
          </svg>
        </div>
        <div class="lp-card-brand">
          <?php if ($isAm): ?>
            ክሊን <span>ላውንደሪ</span>
          <?php else: ?>
            <span style="color:var(--blue-dark)">Clean</span> <span>Laundry</span>
          <?php endif; ?>
        </div>
        <div class="lp-card-sub"><?= e($t['login_to']) ?></div>
      </div>

      <!-- Error -->
      <?php if ($error): ?>
      <div class="lp-alert">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php endif; ?>

      <!-- Form -->
      <form method="post" autocomplete="on" id="loginForm">
        <?= csrf_field() ?>

        <!-- Username -->
        <div class="lp-field">
          <span class="fi-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
            </svg>
          </span>
          <input type="text" name="username" id="usernameInput"
                 placeholder="<?= htmlspecialchars($t['username_ph'], ENT_QUOTES, 'UTF-8') ?>"
                 required autofocus autocomplete="username">
        </div>

        <!-- Password -->
        <div class="lp-field">
          <span class="fi-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
          </span>
          <input type="password" name="password" id="passwordInput"
                 placeholder="<?= htmlspecialchars($t['password_ph'], ENT_QUOTES, 'UTF-8') ?>"
                 required autocomplete="current-password">
          <button type="button" class="fi-eye" id="togglePw" aria-label="Show/hide password">
            <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
            </svg>
          </button>
        </div>

        <!-- Remember + Forgot -->
        <div class="lp-row">
          <label class="lp-remember">
            <input type="checkbox" name="remember">
            <?= htmlspecialchars($t['remember'], ENT_QUOTES, 'UTF-8') ?>
          </label>
          <a href="#" class="lp-forgot"><?= htmlspecialchars($t['forgot'], ENT_QUOTES, 'UTF-8') ?></a>
        </div>

        <!-- Login button -->
        <button type="submit" class="lp-btn-login" id="loginBtn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
            <polyline points="10 17 15 12 10 7"/>
            <line x1="15" y1="12" x2="3" y2="12"/>
          </svg>
          <?= htmlspecialchars($t['login_btn'], ENT_QUOTES, 'UTF-8') ?>
        </button>



      </form>

      <!-- Amharic wave message -->
      <div class="lp-wave-text">
        <?= htmlspecialchars($t['wave_msg'], ENT_QUOTES, 'UTF-8') ?>
      </div>

    </div><!-- .lp-card -->
  </div><!-- .lp-right -->

</div><!-- .login-wrapper -->

<!-- ================================================================
     FOOTER – fixed centered copyright
     ================================================================ -->
<footer class="lp-footer">
  <span class="lp-footer-copy">
    &copy; <?= date('Y') ?> <strong><?= e(SITE_NAME) ?></strong>. <?= $isAm ? 'መብቱ በህግ የተጠበቀ ነው.' : 'All rights reserved.' ?>
  </span>
  <div class="lp-footer-right">
    <span class="lp-footer-flag">🇪🇹</span>
    <span><?= e($t['location']) ?></span>
    <span style="opacity:.3">|</span>
    <span style="color:rgba(255,255,255,.85);font-weight:600"><?= e($t['currency']) ?></span>
  </div>
</footer>

<!-- ================================================================
     SCRIPTS
     ================================================================ -->
<script>
// ---- Show/hide password ----
(function(){
  var btn = document.getElementById('togglePw');
  var inp = document.getElementById('passwordInput');
  var ico = document.getElementById('eyeIcon');
  if(!btn||!inp) return;
  var eyeOn  = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
  var eyeOff = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>';
  btn.addEventListener('click', function(){
    if(inp.type==='password'){
      inp.type='text'; ico.innerHTML=eyeOff;
    } else {
      inp.type='password'; ico.innerHTML=eyeOn;
    }
  });
})();

// ---- Language dropdown ----
function toggleLL(){
  var drop = document.getElementById('llDrop');
  var btn  = document.getElementById('llBtn');
  var pan  = document.getElementById('llPanel');
  var open = pan.classList.toggle('open');
  btn.classList.toggle('open', open);
  btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}
document.addEventListener('click', function(e){
  var d = document.getElementById('llDrop');
  if(d && !d.contains(e.target)){
    document.getElementById('llPanel').classList.remove('open');
    document.getElementById('llBtn').classList.remove('open');
  }
});
document.addEventListener('keydown', function(e){
  if(e.key === 'Escape'){
    document.getElementById('llPanel').classList.remove('open');
    document.getElementById('llBtn').classList.remove('open');
  }
});

// ---- Login button loading state ----
document.getElementById('loginForm').addEventListener('submit', function(){
  var btn = document.getElementById('loginBtn');
  if(btn){
    btn.style.opacity = '.75';
    btn.disabled = true;
    btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:17px;height:17px;animation:lp-spin .7s linear infinite"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> <?= $isAm ? 'እየተገናኘ...' : 'Logging in…' ?>';
    setTimeout(function(){ btn.disabled=false; btn.style.opacity='1'; }, 5000);
  }
});
</script>
<style>
@keyframes lp-spin{to{transform:rotate(360deg)}}
</style>
</body>
</html>
