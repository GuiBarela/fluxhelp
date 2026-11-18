<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketReply;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttachmentRules
{
    public const MAX_FILES = 5;

    public const MAX_KB = 10240; // 10 MB por arquivo

    public const MIMES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,log,zip';

    /** Regras de validação para o campo "attachments[]". */
    public static function rules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'attachments.*' => ['file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
        ];
    }

    /**
     * Salva os arquivos no disco privado e registra no banco.
     *
     * @param  array<UploadedFile>|null  $files
     */
    public static function store(?array $files, Ticket $ticket, User $user, ?TicketReply $reply = null): void
    {
        foreach ($files ?? [] as $file) {
            TicketAttachment::create([
                'ticket_id' => $ticket->id,
                'ticket_reply_id' => $reply?->id,
                'user_id' => $user->id,
                'path' => $file->store("chamados/{$ticket->id}", TicketAttachment::DISK),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    /** Um anexo de e-mail pode ser aceito? (mesmas regras de extensão e tamanho do site) */
    public static function allowsRaw(string $name, int $bytes): bool
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return $bytes > 0
            && $bytes <= self::MAX_KB * 1024
            && in_array($ext, explode(',', self::MIMES), true);
    }

    /**
     * Salva um anexo recebido por e-mail (conteúdo bruto). Arquivos fora das regras são ignorados.
     */
    public static function storeRaw(string $name, string $content, ?string $mime, Ticket $ticket, User $user, ?TicketReply $reply = null): ?TicketAttachment
    {
        $name = basename(str_replace('\\', '/', $name)) ?: 'anexo';

        if (! self::allowsRaw($name, strlen($content))) {
            return null;
        }

        $path = "chamados/{$ticket->id}/".Str::random(40).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
        Storage::disk(TicketAttachment::DISK)->put($path, $content);

        return TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'ticket_reply_id' => $reply?->id,
            'user_id' => $user->id,
            'path' => $path,
            'original_name' => Str::limit($name, 250, ''),
            'mime_type' => $mime,
            'size' => strlen($content),
        ]);
    }
}
