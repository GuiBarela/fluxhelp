<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\ServiceItem;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Delegation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Decide QUEM recebe QUAL e-mail em cada evento do chamado.
 *
 * - Solicitante: confirmação de abertura, respostas da TI e solução.
 * - Equipe de TI: os "participantes" do chamado (responsável + técnicos que já
 *   responderam ou alteraram algo — ver Ticket::participants()). Enquanto ninguém
 *   participa, os avisos vão para toda a equipe.
 * - Quem fez a ação nunca recebe e-mail da própria ação.
 *
 * Falhas de envio são registradas no log, mas nunca quebram a tela do usuário.
 */
class TicketNotifier
{
    /**
     * Chamado entrou na fila da TI: confirmação para o solicitante (e acompanhantes) + aviso para a equipe.
     * $confirmToRequester = false quando o solicitante já recebeu outro aviso (ex.: aprovação).
     */
    public function created(Ticket $ticket, bool $confirmToRequester = true): void
    {
        $ticket->loadMissing(['requester', 'category', 'watchers']);
        $requester = $ticket->requester;

        $this->send($ticket->watchers, new TicketNotification(
            ticket: $ticket,
            kind: 'acompanhante',
            title: "Você acompanha o chamado {$ticket->number}",
            intro: "{$requester->name} incluiu você como acompanhante. Você receberá as atualizações deste chamado.",
            message: $ticket->description,
            messageAuthor: $requester->name,
        ));

        $this->send($confirmToRequester ? collect([$requester]) : collect(), new TicketNotification(
            ticket: $ticket,
            kind: 'aberto',
            title: "Recebemos seu chamado {$ticket->number}",
            intro: 'Seu chamado foi registrado e a equipe de TI já foi avisada. Você receberá um e-mail a cada atualização.',
            message: $ticket->description,
            messageAuthor: $requester->name,
            outro: 'Quer acrescentar alguma informação ou um print? É só responder este e-mail.',
        ));

        $this->send(User::staff()->whereKeyNot($requester->id)->get(), new TicketNotification(
            ticket: $ticket,
            kind: 'novo',
            title: "Novo chamado {$ticket->number}",
            intro: "Aberto por {$requester->name}".($requester->department ? " ({$requester->department})" : '').
                " · prioridade {$ticket->priority->label()}.",
            message: $ticket->description,
            messageAuthor: $requester->name,
        ));
    }

    /**
     * Nova resposta (pelo site ou por e-mail).
     * $newStatus vem preenchido quando a resposta também mudou o status (ex.: técnico respondeu e marcou "Resolvido").
     */
    public function replied(TicketReply $reply, ?TicketStatus $newStatus = null): void
    {
        $ticket = $reply->ticket;
        $author = $reply->user;

        // Nota interna: só a equipe, e sem permitir resposta por e-mail (evita vazar para o solicitante).
        if ($reply->is_internal) {
            $this->send($this->team($ticket, except: $author), new TicketNotification(
                ticket: $ticket,
                kind: 'nota',
                title: "Nota interna no chamado {$ticket->number}",
                intro: "{$author->name} adicionou uma nota interna (o solicitante não vê esta mensagem).".
                    ($newStatus ? " Status: “{$newStatus->label()}”." : ''),
                message: $reply->body,
                messageAuthor: $author->name,
                allowEmailReply: false,
            ));

            return;
        }

        // Solicitante ou acompanhante respondeu → técnicos que participam (e o outro lado do solicitante).
        if ($this->isRequesterSide($ticket, $author)) {
            $this->send($this->team($ticket, except: $author)->merge($this->requesterSide($ticket, except: $author)), new TicketNotification(
                ticket: $ticket,
                kind: 'resposta',
                title: "{$author->name} respondeu o chamado {$ticket->number}",
                intro: ($reply->via === 'email' ? 'Resposta recebida por e-mail.' : 'Nova mensagem do solicitante.').
                    ($newStatus ? " O chamado voltou para “{$ticket->status->label()}”." : ''),
                message: $reply->body,
                messageAuthor: $author->name,
            ));

            return;
        }

        // Técnico respondeu → solicitante e acompanhantes...
        $this->send($this->requesterSide($ticket, except: $author), match ($newStatus) {
            TicketStatus::Resolvido => $this->resolvedNotification($ticket, $reply->body, $author->name),
            default => new TicketNotification(
                ticket: $ticket,
                kind: 'resposta',
                title: "Nova resposta no seu chamado {$ticket->number}",
                intro: "{$author->name}, da equipe de TI, respondeu seu chamado.".
                    ($ticket->status === TicketStatus::AguardandoUsuario ? ' Estamos aguardando o seu retorno para continuar.' : ''),
                message: $reply->body,
                messageAuthor: $author->name,
            ),
        });

        // ...e cópia para os outros técnicos que participam (sem cair para "toda a equipe").
        $this->send($this->participants($ticket, except: $author), new TicketNotification(
            ticket: $ticket,
            kind: $newStatus === TicketStatus::Resolvido ? 'resolvido_equipe' : 'acompanhamento',
            title: $newStatus === TicketStatus::Resolvido
                ? "{$author->name} solucionou o chamado {$ticket->number}"
                : "{$author->name} respondeu o chamado {$ticket->number}",
            intro: 'Você recebe este aviso porque participa deste chamado.',
            message: $reply->body,
            messageAuthor: $author->name,
        ));
    }

