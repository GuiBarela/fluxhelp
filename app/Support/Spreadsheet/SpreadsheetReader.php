<?php

namespace App\Support\Spreadsheet;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Lê .xlsx ou .csv e devolve as linhas como arrays associativos usando os
 * cabeçalhos da 1ª linha, já "normalizados" (minúsculas, sem acento, sem espaços extras):
 * "E-mail", "EMAIL", "e mail" → "e_mail"... e os apelidos viram o nome oficial do campo.
 */
class SpreadsheetReader
{
    public const MAX_ROWS = 2000;

    /**
     * @param  array<string, list<string>>  $aliases  campo oficial => nomes aceitos no cabeçalho
     * @return array{columns: list<string>, rows: list<array{line:int, data:array<string,string>}>}
     */
    public function read(UploadedFile $file, array $aliases): array
    {
        $ext = strtolower($file->getClientOriginalExtension());

        $raw = match ($ext) {
            'xlsx' => $this->readXlsx($file->getRealPath()),
            'csv', 'txt' => $this->readCsv($file->getRealPath()),
            default => throw new RuntimeException('Formato não suportado. Envie .xlsx ou .csv.'),
        };

        if (count($raw) < 2) {
            throw new RuntimeException('A planilha está vazia: precisa do cabeçalho na 1ª linha e pelo menos uma linha de dados.');
        }

        $map = $this->aliasMap($aliases);
        $columns = array_map(fn ($h) => $map[self::normalize((string) $h)] ?? null, $raw[0]);

        if (! array_filter($columns)) {
            throw new RuntimeException('Não reconheci nenhuma coluna. Use o modelo: a 1ª linha deve ter os títulos ('.implode(', ', array_keys($aliases)).').');
        }

        $rows = [];
        foreach (array_slice($raw, 1, null, true) as $i => $cells) {
            $data = [];
            foreach ($columns as $c => $field) {
                if ($field) {
                    $data[$field] = trim((string) ($cells[$c] ?? ''));
                }
            }
            if (implode('', $data) === '') {
                continue; // linha em branco
            }
            $rows[] = ['line' => $i + 1, 'data' => $data];
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('A planilha tem mais de '.self::MAX_ROWS.' linhas. Divida em arquivos menores.');
        }

        return ['columns' => array_values(array_unique(array_filter($columns))), 'rows' => $rows];
    }

    public static function normalize(string $header): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($header))), '_');
    }

    private function aliasMap(array $aliases): array
    {
        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ([$field, ...$names] as $name) {
                $map[self::normalize($name)] = $field;
            }
        }

        return $map;
    }

    /** @return list<list<string>> */
    private function readXlsx(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($v) => $this->cellToString($v), $row->toArray());
                if (count($rows) > self::MAX_ROWS + 1) {
                    break;
                }
            }
            break; // só a 1ª aba
        }

        $reader->close();

        return $rows;
    }

    /** @return list<list<string>> */
    private function readCsv(string $path): array
    {
        $content = file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // BOM do Excel

        // Excel no Windows costuma salvar CSV em Windows-1252, não UTF-8
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        // Excel em português usa ";" como separador; detecta pelo cabeçalho
        $first = strtok($content, "\n");
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($v) => (string) $v, $cells);
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    private function cellToString(mixed $value): string
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'sim' : 'não',
            is_float($value) && floor($value) === $value => (string) (int) $value, // ramal 215 vira "215", não "215.0"
            default => (string) $value,
        };
    }
}
