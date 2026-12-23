variable "project_id" {
  description = "ID проекта Google Cloud. Одно окружение = один проект."
  type        = string
}

variable "region" {
  description = "Регион. us-central1 входит в бесплатный уровень Cloud Storage и Cloud Run."
  type        = string
  default     = "us-central1"
}

variable "environment" {
  description = "Имя окружения: dev или prod."
  type        = string

  validation {
    condition     = contains(["dev", "prod"], var.environment)
    error_message = "environment должен быть dev или prod."
  }
}

variable "image_tag" {
  description = "Тег образа контейнера (короткий хеш коммита)."
  type        = string
}

variable "alert_email" {
  description = "Почта для уведомлений мониторинга."
  type        = string
}

variable "gemini_model" {
  description = "Модель Gemini API."
  type        = string
  default     = "gemini-3.5-flash-lite"
}

variable "daily_limit" {
  description = "Сколько разборов в сутки разрешено всему приложению. Должно быть меньше суточной квоты Gemini."
  type        = number
  default     = 400
}

variable "max_instances" {
  description = "Верхняя граница масштабирования Cloud Run. Ограничивает и расходы."
  type        = number
  default     = 2
}

variable "vpc_egress" {
  description = "ALL_TRAFFIC: весь исходящий трафик через VPC, доступны только API Google. PRIVATE_RANGES_ONLY: через VPC идут только частные адреса."
  type        = string
  default     = "ALL_TRAFFIC"

  validation {
    condition     = contains(["ALL_TRAFFIC", "PRIVATE_RANGES_ONLY"], var.vpc_egress)
    error_message = "Допустимо ALL_TRAFFIC или PRIVATE_RANGES_ONLY."
  }
}

variable "enable_alerts" {
  description = "Создавать ли алерты (3 условия по 0,10 доллара в месяц). Остальное укладывается в бесплатный уровень."
  type        = bool
  default     = true
}