    /** Status alterado sem mensagem (pelo painel "Gerenciar" ou junto de nota interna). */
    public function statusChanged(Ticket $ticket, User $by): void
    {
        if ($ticket->requester_id !== $by->id) {
            $this->send($this->requesterSide($ticket, except: $by), $ticket->status === TicketStatus::Resolvido
                ? $this->resolvedNotification($ticket)
                : new TicketNotification(
                    ticket: $ticket,
                    kind: 'status',
                    title: "Chamado {$ticket->number}: {$ticket->status->label()}",
                    intro: "O status do seu chamado foi alterado para “{$ticket->status->label()}” por {$by->name}.",
                ));
        }

        $this->send($this->participants($ticket, except: $by), new TicketNotification(
            ticket: $ticket,
            kind: 'status',
            title: "Chamado {$ticket->number}: {$ticket->status->label()}",
            intro: "{$by->name} alterou o status para “{$ticket->status->label()}”. Você recebe este aviso porque participa deste chamado.",
        ));
    }

    /**
     * Responsável definido/alterado (painel "Gerenciar" ou botão "Assumir").
     * Avisa o novo responsável (se não foi ele mesmo), o anterior e os demais participantes.
     */
    public function assigned(Ticket $ticket, User $by, ?int $previousAssigneeId = null): void
    {
        $ticket->loadMissing(['assignee', 'requester']);
        $new = $ticket->assignee;

        if ($new && ! $new->is($by)) {
            $this->send(collect([$new]), new TicketNotification(
                ticket: $ticket,
                kind: 'atribuido',
                title: "Chamado {$ticket->number} atribuído a você",
                intro: "{$by->name} atribuiu este chamado a você.",
                message: $ticket->description,
                messageAuthor: $ticket->requester->name,
            ));
        }

        $previous = $previousAssigneeId ? User::staff()->whereKey($previousAssigneeId)->get() : collect();
        $others = $this->participants($ticket, except: $by)
            ->merge($previous)
            ->reject(fn (User $u) => $new && $u->is($new) || $u->is($by));

        $this->send($others, new TicketNotification(
            ticket: $ticket,
            kind: 'reatribuido',
            title: $new
                ? ($new->is($by) ? "{$by->name} assumiu o chamado {$ticket->number}" : "Chamado {$ticket->number} atribuído a {$new->name}")
                : "Chamado {$ticket->number} está sem responsável",
            intro: $new
                ? ($new->is($by) ? "{$by->name} assumiu este chamado." : "{$by->name} atribuiu este chamado a {$new->name}.")
                : "{$by->name} removeu o responsável deste chamado.",
        ));
    }

