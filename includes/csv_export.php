<?php
declare(strict_types=1);

/** Text and display values, including identifiers. Keep leading zeros in the CSV itself. */
function csv_export_text(mixed $value): string
{
    $text = (string)($value ?? '');
    $prefix = preg_match('/\A[\p{Z}\p{Cf}]*(?:\p{Cc}|[=+@－＋＝＠-])/u', $text);
    // Treat invalid UTF-8 as text as well, keeping the original bytes after the prefix.
    return $prefix !== 0 ? "'" . $text : $text;
}

/** Any identifier with a leading apostrophe on the wire has exactly one escape marker. */
function csv_export_identifier(mixed $value): string
{
    $identifier = (string)($value ?? '');
    return str_starts_with($identifier, "'") ? "'" . $identifier : csv_export_text($identifier);
}

/** Use only for values with trusted numeric provenance. Never convert exact decimals through float. */
function csv_export_number(mixed $value): string
{
    if ($value === null) {
        return '';
    }
    $number = (string)$value;
    if (preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $number) !== 1) {
        throw new RuntimeException('Invalid numeric export value');
    }
    return $number;
}

/** A short write is a failed export, even when the stream reports a positive byte count. */
function export_write_bytes($stream, string $bytes): void
{
    if (@fwrite($stream, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Incomplete export write');
    }
}

function csv_export_write($out, iterable $rows): void
{
    // Serialize one row at a time in memory so the file write can be checked for completeness.
    $line = fopen('php://memory', 'w+b');
    if ($line === false) {
        throw new RuntimeException('Cannot initialize CSV writer');
    }
    try {
        export_write_bytes($out, "\xEF\xBB\xBF");
        foreach ($rows as $fields) {
            rewind($line);
            $length = fputcsv($line, $fields, ',', '"', '');
            if ($length === false || !rewind($line)) {
                throw new RuntimeException('Cannot serialize CSV row');
            }
            if (@stream_copy_to_stream($line, $out, $length) !== $length) {
                throw new RuntimeException('Incomplete export write');
            }
        }
    } finally {
        fclose($line);
    }
}

function csv_export_send(string $filename, iterable $rows): void
{
    $out = @fopen('php://output', 'wb');
    if ($out === false) {
        throw new RuntimeException('Cannot open CSV response');
    }
    $previous = ignore_user_abort(true);
    try {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        csv_export_write($out, $rows);
        if (connection_aborted()) {
            throw new RuntimeException('CSV download interrupted');
        }
    } finally {
        fclose($out);
        ignore_user_abort((bool)$previous);
    }
}

/** Avoid diagnostics and HTML inside a response that has already started. */
function export_failure_response(): void
{
    error_log('Export failed.');
    if (!headers_sent() && !ob_get_length()) {
        header_remove('Content-Disposition');
        header_remove('Content-Length');
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code(500);
        echo 'دریافت خروجی انجام نشد. دوباره تلاش کنید.';
    }
}

/** Install before loading app.php so bootstrap and authorization failures use the export response. */
function export_request_begin(): void
{
    define('APP_EXPORT_REQUEST', true);
    set_exception_handler(static function (Throwable $error): void {
        export_failure_response();
    });
    set_error_handler(static function (int $severity): bool {
        if ((error_reporting() & $severity) === 0) {
            return false;
        }
        throw new RuntimeException('Unexpected PHP diagnostic during export');
    });
}
