# Torque

[![CI](https://github.com/Matheus-Henrique-Santos/mechanical_project/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Matheus-Henrique-Santos/mechanical_project/actions/workflows/ci.yml)

Gestão de oficinas mecânicas: clientes e veículos, orçamento aprovado pelo cliente por link, ordem de serviço que
acompanha o carro no pátio e baixa as peças do estoque, agenda dos boxes, recebimentos com caixa do dia e relatórios — cada oficina com os seus
dados isolados.

Reconstruído sobre Laravel 13 a partir de um protótipo de 2025; as 15 entregas planejadas estão concluídas, cada uma
com testes e CI verde.

<p align="center">
  <img src="docs/images/painel.webp" alt="Visão geral da oficina com recebido no mês, OS entregues, ticket médio e serviços mais vendidos" width="49%">
  <img src="docs/images/ordem-de-servico.webp" alt="Ordem de serviço em execução com itens, valores, recebimentos e linha do tempo" width="49%">
</p>
<p align="center">
  <img src="docs/images/orcamento.webp" alt="Orçamento enviado com o link de aprovação para WhatsApp ou e-mail" width="66%">
  <img src="docs/images/aprovacao-celular.webp" alt="Página do cliente no celular aprovando ou recusando cada item do orçamento" width="25%">
</p>
<p align="center"><sub>Telas reais do teste de ponta a ponta do CI, com dados fictícios.</sub></p>

```mermaid
flowchart LR
    C[Cliente e veículo] --> Q[Orçamento<br/>QuoteBook]
    Q -- link assinado --> A{Cliente responde<br/>item a item}
    A -- aprovado --> OS[Ordem de serviço<br/>ServiceOrderDesk]
    OS -- iniciar --> E[(Estoque<br/>StockLedger)]
    OS -. box .-> B[Agenda<br/>BayAgenda]
    OS -- receber --> P[Recebimentos<br/>Cashier]
    P -- quitada --> D[Entrega]
    D --> G[Garantia e lembrete<br/>de revisão]
    G -- reminders:send --> M[E-mail ao cliente]
```

Cada caixa com nome de classe é o **único escritor** daquele dado: telas, API e comandos passam por ela, e o
PostgreSQL reforça as regras que não podem falhar (razões *append-only*, sem reserva sobreposta, numeração por oficina).

## Stack

| Camada | Escolha |
| --- | --- |
| Back-end | PHP 8.3+, Laravel 13 |
| Interface | Blade + Livewire, Tailwind CSS 4 (Vite) |
| Banco | PostgreSQL 16 |
| Qualidade | Pest 4, Larastan (nível 6), Pint |
| Execução | Docker: uma imagem (Apache + PHP 8.4) nos papéis app, fila e agendador; Compose com PostgreSQL 16 e Mailpit |
| CI | GitHub Actions: estilo, análise estática, testes em PHP 8.3 e 8.4 contra PostgreSQL, build do front-end e *smoke test* da stack Docker (login e API) |

## Decisões de projeto

- **Uma oficina, um *tenant* — e o isolamento falha fechado.** Banco único com `workshop_id` em todo dado de negócio. O trait `BelongsToWorkshop` aplica um escopo global que, sem oficina no contexto (job ou comando que esqueceu `CurrentWorkshop::runAs()`), devolve **nada** em vez de tudo; preenche `workshop_id` na criação, recusa gravar para outra oficina e nunca deixa um registro (ou usuário) mudar de oficina. Abrir o dado de outra oficina pela URL responde 404.
- **Cadastro atômico.** A oficina e o proprietário nascem na mesma transação; `workshop_id` e papel nunca vêm do formulário. CNPJ opcional (muitas oficinas são MEI), validado nos formatos numérico e alfanumérico (2026) e guardado normalizado.
- **Papéis por oficina, equipe por convite.** Proprietário (equipe e tudo mais), consultor técnico (atendimento, orçamentos, OS) e mecânico (as OS dele). Convites por e-mail com link assinado temporário (7 dias) e de uso único; a oficina e o papel vêm do convite guardado, nunca da requisição. Membros são **desativados**, não apagados — o histórico de OS continua apontando para quem fez o serviço —, perdem a sessão no próximo clique e não entram mais; a oficina nunca fica sem um proprietário ativo (linhas travadas na transação).
- **Clientes e veículos com os documentos do Brasil.** CPF e CNPJ (inclusive o alfanumérico) validados e únicos por oficina; placas no padrão antigo e Mercosul, com a placa convertida reconhecida como o mesmo carro (`ABC-1234` = `ABC1C34`, chave única no banco). Uma chave estrangeira composta `(workshop_id, customer_id)` impede, no próprio PostgreSQL, um veículo de apontar para cliente de outra oficina. Hodômetro só anda para frente sem confirmação explícita. Carro vendido a outro cliente da oficina: a placa já cadastrada oferece a transferência na ficha do novo dono, que recebe a quilometragem, as garantias e os próximos lembretes; orçamentos e ordens antigas ficam com quem pediu, e nada muda de mão com ordem no pátio ou orçamento aguardando resposta.
- **Dinheiro em centavos inteiros.** Preços, custos e totais nunca passam por `float`: o objeto `Money` lê e escreve a notação brasileira (`1.234,56` ↔ `123456`) e um *cast* Eloquent guarda centavos em `bigint`, com `CHECK` de não negativo no PostgreSQL.
- **Catálogo que não apaga o passado.** Serviços (preço e tempo padrão) e peças (SKU único por oficina, custo, preço, unidade e estoque mínimo — fração só para litro, quilo e metro, garantido também por `CHECK`) são **desativados**, nunca excluídos, porque orçamentos e OS continuam apontando para eles. A margem é derivada (preço − custo), e custo e margem não aparecem para mecânicos.
- **Estoque como razão *append-only*.** O saldo de uma peça é a soma das movimentações (entrada, saída, ajuste por contagem com motivo), nunca uma coluna sobrescrita. `StockLedger` é o único escritor: trava a linha da peça (`SELECT … FOR UPDATE`) antes de ler o saldo, então duas saídas simultâneas da última unidade são serializadas e a segunda é recusada. Custo médio móvel (arredondado ao centavo) gravado em cada movimento; saídas com referência são idempotentes (base para a baixa pela OS). No PostgreSQL, *triggers* recusam `UPDATE`/`DELETE` e qualquer gravação que deixe o saldo negativo. Quantidades em milésimos inteiros (`Quantity`), como as colunas `numeric(12,3)`.
- **Orçamentos que não mudam por baixo do cliente.** Número sequencial por oficina, sem buracos, entregue com a linha da oficina travada (dois consultores salvando juntos não repetem nem pulam número). Cada item copia descrição e preço do catálogo no momento em que entra — reajustes posteriores não reescrevem orçamento antigo. Totais (peças, serviços, descontos por item e geral) calculados no domínio a partir das linhas, nunca gravados; desconto nunca leva o total abaixo de zero. Só rascunhos mudam (`QuoteBook` relê o orçamento travado a cada alteração); a validade conta do envio, não do rascunho; enviado e vencido aparece como expirado. Vencido, recusado ou com a OS cancelada, o orçamento é refeito num clique: rascunho novo com os mesmos itens aos preços atuais do catálogo, avisando o que saiu de linha. PDF gerado com Dompdf a partir de Blade, com recursos remotos desligados.
- **Aprovação do cliente sem login, com registro.** O orçamento enviado ganha um link assinado temporário (válido até o último dia do orçamento), compartilhado por WhatsApp, e-mail ou cópia. A assinatura é a credencial e abre só aquele orçamento: link adulterado é 403, link ou orçamento vencido aparece como expirado. O cliente responde **item a item**; com ao menos um item aprovado o orçamento fica aprovado (em parte, se houver recusa), senão recusado. Ficam gravados horário, IP e navegador; reenviar o formulário não muda a primeira resposta, e triggers no PostgreSQL impedem alterar orçamento ou itens já respondidos. O desconto geral acompanha a fatia aprovada do subtotal (arredondado meio para cima), e a oficina recebe e-mail com o total aprovado.
- **Ordem de serviço com fluxo do pátio garantido.** A OS nasce do orçamento aprovado — só com os itens aprovados, aos preços aprovados e com a fatia proporcional do desconto; abrir de novo devolve a mesma OS (`quote_id` único) — ou avulsa, para o carro que chegou sem orçamento. Número sequencial por oficina, como os orçamentos. As etapas (aberta → em execução ⇄ aguardando peça, em execução → pronta → entregue, pronta → em execução para retrabalho) vivem no enum `ServiceOrderStatus`; `ServiceOrderDesk` é o único escritor e recusa qualquer outro salto. Ao iniciar, cada linha de peça sai do estoque pelo `StockLedger` com a referência da própria linha: repetir, clicar duas vezes ou voltar de "pronta" para "em execução" nunca baixa a peça duas vezes; faltando saldo, a OS fica **aguardando peça** com a mensagem do que falta e retoma quando a mercadoria chega. Mecânico vê e movimenta só as OS dele (as outras são 404) e não entrega o carro; consultor e proprietário abrem, atribuem e entregam. No quadro do pátio (Livewire) cada cartão mostra só os botões que aquela pessoa pode usar. A busca (número, nome, telefone, CPF/CNPJ ou placa) também acha as OS entregues e canceladas de outros dias, quem recebe pagamentos vê as entregues com saldo em aberto, e a ficha do cliente lista as últimas OS.
- **Agenda dos boxes sem dupla reserva, garantida no banco.** Boxes e elevadores são reservados em intervalos meio-abertos `[início, fim)` de 15 em 15 minutos, dentro do expediente da oficina (dias e horário definidos pelo proprietário), opcionalmente ligados a uma OS ainda não entregue. `BayAgenda` é o único escritor: confere a sobreposição com a linha do box travada e diz o que está no caminho ("reservado das 09:00 às 11:00"); no PostgreSQL uma *exclusion constraint* (`btree_gist`, `tsrange(starts_at, ends_at) WITH &&` por box) recusa qualquer sobreposição que escape da aplicação, inclusive duas pessoas salvando ao mesmo tempo. Box com reserva futura não pode ser desativado. A semana aparece em grade box × dia (Livewire); o mecânico consulta a agenda, mas reservas de OS que não são dele aparecem só como "Ocupado".
- **Agenda atrás de um contrato, pronta para um serviço externo.** Telas e OS reservam, movem e cancelam só pelo contrato `BayScheduler` (com disponibilidade por dia e chave de idempotência: o mesmo formulário enviado duas vezes reserva uma vez; a mesma chave para outro horário é recusada). `SCHEDULING_DRIVER=local` (padrão) usa a agenda deste banco; `agenda-api` confirma cada mudança num serviço de agenda multi-cliente antes de espelhá-la aqui — regras locais conferidas antes da chamada, 409 vira a mensagem de horário ocupado, 5xx e falha de conexão com novas tentativas (seguras pela `Idempotency-Key`), e a reserva remota é desfeita se o espelho local recusar. Cancelamentos feitos direto na agenda chegam por webhook em `POST /api/webhooks/agenda`, assinado com HMAC-SHA256 sobre `timestamp.corpo` (cabeçalho `X-Agenda-Signature: t=…,v1=…`, tolerância de 5 minutos, várias assinaturas aceitas durante a troca do segredo). Sem o serviço, nada muda.
- **PDFs atrás de um contrato.** Orçamento (A4) e recibo (A5) são HTML autocontido entregue ao contrato `DocumentRenderer`. `DOCUMENTS_DRIVER=dompdf` (padrão) gera dentro da aplicação; `doc-forge` envia o HTML ao serviço de documentos (`POST /v1/renders`, chave `df_…`, renderização com navegador headless), com novas tentativas em 5xx e falha de conexão, recusa de resposta que não seja PDF e, com `DOCUMENTS_FALLBACK=true`, cópia pelo dompdf se o serviço falhar — o download nunca depende dele. Sem o serviço, nada muda.
- **Recebimentos que não se apagam.** Cada pagamento (dinheiro, Pix, débito, crédito em até 12x, boleto) é uma linha *append-only* ligada à OS; um engano se desfaz com estorno, integral ou parcial — linhas negativas que apontam para o pagamento original, com motivo, cuja soma nunca passa dele (conferida sob a mesma trava da OS) — e um *trigger* no PostgreSQL recusa UPDATE/DELETE. O saldo a receber nunca é gravado: é o total da OS menos os pagamentos. `Cashier` é o único escritor e trava a OS antes de conferir o saldo, então dois atendentes no balcão não recebem mais do que a OS vale; itens não podem ser removidos abaixo de um sinal já pago. O carro só é entregue quitado — liberar com saldo em aberto é decisão do proprietário. Recibo em PDF por pagamento e caixa do dia por forma de pagamento (`/caixa`), estornos descontados; o mecânico não vê valores recebidos.
- **Garantia e revisão a partir da entrega.** Cada serviço do catálogo pode ter garantia (dias e/ou km) e intervalo de revisão (meses e/ou km), o que vier primeiro. O hodômetro é lido ao abrir a OS avulsa ou na página da OS, até a entrega, e vai para a ficha do veículo; a OS avisa quando não houve leitura nesta visita. Na entrega, dentro da mesma transação e a partir da última leitura do carro, a garantia de cada linha é congelada com os termos daquele dia (mudar o catálogo depois não mexe no que já foi dado) e o lembrete de revisão é criado com índice único por OS e serviço — entregar de novo não duplica, e refazer o serviço conclui o lembrete da visita anterior. O comando diário `reminders:send` marca os vencidos pela data ou pelo hodômetro atual do carro e avisa o cliente por e-mail uma vez por alvo: a linha em `reminder_notifications` é reservada com `insertOrIgnore` antes do envio (fila, após o commit), então rodar duas vezes ou em dois servidores não manda duas mensagens; adiar cria um alvo novo e um único aviso novo. Os e-mails da fila tentam por cerca de 5 horas; se mesmo assim o aviso não sair, a linha é marcada como falha e a rotina dos dias seguintes tenta de novo (até 5 vezes). Em `/lembretes`, proprietário e consultor veem o que vence nos próximos 30 dias (ou 1.000 km), se o cliente já foi avisado ou se o aviso falhou, e concluem, adiam ou dispensam; a ficha do cliente mostra as garantias vigentes de cada veículo.
- **Painel em consultas agregadas.** `/painel` mostra o período escolhido (mês atual, anterior ou intervalo de até um ano, no fuso da oficina): recebido (estornos descontados), OS entregues, ticket médio, serviços mais vendidos, produtividade por mecânico (OS entregues e tempo padrão) e margem de peças a custo médio da baixa no estoque. São 5 consultas fixas, seja qual for o volume (teste conta as queries), com o mesmo arredondamento do domínio (quantidade × preço meio para cima). Gráficos em SVG desenhados no servidor, com tabela equivalente para leitores de tela; o mecânico vê só a própria produtividade, sem valores.
- **Auditoria que não se reescreve.** Clientes, veículos, peças, serviços, orçamentos, ordens de serviço, recebimentos e membros da equipe gravam cada criação, alteração e exclusão em `activity_log`, na mesma transação da mudança: quem (nome guardado como retrato), o quê e só os campos alterados, antes e depois. Senhas, tokens e campos ocultos nunca entram; CPF/CNPJ aparece como "alterado (valor oculto)" — o histórico não vira cópia de dado pessoal. O model recusa UPDATE/DELETE e um *trigger* no PostgreSQL também. `/auditoria` é só do proprietário, com filtros por pessoa, tipo de registro e período.
- **API para integrações, com o mínimo de poder.** O proprietário cria tokens em `/equipe/tokens` (Sanctum) com permissões explícitas — `customers:read`, `vehicles:read`, `orders:read`, `quotes:read`, `quotes:write`, nunca `*` — e validade de 30, 90 ou 365 dias; o segredo aparece uma vez e só o hash fica no banco. O token enxerga só a oficina de quem o emitiu (outra oficina é 404) e morre quando esse proprietário é rebaixado ou desativado (e o *guard* confere isso de novo a cada chamada). Sessão do navegador não autentica a API. Busca de veículo e de OS por placa em qualquer formato; orçamento criado pela API passa pelo mesmo `QuoteBook` da tela, tudo ou nada — item recusado não deixa orçamento nem consome número. 60 requisições por minuto por token; erros sempre em JSON. Contrato em [`docs/openapi.json`](docs/openapi.json), com teste que compara rotas, métodos e permissões ao documento.
- **Regra de negócio fora da tela.** Componentes Livewire cuidam de estado de tela; cálculo e escrita ficam em classes de domínio testadas isoladamente.
- **Eloquent estrito fora de produção.** Lazy loading, atributos inexistentes e campos descartados em silêncio quebram o teste em vez de virarem bug em produção.
- **Autenticação própria e enxuta.** Entrada por e-mail ou nome de usuário (único sem diferenciar maiúsculas), Form Requests, senha com letras e números (máx. 72 bytes, limite do bcrypt), sessão regenerada no login e invalidada no logout, bloqueio por login + IP após 5 tentativas e limite de cadastros por visitante.
- **Dados de demonstração só no ambiente de desenvolvimento.** O *seeder* monta uma oficina de exemplo (catálogo, estoque inicial lançado pelo `StockLedger`, clientes, veículos e boxes) com os logins `demo@torque.test` / `password` e `Matheus` / `123` (este criado direto, sem passar pela regra de senha do cadastro) — só em `APP_ENV=local` ou com `DEV_SEED_USER=true`, nunca em produção. Rodar de novo não duplica nada.
- **Datas no fuso da oficina.** "Hoje" e "este mês" seguem `America/Sao_Paulo`.

## Rodar localmente

O caminho mais curto é o Docker: um comando sobe o app, a fila, o agendador, o PostgreSQL e o Mailpit, migra o banco
e cria a oficina de demonstração.

**Windows** (PowerShell, com o [Docker Desktop](https://www.docker.com/products/docker-desktop/) usando o backend WSL2):

```powershell
git clone https://github.com/Matheus-Henrique-Santos/mechanical_project.git torque
cd torque
powershell -ExecutionPolicy Bypass -File .\dev.ps1
```

Funciona no Windows PowerShell 5.1 (o que vem no Windows 10/11) e no PowerShell 7.x — o CI roda o script e os testes dele nas duas versões num Windows de verdade (workflow `dev.ps1 no Windows`). `.\dev.ps1 Help` lista os comandos; sem o Docker Desktop instalado ou aberto, o script para com uma mensagem dizendo o que fazer. Nos exemplos com `curl`, use `curl.exe` no PowerShell: lá `curl` é apelido do `Invoke-WebRequest` e aceita outros parâmetros.

**WSL ou Linux** (Docker Desktop com integração WSL2 ou Docker Engine com o plugin Compose):

```bash
git clone https://github.com/Matheus-Henrique-Santos/mechanical_project.git torque
cd torque
./dev.sh
```

Ao terminar, o script mostra:

| O quê | Onde |
|---|---|
| App | <http://localhost:8030> |
| Login | **`Matheus`** / **`123`** (proprietário da *Auto Center Demonstração*) ou `demo@torque.test` / `password` |
| E-mails (convites, respostas de orçamento, lembretes) | <http://localhost:8055> (Mailpit) |
| Parar | `./dev.sh down` ou `.\dev.ps1 -Acao Down` (o banco é mantido) |

Outros comandos: `./dev.sh status` (containers e se o app responde), `./dev.sh logs [serviço]`, `./dev.sh reset` (apaga o banco e recria os dados de exemplo; pede confirmação). No Windows: `.\dev.ps1 -Acao Status`, `-Acao Logs [-Servico queue]` e `-Acao Reset [-Sim]`. No WSL, mantenha o projeto dentro do Linux (ex.: `~/projetos`), não em `/mnt/c` — o script avisa, porque o Docker fica bem mais lento lá.

Cada projeto do portfólio tem portas próprias, para rodarem juntos na mesma máquina: Super Gestão 8010 (e-mails 8035), Meus Gastos 8020 (8045), Torque 8030 (8055) e controlador_agendas 8040/8041 (8065). Para mudar, edite `APP_PORT` e `MAILPIT_PORT` no `.env`; os scripts avisam se a porta já estiver em uso. As portas ficam presas a `127.0.0.1` e o PostgreSQL não é publicado.

**Sem Docker** — requisitos: PHP 8.3+ (com `pdo_pgsql`), Composer, Node 22+ e PostgreSQL 16:

```bash
cp .env.example .env            # ajuste DB_* para o seu PostgreSQL
composer setup                  # instala dependências, gera a chave, migra e compila o front-end
php artisan db:seed             # oficina demo + login Matheus / 123 (APP_ENV=local)
composer dev                    # servidor + Vite em http://localhost:8000
```

E-mails vão para a fila e os lembretes de revisão saem pelo agendador: em outros terminais, `php artisan queue:work`
e `php artisan schedule:work` (no Docker os dois já sobem sozinhos).

**Com os serviços compartilhados** ([agenda-api](https://github.com/Matheus-Henrique-Santos/agenda-api), [notifica-api](https://github.com/Matheus-Henrique-Santos/notifica-api) e [doc-forge](https://github.com/Matheus-Henrique-Santos/doc-forge)) — um comando sobe os três e o Torque com `SCHEDULING_DRIVER=agenda-api`, `NOTIFY_DRIVER=notifica-api` e `DOCUMENTS_DRIVER=doc-forge`:

```bash
./dev.sh eco up       # WSL/Linux; também: ./dev.sh eco status e ./dev.sh eco down
./dev.sh eco up obs   # idem, com o painel de métricas (Prometheus + Grafana)
```

```powershell
.\dev.ps1 Eco        # Windows (PowerShell 5.1 ou 7); também: .\dev.ps1 Eco Status e .\dev.ps1 Eco Down
.\dev.ps1 Eco -Obs   # idem, com o painel de métricas (Prometheus + Grafana)
```

O script procura os serviços em pastas irmãs (`../agenda-api`, `../notifica-api`, `../doc-forge`, ou na pasta de `ECO_DIR`) e clona do GitHub a que faltar; sobe cada um pelo próprio `compose.yaml`, coloca os três na rede Docker `eco` com os apelidos que o `compose.eco.yaml` usa, cadastra na agenda-api o webhook de cancelamento (o segredo `whsec_…` vai para o `.env`) e no notifica-api o template do lembrete de revisão, e sobe o Torque por cima. Rodar de novo não duplica o webhook nem troca o segredo. No WSL precisa de `git` e `jq` (`sudo apt install git jq`); no Windows, só do `git` (`winget install Git.Git`) para clonar o que faltar — `$env:ECO_DIR` aponta outra pasta. Os dois scripts fazem o mesmo e usam o mesmo `.env`.

| Serviço | Onde | Chave de desenvolvimento |
|---|---|---|
| agenda-api | <http://localhost:8110/docs> | `ag_dev_matheus_123` |
| notifica-api | <http://localhost:8090/docs> (e-mails em <http://localhost:8095>) | `nt_dev_matheus_123` |
| doc-forge | <http://localhost:8100/docs> | `df_dev_matheus_123` |

**Painel de métricas (opcional):** `./dev.sh eco up obs` (Windows: `.\dev.ps1 Eco -Obs`) sobe também um Prometheus, que lê o `/metrics` de cada serviço dentro da rede `eco` (a porta 9464 deles não é publicada no PC), e um Grafana com o painel **Torque · ecossistema** já provisionado: serviços no ar, requisições por minuto e latência p95 da API (o primeiro pedido de cada tipo já aparece) (sem o `/health` do Docker), erros por minuto, filas e o que o Torque pediu (reservas de box, PDFs, envios). Use o Torque e veja os três serviços trabalhando em <http://localhost:3300/d/torque-eco> e os alvos em <http://localhost:9090/targets>. O Grafana abre sem login, só para ler (o login Matheus / 123 serve para explorar consultas). Os dois escutam só em 127.0.0.1; se 3300 ou 9090 já estiverem em uso no seu PC, troque `GRAFANA_PORT` ou `PROMETHEUS_PORT` no `.env`. Guardam 2 dias de dados e saem com `./dev.sh eco down` (`.\dev.ps1 Eco Down`); sem `obs`, nada muda. O painel é o arquivo `docker/obs/grafana/dashboards/ecossistema.json`: para mudá-lo, edite o JSON, e o Grafana recarrega sozinho em alguns segundos (a tela não salva mudanças).

O job **Ecosystem e2e** do CI usa o mesmo `./dev.sh eco up obs` (com o código-fonte dos três serviços), confere que rodar de novo não muda nada, roda o `dev.ps1 Eco` com o segredo apagado do `.env` (ele troca o webhook e o Torque passa a usar o novo) e roda os fluxos principais e mais três provas com Playwright: a reserva de box feita na tela é confirmada na agenda-api, um horário ocupado direto na agenda é recusado aqui e o cancelamento feito lá some daqui pelo webhook assinado; o PDF do orçamento vem do doc-forge (sem fallback para o dompdf); e o lembrete de revisão chega ao Mailpit do notifica-api. Depois dos fluxos ele confere no Prometheus os 4 alvos no ar e o tráfego dos três serviços, valida cada consulta do painel, abre o painel como visitante (e confirma que ele não consegue alterá-lo) e tira um print.

**Rastreio de ponta a ponta:** cada requisição continua o [`traceparent`](https://www.w3.org/TR/trace-context/) recebido (ou começa um rastreio), cada comando do artisan abre o seu, e o job leva o rastreio de quem o enfileirou. O `trace_id` e o `span_id` saem em toda linha de log (JSON no Docker, em `extra`) e o job do lembrete manda o `traceparent` ao notifica-api, que continua o mesmo rastreio até o envio. Para seguir um lembrete: `docker compose logs queue | grep 'Lembrete entregue'` mostra o `trace_id`, e o mesmo `grep` nos logs do notifica-api mostra o pedido e o envio. O CI confere que os dois lados têm o mesmo `trace_id`.

## Validar no seu PC

Um comando sobe a stack (se ainda não estiver no ar) e percorre, num Chromium de verdade, os mesmos fluxos do e2e do CI com o login **Matheus / 123**: login (senha errada e certa), cadastro de cliente com CPF inválido e válido, orçamento → resposta do cliente pelo link assinado no celular → ordem de serviço → baixa no estoque → recebimento por Pix → entrega → caixa do dia, OS avulsa entregue com saldo e encontrada depois pela busca, carro vendido e transferido para outro cliente, token de API criado na tela e as permissões dele, e todas as telas no desktop e no celular sem rolagem lateral.

```bash
./dev.sh validate          # WSL/Linux
./dev.sh validate eco      # idem, com agenda-api, notifica-api e doc-forge reais (+3 fluxos)
./dev.sh validate video    # grava um vídeo por fluxo, para assistir depois (aceita eco junto)
```

```powershell
.\dev.ps1 Validate         # Windows (PowerShell 5.1 ou 7)
.\dev.ps1 Validate Eco
.\dev.ps1 Validate Video   # com os serviços: .\dev.ps1 Validate Eco -Video
```

Precisa, além do Docker, do **Node.js 20+** (Windows: `winget install OpenJS.NodeJS.LTS`; WSL: `nvm install --lts`). Na primeira vez o script instala as dependências de `e2e/` e baixa o Chromium do Playwright (~150 MB, alguns minutos); depois a validação leva cerca de 1–2 minutos (3–4 com `eco`). No WSL, se o Chromium reclamar de biblioteca do sistema: `cd e2e && sudo npx playwright install-deps chromium`, uma vez.

Ao final aparece o resumo e onde está o resultado, numa pasta nova por execução (fora do Git):

```text
Validação: 9/9 fluxos ok · 3 pulados (os do ecossistema rodam com "validate eco")
Relatório: validacao/2026-12-17_1645/relatorio/index.html
Prints:    validacao/2026-12-17_1645/screenshots
```

| Em `validacao/<data>/` | O que é |
|---|---|
| `relatorio/index.html` | relatório do Playwright: cada fluxo, passo a passo, com tempo e erro; abra no navegador |
| `screenshots/` | um print de cada tela importante, numerados na ordem do fluxo (`03-dashboard.png`, `13-order-delivered.png`, `30-phone-…`) |
| `videos/index.html` | só com `video`: os vídeos em ordem (`01-login-recusado.webm`, `04-do-orcamento-a-entrega.webm`…) numa página |
| `falhas/` | só quando algo falha: print da tela no momento do erro e o *trace* (`npx playwright show-trace <arquivo>.zip`, dentro de `e2e/`) |
| `resultado.json` | o mesmo resultado em JSON |

O modo `video` roda os mesmos fluxos mais devagar, com uma pausa em cada tela importante, sem abrir janela nem usar o mouse: dá para continuar trabalhando enquanto ele grava. Ele não tira prints nem confere acessibilidade; isso fica para a validação normal.

O código de saída é 0 quando tudo passou e diferente de 0 quando algum fluxo falhou ("FALHOU" com o nome do fluxo) ou não rodou por vir depois de uma falha. A validação cria dados novos (cliente, orçamento, ordem, token) a cada execução e pode rodar quantas vezes quiser no mesmo banco; para voltar ao zero, `./dev.sh reset -y`. O CI roda exatamente o `./dev.sh validate` (duas vezes no mesmo banco) e o `./dev.sh validate eco`.

## API

```bash
php artisan api:token demo@torque.test --ability=orders:read --ability=vehicles:read --plain   # ou pela tela /equipe/tokens
curl -H "Authorization: Bearer 12|tq_..." "http://localhost:8030/api/v1/service-orders?plate=ABC1D23"
curl -H "Authorization: Bearer 12|tq_..." -H "Content-Type: application/json" -X POST http://localhost:8030/api/v1/quotes \
  -d '{"customer_id":1,"vehicle_id":1,"items":[{"type":"service","id":3,"quantity":1},{"type":"part","id":7,"quantity":"3.5"}]}'
```

| Método e caminho | Permissão |
| --- | --- |
| `GET /api/v1/customers`, `GET /api/v1/customers/{id}` | `customers:read` |
| `GET /api/v1/vehicles?plate=`, `GET /api/v1/vehicles/{id}` | `vehicles:read` |
| `GET /api/v1/service-orders?status=&plate=`, `GET /api/v1/service-orders/{id}` | `orders:read` |
| `GET /api/v1/quotes/{id}` | `quotes:read` |
| `POST /api/v1/quotes` (rascunho) | `quotes:write` |

## Qualidade

```bash
composer test         # Pest
composer analyse      # Larastan nível 6
composer lint:check   # Pint
```

Os testes rodam em SQLite em memória por padrão; no CI rodam contra PostgreSQL 16.

## Licença

MIT
