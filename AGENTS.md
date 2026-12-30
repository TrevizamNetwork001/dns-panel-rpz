# Documentação técnica do DNS Panel RPZ

Quando uma tarefa depender do comportamento de uma biblioteca, framework ou API, leia e use a skill local [documentation-lookup](skills/documentation-lookup/SKILL.md). Confira a versão usada pelo projeto e prefira a documentação correspondente.

Se o Context7 MCP estiver indisponível, consulte a documentação oficial diretamente quando houver acesso. Não envie credenciais, dados de clientes nem configurações privadas em consultas externas.

## APIs REST

Ao criar ou revisar endpoints REST do painel, use a skill local [api-design](skills/api-design/SKILL.md). Confira a compatibilidade com os clientes existentes, as permissões por empresa e a documentação OpenAPI correspondente.

## Interface do painel

Aplique as skills de design somente ao admin. Preserve o visual da área do cliente, do login e da página pública. Em componentes compartilhados, restrinja as mudanças visuais ao contexto administrativo.

Use [web-development-design-ops](skills/web-development-design-ops/SKILL.md) como guia principal nas revisões de interface do Admin. Confira a navegação por teclado, a legibilidade, o desempenho e o layout em computador e celular. Adapte os exemplos a Laravel e Blade e siga o procedimento de implantação do RPZ.

A versão 1.0.0 foi conferida com a [fonte original do Fórum Telecom](https://github.com/clfigueiredo/hermes-infra-skills/blob/a49a6a1ec7611f796edb1e0169b2c408a6d2b056/.hermes/skills/forumtelecom/web-development-design-ops/SKILL.md).

Ao criar ou redesenhar telas, use [frontend-design-direction](skills/frontend-design-direction/SKILL.md) para orientar a hierarquia visual, a navegação e a adaptação a diferentes telas. Ao definir componentes ou revisar estilos, use [design-system](skills/design-system/SKILL.md) para conferir cores, tipografia, espaçamentos e estados dos controles em relação ao restante do painel.

## Segurança da aplicação

Use [security-review-webapp](skills/security-review-webapp/SKILL.md) ao desenvolver ou revisar autenticação, permissões, APIs, uploads, integrações externas e áreas administrativas, e antes de uma publicação pública. Confira especialmente o isolamento entre empresas e a proteção de dados e credenciais.

## Desempenho do Admin

Use [react-performance](skills/react-performance/SKILL.md) como referência para medir consultas repetidas, volume de dados e trabalho no navegador. No painel Laravel com Blade, aplique apenas recomendações compatíveis e compare os resultados com a mesma carga antes e depois. Preserve o isolamento por empresa.
