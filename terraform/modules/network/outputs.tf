output "network_id" {
  description = "ID сети VPC."
  value       = google_compute_network.vpc.id
}

output "subnet_id" {
  description = "ID подсети для Cloud Run."
  value       = google_compute_subnetwork.run.id
}