    private function resolvedNotification(Ticket $ticket, ?string $message = null, ?string $author = null): TicketNotification
    {
        return new TicketNotification(
            ticket: $ticket,
            kind: 'resolvido',
            title: "Seu chamado {$ticket->number} foi solucionado ✔",
            intro: 'A equipe de TI marcou seu chamado como resolvido.',
            message: $message,
            messageAuthor: $author,
            outro: 'Se estiver tudo certo, clique numa das notas acima (ou confirme no painel). Se o problema continuar, é só responder este e-mail que o chamado volta para a equipe.',
            askRating: true,
        );
    }

    /** Solicitação do catálogo precisa de aprovação: avisa o aprovador (ou os admins) e confirma ao solicitante. */
    public function approvalRequested(Ticket $ticket): void
    {
        $ticket->loadMissing(['requester', 'approver', 'serviceItem']);
        $requester = $ticket->requester;

        // Aprovador fora (férias/viagem)? O substituto dele também recebe.
        $this->send($ticket->approver ? collect([$ticket->approver, Delegation::delegateOf($ticket->approver)])->filter() : ServiceItem::fallbackApprovers()->reject(fn (User $u) => $u->is($requester)),
            new TicketNotification(
                ticket: $ticket,
                kind: 'aprovacao',
                title: "Aprovação pendente: {$ticket->title}",
                intro: "{$requester->name}".($requester->department ? " ({$requester->department})" : '').' fez uma solicitação que precisa da sua aprovação. Aprove ou recuse em Aprovações, no painel.',
                message: $ticket->description,
                messageAuthor: $requester->name,
                allowEmailReply: false,
            ));

        $this->send(collect([$requester]), new TicketNotification(
            ticket: $ticket,
            kind: 'aguardando_aprovacao',
            title: "Recebemos sua solicitação {$ticket->number}",
            intro: 'Ela precisa ser aprovada'.($ticket->approver ? " por {$ticket->approver->name}" : ' por um administrador').' antes de ir para a TI. Você será avisado da decisão.',
            message: $ticket->description,
            messageAuthor: $requester->name,
        ));
    }

    /** Decisão da aprovação: avisa o solicitante (e acompanhantes). */
    public function approvalDecided(Ticket $ticket, bool $approved, User $by): void
    {
        $this->send($this->requesterSide($ticket, except: $by), new TicketNotification(
            ticket: $ticket,
            kind: $approved ? 'aprovado' : 'recusado',
            title: $approved ? "Solicitação {$ticket->number} aprovada ✔" : "Solicitação {$ticket->number} recusada",
            intro: $approved
                ? "{$by->name} aprovou sua solicitação. Ela já está com a equipe de TI."
                : "{$by->name} recusou sua solicitação.",
            message: $ticket->approval_comment,
            messageAuthor: $ticket->approval_comment ? $by->name : null,
            allowEmailReply: $approved,
        ));
    }

    /** A regra da categoria atribuiu o chamado automaticamente. */
    public function autoAssigned(Ticket $ticket): void
    {
        $ticket->loadMissing(['assignee', 'requester']);

        $this->send(collect([$ticket->assignee]), new TicketNotification(
            ticket: $ticket,
            kind: 'atribuido',
            title: "Chamado {$ticket->number} atribuído a você",
            intro: "Atribuído automaticamente pela regra da categoria {$ticket->category?->name}.",
            message: $ticket->description,
            messageAuthor: $ticket->requester->name,
        ));
    }

