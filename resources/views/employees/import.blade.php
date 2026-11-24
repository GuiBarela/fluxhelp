<x-app-layout>
    <x-slot name="title">Importar funcionários</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Importar funcionários</h2>
                <p class="mt-1 text-sm text-gray-500">Cadastre o diretório inteiro (nome, setor, cargo, telefone e ramal) de uma vez, por planilha.</p>
            </div>
            <a href="{{ route('employees.index') }}" class="btn-secondary">&larr; Voltar aos funcionários</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('partials.import-result')

            @include('partials.import-form', [
                'action' => route('employees.import.store'),
                'templateRoute' => 'employees.import.template',
                'back' => route('employees.index'),
                'columns' => $columns,
                'required' => ['nome'],
                'help' => '<ul class="list-disc space-y-1 ps-5">
                    <li><b>email</b>: recomendado. É por ele que o painel reconhece quem já está cadastrado e liga a ficha à conta de acesso da pessoa.</li>
                    <li><b>setor</b>: nome do setor (ex.: Financeiro). Se ainda não existir, marque a opção abaixo para criar.</li>
                    <li><b>telefone</b> e <b>ramal</b>: só números (o telefone aceita espaços, parênteses e traço).</li>
                    <li><b>ativo</b>: sim ou não (vazio = sim).</li>
                    <li><b>gestor</b> (opcional): e-mail ou nome do gestor imediato. Monta o organograma; o gestor pode estar em qualquer linha da planilha.</li>
                    <li>Só cadastra no diretório: <b>não cria login</b> no painel. Para isso, use Administração → Usuários → Importar.</li>
                </ul>',
                'options' => '
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="criar_setores" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Criar setores que ainda não existem</b><br><span class="text-gray-500">Setor novo começa só com o uso geral (abrir chamados, reservar salas, ver funcionários). Ajuste depois em Setores e permissões.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="atualizar" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span><b>Atualizar funcionários que já existem</b><br><span class="text-gray-500">Altera os dados preenchidos na planilha; campo vazio não apaga o que já está cadastrado.</span></span>
                </label>',
            ])
        </div>
    </div>
</x-app-layout>
