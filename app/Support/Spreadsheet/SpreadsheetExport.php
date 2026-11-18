<?php

namespace App\Support\Spreadsheet;

use App\Support\Brand;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Baixa linhas como planilha (.xlsx ou .csv pronto para o Excel em português).
 * As linhas são escritas à medida que chegam (pode receber um LazyCollection), sem
 * carregar tudo na memória.
 */
class SpreadsheetExport
{
    public const FORMATS = ['xlsx', 'csv'];

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function download(string $name, array $headers, iterable $rows, string $format = 'xlsx'): StreamedResponse
    {
        abort_unless(in_array($format, self::FORMATS, true), 404);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos certinho
                fputcsv($out, $headers, ';', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => $v ?? '', $row), ';', '"', '');
                }
                fclose($out);
            }, "{$name}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $writer = new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle($headers, (new Style)->withFontBold(true)->withBackgroundColor(ltrim(Brand::color(), '#'))));
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
            }
            $writer->close();
        }, "{$name}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
