<?php
// ============================================================
// CLEAN LAUNDRY – Language / i18n helper
// ============================================================

/**
 * Handle language switching via GET parameter.
 * Must be called AFTER session_start().
 */
function init_language(): void
{
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'am'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('cl_lang', $_GET['lang'], [
            'expires'  => time() + 365 * 24 * 3600,
            'path'     => '/',
            'samesite' => 'Lax',
            'httponly' => false,
        ]);
    }
    if (empty($_SESSION['lang'])) {
        $_SESSION['lang'] = $_COOKIE['cl_lang'] ?? 'en';
    }
}

/**
 * Load translation strings for the current language.
 */
function load_translations(): array
{
    static $strings = null;
    if ($strings !== null) {
        return $strings;
    }
    $lang    = $_SESSION['lang'] ?? 'en';
    $file    = __DIR__ . '/../languages/' . $lang . '.php';
    $strings = file_exists($file) ? require $file : require __DIR__ . '/../languages/en.php';
    return $strings;
}

/**
 * Translate a key.  Supports {placeholder} substitution.
 *
 *   __('dashboard')                        → "Dashboard" / "ዳሽቦርድ"
 *   __('order_saved', ['ref' => 'CL-001'])  → "Order CL-001 saved…"
 */
function __(string $key, array $vars = []): string
{
    static $t = null;
    if ($t === null) {
        $t = load_translations();
    }
    $str = $t[$key] ?? $key;
    foreach ($vars as $k => $v) {
        $str = str_replace('{' . $k . '}', $v, $str);
    }
    return $str;
}

/** HTML-escaped translate. */
function _e(string $key, array $vars = []): string
{
    return htmlspecialchars(__($key, $vars), ENT_QUOTES, 'UTF-8');
}

/** Active language code: 'en' or 'am'. */
function current_lang(): string
{
    return $_SESSION['lang'] ?? 'en';
}

/** True when Amharic is selected. */
function is_amharic(): bool
{
    return current_lang() === 'am';
}

/**
 * Build a URL that switches language while preserving the current page and
 * all existing GET params (except any previous ?lang=).
 */
function lang_url(string $lang): string
{
    $uri  = $_SERVER['REQUEST_URI'] ?? '';
    // Strip existing lang= param
    $uri  = preg_replace('/([?&])lang=[a-z]{2}(&?)/', '$1', $uri);
    $uri  = preg_replace('/\?$/', '', $uri);        // trailing ?
    $uri  = preg_replace('/&$/', '', $uri);          // trailing &
    $sep  = str_contains($uri, '?') ? '&' : '?';
    return $uri . $sep . 'lang=' . $lang;
}

/**
 * Render the language dropdown widget.
 *
 * @param bool $dark  true  = white-on-dark (sidebar)
 *                    false = dark-on-white (topbar, login)
 */
function lang_switcher(bool $dark = false): string
{
    return lang_dropdown($dark);    // unified entry-point
}

/**
 * Professional language dropdown with globe icon.
 *
 * Usage: echo lang_dropdown();         // topbar (light)
 *        echo lang_dropdown(true);     // sidebar (dark)
 */
