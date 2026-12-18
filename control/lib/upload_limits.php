<?php
declare(strict_types=1);

/*
 * サーバーが一度に受け取れる画像の上限（枚数・1枚の大きさ・合計の大きさ）を調べる。
 * 画像を選んだときに、上限を超えていないかを画面側で先に確かめるために使う。
 */

if (!function_exists('ini_size_to_bytes')) {
    // "8M" や "2G" のような書き方を、バイト数に直す
    function ini_size_to_bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $number = (float)$value;
        switch ($unit) {
            case 'g':
                $number *= 1024;
                // 続けて M・K の分も掛ける
            case 'm':
                $number *= 1024;
            case 'k':
                $number *= 1024;
        }
        return (int)$number;
    }
}

if (!function_exists('upload_limits')) {
    function upload_limits(): array
    {
        return [
            'maxFiles' => (int)ini_get('max_file_uploads'),
            'maxFileBytes' => ini_size_to_bytes((string)ini_get('upload_max_filesize')),
            'maxPostBytes' => ini_size_to_bytes((string)ini_get('post_max_size')),
        ];
    }
}

if (!function_exists('post_was_too_large')) {
    // 送られたデータがサーバーの上限を超えると、入力内容がすべて空で届く。
    // そのまま保存すると物件の情報が消えるので、見分けて保存しないようにする。
    function post_was_too_large(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && empty($_POST)
            && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }
}
