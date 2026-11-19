<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Import\UserImporter;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetTemplate;
use App\Support\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserImportController extends Controller
{
    public function create(): View
    {
        return view('admin.users.import', ['columns' => UserImporter::TEMPLATE_HEADERS]);
    }

    public function store(Request $request, SpreadsheetReader $reader, UserImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx'],
        ], [], ['file' => 'arquivo']);

        try {
            $sheet = $reader->read($request->file('file'), UserImporter::COLUMNS);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $missing = array_diff(['nome', 'email'], $sheet['columns']);
        if ($missing) {
            return back()->withErrors(['file' => 'Faltam colunas obrigatórias: '.implode(', ', $missing).'. Use o modelo.']);
        }

        $result = Subscription::guardTechnicians(fn () => $importer->import(
            rows: $sheet['rows'],
            admin: $request->user(),
            updateExisting: $request->boolean('atualizar'),
            addToDirectory: $request->boolean('diretorio'),
            sendWelcome: $request->boolean('boas_vindas'),
        ), 'file');

        return back()
            ->with('import', $result->toArray())
            ->with('status', $result->failed()
                ? null
                : "Importação concluída: {$result->created} novo(s), {$result->updated} atualizado(s), {$result->skipped} ignorado(s).".
                  ($request->boolean('boas_vindas') && $result->created ? ' Os e-mails de boas-vindas saem em até 1 minuto.' : ''));
    }

    public function template(string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        return SpreadsheetTemplate::download('modelo-usuarios', UserImporter::TEMPLATE_HEADERS, UserImporter::TEMPLATE_EXAMPLES, $format);
    }
}
