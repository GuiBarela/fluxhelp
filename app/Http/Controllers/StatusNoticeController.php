<?php

namespace App\Http\Controllers;

use App\Models\StatusNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Avisos de status: faixa no topo de todas as páginas do painel
 * (ex.: "E-mail fora do ar, já estamos resolvendo"), para evitar chamados repetidos.
 */
class StatusNoticeController extends Controller
{
    public function index(): View
    {
        return view('notices.index', [
            'current' => StatusNotice::current()->with('creator')->latest()->get(),
            'scheduled' => StatusNotice::scheduled()->with('creator')->orderBy('starts_at')->get(),
            'past' => StatusNotice::query()
                ->where(fn ($q) => $q->whereNotNull('resolved_at')->orWhere('ends_at', '<=', now()))
                ->with('creator')->latest()->limit(20)->get(),
        ]);
    }

    public function create(): View
    {
        return view('notices.form', ['notice' => new StatusNotice]);
    }

    public function store(Request $request): RedirectResponse
    {
        StatusNotice::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('notices.index')->with('status', 'Aviso publicado.');
    }

    public function edit(StatusNotice $notice): View
    {
        return view('notices.form', compact('notice'));
    }

    public function update(Request $request, StatusNotice $notice): RedirectResponse
    {
        $notice->update($this->validated($request));

        return redirect()->route('notices.index')->with('status', 'Aviso atualizado.');
    }

    /** "Resolvido": tira o aviso do ar (fica no histórico). */
    public function resolve(StatusNotice $notice): RedirectResponse
    {
        $notice->update(['resolved_at' => now()]);

        return back()->with('status', 'Aviso encerrado: não aparece mais no painel.');
    }

    public function destroy(StatusNotice $notice): RedirectResponse
    {
        $notice->delete();

        return redirect()->route('notices.index')->with('status', 'Aviso excluído.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'level' => ['required', Rule::in(array_keys(StatusNotice::LEVELS))],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', $request->filled('starts_at') ? 'after:starts_at' : 'after:now'],
        ], ['ends_at.after' => 'O fim precisa ser depois do início (e no futuro).']);
    }
}
