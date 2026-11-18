<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function download(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        Gate::authorize('downloadAttachment', [$ticket, $attachment]);

        $disk = Storage::disk(TicketAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404, 'Arquivo não encontrado.');

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
