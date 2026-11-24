<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\CompanyDeadline;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vencimentos da empresa: quem tem a rotina "Vencimentos da empresa" vê e cadastra tudo;
 * o responsável por um item (mesmo sem a rotina) vê, edita e renova os itens dele.
 */
class CompanyDeadlineController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Deadlines);
    }

    private function authorizeItem(Request $request, CompanyDeadline $deadline): void
    {
        abort_unless($this->manages($request) || $deadline->responsible_id === $request->user()->id, 403);
    }

    public function index(Request $request): View
    {
        $manages = $this->manages($request);
        abort_unless($manages || CompanyDeadline::where('responsible_id', $request->user()->id)->exists(), 403);

        $items = CompanyDeadline::query()
            ->with(['sector:id,name', 'responsible:id,name'])
            ->when(! $manages, fn ($q) => $q->where('responsible_id', $request->user()->id))
            ->when(! $request->boolean('encerrados'), fn ($q) => $q->active())
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('name', $t)->orWhereContains('issuer', $t)))
            ->when($request->input('tipo'), fn ($q, $kind) => $q->where('kind', $kind))
            ->when($request->integer('setor'), fn ($q, $id) => $q->where('sector_id', $id))
            ->orderBy('expires_at')
            ->get();

        $active = $items->where('active', true);

        return view('company-deadlines.index', [
            'items' => $items,
            'manages' => $manages,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'counts' => [
                'vencido' => $active->filter(fn ($d) => $d->situation() === 'vencido')->count(),
                'avisar' => $active->filter(fn ($d) => $d->situation() === 'avisar')->count(),
                'em_dia' => $active->filter(fn ($d) => $d->situation() === 'em_dia')->count(),
            ],
            'monthly' => round($active->sum(fn (CompanyDeadline $d) => $d->monthlyCost()), 2),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new CompanyDeadline(['responsible_id' => $request->user()->id]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);

        $deadline = CompanyDeadline::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $this->storeDocument($deadline, $request->file('document'));

        return redirect()->route('deadlines.index')->with('status', "“{$deadline->name}” cadastrado. O painel avisa {$deadline->notice_days} dias antes de vencer.");
    }

    public function edit(Request $request, CompanyDeadline $deadline): View
    {
        $this->authorizeItem($request, $deadline);

        return $this->form($deadline);
    }

    public function update(Request $request, CompanyDeadline $deadline): RedirectResponse
    {
        $this->authorizeItem($request, $deadline);

        $deadline->update($this->validated($request, $deadline) + ['active' => $request->boolean('active')]);
        $this->storeDocument($deadline, $request->file('document'));

        return redirect()->route('deadlines.index')->with('status', 'Vencimento atualizado.');
    }

    /** Renovou: nova validade (e, se quiser, o documento novo). */
    public function renew(Request $request, CompanyDeadline $deadline): RedirectResponse
    {
        $this->authorizeItem($request, $deadline);

        $data = $request->validate([
            'expires_at' => ['required', 'date_format:Y-m-d', 'after:today'],
            'document' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ], ['expires_at.after' => 'A nova validade precisa ser depois de hoje.'], ['expires_at' => 'nova validade', 'document' => 'documento']);

        $deadline->update(['expires_at' => $data['expires_at'], 'renewed_at' => now(), 'active' => true]);
        $this->storeDocument($deadline, $request->file('document'));

        return back()->with('status', "“{$deadline->name}” renovado até {$deadline->expires_at->format('d/m/Y')}.");
    }

    public function destroy(Request $request, CompanyDeadline $deadline): RedirectResponse
    {
        abort_unless($this->manages($request), 403);

        if ($deadline->document_path) {
            Storage::disk(CompanyDeadline::DISK)->delete($deadline->document_path);
        }
        $deadline->delete();

        return redirect()->route('deadlines.index')->with('status', "“{$deadline->name}” excluído.");
    }

    public function document(Request $request, CompanyDeadline $deadline): StreamedResponse
    {
        $this->authorizeItem($request, $deadline);
        abort_unless($deadline->document_path && Storage::disk(CompanyDeadline::DISK)->exists($deadline->document_path), 404);

        return Storage::disk(CompanyDeadline::DISK)->download($deadline->document_path, $deadline->document_name ?? 'documento');
    }

    private function form(CompanyDeadline $deadline): View
    {
        return view('company-deadlines.form', [
            'deadline' => $deadline,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'users' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function storeDocument(CompanyDeadline $deadline, ?UploadedFile $file): void
    {
        if (! $file) {
            return;
        }

        $old = $deadline->document_path;
        $deadline->update([
            'document_path' => $file->store("vencimentos/{$deadline->id}", CompanyDeadline::DISK),
            'document_name' => mb_substr($file->getClientOriginalName(), 0, 250),
        ]);
        if ($old) {
            Storage::disk(CompanyDeadline::DISK)->delete($old);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CompanyDeadline $deadline = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(CompanyDeadline::KINDS))],
            'issuer' => ['nullable', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'responsible_id' => ['nullable', 'exists:users,id'],
            'expires_at' => ['required', 'date_format:Y-m-d'],
            'notice_days' => ['required', 'integer', 'between:1,365'],
            'renew_months' => ['nullable', 'integer', 'between:1,120'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'cost_period' => ['required', Rule::in(array_keys(CompanyDeadline::PERIODS))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'document' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ], [], [
            'name' => 'nome', 'kind' => 'tipo', 'issuer' => 'órgão / empresa', 'responsible_id' => 'responsável',
            'expires_at' => 'validade', 'notice_days' => 'aviso', 'renew_months' => 'renovação', 'cost' => 'valor', 'document' => 'documento',
        ]);
        unset($data['document']);

        return $data;
    }
}
