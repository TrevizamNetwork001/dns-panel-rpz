# Revisão de segurança da versão 1.1.1

Em 29/12/2026, o Composer encontrou 84 avisos em 16 dependências do arquivo anterior, incluindo dependências de desenvolvimento. Após a atualização, `composer audit --locked` retornou zero avisos. A contagem registra o resultado na data da consulta. Ela não mede exposição efetiva nem substitui novas auditorias.

| Componente | Alteração | Referência oficial |
|---|---|---|
| PHP FPM | 8.4.27 para 8.4.29. Inclui correções de OPcache (CVE-2026-150690) e de arquivos temporários (CVE-2024-8928). | [Histórico do PHP 8.4.29](https://www.php.net/ChangeLog-8.php#8.4.29) |
| Nginx | 1.28.0 para 1.30.9. Inclui a correção de CVE-2026-137663 no descarte do corpo da requisição. | [Avisos do Nginx](https://nginx.org/en/security_advisories.html) |
| Docker Engine | A versão 29.10.2 já inclui a correção CVE-2026-115540, específica para Windows. Confira a versão do host separadamente. | [Notas do Engine](https://github.com/moby/moby/releases/tag/docker-v29.10.2) |
| Docker Compose | A versão 5.8.1 foi conferida separadamente do Engine. | [Versão 5.8.1](https://github.com/docker/compose/releases/tag/v5.8.1) |

A imagem oficial do Nginx usa o usuário sem privilégios `nginx` no serviço web interno. A configuração em `docker/nginx-runtime.conf` direciona arquivos temporários e o PID para `/tmp`. Um proxy TLS externo tem ciclo de atualização próprio. O Dockerfile principal e o de Contabo fixam as imagens base por digest. Ao atualizar, confira tanto a versão quanto o digest no registro.

## Verificação

Execute os comandos abaixo na cópia de teste com PHP 8.4.29 e dependências de desenvolvimento instaladas.

```sh
composer validate --no-check-publish
composer audit --locked
vendor/bin/phpunit
php tests/rpz-retention.php
docker build --target app -t rpz-app:1.1.1 .
docker build --target web -t rpz-web:1.1.1 .
docker run --rm --network none --read-only --tmpfs /tmp --cap-drop ALL --add-host app:127.0.0.1 rpz-web:1.1.1 nginx -t
```

Antes da atualização de uma instalação existente, confira os serviços, volumes, arquivos Compose adicionais e imagens de recuperação. Preserve as imagens anteriores e o backup do banco. Reconstrua também os serviços auxiliares que usam PHP. A simples atualização do repositório não substitui contêineres existentes. Confira a versão em cada serviço após a troca e valide login, publicação RPZ e download. Para reverter, restaure as imagens anteriores com a mesma configuração de volumes. A versão 1.1.1 não cria migrações de banco.
