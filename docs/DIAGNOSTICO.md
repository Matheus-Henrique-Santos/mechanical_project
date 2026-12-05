# Diagnóstico do protótipo (2025) e decisão de reescrita

O repositório começou em fevereiro de 2025 como um protótipo de "marketplace" para oficinas mecânicas
(Laravel 11, Livewire 3, `stancl/tenancy` por subdomínio, `spatie/laravel-permission`, MySQL). O último
commit do protótipo é `3372289`; ele continua disponível no histórico e na branch `legacy/prototype-2025`.

## O que foi encontrado

| Área | Situação |
| --- | --- |
| Modelos | 12 dos 15 modelos de domínio (`Product`, `Quote`, `Appointment`, `Service`...) são classes vazias: sem `$fillable`, casts ou relações. |
| Cadastro | `Register` valida `tenants.subdomain` (coluna inexistente) e grava `subdomain` num `Tenant` que não a declara; o CEP chama `$this->zipCode`, propriedade que não existe. O fluxo não completa. |
| Multi-tenancy | `tenants.id` é `string`, mas `users.tenant_id` é `foreignUuid`; o trait `BelongsToTenant` aplica o escopo só se houver usuário logado no *boot* do modelo (em fila/console o escopo some e o modelo vê todas as oficinas). Nenhum modelo de domínio usa o trait. |
| Autorização | Três mecanismos em paralelo: coluna `users.role` (`client/mechanic/store/adm`), `spatie/laravel-permission` e modelos próprios `Role`/`Permission` apontando para tabelas `role_user`/`permission_role` que nenhuma migration cria. |
| Telas | `QuoteManagement` (606 linhas), `Reporting` (629) e `AppointmentManagement` (520) concentram consulta, regra de negócio e estado de tela no mesmo componente; os produtos pertencem a um *usuário* (`store_id → users`), não à oficina. |
| Dinheiro | `decimal(10,2)` manipulado como `float` no PHP. |
| Testes | Apenas os testes do Breeze, que apontam para rotas e telas que não existem mais (`/profile`, verificação de e-mail). Sem CI. |
| Repositório | `.idea/`, assets publicados de pacotes em `public/vendor` e README padrão do Laravel versionados. |

## Decisão

Reescrever sobre Laravel 13 em vez de atualizar o protótipo: quase nada do que existe funciona de ponta a ponta,
então não há comportamento a preservar com testes de caracterização — o que se preserva é o **domínio**
(oficina, clientes, peças, serviços, orçamentos com aprovação, agenda, relatórios), agora com escopo claro:

- **Fica:** oficina como *tenant*, catálogo de peças e serviços, estoque com histórico de preço, orçamento com
  aprovação do cliente, agendamento, relatórios — e evolui para **ordem de serviço**, o centro do dia a dia de uma oficina.
- **Sai:** a parte de "marketplace" (mensagens entre lojas, avaliações, promoções, localizador por mapa) e o login
  social — não fazem parte do problema que o produto resolve agora.
- **Muda:** banco único com `workshop_id` e escopo *fail-closed* (sem oficina no contexto, a consulta não devolve nada),
  papéis por oficina numa enum, dinheiro em centavos inteiros, regras de negócio fora dos componentes de tela, PostgreSQL.

O plano completo está no [ROADMAP](../ROADMAP.md).
