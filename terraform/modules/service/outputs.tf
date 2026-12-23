output "name" {
  description = "Имя сервиса Cloud Run."
  value       = google_cloud_run_v2_service.api.name
}

output "url" {
  description = "Публичный URL."
  value       = google_cloud_run_v2_service.api.uri
}

output "host" {
  description = "Домен без https://, нужен проверке доступности."
  value       = trimprefix(google_cloud_run_v2_service.api.uri, "https://")
}
