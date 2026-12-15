# Skills para o DNS Panel RPZ

Triagem de 71 skills do [catálogo curso-hermes](https://github.com/clfigueiredo/hermes-infra-skills/tree/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes) em 15/12/2026, por finalidade e compatibilidade. Os links apontam para a revisão avaliada. Esta triagem não executa nem instala o catálogo.

Para investigar lentidão no Admin, comece com Laravel Patterns e compare a mesma carga antes e depois. Use Laravel TDD para preservar o comportamento e Laravel Verification para conferir a entrega. Veja o [resultado da revisão](desempenho-admin.md).

## Primeira escolha para o painel

Priorizar consultas em lote, autorização por empresa, testes de integração e verificação do Composer. Conferir os exemplos contra Laravel 13.

[laravel-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/laravel-patterns/SKILL.md), [laravel-security](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/laravel-security/SKILL.md), [laravel-tdd](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/laravel-tdd/SKILL.md), [laravel-verification](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/laravel-verification/SKILL.md).

## Publicação e recuperação

Conferir imagens, volumes, estado do serviço e reversão. Usar os arquivos Compose da instalação.

[docker-deploy-basics](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/docker-deploy-basics/SKILL.md), [docker-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/docker-patterns/SKILL.md), [deployment-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/deployment-patterns/SKILL.md).

## Interface administrativa

Validar teclado, contraste, menu, filtros, ações de IP e tamanhos de tela. Manter as mudanças visuais restritas ao Admin.

[accessibility](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/accessibility/SKILL.md), [browser-qa](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/browser-qa/SKILL.md), [frontend-browser-qa](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/frontend-browser-qa/SKILL.md), [e2e-testing](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/e2e-testing/SKILL.md), [design-system](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/design-system/SKILL.md), [frontend-design-direction](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/frontend-design-direction/SKILL.md).

## Contrato e acesso

Conferir escopos por empresa, autorização, entradas, paginação e documentação de versão.

[api-design](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/api-design/SKILL.md), [security-review-webapp](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/security-review-webapp/SKILL.md), [security-review](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/security-review/SKILL.md), [documentation-lookup](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/documentation-lookup/SKILL.md), [backend-api-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/backend-api-patterns/SKILL.md).

## Testes

Cobrir contagens, ordenação e regressões de fluxos. Os casos com IA só se aplicam a integrações que a utilizam.

[testing-quality-gates](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/testing-quality-gates/SKILL.md), [tdd-workflow](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/tdd-workflow/SKILL.md), [ai-regression-testing](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/ai-regression-testing/SKILL.md).

## Estrutura e manutenção

Aproveitar os princípios gerais. Validar SQL em SQLite e adaptar exemplos de outras linguagens.

[codebase-onboarding](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/codebase-onboarding/SKILL.md), [database-migrations](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/database-migrations/SKILL.md), [backend-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/backend-patterns/SKILL.md), [error-handling](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/error-handling/SKILL.md), [hexagonal-architecture](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/hexagonal-architecture/SKILL.md).

## Scripts e integração Hermes

Python se aplica aos scripts e adaptadores. Reservar MCP para trabalho específico com esse protocolo.

[python-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/python-patterns/SKILL.md), [python-testing](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/python-testing/SKILL.md), [mcp-server-builder](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/mcp-server-builder/SKILL.md), [mcp-server-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/mcp-server-patterns/SKILL.md).

## Colaboração

Úteis para revisar diffs, histórico, CI e publicação.

[git-workflow](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/git-workflow/SKILL.md), [github-ops](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/github-ops/SKILL.md), [github-workflow-student](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/github-workflow-student/SKILL.md).

## Referências de revisão

Consultar os roteiros conforme a tarefa. A avaliação não ativou agentes nem automações.

[agent-build-error-resolver](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-build-error-resolver/SKILL.md), [agent-code-architect](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-code-architect/SKILL.md), [agent-code-explorer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-code-explorer/SKILL.md), [agent-code-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-code-reviewer/SKILL.md), [agent-code-simplifier](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-code-simplifier/SKILL.md), [agent-database-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-database-reviewer/SKILL.md), [agent-docs-lookup](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-docs-lookup/SKILL.md), [agent-e2e-runner](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-e2e-runner/SKILL.md), [agent-performance-optimizer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-performance-optimizer/SKILL.md), [agent-planner](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-planner/SKILL.md), [agent-pr-test-analyzer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-pr-test-analyzer/SKILL.md), [agent-python-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-python-reviewer/SKILL.md), [agent-security-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-security-reviewer/SKILL.md), [agent-tdd-guide](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-tdd-guide/SKILL.md).

## Aproveitamento parcial

Aproveitar medição, redução de consultas repetidas, semântica HTML e custo de renderização. O painel usa Blade. Hooks, hidratação e componentes React não se aplicam.

[react-performance](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/react-performance/SKILL.md), [frontend-a11y](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/frontend-a11y/SKILL.md), [frontend-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/frontend-patterns/SKILL.md).

## Outros bancos

A instalação padrão usa SQLite. Esses exemplos exigem adaptação ou um projeto com outro banco.

[database-postgres-prisma](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/database-postgres-prisma/SKILL.md), [mysql-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/mysql-patterns/SKILL.md), [postgres-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/postgres-patterns/SKILL.md), [prisma-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/prisma-patterns/SKILL.md).

## Outras tecnologias

Sem aplicação direta nas telas Laravel analisadas.

[active-directory-automation](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/active-directory-automation/SKILL.md), [agent-fastapi-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-fastapi-reviewer/SKILL.md), [agent-react-build-resolver](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-react-build-resolver/SKILL.md), [agent-react-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-react-reviewer/SKILL.md), [agent-typescript-reviewer](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/agent-typescript-reviewer/SKILL.md), [django-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/django-patterns/SKILL.md), [django-security](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/django-security/SKILL.md), [django-tdd](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/django-tdd/SKILL.md), [django-verification](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/django-verification/SKILL.md), [fastapi-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/fastapi-patterns/SKILL.md), [frontend-react-nextjs](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/frontend-react-nextjs/SKILL.md), [nestjs-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/nestjs-patterns/SKILL.md), [nextjs-turbopack](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/nextjs-turbopack/SKILL.md), [react-patterns](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/react-patterns/SKILL.md), [react-testing](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/react-testing/SKILL.md).

## Preferências de trabalho

Sem impacto direto no desempenho do serviço.

[caveman-terse-mode](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/caveman-terse-mode/SKILL.md), [vibe-coding-starter](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/curso-hermes/vibe-coding-starter/SKILL.md).
