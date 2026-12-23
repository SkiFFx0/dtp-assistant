resource "google_firestore_database" "main" {
  name            = "(default)" # бесплатный лимит действует на одну базу проекта
  location_id     = var.region
  type            = "FIRESTORE_NATIVE"
  deletion_policy = "DELETE"
}

# Создаётся только контейнер секрета. Значение кладёт deploy.sh через gcloud,
# поэтому ключ не попадает ни в код, ни в terraform.tfstate.
resource "google_secret_manager_secret" "gemini_key" {
  secret_id = "gemini-api-key"

  replication {
    auto {}
  }
}

resource "google_artifact_registry_repository" "images" {
  repository_id = "dtp-assistant"
  location      = var.region
  format        = "DOCKER"
  description   = "Образы ДТП-Ассистента"

  # Храним три последних образа, чтобы не выйти за бесплатные 0,5 ГБ
  cleanup_policies {
    id     = "keep-last-3"
    action = "KEEP"
    most_recent_versions {
      keep_count = 3
    }
  }
  cleanup_policies {
    id     = "delete-old"
    action = "DELETE"
    condition {
      older_than = "86400s"
    }
  }
}

resource "google_service_account" "runtime" {
  account_id   = "dtp-assistant-run"
  display_name = "Cloud Run: ДТП-Ассистент"
}

# Чтение и запись документов Firestore
resource "google_project_iam_member" "firestore" {
  project = var.project_id
  role    = "roles/datastore.user"
  member  = google_service_account.runtime.member
}

# Доступ к одному конкретному секрету, а не ко всем секретам проекта
resource "google_secret_manager_secret_iam_member" "gemini_key" {
  secret_id = google_secret_manager_secret.gemini_key.id
  role      = "roles/secretmanager.secretAccessor"
  member    = google_service_account.runtime.member
}
