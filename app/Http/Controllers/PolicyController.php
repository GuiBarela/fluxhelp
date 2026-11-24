<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Policy;
use App\Models\PolicyVersion;
use App\Models\User;
use App\Notifications\PolicyNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Políticas e documentos internos. Todos leem e aceitam; quem tem "politicas" publica versões
 * e acompanha quem aceitou. Versão nova = todos precisam aceitar de novo.
 */
class PolicyController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Policies);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $this->manages($request);

        $policies = Policy::query()->when(! $manages, fn ($q) => $q->active())
            ->with(['currentVersion' => fn ($q) => $q->withCount('acceptances')
                ->withExists(['acceptances as accepted_by_me' => fn ($a) => $a->where('user_id', $user->id)])])
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('title', $t)->orWhereContains('summary', $t)))
            ->orderBy('category')->orderBy('title')->get();

        return view('policies.index', [
            'groups' => $policies->groupBy(fn (Policy $p) => $p->categoryLabel()),
            'manages' => $manages,
            'pending' => Policy::pendingFor($user)->count(),
            'audience' => $manages ? User::where('active', true)->count() : null,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return view('policies.form', ['policy' => new Policy, 'newVersion' => true]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $meta = $this->validatedMeta($request);
        $content = $this->validatedContent($request);

        $version = DB::transaction(function () use ($meta, $content, $request) {
            $policy = Policy::create($meta + ['created_by' => $request->user()->id]);

            return $this->publishVersion($policy, $content, $request);
        });

        $sent = $this->announce($version, $request->user());

        return redirect()->route('policies.show', $version->policy_id)->with('status', "Documento publicado. {$sent} pessoa(s) avisada(s) por e-mail.");
    }

    public function show(Request $request, Policy $policy): View
    {
        $user = $request->user();
        $manages = $this->manages($request);
        abort_unless($policy->active || $manages, 404);

        $policy->load(['currentVersion.publisher:id,name', 'versions' => fn ($q) => $q->withCount('acceptances')]);
        $current = $policy->currentVersion;
        $myAcceptance = $current?->acceptances()->where('user_id', $user->id)->first()?->pivot;

        $stats = null;
        if ($manages && $current) {
            $accepted = $current->acceptances()->get(['users.id', 'users.name'])->keyBy('id');
            $all = User::where('active', true)->with('sector:id,name')->orderBy('name')->get(['id', 'name', 'sector_id']);
            $stats = [
                'accepted' => $all->filter(fn ($u) => $accepted->has($u->id))->map(fn ($u) => [$u, $accepted[$u->id]->pivot->accepted_at])->values(),
                'pending' => $all->reject(fn ($u) => $accepted->has($u->id))->values(),
                'total' => $all->count(),
            ];
        }

        return view('policies.show', ['policy' => $policy, 'current' => $current, 'myAcceptance' => $myAcceptance, 'manages' => $manages, 'stats' => $stats]);
    }

    /** Editar título/resumo (sem nova versão) ou publicar uma versão nova. */
    public function edit(Request $request, Policy $policy): View
    {
        abort_unless($this->manages($request), 403);

        return view('policies.form', ['policy' => $policy->load('currentVersion'), 'newVersion' => $request->boolean('nova_versao')]);
    }

    public function update(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $meta = $this->validatedMeta($request);
        $content = $request->boolean('new_version') ? $this->validatedContent($request, versionRequired: true) : null;
        $policy->update($meta + ['active' => $request->boolean('active')]);

        if (! $content) {
            return redirect()->route('policies.show', $policy)->with('status', 'Documento atualizado (mesma versão).');
        }

        $version = DB::transaction(fn () => $this->publishVersion($policy, $content, $request));
        $sent = $this->announce($version, $request->user());

        return redirect()->route('policies.show', $policy)->with('status', "Versão {$version->number} publicada. {$sent} pessoa(s) avisada(s)".($policy->requires_acceptance ? ' e precisam aceitar de novo.' : '.'));
    }

    public function accept(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($policy->active, 404);
        $version = $policy->currentVersion;
        abort_unless($version, 404);

        $version->acceptances()->syncWithoutDetaching([$request->user()->id => ['accepted_at' => now(), 'ip' => $request->ip()]]);

        return back()->with('status', "Aceite registrado: “{$policy->title}”, versão {$version->number}.");
    }

    public function remind(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $version = $policy->currentVersion;
        abort_unless($version && $policy->requires_acceptance, 404);

        $pending = User::where('active', true)->whereNotIn('id', $version->acceptances()->pluck('users.id'))->get();
        if ($pending->isNotEmpty()) {
            Notification::send($pending, new PolicyNotification($version, reminder: true));
        }

        return back()->with('status', $pending->isEmpty() ? 'Todos já aceitaram.' : "Lembrete enviado para {$pending->count()} pessoa(s).");
    }

    public function download(Request $request, Policy $policy, PolicyVersion $version): StreamedResponse
    {
        abort_unless($version->policy_id === $policy->id && ($policy->active || $this->manages($request)), 404);
        abort_unless($version->file_path && Storage::disk(Policy::DISK)->exists($version->file_path), 404);

        return Storage::disk(Policy::DISK)->download($version->file_path, $version->file_name ?? 'documento');
    }

    // ---- Auxiliares ---------------------------------------------------------

    /** @return array<string, mixed> */
    private function validatedMeta(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Policy::CATEGORIES))],
            'summary' => ['nullable', 'string', 'max:500'],
        ], [], ['title' => 'título', 'category' => 'tipo', 'summary' => 'resumo']);

        return $data + ['requires_acceptance' => $request->boolean('requires_acceptance')];
    }

    /** @return array{body: ?string, changes: ?string, file: ?UploadedFile} */
    private function validatedContent(Request $request, bool $versionRequired = false): array
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:100000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,png'],
            'changes' => [$versionRequired ? 'required' : 'nullable', 'string', 'max:1000'],
        ], ['body.required_without' => 'Escreva o texto ou anexe o arquivo do documento.', 'changes.required' => 'Conte em uma frase o que mudou nesta versão.'], ['body' => 'texto', 'file' => 'arquivo', 'changes' => 'o que mudou']);

        return ['body' => $data['body'] ?? null, 'changes' => $data['changes'] ?? null, 'file' => $request->file('file')];
    }

    private function publishVersion(Policy $policy, array $content, Request $request): PolicyVersion
    {
        $number = (int) $policy->versions()->max('number') + 1;
        $version = $policy->versions()->create([
            'number' => $number,
            'body' => $content['body'],
            'changes' => $content['changes'] ?? ($number === 1 ? 'Primeira versão' : null),
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);

        if ($content['file']) {
            $version->update([
                'file_path' => $content['file']->store("politicas/{$policy->id}", Policy::DISK),
                'file_name' => mb_substr($content['file']->getClientOriginalName(), 0, 250),
            ]);
        }
        // Quem publicou já leu.
        $version->acceptances()->attach($request->user()->id, ['accepted_at' => now(), 'ip' => $request->ip()]);

        return $version->setRelation('policy', $policy);
    }

    private function announce(PolicyVersion $version, User $actor): int
    {
        $to = User::where('active', true)->where('id', '!=', $actor->id)->get();
        if ($to->isNotEmpty()) {
            Notification::send($to, new PolicyNotification($version));
        }

        return $to->count();
    }
}