function lang_dropdown(bool $dark = false): string
{
    $lang    = current_lang();
    $enUrl   = htmlspecialchars(lang_url('en'));
    $amUrl   = htmlspecialchars(lang_url('am'));
    $isEn    = ($lang === 'en');

    // --- Colour tokens ---
    $wrapBg     = $dark ? 'rgba(255,255,255,.08)'  : '#F4F7FC';
    $wrapBorder = $dark ? 'rgba(255,255,255,.14)'  : '#E2E8F0';
    $btnColor   = $dark ? 'rgba(255,255,255,.85)'  : '#64748B';
    $btnHoverBg = $dark ? 'rgba(255,255,255,.12)'  : '#E2E8F0';
    $panelBg    = '#fff';
    $panelShadow= '0 8px 24px rgba(0,0,0,.14)';
    $labelColor = '#172B4D';
    $mutedColor = '#94A3B8';
    $activeBg   = '#EBF2FF';
    $activeColor= '#1769F5';

    $flag = $isEn ? '🇬🇧' : '🇪🇹';
    $text = $isEn ? 'EN'   : 'አማ';

    // Globe SVG
    $globe = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
           . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
           . ' style="width:14px;height:14px;flex-shrink:0">'
           . '<circle cx="12" cy="12" r="10"/>'
           . '<line x1="2" y1="12" x2="22" y2="12"/>'
           . '<path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>'
           . '</svg>';

    // Chevron
    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
             . ' stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"'
             . ' style="width:12px;height:12px;flex-shrink:0;transition:transform .2s ease" id="langChevron">'
             . '<polyline points="6 9 12 15 18 9"/>'
             . '</svg>';

    // Check icon
    $checkSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
              . ' stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"'
              . ' style="width:14px;height:14px;color:' . $activeColor . '">'
              . '<polyline points="20 6 9 17 4 12"/>'
              . '</svg>';

    $id = 'langDropWrap';

    $html  = '<div id="' . $id . '" style="position:relative;display:inline-flex;align-items:center">';

    // Trigger button
    $html .= '<button type="button" id="langBtn"'
           . ' aria-haspopup="true" aria-expanded="false" aria-label="' . ($isEn ? 'Language' : 'ቋንቋ') . '"'
           . ' onclick="toggleLangDrop()" '
           . ' style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;'
           . 'background:' . $wrapBg . ';border:1px solid ' . $wrapBorder . ';'
           . 'border-radius:20px;cursor:pointer;font-family:inherit;font-size:12.5px;font-weight:600;'
           . 'color:' . $btnColor . ';transition:background .2s;white-space:nowrap;'
           . 'line-height:1;">'
           . $globe
           . '<span>' . $flag . ' ' . $text . '</span>'
           . $chevron
           . '</button>';

    // Panel
    $html .= '<div id="langPanel" role="menu"'
           . ' style="display:none;position:absolute;top:calc(100% + 6px);right:0;z-index:999;'
           . 'background:' . $panelBg . ';border-radius:12px;border:1px solid #E2E8F0;'
           . 'box-shadow:' . $panelShadow . ';min-width:160px;overflow:hidden;'
           . 'animation:langFadeIn .15s ease both">';

    // Header inside panel
    $html .= '<div style="padding:10px 14px 8px;font-size:11px;font-weight:700;'
           . 'text-transform:uppercase;letter-spacing:.06em;color:' . $mutedColor . '">'
           . ($isEn ? 'Language / ቋንቋ' : 'ቋንቋ / Language')
           . '</div>';

    // Divider
    $html .= '<div style="height:1px;background:#F1F5F9;margin:0 10px 4px"></div>';

    // English option
    $html .= '<a href="' . $enUrl . '" role="menuitem"'
           . ' style="display:flex;align-items:center;gap:10px;padding:9px 14px;'
           . 'font-size:13.5px;font-weight:' . ($isEn ? '700' : '500') . ';'
           . 'color:' . $labelColor . ';text-decoration:none;'
           . 'background:' . ($isEn ? $activeBg : 'transparent') . ';'
           . 'transition:background .15s"'
           . ' onmouseover="if(!this.style.background.includes(\'' . substr($activeBg,1) . '\'))this.style.background=\'' . $btnHoverBg . '\'"'
           . ' onmouseout="this.style.background=\'' . ($isEn ? $activeBg : 'transparent') . '\'">'
           . '<span style="font-size:18px;line-height:1">🇬🇧</span>'
           . '<span style="flex:1">English</span>'
           . ($isEn ? $checkSvg : '')
           . '</a>';

    // Amharic option
    $isAm = !$isEn;
    $html .= '<a href="' . $amUrl . '" role="menuitem"'
           . ' style="display:flex;align-items:center;gap:10px;padding:9px 14px;'
           . 'font-size:13.5px;font-weight:' . ($isAm ? '700' : '500') . ';'
           . 'color:' . $labelColor . ';text-decoration:none;'
           . 'background:' . ($isAm ? $activeBg : 'transparent') . ';'
           . 'transition:background .15s"'
           . ' onmouseover="if(!this.style.background.includes(\'' . substr($activeBg,1) . '\'))this.style.background=\'' . $btnHoverBg . '\'"'
           . ' onmouseout="this.style.background=\'' . ($isAm ? $activeBg : 'transparent') . '\'">'
           . '<span style="font-size:18px;line-height:1">🇪🇹</span>'
           . '<span style="flex:1">አማርኛ</span>'
           . ($isAm ? $checkSvg : '')
           . '</a>';

    $html .= '<div style="height:4px"></div>';
    $html .= '</div>'; // panel

    $html .= '</div>'; // wrapper

    // One-time JS (injected inline; guard against duplicate)
    $html .= '<script>
if(!window._langDropInit){window._langDropInit=true;
  var _ldOpen=false;
  function toggleLangDrop(){
    _ldOpen=!_ldOpen;
    var p=document.getElementById("langPanel");
    var b=document.getElementById("langBtn");
    var c=document.getElementById("langChevron");
    if(p){p.style.display=_ldOpen?"block":"none";}
    if(b){b.setAttribute("aria-expanded",_ldOpen?"true":"false");}
    if(c){c.style.transform=_ldOpen?"rotate(180deg)":"rotate(0deg)";}
  }
  document.addEventListener("click",function(e){
    var w=document.getElementById("langDropWrap");
    if(w&&!w.contains(e.target)&&_ldOpen){toggleLangDrop();}
  });
  document.addEventListener("keydown",function(e){
    if(e.key==="Escape"&&_ldOpen){toggleLangDrop();}
  });
}
</script>';

    // Keyframe for fade-in
    $html .= '<style>
@keyframes langFadeIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
</style>';

    return $html;
}
