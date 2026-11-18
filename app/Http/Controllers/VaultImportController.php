<?php

namespace App\Http\Controllers;

use App\Services\Import\EmailAccountImporter;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importação de contas do cofre por planilha. Fica dentro das mesmas proteções do cofre
 * (só TI + senha reconfirmada). O arquivo enviado não é guardado: é lido e descartado.
 */
class VaultImportController extends Controller
{
    public function create(): View
    {
        return view('vault.import', [
            'columns' => EmailAccountImporter::TEMPLATE_HEADERS,
        ]);
    }

    public function store(Request $request, SpreadsheetReader $reader, EmailAccountImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx'],
        ], [], ['file' => 'arquivo']);

        try {
            $sheet = $reader->read($request->file('file'), EmailAccountImporter::COLUMNS);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $missing = array_diff(['email', 'senha'], $sheet['columns']);
        if ($missing) {
            return back()->withErrors(['file' => 'Faltam colunas obrigatórias: '.implode(', ', $missing).'. Use o modelo.']);
        }

        $result = $importer->import($sheet['rows'], $request->boolean('atualizar'), $request);

        return back()
            ->with('import', $result->toArray())
            ->with('status', $result->failed()
                ? null
                : "Importação concluída: {$result->created} nova(s), {$result->updated} atualizada(s), {$result->skipped} ignorada(s).");
    }

    public function template(string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        return SpreadsheetTemplate::download('modelo-cofre-emails', EmailAccountImporter::TEMPLATE_HEADERS, EmailAccountImporter::TEMPLATE_EXAMPLES, $format);
    }
}
