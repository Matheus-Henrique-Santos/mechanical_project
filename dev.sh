#!/usr/bin/env bash
# Torque local (WSL/Linux/macOS) com Docker, em um comando:
#   ./dev.sh            sobe a stack (o mesmo que ./dev.sh up)
#   ./dev.sh down       para a stack (o banco é mantido)
#   ./dev.sh reset      apaga o banco e sobe de novo do zero (pede confirmação; -y pula)
#   ./dev.sh logs       acompanha os logs (ex.: ./dev.sh logs queue)
#   ./dev.sh status     mostra os containers e se o app responde
#   ./dev.sh eco up|down|status   Torque ligado aos serviços agenda-api, notifica-api e doc-forge
#   ./dev.sh eco up obs  idem, com Prometheus (127.0.0.1:9090) e o painel no Grafana (127.0.0.1:3300)
#   ./dev.sh validate [eco] [video]   sobe se preciso e roda os fluxos e2e (prints e relatório em
#                       validacao/); com video, grava um vídeo por fluxo para assistir depois
# Pré-requisito: Docker com o plugin Compose v2 (Docker Desktop com WSL2 ou Docker Engine).
# O modo eco usa as pastas irmãs ../agenda-api, ../notifica-api e ../doc-forge (ou ECO_DIR);
# a que faltar é clonada do GitHub. Precisa também de git e jq.
# Portas: APP_PORT e MAILPIT_PORT no .env (padrão 8030 e 8055), ou na linha de comando:
#   APP_PORT=9000 ./dev.sh
set -euo pipefail

cd "$(dirname "$0")"

fail() { echo "ERRO: $*" >&2; exit 1; }

usage() {
    sed -n '2,11p' "$0" | sed 's/^# \{0,1\}//'
}

ACTION="${1:-up}"
[ $# -gt 0 ] && shift
case "$ACTION" in
    up | down | reset | logs | status | eco | validate) ;;
    -h | --help | help) usage; exit 0 ;;
    *) usage >&2; fail "Comando desconhecido: '$ACTION'." ;;
esac

command -v docker > /dev/null 2>&1 \
    || fail "Docker não encontrado. Instale o Docker Desktop (com integração WSL2) ou o Docker Engine."
docker compose version > /dev/null 2>&1 \
    || fail "Docker Compose v2 não encontrado ('docker compose'). Atualize o Docker."
docker info > /dev/null 2>&1 \
    || fail "O Docker não está rodando. Abra o Docker Desktop (ou 'sudo service docker start') e tente de novo."
command -v curl > /dev/null 2>&1 \
    || fail "curl não encontrado. Instale com 'sudo apt install curl'."

