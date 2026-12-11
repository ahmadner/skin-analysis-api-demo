<?php
require_once __DIR__ . '/_common.php';

function skin_db(): PDO
{
    return demo_db('skinapi', function (PDO $db) {
        $db->exec(<<<SQL
CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, password TEXT NOT NULL, provider TEXT NOT NULL DEFAULT 'email', created_at TEXT NOT NULL);
CREATE TABLE tokens (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, token_hash TEXT UNIQUE NOT NULL, created_at TEXT NOT NULL, last_used_at TEXT);
CREATE TABLE analyses (
  id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  skin_type TEXT NOT NULL, scores TEXT NOT NULL, concerns TEXT NOT NULL, image_meta TEXT NOT NULL, created_at TEXT NOT NULL
);
CREATE TABLE api_hits (ip TEXT NOT NULL, ts INTEGER NOT NULL);
CREATE INDEX idx_hits ON api_hits(ip, ts);
SQL);
        $db->prepare("INSERT INTO users (name, email, password, created_at) VALUES (?,?,?,datetime('now','-12 day'))")
           ->execute(['Demo User', 'demo@example.com', password_hash('demo1234', PASSWORD_DEFAULT)]);
        $a = $db->prepare("INSERT INTO analyses (user_id, skin_type, scores, concerns, image_meta, created_at) VALUES (1,?,?,?,?,datetime('now', ?))");
        $a->execute(['combination', json_encode(['hydration' => 58, 'oiliness' => 64, 'redness' => 31, 'texture' => 72, 'evenness' => 69]), json_encode(['shine']), json_encode(['width' => 1080, 'height' => 1350, 'mime' => 'image/jpeg']), '-9 day']);
        $a->execute(['normal', json_encode(['hydration' => 66, 'oiliness' => 52, 'redness' => 24, 'texture' => 77, 'evenness' => 74]), json_encode([]), json_encode(['width' => 1080, 'height' => 1350, 'mime' => 'image/jpeg']), '-2 day']);
    });
}

/** Locale from ?lang= or the Accept-Language header (Arabic or English). */
function skin_lang(): string
{
    $l = strtolower((string) ($_GET['lang'] ?? ''));
    if (in_array($l, ['ar', 'en'], true)) {
        return $l;
    }
    return str_starts_with(strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'ar') ? 'ar' : 'en';
}

