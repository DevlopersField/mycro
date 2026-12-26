<?php
/**
 * Mobile App helpers: local QR code (SVG, no external service), APK version
 * reader and the "Download the Android app" block used on two screens.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- QR code (byte mode, error level M, versions 1-10) ---------------- */

/** Returns the module matrix (rows of 0/1), or [] when the text is too long. */
function mycrms_qr_matrix(string $text): array {
    // version => [ec words per block, blocks A, data words A, blocks B, data words B]
    $spec = [1=>[10,1,16,0,0],2=>[16,1,28,0,0],3=>[26,1,44,0,0],4=>[18,2,32,0,0],5=>[24,2,43,0,0],
        6=>[16,4,27,0,0],7=>[18,4,31,0,0],8=>[22,2,38,2,39],9=>[22,3,36,2,37],10=>[26,4,43,1,44]];
    $align = [1=>[],2=>[6,18],3=>[6,22],4=>[6,26],5=>[6,30],6=>[6,34],7=>[6,22,38],8=>[6,24,42],9=>[6,26,46],10=>[6,28,50]];
    $len = strlen($text); $ver = 0; $cap = 0;
    foreach ($spec as $v => $s) {
        $cap = $s[1] * $s[2] + $s[3] * $s[4];
        if (4 + ($v < 10 ? 8 : 16) + 8 * $len <= $cap * 8) { $ver = $v; break; }
    }
    if (!$ver || $len === 0) { return []; }

    // Data bit stream with padding.
    $bits = '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $len; $i++) { $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT); }
    $bits .= str_repeat('0', min(4, $cap * 8 - strlen($bits)));
    if (strlen($bits) % 8) { $bits .= str_repeat('0', 8 - strlen($bits) % 8); }
    $data = array_map('bindec', str_split($bits, 8));
    for ($i = 0; count($data) < $cap; $i++) { $data[] = $i % 2 ? 0x11 : 0xEC; }

    // Reed-Solomon over GF(256), polynomial 0x11D.
    $exp = []; $log = []; $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) { $x ^= 0x11D; } }
    $mul = static fn(int $a, int $b): int => ($a && $b) ? $exp[($log[$a] + $log[$b]) % 255] : 0;
    [$ecn, $na, $da, $nb, $db] = $spec[$ver];
    $gen = [1];
    for ($i = 0; $i < $ecn; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $c) { $next[$j] ^= $c; $next[$j + 1] ^= $mul($c, $exp[$i]); }
        $gen = $next;
    }
    $blocks = []; $ecs = []; $pos = 0;
    for ($b = 0; $b < $na + $nb; $b++) {
        $size = $b < $na ? $da : $db;
        $block = array_slice($data, $pos, $size); $pos += $size;
        $rem = array_merge($block, array_fill(0, $ecn, 0));
        for ($i = 0; $i < $size; $i++) {
            $f = $rem[$i];
            if ($f) { foreach ($gen as $j => $c) { $rem[$i + $j] ^= $mul($c, $f); } }
        }
        $blocks[] = $block; $ecs[] = array_slice($rem, $size);
    }
    $words = [];
    for ($i = 0; $i < max($da, $db); $i++) { foreach ($blocks as $bl) { if (isset($bl[$i])) { $words[] = $bl[$i]; } } }
    for ($i = 0; $i < $ecn; $i++) { foreach ($ecs as $ec) { $words[] = $ec[$i]; } }

    // Function patterns. null = free data module.
    $n = 17 + 4 * $ver;
    $m = array_fill(0, $n, array_fill(0, $n, null));
    foreach ([[0,0],[0,$n-7],[$n-7,0]] as [$r, $c]) {
        for ($y = -1; $y <= 7; $y++) {
            for ($x = -1; $x <= 7; $x++) {
                if ($r + $y < 0 || $r + $y >= $n || $c + $x < 0 || $c + $x >= $n) { continue; }
                $d = max(abs($y - 3), abs($x - 3));
                $m[$r + $y][$c + $x] = ($d !== 2 && $d !== 4) ? 1 : 0;
            }
        }
    }
    foreach ($align[$ver] as $r) {
        foreach ($align[$ver] as $c) {
            if ($m[$r][$c] !== null) { continue; }
            for ($y = -2; $y <= 2; $y++) { for ($x = -2; $x <= 2; $x++) { $m[$r + $y][$c + $x] = max(abs($y), abs($x)) !== 1 ? 1 : 0; } }
        }
    }
    for ($i = 8; $i < $n - 8; $i++) { $m[6][$i] = $m[$i][6] = ($i + 1) % 2; }
    // Format info positions (filled per mask below).
    $fpos = [];
    for ($i = 0; $i < 15; $i++) {
        $a = $i < 6 ? [$i, 8] : ($i < 8 ? [$i + 1, 8] : ($i === 8 ? [8, 7] : [8, 14 - $i]));
        $b = $i < 8 ? [8, $n - 1 - $i] : [$n - 15 + $i, 8];
        $fpos[$i] = [$a, $b];
        $m[$a[0]][$a[1]] = 0; $m[$b[0]][$b[1]] = 0;
    }
    $m[$n - 8][8] = 1;
    if ($ver >= 7) {
        $rem = $ver;
        for ($i = 0; $i < 12; $i++) { $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25); }
        $vi = ($ver << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $bit = ($vi >> $i) & 1; $a = $n - 11 + $i % 3; $b = intdiv($i, 3);
            $m[$a][$b] = $bit; $m[$b][$a] = $bit;
        }
    }

    // Place data in the two-column zigzag.
    $free = [];
    $stream = ''; foreach ($words as $w) { $stream .= str_pad(decbin($w), 8, '0', STR_PAD_LEFT); }
    $k = 0; $up = true;
    for ($right = $n - 1; $right > 0; $right -= 2) {
        if ($right === 6) { $right = 5; }
        for ($i = 0; $i < $n; $i++) {
            $y = $up ? $n - 1 - $i : $i;
            foreach ([$right, $right - 1] as $x) {
                if ($m[$y][$x] !== null) { continue; }
                $m[$y][$x] = isset($stream[$k]) ? (int) $stream[$k] : 0; $k++;
                $free[] = [$y, $x];
            }
        }
        $up = !$up;
    }

    // Try all eight masks and keep the easiest one to scan.
    $best = null; $bestScore = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $t = $m;
        foreach ($free as [$y, $x]) {
            $hit = [($y + $x) % 2, $y % 2, $x % 3, ($y + $x) % 3, (intdiv($y, 2) + intdiv($x, 3)) % 2,
                ($y * $x) % 2 + ($y * $x) % 3, (($y * $x) % 2 + ($y * $x) % 3) % 2, (($y + $x) % 2 + ($y * $x) % 3) % 2][$mask];
            if ($hit === 0) { $t[$y][$x] ^= 1; }
        }
        $fmt = $mask; // level M has format bits 00
        $rem = $fmt;
        for ($i = 0; $i < 10; $i++) { $rem = ($rem << 1) ^ (($rem >> 9) * 0x537); }
        $fi = (($fmt << 10) | $rem) ^ 0x5412;
        foreach ($fpos as $i => [$a, $b]) { $bit = ($fi >> $i) & 1; $t[$a[0]][$a[1]] = $bit; $t[$b[0]][$b[1]] = $bit; }
        $score = mycrms_qr_penalty($t);
        if ($score < $bestScore) { $bestScore = $score; $best = $t; }
    }
    return $best;
}

