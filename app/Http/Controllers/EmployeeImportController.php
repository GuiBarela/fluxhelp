<?php

namespace App\Http\Controllers;

use App\Services\Import\EmployeeImporter;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Importação do diretório de funcionários por planilha (só administradores — ver rotas). */
class EmployeeImportController extends Controller
{
    public function create(): View
    {
        return view('employees.import', ['columns' => EmployeeImporter::TEMPLATE_HEADERS]);
    }

    public function store(Request $request, SpreadsheetReader $reader, EmployeeImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx'],
        ], [], ['file' => 'arquivo']);

        try {
            $sheet = $reader->read($request->file('file'), EmployeeImporter::COLUMNS);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if (! in_array('nome', $sheet['columns'], true)) {
            return back()->withErrors(['file' => 'Falta a coluna obrigatória: nome. Use o modelo.']);
        }

        $result = $importer->import(
            rows: $sheet['rows'],
            updateExisting: $request->boolean('atualizar'),
            createSectors: $request->boolean('criar_setores'),
        );

        return back()
            ->with('import', $result->toArray())
            ->with('status', $result->failed()
                ? null
                : "Importação concluída: {$result->created} novo(s), {$result->updated} atualizado(s), {$result->skipped} ignorado(s).");
    }

    public function template(string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        return SpreadsheetTemplate::download('modelo-funcionarios', EmployeeImporter::TEMPLATE_HEADERS, EmployeeImporter::TEMPLATE_EXAMPLES, $format);
    }
}
