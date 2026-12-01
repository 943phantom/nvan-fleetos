# NVAN FleetOS — Oracle Cloud Always Free + Cloudflare Deployment Guide (Chapter 1)

This directory provisions NVAN FleetOS at **₹0 infrastructure cost** on Oracle Cloud Infrastructure (Ampere A1 `4 OCPUs / 24 GB RAM / 200 GB NVMe`) fronted by **Cloudflare Tunnel** and **Cloudflare R2** object storage.

## 1. Prerequisites
- Oracle Cloud VM running Ubuntu 22.04/24.04 (`aarch64` or `x86_64`) with at least **4 GB RAM** (24 GB Ampere A1 recommended).
- Free Cloudflare account with a domain (for Cloudflare Tunnel + R2 10 GB free storage).

## 2. One-Command Host Bootstrap
SSH into your Oracle server and run:

```bash
curl -fsSL https://raw.githubusercontent.com/943phantom/nvan-fleetos/main/infra/oracle/bootstrap.sh | bash
```

This script:
1. Audits CPU architecture, RAM, and free disk space against NVAN FleetOS specs.
2. Installs Docker Engine + Docker Compose v2.
3. Configures swap safety buffer and Redis/inotify kernel sysctl settings.
4. Hardens UFW firewall (SSH only by default for Cloudflare Tunnel mode).
5. Clones `943phantom/nvan-fleetos` with all 14 submodules into `/opt/nvan-fleetos` and generates secrets in `.env`.

## 3. Configure Environment & Launch
Edit `/opt/nvan-fleetos/.env` (from `infra/oracle/.env.oracle.example`), set your `CLOUDFLARE_TUNNEL_TOKEN` and `R2_*` credentials, then start the stack:

```bash
cd /opt/nvan-fleetos
docker compose -f docker-compose.yml -f docker-compose.oracle.yml --profile tunnel up -d
```

Initialize the database on first boot:

```bash
docker compose exec -T application php artisan key:generate --force
docker compose exec -T application bash /fleetbase/api/deploy.sh
```

## 4. Enabling GitHub Actions Multi-Arch Builds (`ghcr.io`)
The multi-architecture (`linux/amd64` + `linux/arm64`) CI/CD workflow lives at `workflows/github/nvan-build-ghcr.yml`.
GitHub OAuth requires the `workflow` token scope to push files under `.github/workflows/`. Once authorized (`gh auth refresh -h github.com -s workflow`), move `workflows/github/*.yml` into `.github/workflows/` and push to trigger automated GHCR image builds.
