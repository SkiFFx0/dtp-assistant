# ДТП-Ассистент

Финальный проект по дисциплине «Основы облачных технологий» (CLD-1), IITU.
Автор: Серік Дінмұхаммед, группа ИС 2504.

Водитель описывает аварию своими словами. Приложение возвращает черновик страхового заявления, список документов и решение: хватит Европротокола или нужна полиция.

**Кто что решает.** Модель Gemini только извлекает факты из текста в фиксированную JSON-схему. Маршрут и список документов выбирает обычный код (`src/app/ClaimRules.php`), поэтому на одни и те же факты ответ всегда одинаковый и его можно проверить тестом.

## Стек

| Что | Чем сделано |
|---|---|
| Приложение | PHP 8.3 без фреймворка и внешних пакетов, контейнер на Cloud Run |
| ИИ | Gemini API, `gemini-3.5-flash-lite`, структурный ответ по JSON Schema |
| Данные | Firestore: заявления и суточный счётчик запросов |
| Секреты | Secret Manager: ключ Gemini |
| Сеть | VPC, подсеть, три правила файрвола, исходящий трафик Cloud Run через VPC |
| Образы | Artifact Registry |
| Наблюдение | Cloud Logging, Cloud Monitoring: проверка доступности и три алерта |
| Инфраструктура | Terraform, 4 модуля, state в Cloud Storage |

## Запуск в облаке

Полная инструкция: [docs/setup-guide.md](docs/setup-guide.md). Коротко, в Google Cloud Shell:

```bash
git clone АДРЕС_РЕПОЗИТОРИЯ dtp-assistant && cd dtp-assistant
bash scripts/deploy.sh ID_ПРОЕКТА почта@example.com prod
```

## Тесты

```bash
php tests/run.php            # правила, маскирование, проверка ответа модели
bash tests/integration.sh    # полный путь запроса на заглушках Gemini и Firestore
python3 scripts/measure.py https://АДРЕС.run.app   # качество и скорость на живом приложении, около 6 минут
```

## Структура

```
terraform/            корневой модуль, env/dev.tfvars, env/prod.tfvars
  modules/foundation  Firestore, секрет, реестр образов, сервисный аккаунт и его роли
  modules/network     VPC, подсеть, файрвол
  modules/service     Cloud Run
  modules/monitoring  проверка доступности, алерты
src/                  Dockerfile и код приложения
  app/                классы, prompts/ системный промпт, public/ точка входа и страница
scripts/              deploy.sh, destroy.sh, measure.py
tests/                тесты, заглушки, testset.json (25 описаний ДТП)
docs/                 архитектура, установка, эксплуатация
```

## API

| Метод и путь | Тело | Ответ |
|---|---|---|
| `POST /api/claims` | `{"text": "..."}` | 201, заявление с полями и маршрутом |
| `POST /api/claims/{id}/clarify` | `{"text": "..."}` | 200, заявление после уточнения |
| `GET /api/claims/{id}` | | 200 или 404 |
| `GET /health` | | 200 |

Ошибки: 400 не JSON, 422 текст не о ДТП или неверной длины, 429 лимит запросов, 502 и 503 недоступна модель или база.

## Использование ИИ

Код, Terraform, тесты и документация подготовлены с помощью Claude (Anthropic). Приложение во время работы использует Gemini API.
