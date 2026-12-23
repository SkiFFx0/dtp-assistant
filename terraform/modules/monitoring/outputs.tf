output "uptime_check_id" {
  description = "ID проверки доступности."
  value       = google_monitoring_uptime_check_config.health.uptime_check_id
}
