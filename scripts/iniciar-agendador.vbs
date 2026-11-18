' Fluxdesk — inicia o agendador do Laravel em segundo plano (sem janela).
' Ele roda "php artisan chamados:ler-emails" a cada minuto (respostas de chamados por e-mail).
'
' Para iniciar junto com o Windows: Win+R -> shell:startup -> cole um ATALHO para este arquivo.
' Para parar: Gerenciador de Tarefas -> Detalhes -> finalize o "php.exe" do "schedule:work".

Set fso = CreateObject("Scripting.FileSystemObject")
Set sh = CreateObject("WScript.Shell")

' Pasta do projeto = pasta acima de \scripts
sh.CurrentDirectory = fso.GetParentFolderName(fso.GetParentFolderName(WScript.ScriptFullName))

' 0 = janela oculta; False = não espera terminar
sh.Run "php artisan schedule:work", 0, False
