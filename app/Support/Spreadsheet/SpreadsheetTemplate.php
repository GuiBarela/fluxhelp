<?php

namespace App\Support\Spreadsheet;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gera a planilha-modelo para download (.xlsx ou .csv pronto para o Excel em português).
 */
class SpreadsheetTemplate
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $examples
     */
    public static function download(string $name, array $headers, array $examples, string $format = 'xlsx'): StreamedResponse
    {
        return SpreadsheetExport::download($name, $headers, $examples, $format);
    }
}
