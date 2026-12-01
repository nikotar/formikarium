<?php
declare(strict_types=1);

const STUDIO_KEY_HASH = '89bf2a1991598c39ddfaa50382f765e764355a29975cb2110d56a43c54e3faed';
const FIELDS = [
    'screen' => 'Финальный кадр · PNG',
    'gold' => 'Золото',
    'guillotine' => 'Гильотина',
    'rat' => 'Крыса',
    'birds' => 'Птицы',
    'again' => 'Снова',
    'confess' => 'Признайся',
];
const AUDIO_TYPES = ['audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav',
    'audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a'];

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$directory = __DIR__ . '/studio-media';

function storedPath(string $directory, string $key): string {
    return $directory . '/' . $key . '.bin';
}

function uploadMedia(string $directory, string $key, array $file): string {
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Сервер не принял файл. Проверь размер файла.');
    }
    $limit = $key === 'screen' ? 8 * 1024 * 1024 : 12 * 1024 * 1024;
    if ($file['size'] < 1 || $file['size'] > $limit) {
        throw new RuntimeException('Файл превышает допустимый размер.');
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($key === 'screen') {
        $size = getimagesize($file['tmp_name']);
        if ($type !== 'image/png' || !$size || abs($size[0] / $size[1] - 1672 / 941) > .01) {
            throw new RuntimeException('Выбери PNG финального кадра с пропорциями 16:9.');
        }
    } elseif (!isset(AUDIO_TYPES[$type])) {
        throw new RuntimeException('Выбери MP3, WAV, OGG или M4A.');
    }
    if (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory)) {
        throw new RuntimeException('Хостинг не разрешил создать папку для медиа.');
    }
    $temp = tempnam($directory, '.upload-');
    if ($temp === false) {
        throw new RuntimeException('Не удалось подготовить загрузку.');
    }
    try {
        if (!move_uploaded_file($file['tmp_name'], $temp) || !rename($temp, storedPath($directory, $key))) {
            throw new RuntimeException('Не удалось сохранить файл.');
        }
    } finally {
        if (is_file($temp)) unlink($temp);
    }
    return FIELDS[$key] . ' — файл сохранён.';
}

if (isset($_GET['media'])) {
    $key = $_GET['media'];
    if (!is_string($key) || !isset(FIELDS[$key]) || !is_file($path = storedPath($directory, $key))) {
        http_response_code(404);
        exit;
    }
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        http_response_code(404);
        exit;
    }
    $type = $key === 'screen' ? 'image/png' : (new finfo(FILEINFO_MIME_TYPE))->buffer(fread($handle, 8192));
    rewind($handle);
    if ($key !== 'screen' && !isset(AUDIO_TYPES[$type])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . fstat($handle)['size']);
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') fpassthru($handle);
    fclose($handle);
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = $_POST['track'] ?? '';
    $password = $_POST['key'] ?? '';
    if (!is_string($password) || !hash_equals(STUDIO_KEY_HASH, hash('sha256', $password))) {
        http_response_code(403);
        $message = 'Проверь ключ загрузки и размер файла.';
    } elseif (!is_string($key) || !isset(FIELDS[$key]) || !isset($_FILES['file'])) {
        http_response_code(400);
        $message = 'Выбери трек и файл.';
    } else {
        try {
            $message = uploadMedia($directory, $key, $_FILES['file']);
        } catch (RuntimeException $error) {
            http_response_code(400);
            $message = $error->getMessage();
        }
    }
}

function escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Студия · Загрузка файлов</title>
<style>
:root { color-scheme: dark; background: #17150f; color: #f1dfb8; font: 16px system-ui, sans-serif; }
main { max-width: 40rem; margin: 3rem auto; padding: 0 1rem; }
form, label { display: grid; gap: .55rem; }
form { gap: 1rem; }
select, input, button { max-width: 100%; font: inherit; }
button { justify-self: start; padding: .5rem 1rem; cursor: pointer; }
a { color: #e4a746; }
</style>
</head>
<body><main>
<a href="./">Formicarium Support</a>
<h1>Загрузка файлов студии</h1>
<p>Для треков загружай готовые отрывки по 15–30 секунд в MP3, WAV, OGG или M4A. Для финального кадра выбери исходный PNG.</p>
<?php if ($message !== ''): ?><p role="status"><?= escape($message) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <label>Трек или кадр
    <select name="track">
      <?php foreach (FIELDS as $key => $title): ?>
        <option value="<?= escape($key) ?>"><?= escape($title) ?> · <?= is_file(storedPath($directory, $key)) ? 'загружен' : 'пусто' ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Файл <input type="file" name="file" accept="image/png,audio/*" required></label>
  <label>Ключ загрузки <input type="password" name="key" autocomplete="current-password" required></label>
  <button type="submit">Сохранить файл</button>
</form>
</main></body>
</html>