function t(string $key, string $lang, array $vars = []): string
{
    static $s = [
        'en' => [
            'unauth' => 'Unauthenticated. Send a valid Bearer token.',
            'validation' => 'The given data was invalid.',
            'not_found' => 'Resource not found.',
            'throttled' => 'Too many requests. Slow down a little.',
            'bad_login' => 'These credentials do not match our records.',
            'registered' => 'Account created.',
            'logged_in' => 'Signed in.',
            'logged_out' => 'Token revoked.',
            'image_required' => 'Upload a face photo (JPG, PNG or WebP, up to 4 MB).',
            'type.dry' => 'Dry', 'type.oily' => 'Oily', 'type.normal' => 'Normal', 'type.combination' => 'Combination',
            'summary' => 'Your skin looks :type. Hydration is :hydration/100 and oil level is :oiliness/100.',
            'r.hydrate' => 'Use a fragrance-free moisturizer with hyaluronic acid twice a day.',
            'r.oil' => 'Choose a gel cleanser and a non-comedogenic, oil-free moisturizer.',
            'r.red' => 'Redness detected: try niacinamide and avoid hot water and harsh scrubs.',
            'r.texture' => 'For smoother texture, add a gentle exfoliant (lactic acid) twice a week.',
            'r.even' => 'For a more even tone, use vitamin C in the morning.',
            'r.spf' => 'Wear broad-spectrum SPF 30+ every day, even indoors.',
            'disclaimer' => 'Demo result from a rule-based engine. Not medical advice.',
        ],
        'ar' => [
            'unauth' => 'غير مصرح. أرسل رمز Bearer صالحاً.',
            'validation' => 'البيانات المرسلة غير صحيحة.',
            'not_found' => 'العنصر غير موجود.',
            'throttled' => 'طلبات كثيرة جداً. حاول بعد قليل.',
            'bad_login' => 'بيانات الدخول غير صحيحة.',
            'registered' => 'تم إنشاء الحساب.',
            'logged_in' => 'تم تسجيل الدخول.',
            'logged_out' => 'تم إلغاء الرمز.',
            'image_required' => 'ارفع صورة للوجه (JPG أو PNG أو WebP حتى 4 ميغابايت).',
            'type.dry' => 'جافة', 'type.oily' => 'دهنية', 'type.normal' => 'عادية', 'type.combination' => 'مختلطة',
            'summary' => 'بشرتك تبدو :type. نسبة الترطيب :hydration/100 ومستوى الدهون :oiliness/100.',
            'r.hydrate' => 'استخدم مرطباً خالياً من العطور يحتوي على حمض الهيالورونيك مرتين يومياً.',
            'r.oil' => 'اختر غسولاً جل ومرطباً خالياً من الزيوت لا يسد المسام.',
            'r.red' => 'يوجد احمرار: جرّب النياسيناميد وتجنب الماء الساخن والمقشرات القوية.',
            'r.texture' => 'لملمس أنعم، أضف مقشراً لطيفاً (حمض اللاكتيك) مرتين أسبوعياً.',
            'r.even' => 'لتوحيد لون البشرة، استخدم فيتامين C صباحاً.',
            'r.spf' => 'ضع واقي شمس SPF 30 أو أعلى يومياً حتى داخل المنزل.',
            'disclaimer' => 'نتيجة تجريبية من محرك قواعد. ليست نصيحة طبية.',
        ],
    ];
    $text = $s[$lang][$key] ?? $s['en'][$key] ?? $key;
    foreach ($vars as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

/**
 * Stand-in for the GPT vision call used in production:
 * reads simple colour statistics from the photo with GD and maps them to scores.
 * The image is analysed in memory and never written to disk.
 */
function analyze_image(string $path): array
{
    $info = @getimagesize($path);
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return [];
    }
    $src = match ($info['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png'  => @imagecreatefrompng($path),
        'image/webp' => @imagecreatefromwebp($path),
    };
    if (!$src) {
        return [];
    }
    $n = 48;
    $img = imagecreatetruecolor($n, $n);
    // Sample the central area, where the face usually is.
    $w = imagesx($src);
    $hgt = imagesy($src);
    imagecopyresampled($img, $src, 0, 0, (int) ($w * .2), (int) ($hgt * .15), $n, $n, (int) ($w * .6), (int) ($hgt * .7));
    $lum = [];
    $redSum = $satSum = 0;
    for ($x = 0; $x < $n; $x++) {
        for ($y = 0; $y < $n; $y++) {
            $c = imagecolorat($img, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            $l = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
            $lum[] = $l;
            $redSum += $r / max(1, ($g + $b) / 2);
            $max = max($r, $g, $b); $min = min($r, $g, $b);
            $satSum += $max ? ($max - $min) / $max : 0;
        }
    }
    $count = $n * $n;
    $mean = array_sum($lum) / $count;
    $var = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $lum)) / $count;
    $redness = $redSum / $count;
    $sat = $satSum / $count;
    $bright = array_filter($lum, fn ($v) => $v > $mean + 45);
    $clamp = fn ($v) => (int) max(5, min(98, round($v)));
    $scores = [
        'hydration' => $clamp(40 + $sat * 60 - sqrt($var) * .25 + 10),
        'oiliness'  => $clamp(25 + count($bright) / $count * 400),
        'redness'   => $clamp(($redness - 1) * 90 + 15),
        'texture'   => $clamp(100 - sqrt($var) * .9),
        'evenness'  => $clamp(100 - sqrt($var) * .7 - abs($redness - 1.2) * 20),
    ];
    $type = match (true) {
        $scores['oiliness'] >= 60 && $scores['hydration'] < 50 => 'combination',
        $scores['oiliness'] >= 60 => 'oily',
        $scores['hydration'] < 45 => 'dry',
        default => 'normal',
    };
    return ['type' => $type, 'scores' => $scores, 'meta' => ['width' => $w, 'height' => $hgt, 'mime' => $info['mime']]];
}

function present_analysis(array $row, string $lang): array
{
    $scores = is_string($row['scores']) ? json_decode($row['scores'], true) : $row['scores'];
    $rec = [];
    if ($scores['hydration'] < 55) $rec[] = t('r.hydrate', $lang);
    if ($scores['oiliness'] >= 60) $rec[] = t('r.oil', $lang);
    if ($scores['redness'] >= 40) $rec[] = t('r.red', $lang);
    if ($scores['texture'] < 65) $rec[] = t('r.texture', $lang);
    if ($scores['evenness'] < 70) $rec[] = t('r.even', $lang);
    $rec[] = t('r.spf', $lang);
    return [
        'id' => (int) $row['id'],
        'skin_type' => ['key' => $row['skin_type'], 'label' => t('type.' . $row['skin_type'], $lang)],
        'scores' => $scores,
        'summary' => t('summary', $lang, ['type' => t('type.' . $row['skin_type'], $lang), 'hydration' => $scores['hydration'], 'oiliness' => $scores['oiliness']]),
        'recommendations' => $rec,
        'image' => json_decode($row['image_meta'], true) + ['stored' => false],
        'engine' => 'rule-based demo engine (production build used the OpenAI API)',
        'disclaimer' => t('disclaimer', $lang),
        'locale' => $lang,
        'created_at' => $row['created_at'],
    ];
}
