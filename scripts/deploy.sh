#!/usr/bin/env bash
# Развёртывание от пустого проекта до работающего URL. Google Cloud Shell или Linux с gcloud и docker/podman:
#   bash scripts/deploy.sh ID_ПРОЕКТА почта@example.com [prod|dev]
# Скрипт можно запускать повторно: каждый шаг пропускается, если уже выполнен.
set -euo pipefail

PROJECT="${1:-}"; EMAIL="${2:-}"; ENVIRONMENT="${3:-prod}"
REGION="${REGION:-us-central1}"
TF_VERSION="1.9.8"
if [ -z "$PROJECT" ] || [ -z "$EMAIL" ]; then
  echo "Использование: bash scripts/deploy.sh ID_ПРОЕКТА почта@example.com [prod|dev]"; exit 1
fi
cd "$(dirname "$0")/.."
ROOT="$PWD"
step() { printf '\n\033[1m== %s\033[0m\n' "$1"; }

step "1/8 Проект и биллинг"
gcloud config set project "$PROJECT" --quiet
if [ "$(gcloud billing projects describe "$PROJECT" --format='value(billingEnabled)')" != "True" ]; then
  echo "К проекту $PROJECT не привязан платёжный аккаунт. Console -> Billing -> Link a billing account."; exit 1
fi

step "2/8 Terraform"
export PATH="$HOME/bin:$PATH"
if ! command -v terraform >/dev/null; then   # с июня 2026 года Cloud Shell поставляется без Terraform
  TMP="$(mktemp -d)"
  ZIP="terraform_${TF_VERSION}_linux_amd64.zip"
  ( cd "$TMP"
    curl -fsSLO "https://releases.hashicorp.com/terraform/${TF_VERSION}/${ZIP}"
    curl -fsSLO "https://releases.hashicorp.com/terraform/${TF_VERSION}/terraform_${TF_VERSION}_SHA256SUMS"
    grep " ${ZIP}\$" "terraform_${TF_VERSION}_SHA256SUMS" | sha256sum -c -
    python3 -m zipfile -e "$ZIP" . && chmod +x terraform )
  mkdir -p "$HOME/bin" && mv "$TMP/terraform" "$HOME/bin/" && rm -rf "$TMP"
fi
terraform version | head -1

step "3/8 API Google Cloud"
gcloud services enable serviceusage.googleapis.com cloudresourcemanager.googleapis.com iam.googleapis.com \
  compute.googleapis.com run.googleapis.com firestore.googleapis.com secretmanager.googleapis.com \
  artifactregistry.googleapis.com monitoring.googleapis.com storage.googleapis.com --project "$PROJECT"

step "4/8 Бакет для terraform.tfstate"
STATE_BUCKET="${PROJECT}-tfstate"
if ! gcloud storage buckets describe "gs://${STATE_BUCKET}" >/dev/null 2>&1; then
  gcloud storage buckets create "gs://${STATE_BUCKET}" --project "$PROJECT" --location "$REGION" \
    --uniform-bucket-level-access --public-access-prevention
  gcloud storage buckets update "gs://${STATE_BUCKET}" --versioning
fi

# Terraform работает от имени вошедшего пользователя; ключ сервисного аккаунта не создаём
GOOGLE_OAUTH_ACCESS_TOKEN="$(gcloud auth print-access-token)"; export GOOGLE_OAUTH_ACCESS_TOKEN
if [ -z "$(git status --porcelain src 2>/dev/null)" ] && git rev-parse HEAD >/dev/null 2>&1; then
  TAG="$(git rev-parse --short HEAD)"
else
  TAG="dirty-$(date +%Y%m%d%H%M%S)"   # в src/ есть незакоммиченные изменения
fi
TF_ARGS=(-input=false -auto-approve -var-file="env/${ENVIRONMENT}.tfvars" -var "project_id=${PROJECT}"
         -var "region=${REGION}" -var "alert_email=${EMAIL}" -var "image_tag=${TAG}")
