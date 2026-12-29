# Limpeza semanal da RPZ

O scheduler executa `php artisan rpz:limpar-historico --apply` aos domingos às 04h17 de Brasília. Para simular, rode `php artisan rpz:limpar-historico` dentro do scheduler. O comando exige SQLite em arquivo, Python 3 e acesso ao armazenamento privado. A simulação informa contagens e não testa a escrita do backup.

- A zona deve estar sem empresa e servidor vinculados, com a entidade da chave ausente e as gerações em dia. A última atualização da zona e das versões deve ter mais de 30 dias. A idade é contada pela atualização registrada, que pode anteceder a perda do vínculo. Referências externas, construção ou tarefas pendentes da zona na tabela jobs impedem sua remoção.
- Empresas e servidores desativados continuam protegidos por esta rotina. A política separada de servidores inativos segue vigente.
- Falhas de BuildRpzZone e NotifyRpzZone com mais de 30 dias são elegíveis quando a entidade desapareceu ou a versão atual foi publicada depois da falha e as gerações coincidem. Publicação posterior não comprova recebimento da notificação.

Antes da exclusão, a rotina grava e verifica um ZIP em BACKUP_DIR/rpz-cleanup (por padrão /backups/rpz-cleanup). Proteja esse diretório, pois inclui dados de filas. Os ZIPs da rotina expiram após 90 dias. A rotina revalida os dados na transação e registra rpz.maintenance na auditoria. Os arquivos são removidos depois do commit. Se essa etapa falhar, confira os caminhos do ZIP antes de remover resíduos manualmente.

Para recuperar, suspenda a rotina, faça uma cópia do banco atual e teste a restauração em ambiente isolado. Confira records.json e os IDs, restaure as zonas com current_version_id nulo, depois as versões em ordem de dependência e os ponteiros originais. Restaure os arquivos sob storage/app/private e as falhas necessárias sem reenfileirar tarefas. Valide PRAGMA foreign_key_check antes de promover a recuperação.
