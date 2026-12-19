<?php
// Lightweight PHP 7.4+ internationalization helper (German & English).

function supported_languages(): array
{
    return [
        'de' => 'Deutsch',
        'en' => 'English',
    ];
}

function detect_browser_lang(): string
{
    $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if ($header === '') {
        return 'de';
    }
    $supported = array_keys(supported_languages());
    $candidates = [];
    foreach (explode(',', $header) as $index => $part) {
        $segments = explode(';', trim($part));
        $tag = strtolower(trim($segments[0] ?? ''));
        if ($tag === '') {
            continue;
        }
        $code = substr($tag, 0, 2);
        $q = 1.0;
        foreach (array_slice($segments, 1) as $param) {
            if (strpos(trim($param), 'q=') === 0) {
                $q = (float) substr(trim($param), 2);
            }
        }
        if (in_array($code, $supported, true)) {
            $candidates[] = ['code' => $code, 'q' => $q, 'i' => $index];
        }
    }
    if (empty($candidates)) {
        return 'de';
    }
    usort($candidates, function ($a, $b) {
        if ($a['q'] === $b['q']) {
            return $a['i'] <=> $b['i'];
        }
        return $b['q'] <=> $a['q'];
    });
    return $candidates[0]['code'];
}

function current_lang(): string
{
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    $supported = array_keys(supported_languages());
    $requested = $_GET['lang'] ?? null;
    if (is_string($requested) && in_array($requested, $supported, true)) {
        $lang = $requested;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $lang;
        }
        if (!headers_sent()) {
            $is_https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            setcookie('lang', $lang, [
                'expires' => time() + 31536000,
                'path' => '/',
                'secure' => $is_https,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        return $lang;
    }

    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['lang']) && in_array($_SESSION['lang'], $supported, true)) {
        $lang = $_SESSION['lang'];
        return $lang;
    }

    if (isset($_COOKIE['lang']) && in_array($_COOKIE['lang'], $supported, true)) {
        $lang = $_COOKIE['lang'];
        return $lang;
    }

    $lang = detect_browser_lang();
    return $lang;
}

function load_translations(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $file = __DIR__ . '/lang/' . $lang . '.php';
    $data = is_file($file) ? require $file : [];
    $cache[$lang] = is_array($data) ? $data : [];
    return $cache[$lang];
}

function t(string $key, array $params = []): string
{
    $lang = current_lang();
    $dict = load_translations($lang);
    $text = $dict[$key] ?? null;
    if ($text === null && $lang !== 'de') {
        $fallback = load_translations('de');
        $text = $fallback[$key] ?? null;
    }
    if ($text === null) {
        $text = $key;
    }
    if ($params) {
        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }
        $text = strtr($text, $replace);
    }
    return $text;
}

function js_translations_json(): string
{
    $keys = [
        'btn_copied',
        'btn_mark_used',
        'btn_mark_open',
        'btn_mark_used_title',
        'btn_mark_open_title',
        'status_used',
        'status_open',
        'toast_copied',
        'toast_copy_failed',
        'toast_marked_used',
        'toast_marked_open',
        'toast_status_failed',
        'err_unknown',
        'edit_dialog_title',
        'theme_to_light',
        'theme_to_dark',
        'theme_to_light_title',
        'theme_to_dark_title',
    ];
    $payload = [];
    foreach ($keys as $key) {
        $payload[$key] = t($key);
    }
    return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

function lang_switch_url(string $target_lang): string
{
    $params = $_GET;
    $params['lang'] = $target_lang;
    $self = $_SERVER['PHP_SELF'] ?? '';
    return $self . '?' . http_build_query($params);
}

function render_lang_switch(): string
{
    $current = current_lang();
    $items = '';
    foreach (supported_languages() as $code => $label) {
        $active = $code === $current;
        $url = htmlspecialchars(lang_switch_url($code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $aria = $active ? ' aria-current="true"' : '';
        $cls = $active ? ' class="is-active"' : '';
        $title = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $items .= '<a href="' . $url . '"' . $cls . $aria . ' hreflang="' . $code . '" title="' . $title . '">' . strtoupper($code) . '</a>';
    }
    $group_label = htmlspecialchars(t('lang_switch_aria'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<div class="lang-switch" role="group" aria-label="' . $group_label . '">' . $items . '</div>';
}
