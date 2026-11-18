<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Marca da instalação (Administração → Marca): nome do sistema, empresa cliente, logo e cor principal.
 */
class BrandingController extends Controller
{
    public function index(): View
    {
        return view('admin.branding.index', [
            'productName' => Brand::name(),
            'company' => Brand::company(),
            'color' => Brand::color(),
            'hasLogo' => Brand::logoPath() !== null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'produto' => ['required', 'string', 'max:60'],
            'empresa' => ['nullable', 'string', 'max:100'],
            'cor' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
        ], [
            'cor.regex' => 'Informe a cor no formato #RRGGBB (ex.: #4f46e5).',
        ], [
            'produto' => 'nome do sistema', 'empresa' => 'nome da empresa', 'cor' => 'cor principal',
        ]);

        $values = [
            'marca.produto' => trim($data['produto']),
            'marca.empresa' => filled($data['empresa'] ?? null) ? trim($data['empresa']) : null,
            'marca.cor' => strtolower($data['cor']),
        ];

        $previousLogo = Brand::logoPath();

        if ($request->hasFile('logo')) {
            $values['marca.logo'] = $request->file('logo')->store('marca', Brand::LOGO_DISK);
        } elseif ($request->boolean('remover_logo')) {
            $values['marca.logo'] = null;
        }

        Setting::putMany($values);

        // Logo trocado ou removido: apaga o arquivo antigo
        if ($previousLogo && array_key_exists('marca.logo', $values)) {
            Storage::disk(Brand::LOGO_DISK)->delete($previousLogo);
        }

        return back()->with('status', 'Marca atualizada.');
    }
}
