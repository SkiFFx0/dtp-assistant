terraform {
  required_version = ">= 1.5.0"

  required_providers {
    google = {
      source  = "hashicorp/google"
      version = "~> 8.12"
    }
  }

  # State хранится в отдельном бакете Cloud Storage с версионированием.
  # Имя бакета и prefix (окружение) передаёт scripts/deploy.sh через -backend-config.
  backend "gcs" {}
}

provider "google" {
  project               = var.project_id
  region                = var.region
  billing_project       = var.project_id
  user_project_override = true

  default_labels = {
    app         = "dtp-assistant"
    environment = var.environment
    managed_by  = "terraform"
  }
}
