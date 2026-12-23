variable "project_id" {
  description = "ID проекта."
  type        = string
}

variable "region" {
  description = "Регион Cloud Run."
  type        = string
}

variable "image" {
  description = "Полный адрес образа с тегом."
  type        = string
}

variable "service_account_email" {
  description = "Сервисный аккаунт приложения."
  type        = string
}

variable "secret_id" {
  description = "Имя секрета с ключом Gemini."
  type        = string
}

variable "network_id" {
  description = "ID сети VPC."
  type        = string
}

variable "subnet_id" {
  description = "ID подсети."
  type        = string
}

variable "vpc_egress" {
  description = "Режим исходящего трафика."
  type        = string
}

variable "gemini_model" {
  description = "Модель Gemini."
  type        = string
}

variable "daily_limit" {
  description = "Суточный лимит разборов."
  type        = number
}

variable "max_instances" {
  description = "Максимум экземпляров."
  type        = number
}
