variable "project_id" {
  description = "ID проекта."
  type        = string
}

variable "service_name" {
  description = "Имя сервиса Cloud Run."
  type        = string
}

variable "service_host" {
  description = "Домен сервиса без протокола."
  type        = string
}

variable "alert_email" {
  description = "Куда слать уведомления."
  type        = string
}

variable "enable_alerts" {
  description = "Создавать ли алерты. По прайсу Cloud Monitoring условие алерта стоит 0,10 доллара в месяц."
  type        = bool
}
