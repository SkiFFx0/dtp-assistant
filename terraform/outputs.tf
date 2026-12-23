output "app_url" {
  description = "Публичный адрес приложения."
  value       = module.service.url
}

output "registry_url" {
  description = "Адрес реестра образов для docker push."
  value       = module.foundation.registry_url
}

output "secret_id" {
  description = "Имя секрета с ключом Gemini."
  value       = module.foundation.secret_id
}

output "service_account" {
  description = "Сервисный аккаунт, от имени которого работает приложение."
  value       = module.foundation.service_account_email
}
