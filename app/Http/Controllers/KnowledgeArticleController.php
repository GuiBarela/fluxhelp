<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\Problem;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Base de conhecimento: todos leem os artigos públicos; a equipe de TI escreve,
 * vê os internos e transforma chamados e problemas em artigos.
 */
class KnowledgeArticleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'categoria' => ['nullable', 'integer']]);

        $articles = KnowledgeArticle::query()
            ->visibleTo($user)
            ->with('category')
            ->search($request->input('q'))
            ->when($request->integer('categoria'), fn ($q, $c) => $q->where('category_id', $c))
            ->orderByDesc('helpful')->orderByDesc('views')->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('knowledge.index', [
            'articles' => $articles,
            'categories' => Category::whereIn('id', KnowledgeArticle::query()->visibleTo($user)->whereNotNull('category_id')->select('category_id'))->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, KnowledgeArticle $article): View
    {
        abort_unless(KnowledgeArticle::query()->visibleTo($request->user())->whereKey($article->id)->exists(), 404);

        // Conta a visita uma vez por sessão
        $seen = $request->session()->get('kb_seen', []);
        if (! in_array($article->id, $seen, true)) {
            $article->increment('views');
            $request->session()->push('kb_seen', $article->id);
        }

        $article->load(['category', 'problem', 'sourceTicket', 'author', 'editor']);

        return view('knowledge.show', compact('article'));
    }

    /** "Isso resolveu meu problema": mede quantos chamados o artigo evitou. */
    public function helpful(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        abort_unless(KnowledgeArticle::query()->visibleTo($request->user())->whereKey($article->id)->exists(), 404);

        $voted = $request->session()->get('kb_helpful', []);
        if (! in_array($article->id, $voted, true)) {
            $article->increment('helpful');
            $request->session()->push('kb_helpful', $article->id);
        }

        return back()->with('status', 'Que bom! Obrigado por avisar.');
    }

    /** Sugestões enquanto a pessoa digita o assunto do chamado (JSON). */
    public function suggestions(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:200']]);

        return response()->json(
            KnowledgeArticle::suggestionsFor($request->user(), (string) $request->input('q'))
                ->map(fn (KnowledgeArticle $a) => ['title' => $a->title, 'url' => route('knowledge.show', $a)])
        );
    }

    /** Novo artigo; pode vir pré-preenchido de um chamado (?chamado=) ou de um problema (?problema=). */
    public function create(Request $request): View
    {
        $article = new KnowledgeArticle;

        if ($ticket = Ticket::with('replies')->find($request->integer('chamado'))) {
            $solution = $ticket->replies->where('is_internal', false)->filter(fn ($r) => $r->user_id !== $ticket->requester_id)->last();
            $article->fill([
                'title' => $ticket->title,
                'category_id' => $ticket->category_id,
                'source_ticket_id' => $ticket->id,
                'body' => "Problema:\n{$ticket->description}\n\nSolução:\n".($solution?->body ?? ''),
            ]);
        } elseif ($problem = Problem::find($request->integer('problema'))) {
            $article->fill([
                'title' => "Erro conhecido: {$problem->title}",
                'problem_id' => $problem->id,
                'audience' => 'interno',
                'body' => "Sintoma:\n{$problem->description}\n\n".
                    ($problem->root_cause ? "Causa:\n{$problem->root_cause}\n\n" : '').
                    "Como contornar:\n".($problem->workaround ?? '').
                    ($problem->solution ? "\n\nSolução definitiva:\n{$problem->solution}" : ''),
            ]);
        }

        return $this->form($article);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $article = KnowledgeArticle::create($this->validated($request) + [
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'source_ticket_id' => Ticket::find($request->integer('source_ticket_id'))?->id,
            'problem_id' => Problem::find($request->integer('problem_id'))?->id,
        ]);

        if ($article->sourceTicket) {
            $article->sourceTicket->logEvent($user, "Virou artigo da base de conhecimento: {$article->title}");
        }

        return redirect()->route('knowledge.show', $article)->with('status', 'Artigo publicado.');
    }

    public function edit(KnowledgeArticle $article): View
    {
        return $this->form($article);
    }

    public function update(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        $article->update($this->validated($request) + ['updated_by' => $request->user()->id]);

        return redirect()->route('knowledge.show', $article)->with('status', 'Artigo atualizado.');
    }

    public function destroy(KnowledgeArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('knowledge.index')->with('status', 'Artigo excluído.');
    }

    private function form(KnowledgeArticle $article): View
    {
        return view('knowledge.form', [
            'article' => $article,
            'categories' => Category::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:50000'],
            'audience' => ['required', Rule::in(array_keys(KnowledgeArticle::AUDIENCES))],
            'category_id' => ['nullable', 'exists:categories,id'],
        ]);

        return $data + ['published' => $request->boolean('published')];
    }
}