[ -n "${VPC_EGRESS:-}" ] && TF_ARGS+=(-var "vpc_egress=${VPC_EGRESS}")
cd "$ROOT/terraform"
terraform init -input=false -reconfigure -backend-config="bucket=${STATE_BUCKET}" -backend-config="prefix=${ENVIRONMENT}"
terraform validate

step "5/8 База, секрет, реестр, сервисный аккаунт"
terraform apply -target=module.foundation "${TF_ARGS[@]}"

step "6/8 Ключ Gemini"
SECRET="$(terraform output -raw secret_id)"
if [ -z "$(gcloud secrets versions list "$SECRET" --project "$PROJECT" --filter='state:ENABLED' --format='value(name)' 2>/dev/null)" ]; then
  ADD_KEY="bash -c 'read -rsp \"Ключ Gemini: \" K; printf %s \"\$K\" | gcloud secrets versions add $SECRET --project $PROJECT --data-file=-'"
  if [ ! -t 0 ]; then   # скрипт запущен не из терминала (например, из Claude Code): скрытый ввод невозможен
    printf 'НУЖЕН КЛЮЧ. Выполните в своём терминале, затем запустите deploy.sh ещё раз:\n\n  %s\n\n' "$ADD_KEY"; exit 2
  fi
  read -rsp "Вставьте ключ Gemini API (ввод не отображается) и нажмите Enter: " KEY; echo
  [ -n "$KEY" ] || { echo "Пустой ключ."; exit 1; }
  printf '%s' "$KEY" | gcloud secrets versions add "$SECRET" --project "$PROJECT" --data-file=-
  unset KEY
else
  echo "Ключ уже сохранён."
fi

step "7/8 Образ контейнера"
REGISTRY="$(terraform output -raw registry_url)"
gcloud auth configure-docker "${REGION}-docker.pkg.dev" --quiet
ENGINE="$(command -v docker || command -v podman)" || { echo "Нужен docker или podman."; exit 1; }
"$ENGINE" build -t "${REGISTRY}/api:${TAG}" "$ROOT/src"
"$ENGINE" push "${REGISTRY}/api:${TAG}"

step "8/8 Сеть, Cloud Run, мониторинг"
if ! terraform apply "${TF_ARGS[@]}"; then
  # В новом проекте служебные аккаунты Google появляются с задержкой. Одна повторная попытка обычно решает это.
  echo "Повтор через 60 секунд..."; sleep 60
  GOOGLE_OAUTH_ACCESS_TOKEN="$(gcloud auth print-access-token)"
  terraform apply "${TF_ARGS[@]}"
fi
URL="$(terraform output -raw app_url)"

step "Проверка"
for _ in $(seq 1 20); do
  curl -fsS "$URL/health" >/dev/null 2>&1 && break; sleep 3
done
CODE="$(curl -sS -m 60 -o /tmp/dtp-smoke.json -w '%{http_code}' -X POST "$URL/api/claims" -H 'Content-Type: application/json' \
  -d '{"text":"Сегодня на светофоре в меня въехали сзади. Все целы, водитель признал вину, ОГПО у обоих, ущерб 200 тысяч, больше ничего не задето."}' || true)"
if [ "$CODE" = "201" ]; then
  echo "РАБОТАЕТ: $URL"
else
  echo "Страница открыта: $URL, но разбор вернул код $CODE:"; cat /tmp/dtp-smoke.json 2>/dev/null || true; echo
  echo "Причина в логах:"
  echo "  gcloud logging read 'resource.type=cloud_run_revision AND severity>=WARNING' --limit 5 --freshness=10m --format='value(jsonPayload,textPayload)'"
  echo "Если там http_transport_error, выключите маршрут через VPC и запустите ещё раз:"
  echo "  VPC_EGRESS=PRIVATE_RANGES_ONLY bash scripts/deploy.sh $PROJECT $EMAIL $ENVIRONMENT"
  exit 1
fi
