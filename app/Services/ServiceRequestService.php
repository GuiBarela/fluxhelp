<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\ServiceItem;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\Cpf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Solicitações do catálogo de serviços: monta o chamado a partir do formulário
 * e cuida da aprovação (quando o serviço exige).
 */
class ServiceRequestService
{
    public function __construct(
        private TicketOpener $opener,
        private TicketNotifier $notifier,
    ) {}

    /**
     * Regras de validação dos campos do serviço (o formulário envia answers[índice]).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(ServiceItem $item): array
    {
        $rules = [];
        foreach ($item->fields ?? [] as $i => $field) {
            $required = ! empty($field['required']);
            $rules["answers.$i"] = match ($field['type'] ?? 'text') {
                'textarea' => [$required ? 'required' : 'nullable', 'string', 'max:5000'],
                'select' => [$required ? 'required' : 'nullable', Rule::in($field['options'] ?? [])],
                'date' => [$required ? 'required' : 'nullable', 'date_format:Y-m-d'],
                'number' => [$required ? 'required' : 'nullable', 'numeric'],
                'cpf' => [$required ? 'required' : 'nullable', 'string', 'max:20', new Cpf],
                'checkbox' => [$required ? 'accepted' : 'nullable'],
                default => [$required ? 'required' : 'nullable', 'string', 'max:255'],
            };
        }

        return $rules;
    }

    /** @return array<string, string> nomes amigáveis dos campos nas mensagens de erro */
    public static function attributes(ServiceItem $item): array
    {
        $names = [];
        foreach ($item->fields ?? [] as $i => $field) {
            $names["answers.$i"] = Str::lower($field['label'] ?? 'campo');
        }

        return $names;
    }

    /**
     * Envia a solicitação. Com aprovação, fica "Aguardando aprovação"; sem, vai direto para a TI.
     * Se quem pede é o próprio aprovador (ou administrador), já nasce aprovada.
     *
     * @param  array<int, mixed>  $answers
     * @param  array<UploadedFile>|null  $files
     * @param  list<int>  $watcherIds
     */
    public function submit(ServiceItem $item, User $requester, array $answers, ?string $details, ?array $files = null, array $watcherIds = []): Ticket
    {
        $form = [];
        foreach ($item->fields ?? [] as $i => $field) {
            $value = $answers[$i] ?? null;
            if (($field['type'] ?? '') === 'checkbox') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Sim' : 'Não';
            } elseif (($field['type'] ?? '') === 'date' && filled($value)) {
                $value = Carbon::parse($value)->format('d/m/Y');
            } elseif (($field['type'] ?? '') === 'cpf' && filled($value)) {
                $value = Cpf::format($value);
            }
            $form[] = ['label' => $field['label'], 'value' => filled($value) ? (string) $value : '—'];
        }

        $description = collect($form)->map(fn ($f) => "{$f['label']}: {$f['value']}")->join("\n")
            .(filled($details) ? "\n\nObservações:\n".trim($details) : '');

        // Título: nome do serviço + a primeira resposta curta (ex.: "Novo colaborador: Maria Souza")
        $firstShort = collect($item->fields ?? [])->keys()->first(fn ($i) => ($item->fields[$i]['type'] ?? 'text') === 'text' && filled($answers[$i] ?? null));
        $title = Str::limit($item->name.($firstShort !== null ? ': '.$answers[$firstShort] : ''), 150, '…');

        // Quem pede e também aprovaria (aprovador definido ou administrador) não espera por ninguém:
        // a solicitação já nasce aprovada, com o registro no histórico.
        $autoApproval = $item->autoApprovalReasonFor($requester);
        $needsApproval = $item->requires_approval && $autoApproval === null;

        $approval = match (true) {
            $needsApproval => ['approver_id' => $item->approverFor($requester)?->id],
            $autoApproval !== null => [
                'approval_decided_by' => $requester->id,
                'approval_decided_at' => now(),
                'approval_comment' => "Aprovada automaticamente ({$autoApproval}).",
            ],
            default => [],
        };

        return $this->opener->open(
            requester: $requester,
            attributes: [
                'title' => $title,
                'description' => $description !== '' ? $description : $item->name,
                'category_id' => $item->category_id,
                'priority' => $item->priority,
                'service_item_id' => $item->id,
                'form_data' => $form,
                'status' => $needsApproval ? TicketStatus::AguardandoAprovacao : TicketStatus::Aberto,
            ] + $approval,
            files: $files,
            watcherIds: $watcherIds,
            event: match (true) {
                $needsApproval => "Solicitação “{$item->name}” enviada para aprovação",
                $autoApproval !== null => "Solicitação “{$item->name}” aberta pelo catálogo e aprovada automaticamente ({$autoApproval})",
                default => "Solicitação “{$item->name}” aberta pelo catálogo",
            },
        );
    }

    /** Aprova ou recusa. Aprovado: vai para a TI e o prazo começa a contar agora. */
    public function decide(Ticket $ticket, User $by, bool $approve, ?string $comment): Ticket
    {
        $ticket = DB::transaction(function () use ($ticket, $by, $approve, $comment) {
            // Trava: duas pessoas decidindo ao mesmo tempo não podem aprovar e recusar juntas.
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            if (! $locked->canBeApprovedBy($by)) {
                throw ValidationException::withMessages(['decision' => 'Esta solicitação já foi decidida ou não está com você.']);
            }

            $locked->fill([
                'approval_decided_by' => $by->id,
                'approval_decided_at' => now(),
                'approval_comment' => filled($comment) ? trim($comment) : null,
            ]);

            if ($approve) {
                $locked->status = TicketStatus::Aberto;
                $locked->startSla();
            } else {
                $locked->status = TicketStatus::Recusado;
                $locked->closed_at = now();
            }

            $locked->save();
            $locked->logEvent($by, ($approve ? 'Solicitação aprovada' : 'Solicitação recusada').(filled($comment) ? ": {$comment}" : ''));

            return $locked;
        });

        $this->notifier->approvalDecided($ticket, $approve, $by);

        if ($approve) {
            $this->opener->sendToTeam($ticket, confirmToRequester: false);
        }

        return $ticket;
    }
}
