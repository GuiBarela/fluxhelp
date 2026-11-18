<x-app-layout>
    <x-slot name="title">Importar usuários</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Importar usuários</h2>
                <p class="mt-1 text-sm text-gray-500">Crie as contas de acesso ao painel de várias pessoas de uma vez.</p>
            </div>
            <a href="{{ route('admin.users.index') }}" class="btn-secondary">&larr; Voltar aos usuários</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('partials.import-result')

            @include('partials.import-form', [
                'action' => route('admin.users.import.store'),
                'templateRoute' => 'admin.users.import.template',
                'back' => route('admin.users.index'),
                'columns' => $columns,
                'required' => ['nome', 'email'],
                'help' => '<ul class="list-disc space-y-1 ps-5">
                    <li><b>setor</b>: nome de um setor já cadastrado em Admin → Setores. É o setor que define o que a pessoa acessa.</li>
                    <li><b>perfil</b>: Usuário ou Administrador (vazio = Usuário).</li>
                    <li><b>senha</b>: opcional. Deixe vazia para a pessoa criar a própria senha pelo e-mail de boas-vindas (recomendado).</li>
                    <li><b>ativo</b>: sim ou não (vazio = sim).</li>
                </ul>',
                'options' => '
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="boas_vindas" value="1" checked class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Enviar e-mail de boas-vindas</b> para quem veio sem senha<br><span class="text-gray-500">Com o link para criar a senha (vale por 24 horas). Sai pela caixa chamados@ em até 1 minuto.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="diretorio" value="1" checked class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Cadastrar também no diretório de Funcionários</b><br><span class="text-gray-500">Cria a ficha com nome, e-mail e setor (ou vincula a ficha que já existir com o mesmo e-mail).</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="atualizar" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Atualizar usuários que já existem</b><br><span class="text-gray-500">Altera nome, setor, perfil e situação. A senha de quem já existe nunca é trocada.</span></span>
                </label>',
            ])
        </div>
    </div>
</x-app-layout>
