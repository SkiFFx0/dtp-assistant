output "registry_url" {
  description = "Адрес репозитория образов."
  value       = "${var.region}-docker.pkg.dev/${var.project_id}/${google_artifact_registry_repository.images.repository_id}"
}

output "secret_id" {
  description = "Имя секрета. Зависит от выданных прав, чтобы Cloud Run не стартовал раньше них."
  value       = google_secret_manager_secret.gemini_key.secret_id
  depends_on  = [google_secret_manager_secret_iam_member.gemini_key]
}

output "service_account_email" {
  description = "Почта сервисного аккаунта."
  value       = google_service_account.runtime.email
  depends_on  = [google_project_iam_member.firestore]
}