    /** Prazo perto de vencer: responsável (ou a equipe, se ninguém assumiu). */
    public function slaWarning(Ticket $ticket): void
    {
        $this->send($ticket->assignee ? collect([$ticket->assignee]) : $this->team($ticket), new TicketNotification(
            ticket: $ticket,
            kind: 'prazo',
            title: "⏰ Prazo do chamado {$ticket->number} vence às {$ticket->due_at->format('H:i')}",
            intro: "O prazo deste chamado vence {$ticket->due_at->diffForHumans()} (".$ticket->due_at->format('d/m H:i').').',
            allowEmailReply: false,
        ));
    }

    /** Prazo vencido: responsável/equipe e, se o escalonamento estiver ligado, os administradores. */
    public function slaBreached(Ticket $ticket, bool $escalate): void
    {
        $to = $ticket->assignee ? collect([$ticket->assignee]) : $this->team($ticket);
        if ($escalate) {
            $to = $to->merge(User::admins()->get());
        }

        $this->send($to, new TicketNotification(
            ticket: $ticket,
            kind: 'atrasado',
            title: "🔴 Chamado {$ticket->number} passou do prazo",
            intro: 'O prazo venceu em '.$ticket->due_at->format('d/m/Y H:i').'. Responsável: '.($ticket->assignee?->name ?? 'ninguém assumiu ainda').'.',
            allowEmailReply: false,
        ));
    }

    /** Resolvido e sem resposta do usuário: fechado pela automação. */
    public function autoClosed(Ticket $ticket, int $days): void
    {
        $this->send($this->requesterSide($ticket), new TicketNotification(
            ticket: $ticket,
            kind: 'fechado',
            title: "Chamado {$ticket->number} encerrado",
            intro: "Como não recebemos retorno em {$days} dia(s) depois da solução, o chamado foi encerrado automaticamente. Se o problema voltar, abra um novo chamado citando o número {$ticket->number}.",
            allowEmailReply: false,
            askRating: true,
        ));
    }

    /** Chamado duplicado unido a outro: quem abriu (e acompanhava) passa a receber as novidades do principal. */
    public function merged(Ticket $source, Ticket $target, User $by): void
    {
        $this->send($this->requesterSide($source, except: $by), new TicketNotification(
            ticket: $target,
            kind: 'mesclado',
            title: "Seu chamado {$source->number} foi unido ao {$target->number}",
            intro: "O mesmo assunto já estava sendo tratado no chamado {$target->number} ({$target->title}). Você passa a acompanhá-lo e vai receber as atualizações dele por e-mail.",
        ));
    }

    /** Solicitante e acompanhantes (CC), sem quem fez a ação. */
    private function requesterSide(Ticket $ticket, ?User $except = null): Collection
    {
        $ticket->loadMissing(['requester', 'watchers']);

        return collect([$ticket->requester])->merge($ticket->watchers)
            ->reject(fn (?User $u) => $u === null || ($except && $u->is($except)));
    }

    private function isRequesterSide(Ticket $ticket, User $user): bool
    {
        return $user->id === $ticket->requester_id || $ticket->watchers()->whereKey($user->id)->exists();
    }

    /** Técnicos que participam do chamado (sem o solicitante e sem quem fez a ação). */
    private function participants(Ticket $ticket, ?User $except = null): Collection
    {
        return $ticket->participants()
            ->reject(fn (User $u) => $u->id === $ticket->requester_id || ($except && $u->is($except)));
    }

    /** Participantes ou, se ninguém da TI participa ainda, a equipe toda. */
    private function team(Ticket $ticket, ?User $except = null): Collection
    {
        $participants = $this->participants($ticket, $except);

        if ($participants->isNotEmpty() || $ticket->participants()->isNotEmpty()) {
            return $participants;
        }

        return User::staff()->get()->reject(fn (User $u) => $u->id === $ticket->requester_id || ($except && $u->is($except)));
    }

    private function send(Collection $users, TicketNotification $notification): void
    {
        $users = $users->filter(fn (?User $u) => $u?->active)->unique('id');

        if ($users->isEmpty()) {
            return;
        }

        try {
            Notification::send($users, $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
