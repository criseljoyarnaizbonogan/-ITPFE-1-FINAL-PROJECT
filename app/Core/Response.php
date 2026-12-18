<?php
declare(strict_types=1);

namespace App\Core;

/** Consistent JSON envelope: { success, data, message } or { success:false, message, errors }. */
final class Response
{
    public static function json(mixed $data = null, string $message = 'OK', int $status = 200): never
    {
        self::send(['success' => true, 'data' => $data, 'message' => $message], $status);
    }

    public static function created(mixed $data, string $message = 'Created'): never
    {
        self::json($data, $message, 201);
    }

    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }
        self::send($body, $status);
    }

    public static function csv(string $filename, array $header, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $header);
        foreach ($rows as $row) {
            fputcsv($out, array_values($row));
        }
        fclose($out);
        exit;
    }

    private static function send(array $body, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        exit;
    }
}
