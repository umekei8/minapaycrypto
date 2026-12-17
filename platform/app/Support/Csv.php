<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV downloads for spreadsheets: UTF-8 with BOM (Excel opens it as UTF-8), one header row. */
class Csv
{
    /**
     * @param  list<string>  $header
     * @param  callable(callable(array): void): void  $rows  receives a writer to call once per row
     */
    public static function download(string $name, array $header, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            $rows(fn (array $row) => self::put($out, $row));
            fclose($out);
        }, $name.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Writes one row; a cell starting with = + - @ would run as a formula in a spreadsheet, so it is quoted. */
    public static function put($out, array $row): void
    {
        fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && str_contains('=+-@', $v[0]) && ! is_numeric($v) ? "'".$v : $v, $row));
    }
}
