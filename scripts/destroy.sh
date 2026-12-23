#!/usr/bin/env bash
# Удаляет все ресурсы окружения. bash scripts/destroy.sh ID_ПРОЕКТА [prod|dev]
# Подсеть может не удалиться сразу: Cloud Run держит адреса до 1-2 часов. Тогда повторите позже.
set -euo pipefail
PROJECT="${1:?Укажите ID проекта}"; ENVIRONMENT="${2:-prod}"
export PATH="$HOME/bin:$PATH"
GOOGLE_OAUTH_ACCESS_TOKEN="$(gcloud auth print-access-token)"; export GOOGLE_OAUTH_ACCESS_TOKEN
cd "$(dirname "$0")/../terraform"
terraform init -input=false -reconfigure -backend-config="bucket=${PROJECT}-tfstate" -backend-config="prefix=${ENVIRONMENT}"
terraform destroy -var-file="env/${ENVIRONMENT}.tfvars" -var "project_id=${PROJECT}" -var "alert_email=none@example.com" -var "image_tag=none"
