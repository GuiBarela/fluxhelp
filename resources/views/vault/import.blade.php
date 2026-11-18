<x-app-layout>
    <x-slot name="title">Importar contas · Cofre</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔒 Importar contas para o cofre</h2>
                <p class="mt-1 text-sm text-gray-500">Cadastre várias contas de uma vez a partir de uma planilha.</p>
            </div>
            <a href="{{ route('vault.index') }}" class="btn-secondary">&larr; Voltar ao cofre</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('partials.import-result')

            @include('partials.import-form', [
                'action' => route('vault.import.store'),
                'templateRoute' => 'vault.import.template',
                'back' => route('vault.index'),
                'columns' => $columns,
                'required' => ['email', 'senha'],
                'help' => '<ul class="list-disc space-y-1 ps-5">
                    <li><b>funcionario</b>: nome ou e-mail de alguém do diretório de Funcionários. Se ficar vazio, o sistema procura o funcionário pelo próprio e-mail da conta.</li>
                    <li><b>provedor</b>: ex. Microsoft 365, Google Workspace — aparece no filtro do cofre.</li>
                </ul>',
                'options' => '<label class="inline-flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="atualizar" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Atualizar contas que já estão no cofre</b><br><span class="text-gray-500">Troca a senha (se preenchida), o provedor e as observações. Sem marcar, contas existentes são ignoradas.</span></span>
                </label>',
            ])

            <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                🔐 A planilha contém senhas: depois de importar, <b>apague o arquivo</b> do seu computador e da lixeira. O painel não guarda o arquivo enviado — só as senhas, criptografadas.
            </p>
        </div>
    </div>
</x-app-layout>
