<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;

/**
 * PDF do Painel da diretoria (anexado ao e-mail do dia 1º e no botão "Baixar PDF").
 * Gerado a partir de uma view própria, simples, que o dompdf desenha bem (tabelas e CSS básico).
 */
class ExecutivePdf
{
    public static function render(Carbon $month): string
    {
        $data = ExecutiveSummary::build($month) + [
            'month' => $month,
            'generatedAt' => now(),
        ];

        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');      // tem acentos e o "R$"
        $options->setIsRemoteEnabled(false);         // nada de buscar arquivos na internet
        $options->setChroot([resource_path(), public_path()]);
        $options->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('executive.pdf', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public static function filename(Carbon $month): string
    {
        return 'painel-diretoria-'.$month->format('Y-m').'.pdf';
    }
}