function mycrms_qr_penalty(array $t): int {
    $n = count($t); $score = 0; $dark = 0; $lines = [];
    for ($i = 0; $i < $n; $i++) {
        $lines[] = implode('', $t[$i]);
        $lines[] = implode('', array_column($t, $i));
        $dark += array_sum($t[$i]);
    }
    foreach ($lines as $s) {
        if (preg_match_all('/0{5,}|1{5,}/', $s, $runs)) { foreach ($runs[0] as $r) { $score += strlen($r) - 2; } }
        $score += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
    }
    for ($y = 0; $y < $n - 1; $y++) {
        for ($x = 0; $x < $n - 1; $x++) {
            $v = $t[$y][$x];
            if ($t[$y][$x + 1] === $v && $t[$y + 1][$x] === $v && $t[$y + 1][$x + 1] === $v) { $score += 3; }
        }
    }
    return $score + 10 * (int) (abs($dark * 100 / ($n * $n) - 50) / 5);
}

/** Inline SVG (always black on white so it also scans in dark mode). Empty string if too long. */
function mycrms_qr_svg(string $text, string $label): string {
    $m = mycrms_qr_matrix($text);
    if (!$m) { return ''; }
    $size = count($m) + 8; $path = '';
    foreach ($m as $y => $row) { foreach ($row as $x => $v) { if ($v) { $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z'; } } }
    return '<svg class="qr" role="img" aria-label="' . esc_attr($label) . '" viewBox="0 0 ' . $size . ' ' . $size . '" shape-rendering="crispEdges">'
        . '<rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
}

/* ---------------- APK version (read from the binary AndroidManifest.xml) ---------------- */

/** versionName of an APK file, or '' when it cannot be read. */
function mycrms_apk_version(string $path): string {
    return substr((string) preg_replace('/[^A-Za-z0-9._+\-]/', '', (string) (mycrms_apk_manifest($path)['versionName'] ?? '')), 0, 30);
}

/** The <manifest> attributes of an APK: package and versionName (text), versionCode (number). [] when it cannot be read. */
function mycrms_apk_manifest(string $path): array {
    if (!class_exists('ZipArchive') || !is_file($path)) { return []; }
    $z = new ZipArchive();
    if ($z->open($path) !== true) { return []; }
    $xml = (string) $z->getFromName('AndroidManifest.xml', 1048576);
    $z->close();
    $u32 = static fn(int $o): int => $o >= 0 && $o + 4 <= strlen($xml) ? unpack('V', $xml, $o)[1] : 0;
    $u16 = static fn(int $o): int => $o >= 0 && $o + 2 <= strlen($xml) ? unpack('v', $xml, $o)[1] : 0;
    $strings = []; $pos = 8;
    while ($pos + 8 <= strlen($xml)) {
        $type = $u16($pos); $size = $u32($pos + 4);
        if ($size < 8) { break; }
        if ($type === 0x0001) { // string pool
            $count = min($u32($pos + 8), 5000); $utf8 = (bool) ($u32($pos + 16) & 0x100); $start = $pos + $u32($pos + 20);
            for ($i = 0; $i < $count; $i++) {
                $o = $start + $u32($pos + 28 + 4 * $i);
                if ($utf8) {
                    $o += (ord($xml[$o] ?? "\0") & 0x80) ? 2 : 1; // character count
                    $l = ord($xml[$o] ?? "\0"); $o++;
                    if ($l & 0x80) { $l = (($l & 0x7F) << 8) | ord($xml[$o] ?? "\0"); $o++; }
                    $strings[$i] = (string) substr($xml, $o, $l);
                } else { // UTF-16LE; version and attribute names are ASCII
                    $strings[$i] = str_replace("\0", '', (string) substr($xml, $o + 2, 2 * ($u16($o) & 0x7FFF)));
                }
            }
        } elseif ($type === 0x0102 && ($strings[$u32($pos + 20)] ?? '') === 'manifest') {
            $at = $pos + 16 + $u16($pos + 24); $step = $u16($pos + 26); $n = $u16($pos + 28);
            $found = [];
            for ($i = 0; $i < $n; $i++, $at += $step) {
                $name = $strings[$u32($at + 4)] ?? '';
                if ($name === 'versionName' || $name === 'package') { $found[$name] = (string) ($strings[$u32($at + 8)] ?? ''); }
                elseif ($name === 'versionCode') { $found[$name] = $u32($at + 16); } // a number, kept in the typed value
            }
            return $found;
        }
        $pos += $size;
    }
    return [];
}

/* ---------------- Download block ---------------- */

/** "Download the Android app" block. Safe inside another form: it contains no form of its own. */
function mycrms_apk_block(): string {
    $info = mycrms_apk_info();
    $url = $info ? mycrms_url('app.apk') : (string) (mycrms_settings()['apk_url'] ?? '');
    $owner = mycrms_level() === 1;
    $html = '<div class="apk-block"><h3>Download the Android app</h3>';
    if ($url === '') {
        return $html . '<p class="muted">The app file is not published yet. ' . ($owner
            ? 'Upload it in <a href="' . esc_url(mycrms_url('settings')) . '">Settings → Mobile App</a>.'
            : 'Ask the Owner to upload it.') . '</p></div>';
    }
    if ($info) {
        $version = mycrms_apk_version(mycrms_apk_path());
        $facts = ['Version' => $version !== '' ? $version : 'Unknown', 'Size' => $info['size_h'], 'Uploaded' => $info['when']];
        $html .= '<dl class="apk-facts">';
        foreach ($facts as $k => $v) { $html .= '<div><dt>' . esc_html($k) . '</dt><dd>' . esc_html($v) . '</dd></div>'; }
        $html .= '</dl>';
    } else {
        $html .= '<p class="muted">Downloads from an external link. Version and size are not known to the CRM.</p>';
    }
    $msg = 'Install the ' . mycrms_app_name() . ' call app on your phone: ' . $url;
    // The QR opens the Mobile App page for a hosted file, because the file itself needs a login.
    $target = $info ? mycrms_url('call-app') : $url;
    $qr = mycrms_qr_svg($target, 'QR code to get the app on your phone');
    $html .= '<div class="apk-row"><div>'
        . '<p class="btn-row"><a class="btn" href="' . esc_url($url) . '"' . ($info ? ' download="mycrm-call-app.apk"' : ' rel="noopener"') . '>Download APK</a>'
        . '<button class="btn btn-ghost" type="button" data-share-title="' . esc_attr(mycrms_app_name() . ' call app') . '" data-share-url="' . esc_attr($url) . '" data-share-text="' . esc_attr($msg) . '">Share</button>'
        . '<a class="btn btn-ghost" target="_blank" rel="noopener" href="' . esc_url('https://wa.me/?text=' . rawurlencode($msg)) . '">WhatsApp</a></p>'
        . '<p class="muted">Android only. Android may ask you to allow installs from your browser.</p></div>'
        . ($qr !== '' ? '<figure class="qr-box">' . $qr . '<figcaption class="muted">' . ($info ? 'Scan with the phone, sign in, then tap Download APK.' : 'Scan with the phone to download.') . '</figcaption></figure>' : '')
        . '</div></div>';
    return $html;
}
