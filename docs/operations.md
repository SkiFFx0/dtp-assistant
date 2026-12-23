# Эксплуатация

## Мониторинг

| Что | Порог | Куда |
|---|---|---|
| Проверка `/health` каждые 15 минут из нескольких регионов | не отвечает из двух и более | почта |
| Ответы 5xx | больше 3 за 5 минут | почта |
| p95 времени ответа | больше 10 с дольше 5 минут | почта |

Логи приложения структурные (JSON). Текст заявлений в них не пишется.

```bash
# последние ошибки
gcloud logging read 'resource.type=cloud_run_revision AND severity>=WARNING' --limit 20 --freshness=1d --format='value(timestamp,jsonPayload)'
# сколько токенов ушло на запрос
gcloud logging read 'jsonPayload.event=claim_processed' --limit 20 --freshness=1d --format='value(jsonPayload.tokens_in,jsonPayload.tokens_out,jsonPayload.model_ms)'
```

## Типовые проблемы

| Симптом | Причина | Решение |
|---|---|---|
| Код 503, `model_quota` | исчерпан минутный или суточный лимит Gemini | подождать; текущие лимиты видны в AI Studio |
| Код 502, в логах `gemini_error` со статусом 400 или 403 | неверный или отозванный ключ | `printf '%s' 'КЛЮЧ' \| gcloud secrets versions add gemini-api-key --data-file=-`, затем `gcloud run services update dtp-assistant --region us-central1 --update-labels restarted=1` |
| Код 502, в логах `http_transport_error` | API недоступны через VPC | `VPC_EGRESS=PRIVATE_RANGES_ONLY bash scripts/deploy.sh ...` |
| Код 429, `daily_limit` | сработал суточный лимит приложения | поднять `daily_limit` в `terraform/env/*.tfvars` и повторить деплой |
| Terraform: `SERVICE_DISABLED` | API ещё включается | подождать 2 минуты и повторить деплой |
| Terraform: `Error acquiring the state lock` | прошлый запуск прерван | `terraform force-unlock ID` из текста ошибки |
| `docker push`: `denied` | истёк вход в реестр | `gcloud auth configure-docker us-central1-docker.pkg.dev` |

## Откат

Cloud Run хранит прошлые ревизии. Console -> Cloud Run -> dtp-assistant -> Revisions -> Manage traffic -> 100 % на предыдущую.

## Стоимость

Бесплатный месячный уровень Google Cloud: [документация](https://docs.cloud.google.com/free/docs/free-cloud-features).

| Сервис | Бесплатно | Потребление на 1000 разборов |
|---|---|---|
| Cloud Run | 2 млн запросов, 180 000 vCPU-с, 360 000 ГБ-с в месяц | 1000 запросов, при 3 с на разбор 3000 vCPU-с и 1500 ГБ-с |
| Firestore | 20 000 записей в день, 1 ГиБ | 2000 записей |
| Secret Manager | 6 версий, 10 000 обращений в месяц | 1 версия |
| Artifact Registry | 0,5 ГБ | до 3 образов; слои у них общие |
| Cloud Storage | 5 ГБ | state, килобайты |
| Cloud Monitoring | 1 млн проверок доступности | около 17 000 проверок в месяц |
| Алерты | нет | 3 условия по 0,10 доллара = 0,30 доллара в месяц по прайсу. Отключается `enable_alerts = false` |
| Gemini API | бесплатный уровень, лимит на проект виден в AI Studio | входные и выходные токены, см. логи |

Узкое место не Cloud Run, а суточная квота Gemini. При росте нужен платный уровень: 0,30 доллара за 1 млн входных и 2,50 доллара за 1 млн выходных токенов.
