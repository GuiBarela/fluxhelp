<x-app-layout>
    <x-slot name="title">Marca</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Marca</h2>
            <p class="mt-1 text-sm text-gray-500">Nome, logo e cor que aparecem no título das páginas, na tela de login, no cabeçalho e nos e-mails.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.branding.update') }}" enctype="multipart/form-data" class="card space-y-6 rounded-lg p-6"
                  x-data="{ cor: @js(old('cor', $color)) }">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="produto" class="form-label">Nome do sistema</label>
                        <input id="produto" name="produto" type="text" maxlength="60" required value="{{ old('produto', $productName) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Ex.: {{ \App\Support\Brand::DEFAULT_NAME }}, Central de TI, Portal de chamados.</p>
                        <x-input-error :messages="$errors->get('produto')" class="mt-1" />
                    </div>
                    <div>
                        <label for="empresa" class="form-label">Nome da empresa</label>
                        <input id="empresa" name="empresa" type="text" maxlength="100" value="{{ old('empresa', $company) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Aparece no rodapé, nos e-mails e na tela de login.</p>
                        <x-input-error :messages="$errors->get('empresa')" class="mt-1" />
                    </div>
                </div>

                <div>
                    <label for="cor" class="form-label">Cor principal</label>
                    <div class="flex items-center gap-3">
                        <input id="cor-picker" type="color" x-model="cor" class="h-10 w-14 cursor-pointer rounded border border-gray-300 bg-white p-1" aria-label="Escolher cor">
                        <input id="cor" name="cor" type="text" x-model="cor" required maxlength="7" pattern="#[0-9a-fA-F]{6}" class="form-control max-w-[9rem] font-mono">
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Usada em botões, links, destaques e na faixa do topo. O texto dos botões fica preto ou branco, o que tiver mais contraste.</p>
                    <x-input-error :messages="$errors->get('cor')" class="mt-1" />
                </div>

                <div>
                    <span class="form-label">Logo</span>
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="flex h-16 items-center rounded-md border border-dashed border-gray-300 px-4">
                            <x-application-logo class="h-10" />
                        </div>
                        <div class="space-y-2 text-sm">
                            <input id="logo" name="logo" type="file" accept=".png,.jpg,.jpeg,.webp" class="block text-sm text-gray-600">
                            @if ($hasLogo)
                                <label class="inline-flex items-center gap-2 text-gray-700">
                                    <input type="checkbox" name="remover_logo" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    Remover o logo e voltar ao padrão
                                </label>
                            @endif
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">PNG, JPG ou WebP de até 1 MB, de preferência com fundo transparente e na horizontal. Sem logo, aparece o símbolo padrão com o nome do sistema.</p>
                    <x-input-error :messages="$errors->get('logo')" class="mt-1" />
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Salvar marca</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
