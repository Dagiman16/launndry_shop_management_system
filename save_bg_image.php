<?php
/**
 * CLEAN LAUNDRY – Background Image Installer
 * ===========================================
 * 
 * HOW TO USE (choose one option):
 *
 * OPTION A — Copy from your computer:
 *   1. Save your laundry photo as:
 *      C:\xampp\htdocs\laundry-shop-system\assets\images\laundry-bg.jpg
 *   2. Done! No need to open this page.
 *
 * OPTION B — Use this page to download from a URL:
 *   1. Open: http://localhost/laundry-shop-system/save_bg_image.php
 *   2. Enter the full URL of your image and click Save.
 *
 * DELETE this file after the image is in place.
 */

$dest    = __DIR__ . '/assets/images/laundry-bg.jpg';
$imgDir  = __DIR__ . '/assets/images/';
$message = '';
$success = false;

// Create directory if needed
if (!is_dir($imgDir)) {
    mkdir($imgDir, 0755, true);
}

// Handle upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- File upload ----
    if (!empty($_FILES['imgfile']['tmp_name']) && $_FILES['imgfile']['error'] === UPLOAD_ERR_OK) {
        $mime    = mime_content_type($_FILES['imgfile']['tmp_name']);
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowed, true)) {
            $message = '❌ Only JPG, PNG or WebP images are allowed.';
        } elseif ($_FILES['imgfile']['size'] > 10 * 1024 * 1024) {
            $message = '❌ File too large (max 10 MB).';
        } elseif (move_uploaded_file($_FILES['imgfile']['tmp_name'], $dest)) {
            $message = '✅ Image saved to <code>assets/images/laundry-bg.jpg</code>. You can now delete this file and reload the login page!';
            $success = true;
        } else {
            $message = '❌ Could not save file. Check folder permissions.';
        }
    }
    // ---- URL download ----
    elseif (!empty($_POST['img_url'])) {
        $url = filter_var(trim($_POST['img_url']), FILTER_VALIDATE_URL);
        if (!$url) {
            $message = '❌ Invalid URL.';
        } else {
            $data = @file_get_contents($url, false, stream_context_create([
                'http' => ['timeout' => 20, 'user_agent' => 'Mozilla/5.0']
            ]));
            if ($data === false) {
                $message = '❌ Could not download the image. Check the URL.';
            } else {
                file_put_contents($dest, $data);
                $message = '✅ Image downloaded and saved! Reload the login page.';
                $success = true;
            }
        }
    }
}

$exists = file_exists($dest);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Save Background Image – Clean Laundry</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',system-ui,sans-serif;background:#F4F7FC;color:#172B4D;padding:30px;min-height:100vh;display:flex;align-items:center;justify-content:center}
.card{background:#fff;border-radius:16px;padding:36px 40px;max-width:560px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.10)}
h1{font-size:20px;font-weight:800;margin-bottom:4px;color:#0B1F45}
.sub{color:#64748B;font-size:13.5px;margin-bottom:28px}
.status{padding:12px 16px;border-radius:10px;margin-bottom:20px;font-size:14px;font-weight:500}
.status.ok{background:#D1FAE5;color:#065F46;border:1px solid #A7F3D0}
.status.err{background:#FEE2E2;color:#991B1B;border:1px solid #FECACA}
h3{font-size:14px;font-weight:700;margin-bottom:10px;color:#0B1F45}
.section{margin-bottom:24px;padding:20px;background:#F8FAFC;border-radius:10px;border:1px solid #E2E8F0}
label{display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px}
input[type=text],input[type=file]{width:100%;padding:9px 12px;border:1.5px solid #E2E8F0;border-radius:8px;font-size:14px;font-family:inherit}
input:focus{outline:none;border-color:#1769F5;box-shadow:0 0 0 3px rgba(23,105,245,.1)}
button{width:100%;padding:11px;background:linear-gradient(135deg,#1769F5,#1A56DB);color:#fff;border:none;border-radius:9px;font-size:14px;font-weight:700;cursor:pointer;margin-top:10px;font-family:inherit}
button:hover{opacity:.9}
.or-div{text-align:center;color:#94A3B8;font-size:13px;margin:16px 0;position:relative}
.or-div::before,.or-div::after{content:'';position:absolute;top:50%;height:1px;background:#E2E8F0;width:40%}
.or-div::before{left:0}.or-div::after{right:0}
.note{background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:12px 16px;font-size:13px;color:#92400E;margin-top:20px}
.preview{margin-top:16px;border-radius:10px;overflow:hidden;border:2px solid #E2E8F0}
.preview img{width:100%;display:block}
code{background:#F1F5F9;padding:1px 6px;border-radius:4px;font-size:12px}
</style>
</head>
<body>
<div class="card">
  <h1>🖼️ Background Image Installer</h1>
  <p class="sub">Save your laundry background image for the login page.</p>

  <?php if ($message): ?>
  <div class="status <?= $success ? 'ok' : 'err' ?>"><?= $message ?></div>
  <?php endif; ?>

  <?php if ($exists): ?>
  <div class="status ok">✅ Image already exists at <code>assets/images/laundry-bg.jpg</code></div>
  <div class="preview">
    <img src="assets/images/laundry-bg.jpg?v=<?= time() ?>" alt="Background preview">
  </div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <div class="section">
      <h3>Option 1 — Upload from your computer</h3>
      <label for="imgfile">Select image file (JPG, PNG, WebP — max 10MB)</label>
      <input type="file" name="imgfile" id="imgfile" accept="image/jpeg,image/png,image/webp">
      <button type="submit">📤 Upload & Save</button>
    </div>
    <div class="or-div">or</div>
    <div class="section">
      <h3>Option 2 — Download from URL</h3>
      <label for="img_url">Image URL</label>
      <input type="text" name="img_url" id="img_url" placeholder="https://example.com/laundry.jpg">
      <button type="submit">⬇️ Download & Save</button>
    </div>
  </form>

  <div class="note">
    <strong>⚠️ Security note:</strong> Delete <code>save_bg_image.php</code> after the image is saved.
    <br><br>
    <strong>Quick manual option:</strong> Copy your photo directly to:<br>
    <code>C:\xampp\htdocs\laundry-shop-system\assets\images\laundry-bg.jpg</code>
  </div>
</div>
</body>
</html>