case "$PWD" in
    /mnt/[a-z]/*)
        echo "AVISO: o projeto está no disco do Windows ($PWD). No WSL o Docker fica bem mais lento assim;"
        echo "       clone dentro do Linux (ex.: ~/projetos) para builds e páginas rápidas."
        ;;
esac

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Criado .env a partir do .env.example."
fi

# Mesma precedência do Docker Compose: variável do shell > .env > padrão do compose.yaml.
env_file_value() {
    grep -E "^$1=" .env 2> /dev/null | tail -n 1 | cut -d= -f2- | tr -d "\"'\r" || true
}
APP_PORT="${APP_PORT:-$(env_file_value APP_PORT)}"
APP_PORT="${APP_PORT:-8030}"
MAILPIT_PORT="${MAILPIT_PORT:-$(env_file_value MAILPIT_PORT)}"
MAILPIT_PORT="${MAILPIT_PORT:-8055}"
export APP_PORT MAILPIT_PORT
URL="http://localhost:$APP_PORT"

port_in_use() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }
stack_running() { [ -n "$(docker compose ps --status running -q app 2> /dev/null)" ]; }
app_answers() { curl -fsS "$URL/up" > /dev/null 2>&1; }

up() {
    # Se a stack deste projeto já está no ar, as portas são dela; senão precisam estar livres.
    if ! stack_running; then
        for port in "$APP_PORT" "$MAILPIT_PORT"; do
            if port_in_use "$port"; then
                owner=$(docker ps --filter "publish=$port" --format '{{.Names}}' | head -n 1)
                who="por outro processo"
                [ -n "$owner" ] && who="pelo container '$owner'"
                fail "A porta $port está em uso $who. Pare quem está usando ou escolha outra porta no .env (APP_PORT / MAILPIT_PORT)."
            fi
        done
    fi

    echo "Subindo a stack (app, fila, agendador, PostgreSQL e Mailpit). A primeira vez demora alguns minutos..."
    docker compose up -d --build --wait --wait-timeout 600

    # O app migra e semeia ao subir; o healthcheck só fica verde depois disso.
    for _ in $(seq 1 60); do
        if app_answers; then
            echo
            echo "Pronto: $URL"
            echo "Login:  Matheus / 123   (ou demo@torque.test / password)"
            echo "E-mails: http://localhost:$MAILPIT_PORT"
            echo "Parar:  ./dev.sh down    (apagar o banco e recomeçar: ./dev.sh reset)"
            return 0
        fi
        sleep 2
    done

    docker compose logs --tail=80 app >&2
    fail "O app não respondeu em $URL/up. Veja os logs acima."
}


# ---------------------------------------------------------------------------
# Modo ecossistema: os três serviços sobem pelos próprios compose.yaml, entram na rede
# Docker "eco" com os apelidos que o compose.eco.yaml usa (agenda, notifica, docforge)
# e o Torque sobe por cima com os drivers reais. Rodar de novo não duplica nada.
# ---------------------------------------------------------------------------
ECO_SERVICES="agenda-api notifica-api doc-forge"
ECO_COMPOSE=(docker compose -f compose.yaml -f compose.eco.yaml)
TORQUE_WEBHOOK_URL="http://torque/api/webhooks/agenda"

eco_dir() { echo "${ECO_DIR:-..}/$1"; }

# compose de um serviço, sem as portas do Torque: APP_PORT/MAILPIT_PORT exportadas acima
# também valem na interpolação do compose.yaml dele e o fariam publicar a porta 8030.
service_compose() {
    local file=$1
    shift
    env -u APP_PORT -u MAILPIT_PORT docker compose -f "$file" "$@"
}

# compose do Torque com os serviços para ps/down: funciona mesmo antes de existir o segredo do webhook.
torque_eco_compose() {
    local secret
    secret=$(env_file_value AGENDA_API_WEBHOOK_SECRET)
    AGENDA_API_WEBHOOK_SECRET="${AGENDA_API_WEBHOOK_SECRET:-${secret:-nenhum}}" "${ECO_COMPOSE[@]}" "$@"
}

eco_alias() {
    case "$1" in
        agenda-api) echo agenda ;;
        notifica-api) echo notifica ;;
        doc-forge) echo docforge ;;
    esac
}

# Pasta irmã do serviço; se não existir, clona o repositório público.
eco_locate() {
    local dir
    dir=$(eco_dir "$1")
    if [ ! -f "$dir/compose.yaml" ]; then
        [ -e "$dir" ] && fail "A pasta $dir existe mas não tem compose.yaml. Aponte ECO_DIR para onde estão os serviços."
        command -v git > /dev/null 2>&1 || fail "git não encontrado (preciso clonar $1). Instale com 'sudo apt install git'."
        echo "Clonando $1 em $dir ..." >&2
        git clone --depth 1 "https://github.com/Matheus-Henrique-Santos/$1.git" "$dir" > /dev/null
    fi
    echo "$dir"
}

# Grava/atualiza VAR=valor no .env sem mexer nas outras linhas.
env_file_set() {
    if grep -qE "^$1=" .env; then
        sed -i.bak "s|^$1=.*|$1=$2|" .env && rm -f .env.bak
    else
        printf '\n%s=%s\n' "$1" "$2" >> .env
    fi
}

eco_register() {
    local agenda='http://127.0.0.1:8110' notifica='http://127.0.0.1:8090'
    local auth='Authorization: Bearer ag_dev_matheus_123' secret ids id

    # Webhook do cancelamento: reaproveita o que já existe se o segredo dele está no .env;
    # senão (1ª vez ou .env novo) remove os antigos desta URL e cadastra outro. A lista traz
    # também os desativados (DELETE só desativa): contam apenas os ativos.
    secret=$(env_file_value AGENDA_API_WEBHOOK_SECRET)
    ids=$(curl -fsS "$agenda/v1/webhooks" -H "$auth" \
        | jq -r --arg url "$TORQUE_WEBHOOK_URL" '(.data // .)[] | select(.url == $url and .active != false) | .id')
    if [ -n "$ids" ] && [[ "$secret" == whsec_* ]]; then
        echo "Webhook da agenda-api já cadastrado."
    else
        for id in $ids; do curl -fsS -X DELETE "$agenda/v1/webhooks/$id" -H "$auth" > /dev/null; done
        secret=$(curl -fsS "$agenda/v1/webhooks" -H "$auth" -H 'Content-Type: application/json' \
            -d "{\"url\":\"$TORQUE_WEBHOOK_URL\",\"events\":[\"booking.cancelled\"]}" | jq -r .secret)
        [[ "$secret" == whsec_* ]] || fail "A agenda-api não devolveu o segredo do webhook."
        env_file_set AGENDA_API_WEBHOOK_SECRET "$secret"
        echo "Webhook da agenda-api cadastrado (segredo gravado no .env)."
    fi

    # PUT é idempotente: cria ou atualiza o template do lembrete de revisão.
    curl -fsS -X PUT "$notifica/v1/templates/service_reminder" \
        -H 'Authorization: Bearer nt_dev_matheus_123' -H 'Content-Type: application/json' \
        -d '{"subject":"Revisão do {{.vehicle}}","text":"Olá, {{.customer_name}}! {{.reason}}: {{.due}}. {{.workshop_name}} {{.workshop_phone}}","html":"<p>Olá, <b>{{.customer_name}}</b>!</p><p>{{.reason}}: {{.due}}.</p><p>{{.workshop_name}} · {{.workshop_phone}}</p>"}' \
        > /dev/null
}

# Prometheus e Grafana do perfil obs (compose.eco.yaml), só em 127.0.0.1.
obs_port() {
    local value="${!1:-$(env_file_value "$1")}"
    echo "${value:-$2}"
}

eco_up() {
    local obs="${1:-}"
    command -v jq > /dev/null 2>&1 || fail "jq não encontrado (o modo eco lê as respostas JSON dos serviços). Instale com 'sudo apt install jq'."
    local service dir container networks pids=() failed=0
    docker network inspect eco > /dev/null 2>&1 || docker network create eco > /dev/null

    echo "Subindo agenda-api, notifica-api e doc-forge (a primeira vez demora alguns minutos)..."
    for service in $ECO_SERVICES; do
        dir=$(eco_locate "$service")
        service_compose "$dir/compose.yaml" up -d --build --wait --wait-timeout 600 &
        pids+=($!)
    done
    for pid in "${pids[@]}"; do wait "$pid" || failed=1; done
    [ "$failed" -eq 0 ] || fail "Algum serviço não ficou saudável. Veja: ./dev.sh eco status"

    for service in $ECO_SERVICES; do
        dir=$(eco_dir "$service")
        container=$(service_compose "$dir/compose.yaml" ps -q api)
        [ -n "$container" ] || fail "O container 'api' de $service não está rodando."
        # Captured first: with pipefail, grep -q leaving early would make an attached container look detached.
        networks=$(docker inspect -f '{{json .NetworkSettings.Networks}}' "$container")
        case "$networks" in
            *'"eco"'*) ;;
            *) docker network connect --alias "$(eco_alias "$service")" eco "$container" ;;
        esac
    done

    eco_register

    local -a profile=()
    if [ -n "$obs" ]; then
        profile=(--profile obs)
        echo "Subindo o Torque com os drivers dos serviços, o Prometheus e o Grafana..."
    else
        echo "Subindo o Torque com os drivers dos serviços..."
    fi
    "${ECO_COMPOSE[@]}" ${profile[@]+"${profile[@]}"} up -d --build --wait --wait-timeout 600
    if [ -n "$obs" ]; then
        local grafana prometheus
        grafana="http://localhost:$(obs_port GRAFANA_PORT 3300)"
        prometheus="http://localhost:$(obs_port PROMETHEUS_PORT 9090)"
        for _ in $(seq 1 60); do
            curl -fsS "$grafana/api/health" > /dev/null 2>&1 && break
            sleep 2
        done
        curl -fsS "$grafana/api/health" > /dev/null 2>&1 || fail "O Grafana não respondeu em $grafana. Veja: docker compose -f compose.yaml -f compose.eco.yaml logs grafana"
    fi
    for _ in $(seq 1 60); do
        if app_answers; then
            echo
            echo "Pronto (ecossistema): $URL   login Matheus / 123"
            echo "  agenda-api    http://localhost:8110/docs    chave ag_dev_matheus_123"
            echo "  notifica-api  http://localhost:8090/docs    chave nt_dev_matheus_123   e-mails: http://localhost:8095"
            echo "  doc-forge     http://localhost:8100/docs    chave df_dev_matheus_123"
            echo "  E-mails do próprio Torque: http://localhost:$MAILPIT_PORT"
            if [ -n "$obs" ]; then
                echo "  Painel (Grafana)  $grafana   só leitura; editar: login Matheus / 123"
                echo "  Prometheus        $prometheus/targets"
            fi
            echo "Parar tudo: ./dev.sh eco down"
            return 0
        fi
        sleep 2
    done
    "${ECO_COMPOSE[@]}" logs --tail=80 app >&2
    fail "O app não respondeu em $URL/up. Veja os logs acima."
}

eco_down() {
    local service dir
    torque_eco_compose --profile obs down
    for service in $ECO_SERVICES; do
        dir=$(eco_dir "$service")
        [ -f "$dir/compose.yaml" ] && service_compose "$dir/compose.yaml" down
    done
    docker network rm eco > /dev/null 2>&1 || true
    echo "Ecossistema parado. Os bancos foram mantidos; ./dev.sh eco up sobe de novo."
}

eco_status() {
    local service dir ok=0
    for service in $ECO_SERVICES; do
        dir=$(eco_dir "$service")
        if [ -f "$dir/compose.yaml" ] && [ -n "$(service_compose "$dir/compose.yaml" ps --status running -q api 2> /dev/null)" ]; then
            echo "$service: rodando ($dir)"
        else
            echo "$service: parado"
            ok=1
        fi
    done
    torque_eco_compose --profile obs ps
    if app_answers; then echo "Torque respondendo em $URL"; else echo "Torque não está respondendo em $URL"; ok=1; fi
    return "$ok"
}

# Validação de 1 comando: garante a stack (ou o ecossistema) de pé e roda a suíte e2e do CI
# contra ela; e2e/validate.mjs instala o Playwright na 1ª vez e grava validacao/<data>/.
validate() {
    local mode="" argument
    local -a options=()
    for argument in "$@"; do
        case "$argument" in
            eco) mode=eco ;;
            video) options+=(--video) ;;
            *) fail "Use: ./dev.sh validate [eco] [video]" ;;
        esac
    done
    command -v node > /dev/null 2>&1 \
        || fail "Node.js não encontrado (a validação usa o Playwright). Instale o Node 20+ (ex.: nvm install --lts)."
    if [ "$mode" = eco ]; then
        eco_status > /dev/null 2>&1 || eco_up
        node e2e/validate.mjs --base-url "$URL" --eco ${options[@]+"${options[@]}"}
    else
        app_answers || up
        node e2e/validate.mjs --base-url "$URL" ${options[@]+"${options[@]}"}
    fi
}

case "$ACTION" in
    up)
        up
        ;;
    validate)
        validate "$@"
        ;;
    down)
        docker compose down
        echo "Stack parada. O banco foi mantido; ./dev.sh sobe de novo."
        ;;
    reset)
        if [ "${1:-}" != "-y" ] && [ "${1:-}" != "--yes" ]; then
            printf 'Isso APAGA o banco local do Torque (volume do PostgreSQL) e recria os dados de exemplo. Continuar? [s/N] '
            read -r answer || answer=""
            case "$answer" in s | S | sim | SIM) ;; *) echo "Nada foi apagado."; exit 0 ;; esac
        fi
        docker compose down -v --remove-orphans
        up
        ;;
    logs)
        docker compose logs -f --tail=100 "$@"
        ;;
    eco)
        case "${1:-up} ${2:-}" in
            "up "| "up obs" | "obs ") eco_up "$([ "${1:-}" = obs ] || [ "${2:-}" = obs ] && echo obs)" ;;
            "down ") eco_down ;;
            "status ") eco_status ;;
            *) fail "Use: ./dev.sh eco up [obs]|down|status" ;;
        esac
        ;;
    status)
        docker compose ps
        if app_answers; then
            echo "App respondendo em $URL"
        else
            echo "App não está respondendo em $URL (./dev.sh para subir)."
            exit 1
        fi
        ;;
esac
