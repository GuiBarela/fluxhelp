<?php

namespace App\Http\Controllers;

use App\Models\CannedReply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Respostas prontas, compartilhadas pela equipe de TI (qualquer técnico cria e edita).
 */
class CannedReplyController extends Controller
{
    public function index(): View
    {
        return view('canned-replies.index', [
            'replies' => CannedReply::with('editor')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CannedReply::create($this->validated($request) + ['updated_by' => $request->user()->id]);

        return back()->with('status', 'Resposta pronta criada.');
    }

    public function update(Request $request, CannedReply $reply): RedirectResponse
    {
        $reply->update($this->validated($request, $reply) + ['updated_by' => $request->user()->id]);

        return back()->with('status', 'Resposta pronta atualizada.');
    }

    public function destroy(CannedReply $reply): RedirectResponse
    {
        $reply->delete();

        return back()->with('status', "Resposta “{$reply->title}” excluída.");
    }

    /**
     * @return array{title: string, body: string}
     */
    private function validated(Request $request, ?CannedReply $reply = null): array
    {
        return $request->validateWithBag($reply ? "reply{$reply->id}" : 'default', [
            'title' => ['required', 'string', 'max:100', Rule::unique('canned_replies')->ignore($reply)],
            'body' => ['required', 'string', 'max:10000'],
        ]);
    }
}
