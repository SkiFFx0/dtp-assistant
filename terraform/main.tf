locals {
  apis = toset([
    "artifactregistry.googleapis.com",
    "cloudresourcemanager.googleapis.com",
    "compute.googleapis.com",
    "firestore.googleapis.com",
    "iam.googleapis.com",
    "monitoring.googleapis.com",
    "run.googleapis.com",
    "secretmanager.googleapis.com",
    "serviceusage.googleapis.com",
  ])
}

resource "google_project_service" "api" {
  for_each           = local.apis
  service            = each.value
  disable_on_destroy = false
}

# База, секрет, реестр образов, сервисный аккаунт и его права
module "foundation" {
  source     = "./modules/foundation"
  project_id = var.project_id
  region     = var.region

  depends_on = [google_project_service.api]
}

# VPC, подсеть, правила файрвола
module "network" {
  source = "./modules/network"
  region = var.region

  depends_on = [google_project_service.api]
}

# Cloud Run
module "service" {
  source                = "./modules/service"
  project_id            = var.project_id
  region                = var.region
  image                 = "${module.foundation.registry_url}/api:${var.image_tag}"
  service_account_email = module.foundation.service_account_email
  secret_id             = module.foundation.secret_id
  network_id            = module.network.network_id
  subnet_id             = module.network.subnet_id
  vpc_egress            = var.vpc_egress
  gemini_model          = var.gemini_model
  daily_limit           = var.daily_limit
  max_instances         = var.max_instances
}

# Проверка доступности и алерты
module "monitoring" {
  source        = "./modules/monitoring"
  project_id    = var.project_id
  service_name  = module.service.name
  service_host  = module.service.host
  alert_email   = var.alert_email
  enable_alerts = var.enable_alerts
}
